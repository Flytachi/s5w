<?php

namespace Main\Services\Files;

use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Exception\ClientError;
use Flytachi\Winter\Kernel\Exception\ServerError;
use Main\Dto\ImageFormat;
use Main\Entities\Upload;
use Main\Exceptions\NotFoundException;
use Main\Repositories\BucketRepository;
use Main\Repositories\FolderRepository;
use Main\Repositories\UploadRepository;
use Main\Requests\FileUploadRequest;
use Main\Requests\UploadStartRequest;
use Main\Responses\FileView;
use Main\Responses\UploadView;
use Main\Services\Traffic\TrafficMeter;
use Psr\Log\LoggerInterface;

#[Singleton]
final class UploadService
{
    /** What the client is advised: 8 MiB — 36 requests for a 300 MB file and 8 MiB of memory a chunk. */
    public const int CHUNK = 8 * 1024 * 1024;

    private const int CHUNK_MIN = 4 * 1024 * 1024;

    /**
     * The ceiling of a chunk. A request body is capped by WebConfig::MAX_BODY, and a chunk
     * must fit in it with room for the headers — or Swoole refuses it by dropping the
     * connection instead of a clear answer.
     */
    private const int CHUNK_MAX = 16 * 1024 * 1024;

    private const int TTL = 86400;

    /** Free space is required with a margin: staging is not seen by the bucket's quota. */
    private const int DISK_RESERVE = 512 * 1024 * 1024;

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    #[Autowired]
    private UploadRepository $repo;

    #[Autowired]
    private BucketRepository $buckets;

    #[Autowired]
    private TrafficMeter $traffic;

    #[Autowired]
    private FolderRepository $folders;

    #[Autowired]
    private FileService $files;

    #[Autowired]
    private BlobStore $store;

    #[Autowired]
    private LoggerInterface $log;

    public function create(string $bucketId, UploadStartRequest $request, string $baseUrl): UploadView
    {
        $bucket = $this->buckets->findById($bucketId);
        if ($bucket === null) {
            throw new NotFoundException('Bucket does not exist');
        }

        // The folder is checked now: learning it is missing after three gigabytes would hurt.
        $folder = $this->files->resolveFolder($bucketId, $request->folder);

        // The hash is of the source bytes, while with image options the result is stored: a
        // matching hash says nothing of the wanted variant. Such an upload goes the usual way.
        if ($request->sha256 !== null && !$request->toFileRequest()->wantsImageWork()) {
            $file = $this->files->adopt(
                $bucketId,
                strtolower($request->sha256),
                $request->name,
                $request->toFileRequest(),
                $baseUrl,
            );
            if ($file !== null) {
                return UploadView::deduplicated($file);
            }
        }

        if ($bucket->used_bytes + $request->size > $bucket->quota_bytes) {
            ClientError::throw(
                sprintf(
                    'Bucket quota exceeded: this upload needs %d bytes, %d of %d bytes are free',
                    $request->size,
                    max(0, $bucket->quota_bytes - $bucket->used_bytes),
                    $bucket->quota_bytes,
                ),
                HttpCode::REQUEST_ENTITY_TOO_LARGE,
            );
        }

        $this->requireDiskSpace($request->size);

        if (!$this->store->uploadRenames()) {
            $this->log->warning(
                'upload staging and blob storage are on different filesystems:'
                . ' finishing an upload will copy the file instead of renaming it',
            );
        }

        $upload = new Upload();
        $upload->bucket_id = $bucketId;
        $upload->folder_id = $folder?->id;
        $upload->name = $request->name;
        $upload->size_bytes = $request->size;
        $upload->sha256 = $request->sha256 === null ? null : strtolower($request->sha256);
        $upload->hash_state = $this->freshHashState();
        $upload->format = $request->format->value;
        $upload->quality = $request->quality;
        $upload->max_width = $request->maxWidth;
        $upload->max_height = $request->maxHeight;
        $upload->expires_at = date('Y-m-d H:i:s P', time() + self::TTL);
        $upload->created_at = date('Y-m-d H:i:s P');
        $upload->updated_at = $upload->created_at;
        $upload->id = $this->repo->insert($upload);

        try {
            $this->store->uploadCreate((string) $upload->id);
        } catch (\Throwable $e) {
            $this->repo->delete(Qb::eq('id', $upload->id));
            throw $e;
        }

        return UploadView::from($upload, self::CHUNK);
    }

    public function status(string $bucketId, string $uploadId): UploadView
    {
        return UploadView::from($this->require($bucketId, $uploadId), self::CHUNK);
    }

    public function append(string $bucketId, string $uploadId, ?int $offset, string $bytes): UploadView
    {
        $length = strlen($bytes);
        if ($length === 0) {
            ClientError::throw('Chunk is empty', HttpCode::BAD_REQUEST);
        }

        // The link is spent however the upload ends: the chunk is received, and the session
        // may yet be abandoned. That is what ingress must show — an abandoned upload never
        // appears in `used_bytes`.
        $this->traffic->ingress($bucketId, $length);
        if ($length > self::CHUNK_MAX) {
            ClientError::throw(
                sprintf('Chunk is too large: %d bytes, the limit is %d', $length, self::CHUNK_MAX),
                HttpCode::REQUEST_ENTITY_TOO_LARGE,
            );
        }

        $upload = null;

        $this->repo->db()->transaction(function () use (
            $bucketId,
            $uploadId,
            $offset,
            $length,
            $bytes,
            &$upload,
        ): void {
            $upload = $this->lock($bucketId, $uploadId);

            if ($offset !== null && $offset !== $upload->offset_bytes) {
                ClientError::throw(
                    sprintf('Chunk offset %d does not continue this upload at %d', $offset, $upload->offset_bytes),
                    HttpCode::CONFLICT,
                );
            }

            $end = $upload->offset_bytes + $length;
            if ($end > $upload->size_bytes) {
                ClientError::throw(
                    sprintf(
                        'This chunk overruns the declared size: %d bytes sent of %d',
                        $end,
                        $upload->size_bytes,
                    ),
                    HttpCode::REQUEST_ENTITY_TOO_LARGE,
                );
            }
            if ($length < self::CHUNK_MIN && $end !== $upload->size_bytes) {
                ClientError::throw(
                    sprintf('Chunk is too small: %d bytes, the minimum is %d', $length, self::CHUNK_MIN),
                    HttpCode::BAD_REQUEST,
                );
            }

            $context = $this->readHashState($upload);
            hash_update($context, $bytes);

            $written = $this->store->uploadAppend((string) $upload->id, $upload->offset_bytes, $bytes);
            if ($written !== $end) {
                throw new \RuntimeException(
                    "Staging file of upload {$upload->id} is {$written} bytes, expected {$end}",
                );
            }

            $upload->offset_bytes = $end;
            $upload->hash_state = base64_encode(serialize($context));
            $upload->updated_at = date('Y-m-d H:i:s P');
            // The expiry runs from the last chunk, not from the start: an upload in its third
            // day is alive, and the sweeper must leave it alone.
            $upload->expires_at = date('Y-m-d H:i:s P', time() + self::TTL);

            $this->repo->update(
                [
                    'offset_bytes' => $upload->offset_bytes,
                    'hash_state' => $upload->hash_state,
                    'expires_at' => $upload->expires_at,
                    'updated_at' => $upload->updated_at,
                ],
                Qb::eq('id', $upload->id),
            );

        });

        return UploadView::from($upload, self::CHUNK);
    }

    public function complete(string $bucketId, string $uploadId, string $baseUrl): FileView
    {
        $upload = $this->require($bucketId, $uploadId);

        if ($upload->offset_bytes !== $upload->size_bytes) {
            ClientError::throw(
                sprintf(
                    'Upload is not finished: %d bytes of %d received',
                    $upload->offset_bytes,
                    $upload->size_bytes,
                ),
                HttpCode::CONFLICT,
            );
        }

        $path = $this->store->uploadPath((string) $upload->id);
        $onDisk = $this->store->uploadSize((string) $upload->id);
        if ($onDisk !== $upload->size_bytes) {
            $this->discard($upload);
            ClientError::throw(
                sprintf('Upload data is incomplete: %d bytes on disk of %d', $onDisk, $upload->size_bytes),
                HttpCode::CONFLICT,
            );
        }

        $hash = hash_final($this->readHashState($upload));
        if ($upload->sha256 !== null && $hash !== trim($upload->sha256)) {
            $this->discard($upload);
            ClientError::throw('Uploaded data does not match the declared checksum', HttpCode::UNPROCESSABLE_ENTITY);
        }

        try {
            $file = $this->files->ingest(
                $bucketId,
                $path,
                $upload->name,
                $this->toFileRequest($upload),
                $baseUrl,
            );
        } catch (\Throwable $e) {
            // Any failure at the end removes the session — even with staging intact (quota, a
            // folder gone, image processing): the client uploads again.
            $this->discard($upload);
            throw $e;
        } finally {
            // With image processing it is the result that moves into storage, not staging.
            $this->store->uploadDelete((string) $upload->id);
        }

        $this->repo->delete(Qb::eq('id', $upload->id));

        return $file;
    }

    public function abort(string $bucketId, string $uploadId): void
    {
        $this->discard($this->require($bucketId, $uploadId));
    }

    public function purgeExpired(int $limit): int
    {
        $expired = $this->repo
            ->where(Qb::lte('expires_at', date('Y-m-d H:i:s P')))
            ->orderBy('expires_at')
            ->limit($limit)
            ->findAll();

        $removed = 0;

        foreach ($expired as $upload) {
            if ($this->discardIfIdle($upload)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Removes a session if it is still expired under the lock. A chunk that arrived between
     * the select and the lock moved its expiry — such a one is left alone.
     */
    private function discardIfIdle(Upload $candidate): bool
    {
        $db = $this->repo->db();
        $db->beginTransaction();

        try {
            $upload = $this->repo->where(Qb::eq('id', $candidate->id))->forBy('UPDATE')->find();

            if ($upload === null || strtotime($upload->expires_at) > time()) {
                $db->commit();
                return false;
            }

            $this->repo->delete(Qb::eq('id', $upload->id));
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // The file goes after the commit: a stray file is easier to live with than a row without one.
        $this->store->uploadDelete((string) $upload->id);

        return true;
    }

    /**
     * Files in staging with no session behind them: the row was deleted, the file was not
     * (a crash between deleting the row and uploadDelete).
     *
     * @return int the number of files removed
     */
    public function purgeStray(int $idleSeconds): int
    {
        $root = $this->store->uploadRoot();
        if (!is_dir($root)) {
            return 0;
        }

        $edge = time() - $idleSeconds;
        $removed = 0;

        foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $entry) {
            /** @var \SplFileInfo $entry */
            // A fresh file is never touched: a chunk may be going into it right now.
            if (!$entry->isFile() || $entry->getMTime() > $edge) {
                continue;
            }

            $name = $entry->getFilename();
            // The file's name is the session's id; anything unlike one cannot be a session,
            // and there is nothing to ask the database.
            if (preg_match(self::UUID, $name) === 1 && $this->repo->where(Qb::eq('id', $name))->exists()) {
                continue;
            }

            if (@unlink($entry->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }

    private function discard(Upload $upload): void
    {
        $this->repo->delete(Qb::eq('id', $upload->id));
        $this->store->uploadDelete((string) $upload->id);
    }

    private function require(string $bucketId, string $uploadId): Upload
    {
        $upload = $this->repo->findBy(Qb::and(Qb::eq('id', $uploadId), Qb::eq('bucket_id', $bucketId)));
        if ($upload === null) {
            throw new NotFoundException('Upload does not exist or has expired');
        }

        return $upload;
    }

    private function lock(string $bucketId, string $uploadId): Upload
    {
        $upload = $this->repo
            ->where(Qb::and(Qb::eq('id', $uploadId), Qb::eq('bucket_id', $bucketId)))
            ->forBy('UPDATE')
            ->find();
        if ($upload === null) {
            throw new NotFoundException('Upload does not exist or has expired');
        }

        return $upload;
    }

    private function toFileRequest(Upload $upload): FileUploadRequest
    {
        return new FileUploadRequest(
            folder: $this->folderName($upload),
            name: $upload->name,
            format: ImageFormat::from($upload->format),
            quality: $upload->quality,
            maxWidth: $upload->max_width,
            maxHeight: $upload->max_height,
        );
    }

    private function folderName(Upload $upload): ?string
    {
        if ($upload->folder_id === null) {
            return null;
        }

        $folder = $this->folders->findById($upload->folder_id);
        if ($folder === null) {
            ClientError::throw('The folder of this upload no longer exists', HttpCode::UNPROCESSABLE_ENTITY);
        }

        return $folder->name;
    }

    private function freshHashState(): string
    {
        return base64_encode(serialize(hash_init('sha256')));
    }

    private function readHashState(Upload $upload): \HashContext
    {
        $raw = base64_decode($upload->hash_state, true);
        $context = $raw === false ? false : @unserialize($raw);

        if (!$context instanceof \HashContext) {
            throw new \RuntimeException("Checksum state of upload {$upload->id} is unreadable");
        }

        return $context;
    }

    private function requireDiskSpace(int $size): void
    {
        $root = $this->store->uploadRoot();
        $free = @disk_free_space(is_dir($root) ? $root : dirname($root));
        if (!is_float($free)) {
            return;
        }

        if ($size + self::DISK_RESERVE > $free) {
            ServerError::throw(
                'Not enough free space on the server for this upload',
                HttpCode::INSUFFICIENT_STORAGE,
            );
        }
    }
}
