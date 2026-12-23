<?php

namespace Main\Services\Files;

use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\Cdo\CDOBind;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Exception\ClientError;
use Flytachi\Winter\Ppa\Pagination\CursorDirection;
use Flytachi\Winter\Ppa\Pagination\CursorKey;
use Flytachi\Winter\Ppa\Pagination\CursorToken;
use Flytachi\Winter\Ppa\Pagination\InvalidCursorException;
use Flytachi\Winter\Ppa\Pagination\PaginationResult;
use Flytachi\Winter\Ppa\Pagination\Paginator;
use Flytachi\Winter\Ppa\Pagination\Sort;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Dto\ProcessedImage;
use Main\Dto\Retention;
use Main\Dto\SizedFile;
use Main\Dto\StoredBlob;
use Main\Entities\Blob;
use Main\Entities\FileEntry;
use Main\Entities\Folder;
use Main\Exceptions\NotFoundException;
use Main\Repositories\BlobRepository;
use Main\Repositories\FileEntryRepository;
use Main\Repositories\FolderRepository;
use Main\Requests\FileListRequest;
use Main\Requests\FilePlacementRequest;
use Main\Requests\FileUploadRequest;
use Main\Responses\FileView;
use Main\Services\Traffic\TrafficMeter;
use Main\Utils\ContentType;
use Main\Utils\Db;
use Main\Utils\Like;
use Main\Utils\Slug;

#[Singleton]
final class FileService
{
    #[Autowired]
    private TrafficMeter $traffic;

    private const int NAME_ATTEMPTS = 10;

    private const int NAME_LIMIT = 255;

    #[Autowired]
    private FileEntryRepository $repo;

    #[Autowired]
    private BlobRepository $blobRepo;

    #[Autowired]
    private FolderRepository $folderRepo;

    #[Autowired]
    private BlobService $blobs;

    #[Autowired]
    private ImageProcessor $images;

    #[Autowired]
    private BlobStore $store;

    public function upload(
        string $bucketId,
        array $upload,
        FileUploadRequest $request,
        string $baseUrl,
    ): FileView {
        $tmpPath = $upload['tmp_name'] ?? null;
        if (!is_string($tmpPath) || !is_file($tmpPath)) {
            ClientError::throw('No file was uploaded', HttpCode::BAD_REQUEST);
        }

        // What was received is counted, not what was stored: a duplicate grows storage by
        // nothing, but the link was spent in full.
        $this->traffic->ingress($bucketId, (int) filesize($tmpPath));

        return $this->ingest($bucketId, $tmpPath, (string) ($upload['name'] ?? ''), $request, $baseUrl);
    }

    /**
     * The common end of any upload: image processing, storing the content, the file's row.
     * New content moves into storage (a rename, a copy across filesystems). On deduplication
     * and after image processing $srcPath stays where it is — the caller removes it.
     */
    public function ingest(
        string $bucketId,
        string $srcPath,
        string $sourceName,
        FileUploadRequest $request,
        string $baseUrl,
    ): FileView {
        $folder = $this->resolveFolder($bucketId, $request->folder);

        $processed = $this->images->process($srcPath, $request);

        $db = $this->repo->db();
        $db->beginTransaction();
        $stored = null;

        try {
            $stored = $this->blobs->store($bucketId, $processed->path, $sourceName);

            return $this->place($bucketId, $stored, $folder, $sourceName, $request, $baseUrl, $processed);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($stored !== null && !$stored->deduplicated) {
                $this->store->blobDelete($bucketId, $stored->blob->hash);
            }
            throw $e;
        } finally {
            if ($processed->temporary) {
                @unlink($processed->path);
            }
        }
    }

    /**
     * Makes a file of content the bucket already holds: not a byte over the network.
     * Null when there is no blob with this hash here.
     */
    public function adopt(
        string $bucketId,
        string $hash,
        string $sourceName,
        FileUploadRequest $request,
        string $baseUrl,
    ): ?FileView {
        $folder = $this->resolveFolder($bucketId, $request->folder);

        $db = $this->repo->db();
        $db->beginTransaction();

        try {
            $stored = $this->blobs->attach($bucketId, $hash, $sourceName);
            if ($stored === null) {
                $db->commit();
                return null;
            }

            return $this->place($bucketId, $stored, $folder, $sourceName, $request, $baseUrl);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Makes the file's row on a stored blob and commits the transaction. */
    private function place(
        string $bucketId,
        StoredBlob $stored,
        ?Folder $folder,
        string $sourceName,
        FileUploadRequest $request,
        string $baseUrl,
        ?ProcessedImage $processed = null,
    ): FileView {
        $file = new FileEntry();
        $file->bucket_id = $bucketId;
        $file->folder_id = $folder?->id;
        $file->blob_id = $stored->blob->id;
        $file->mime_type = $stored->mimeType;
        $file->extension = $stored->extension;
        $file->name = $this->finalName($request->name, $sourceName, $stored->extension);
        $file->public = $folder === null ? true : $folder->public;
        $file->expires_at = $this->expiryFor($folder);
        $file->created_at = date('Y-m-d H:i:s P');
        $file->updated_at = $file->created_at;

        $this->insertWithRetries($file);

        $this->repo->db()->commit();

        return FileView::from(
            $file,
            $stored->blob,
            $folder?->name,
            $baseUrl,
            $stored->deduplicated,
            $processed,
        );
    }

    public function getAll(string $bucketId, FileListRequest $request, string $baseUrl): WrapResult
    {
        $page = Wrapper::paginator(
            $this->repo->where($this->filter($bucketId, $request))->orderBy($this->orderBy($request)),
            $request->limit,
            $request->page,
        );

        return new WrapResult(meta: $page->meta, data: $this->views($page->data, $baseUrl));
    }

    /**
     * The files after the cursor, in the same order as the pages of `getAll()`. No count and
     * no offset: a portion costs the same however far the list has been scrolled, and files
     * added or deleted meanwhile neither repeat nor skip any.
     */
    public function getAfter(
        string $bucketId,
        FileListRequest $request,
        string $cursor,
        string $baseUrl,
    ): PaginationResult {
        $this->repo->where($this->filter($bucketId, $request));
        if ($request->sort === 'size') {
            $this->repo->select("*, {$this->sizeColumn()} AS size_bytes");
        }

        try {
            $page = Paginator::cursor(
                $this->repo,
                $request->limit,
                $this->order($request),
                $cursor,
                $request->sort === 'size' ? SizedFile::class : null,
            );
        } catch (InvalidCursorException) {
            ClientError::throw('The cursor does not belong to this list', HttpCode::BAD_REQUEST);
        }

        return new PaginationResult($page->meta, $this->views($page->data, $baseUrl));
    }

    /** The cursor `getAfter()` goes on from when the last file shown is this one. */
    public function cursorAfter(FileListRequest $request, FileView $last): string
    {
        $file = $this->repo->findBy(Qb::eq('slug', $last->id)) ?? throw new NotFoundException('File not found');
        $order = $this->order($request);

        return CursorToken::encode(
            $order->signature(),
            array_map(
                static fn(array $column) => $column[2] === 'size_bytes' ? $last->content['size'] : $file->{$column[2]},
                $order->flatten(),
            ),
            CursorDirection::Forward,
        );
    }

    private function filter(string $bucketId, FileListRequest $request): Qb
    {
        $where = [Qb::eq('bucket_id', $bucketId)];

        if ($request->folder !== null) {
            $where[] = $request->folder === ''
                ? Qb::isNull('folder_id')
                : Qb::eq('folder_id', $this->requireFolder($bucketId, $request->folder)->id);
        }
        if ($request->search !== null && $request->search !== '') {
            $where[] = Qb::like('name', Like::contains($request->search), true);
        }

        return Qb::and(...$where);
    }

    /**
     * @param list<FileEntry> $files
     * @return list<FileView>
     */
    private function views(array $files, string $baseUrl): array
    {
        $blobs = $this->mapById($this->blobRepo, array_column($files, 'blob_id'));
        $folders = $this->mapById($this->folderRepo, array_filter(array_column($files, 'folder_id')));

        return array_map(
            fn(FileEntry $file) => FileView::from(
                $file,
                $blobs[$file->blob_id] ?? throw new \RuntimeException(
                    "File content is missing from storage, file {$file->id}",
                ),
                $file->folder_id === null ? null : ($folders[$file->folder_id]->name ?? null),
                $baseUrl,
            ),
            $files,
        );
    }

    /**
     * The order of a list. It ends with the id: names and dates repeat, and without a last
     * word two pages of one list could disagree on which file comes first.
     */
    private function order(FileListRequest $request): CursorKey
    {
        $dir = $request->dir === 'asc' ? Sort::Asc : Sort::Desc;

        return match ($request->sort) {
            'name' => CursorKey::compose(new CursorKey('name', $dir), new CursorKey('id', $dir)),
            'type' => CursorKey::compose(
                new CursorKey('mime_type', $dir),
                new CursorKey('name', Sort::Asc),
                new CursorKey('id', Sort::Asc),
            ),
            'size' => CursorKey::compose(
                new CursorKey($this->sizeColumn(), $dir, alias: 'size_bytes'),
                new CursorKey('name', Sort::Asc),
                new CursorKey('id', Sort::Asc),
            ),
            default => CursorKey::compose(new CursorKey('created_at', $dir), new CursorKey('id', $dir)),
        };
    }

    private function orderBy(FileListRequest $request): string
    {
        return implode(', ', array_map(
            static fn(array $column) => "{$column[0]} {$column[1]->value}",
            $this->order($request)->flatten(),
        ));
    }

    private function sizeColumn(): string
    {
        return "(SELECT b.size_bytes FROM {$this->blobRepo->originTable()} b WHERE b.id = blob_id)";
    }

    public function getOne(string $bucketId, string $slug, string $baseUrl): FileView
    {
        $file = $this->get($bucketId, $slug);

        return FileView::from($file, $this->blobOf($file), $this->folderNameOf($file), $baseUrl);
    }

    public function get(string $bucketId, string $slug): FileEntry
    {
        $file = $this->repo->findBy(Qb::and(
            Qb::eq('slug', $slug),
            Qb::eq('bucket_id', $bucketId),
        ));
        if ($file === null) {
            throw new NotFoundException('File does not exist');
        }
        return $file;
    }

    public function update(
        string $bucketId,
        string $slug,
        FilePlacementRequest $request,
        string $baseUrl,
    ): FileView {
        $file = $this->get($bucketId, $slug);
        $folder = $this->resolveFolder($bucketId, $request->folder);

        $name = $this->clamp($this->cleanName($request->name));
        if ($name === '') {
            ClientError::throw('File name is empty once cleaned', HttpCode::UNPROCESSABLE_ENTITY);
        }

        $file->name = $name;
        if ($folder?->id !== $file->folder_id) {
            $file->folder_id = $folder?->id;
            $file->public = $folder === null ? true : $folder->public;
            $file->expires_at = $this->expiryFor($folder);
        }
        $file->updated_at = date('Y-m-d H:i:s P');

        try {
            $this->repo->update(
                [
                    'name' => $file->name,
                    'folder_id' => $file->folder_id,
                    'public' => $file->public,
                    'expires_at' => $file->expires_at,
                    'updated_at' => $file->updated_at,
                ],
                Qb::eq('id', $file->id),
            );
        } catch (\Throwable $e) {
            if (Db::isUniqueViolation($e)) {
                ClientError::throw("A file named \"{$name}\" already exists here", HttpCode::CONFLICT);
            }
            throw $e;
        }

        return FileView::from($file, $this->blobOf($file), $folder?->name, $baseUrl);
    }

    public function delete(string $bucketId, string $slug): void
    {
        $this->remove($this->get($bucketId, $slug));
    }

    public function remove(FileEntry $file): void
    {
        $db = $this->repo->db();
        $db->beginTransaction();

        try {
            $this->repo->delete(Qb::eq('id', $file->id));
            $orphan = $this->blobs->release($file->bucket_id, $file->blob_id);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if ($orphan !== null) {
            $this->store->blobDelete($orphan->bucket_id, $orphan->hash);
        }
    }

    public function setPublicByFolder(string $bucketId, int $folderId, bool $public): int
    {
        return (int) $this->repo->update(
            ['public' => $public, 'updated_at' => date('Y-m-d H:i:s P')],
            Qb::and(Qb::eq('bucket_id', $bucketId), Qb::eq('folder_id', $folderId)),
        );
    }

    public function resetExpiryByFolder(string $bucketId, int $folderId, Retention $retention): int
    {
        $interval = $retention->sqlInterval();
        $expiry = $interval === null ? 'NULL' : "created_at + interval '{$interval}'";

        $updated = $this->repo->rawFetch(
            sprintf(
                'UPDATE %s SET expires_at = %s, updated_at = :updated'
                . ' WHERE bucket_id = :bucket AND folder_id = :folder RETURNING id',
                $this->repo->originTable(),
                $expiry,
            ),
            [
                new CDOBind('updated', date('Y-m-d H:i:s P')),
                new CDOBind('bucket', $bucketId),
                new CDOBind('folder', $folderId),
            ],
            FileEntry::class,
        );

        return count($updated);
    }

    public function deleteByFolder(string $bucketId, int $folderId): int
    {
        $files = $this->repo->findAllBy(Qb::and(
            Qb::eq('bucket_id', $bucketId),
            Qb::eq('folder_id', $folderId),
        ));

        foreach ($files as $file) {
            $this->delete($bucketId, $file->slug);
        }

        return count($files);
    }

    private function insertWithRetries(FileEntry $file): void
    {
        $db = $this->repo->db();
        $base = $file->name;
        $file->slug = Slug::generate();

        for ($attempt = 1; $attempt <= self::NAME_ATTEMPTS; $attempt++) {
            $db->exec('SAVEPOINT s5w_file');
            try {
                $file->id = $this->repo->insert($file);
                $db->exec('RELEASE SAVEPOINT s5w_file');
                return;
            } catch (\Throwable $e) {
                if (!Db::isUniqueViolation($e)) {
                    throw $e;
                }
                $db->exec('ROLLBACK TO SAVEPOINT s5w_file');

                if (str_contains((string) Db::uniqueConstraint($e), 'slug')) {
                    $file->slug = Slug::generate();
                    continue;
                }
                $file->name = $this->suffixed($base, $attempt);
            }
        }

        ClientError::throw('Could not pick a free name for this file, too many files share it', HttpCode::CONFLICT);
    }

    private function suffixed(string $name, int $n): string
    {
        $dot = strrpos($name, '.');
        $base = $dot === false ? $name : substr($name, 0, $dot);
        $tail = $dot === false ? '' : substr($name, $dot);
        $mark = " ({$n})";
        $room = self::NAME_LIMIT - mb_strlen($mark) - mb_strlen($tail);

        if (mb_strlen($base) > $room) {
            $base = mb_substr($base, 0, max(1, $room));
        }

        return $base . $mark . $tail;
    }

    private function clamp(string $name): string
    {
        if (mb_strlen($name) <= self::NAME_LIMIT) {
            return $name;
        }

        $dot = mb_strrpos($name, '.');
        $tail = $dot === false || mb_strlen($name) - $dot > 33 ? '' : mb_substr($name, $dot);

        return mb_substr($name, 0, self::NAME_LIMIT - mb_strlen($tail)) . $tail;
    }

    /**
     * A name without path separators and control characters — one rule for an upload and a
     * rename. The extension is not touched here: only an upload fits it.

     */
    private function cleanName(string $name): string
    {
        return trim((string) preg_replace('/[\/\\\\\x00-\x1F\x7F]/', '-', trim($name)));
    }

    private function finalName(?string $requested, string $sourceName, string $extension): string
    {
        $name = $this->cleanName((string) ($requested ?: $sourceName));
        if ($name === '') {
            $name = 'file-' . bin2hex(random_bytes(4));
        }

        if ($extension === '') {
            return $this->clamp($name);
        }

        $current = ContentType::extensionOf($name);
        if (ContentType::sameExtension($current, $extension)) {
            return $this->clamp($name);
        }

        $dot = strrpos($name, '.');
        if ($dot > 0 && ContentType::isKnownExtension($current)) {
            $name = substr($name, 0, $dot);
        }

        return $this->clamp($name . '.' . $extension);
    }

    public function resolveFolder(string $bucketId, ?string $name): ?Folder
    {
        if ($name === null || $name === '') {
            return null;
        }
        return $this->requireFolder($bucketId, $name);
    }

    private function requireFolder(string $bucketId, string $name): Folder
    {
        $folder = $this->folderRepo->findBy(Qb::and(
            Qb::eq('bucket_id', $bucketId),
            Qb::eq('name', $name),
        ));
        if ($folder === null) {
            ClientError::throw("Folder \"{$name}\" does not exist", HttpCode::UNPROCESSABLE_ENTITY);
        }
        return $folder;
    }

    private function expiryFor(?Folder $folder): ?string
    {
        $interval = $folder === null ? null : Retention::from($folder->retention)->interval();
        if ($interval === null) {
            return null;
        }
        return (new \DateTimeImmutable())->add($interval)->format('Y-m-d H:i:s P');
    }

    private function blobOf(FileEntry $file): Blob
    {
        $blob = $this->blobRepo->findById($file->blob_id);
        if ($blob === null) {
            throw new \RuntimeException("File content is missing from storage, file {$file->id}");
        }
        return $blob;
    }

    private function folderNameOf(FileEntry $file): ?string
    {
        if ($file->folder_id === null) {
            return null;
        }
        return $this->folderRepo->findById($file->folder_id)?->name;
    }

    /**
     * @param int[] $ids
     * @return array<int, object>
     */
    private function mapById(object $repo, array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        $map = [];
        foreach ($repo->findAllBy(Qb::in('id', $ids)) as $row) {
            $map[$row->id] = $row;
        }
        return $map;
    }
}
