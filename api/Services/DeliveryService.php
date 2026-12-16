<?php

namespace Api\Services;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Http\Response\ResponseStreamFile;
use Main\Dto\DeliveryChannel;
use Main\Dto\Disposition;
use Main\Entities\Bucket;
use Main\Entities\FileEntry;
use Main\Entities\Folder;
use Main\Exceptions\NotFoundException;
use Main\Repositories\BlobRepository;
use Main\Repositories\BucketRepository;
use Main\Repositories\FileEntryRepository;
use Main\Repositories\FolderRepository;
use Main\Services\Files\BlobStore;
use Main\Services\Links\LinkSigner;
use Main\Services\Links\ShareLinkService;
use Main\Services\Traffic\TrafficMeter;

#[Singleton]
final class DeliveryService
{
    #[Autowired]
    private FileEntryRepository $files;

    #[Autowired]
    private BlobRepository $blobs;

    #[Autowired]
    private FolderRepository $folders;

    #[Autowired]
    private BucketRepository $buckets;

    #[Autowired]
    private BlobStore $store;

    #[Autowired]
    private CachePolicy $cache;

    #[Autowired]
    private LinkSigner $signer;

    #[Autowired]
    private ShareLinkService $links;

    #[Autowired]
    private TrafficMeter $traffic;

    public function public(string $bucketId, string $slug, bool $download): ResponseStreamFile
    {
        $file = $this->findBySlug($bucketId, $slug);
        if (!$file->public) {
            $this->notFound();
        }

        return $this->serve($file, DeliveryChannel::PUBLIC, $download);
    }

    public function private(string $bucketId, string $slug, bool $download): ResponseStreamFile
    {
        return $this->serve(
            $this->findBySlug($bucketId, $slug),
            DeliveryChannel::PRIVATE,
            $download,
        );
    }

    public function temporary(string $token): ResponseStreamFile
    {
        $payload = $this->signer->verify($token);
        if ($payload === null || $payload->expiresAt <= time()) {
            $this->linkGone();
        }

        $file = $this->files->findById($payload->fileId);
        if ($file === null) {
            $this->linkGone();
        }

        $bucket = $this->bucketOf($file);
        if ($payload->epoch !== $bucket->link_epoch) {
            $this->linkGone();
        }

        if ($file->expires_at !== null && strtotime($file->expires_at) <= time()) {
            $this->linkGone();
        }

        $attachment = $payload->attachment;
        $limited = false;
        $onServe = null;

        if ($payload->jti !== null) {
            // Checked now, so a dead link gets its 404 before any answer; the download is
            // counted only when bytes really go: a 304 revalidation sends nothing and must
            // not spend the limit.
            $link = $this->links->peek($payload->jti, $file->id);
            $attachment = Disposition::from($link->disposition)->isAttachment();
            $limited = $link->max_downloads !== null;

            if ($limited) {
                $onServe = fn() => $this->links->consume($payload->jti, $file->id);
            }
        }

        return $this->response(
            $file,
            $bucket,
            $attachment,
            $this->cache->resolve(
                $file,
                $this->folderOf($file),
                $bucket,
                DeliveryChannel::TEMPORARY,
                linkTtl: $payload->expiresAt - time(),
            ),
            acceptRanges: !$limited,
            onServe: $onServe,
        );
    }

    private function serve(FileEntry $file, DeliveryChannel $channel, bool $download): ResponseStreamFile
    {
        $this->assertAlive($file);
        $bucket = $this->bucketOf($file);

        return $this->response(
            $file,
            $bucket,
            $download,
            $this->cache->resolve($file, $this->folderOf($file), $bucket, $channel),
        );
    }

    private function response(
        FileEntry $file,
        Bucket $bucket,
        bool $download,
        string $cacheControl,
        bool $acceptRanges = true,
        ?\Closure $onServe = null,
    ): ResponseStreamFile {
        $blob = $this->blobs->findById($file->blob_id);
        if ($blob === null || !$this->store->blobExists($bucket->id, $blob->hash)) {
            throw new \RuntimeException("File content is missing from storage, file {$file->id}");
        }

        // The request counts here — it reached a file, whether content or a 304 follows is
        // not known yet. Files not found never get here and are not counted: that is no
        // load on delivery, only a miss by name.
        $this->traffic->deliveryHit($bucket->id);

        return ResponseStreamFile::open(
            $this->store->blobPath($bucket->id, $blob->hash),
            isAttachment: $download || !$this->isInline($file),
        )
            // On disk the file is a sha256 without an extension; the name and type to show
            // come from the database — nothing to derive from the path, no need to re-sniff.
            ->fileName($file->name)
            ->contentType($file->mime_type)
            // The caching rule is our own — not only max-age but private, no-store,
            // immutable. The header is written after the computed one and overrides it.
            ->header('Cache-Control', $cacheControl)
            ->acceptRanges($acceptRanges)
            // One hook, two jobs: count the bytes once they go, and count a download for a
            // limited link only. The request itself is not counted here: a 304, a HEAD or a
            // 416 never gets here, yet the request happened. The argument is the body's
            // length Content-Length will declare: for a 206 the range's size, not the file's.
            ->beforeSend(function (int $bytes) use ($bucket, $onServe): void {
                $this->traffic->egress($bucket->id, $bytes);
                if ($onServe !== null) {
                    $onServe();
                }
            });
    }

    private function isInline(FileEntry $file): bool
    {
        $mime = strtolower(trim($file->mime_type));
        if ($mime === 'image/svg+xml' || $mime === 'text/html') {
            return false;
        }

        return str_starts_with($mime, 'image/')
            || str_starts_with($mime, 'video/')
            || str_starts_with($mime, 'audio/')
            || $mime === 'application/pdf'
            || $mime === 'text/plain';
    }

    private function assertAlive(FileEntry $file): void
    {
        if ($file->expires_at !== null && strtotime($file->expires_at) <= time()) {
            $this->notFound();
        }
    }

    private function findBySlug(string $bucketId, string $slug): FileEntry
    {
        $file = $this->files->findBy(Qb::and(
            Qb::eq('slug', $slug),
            Qb::eq('bucket_id', $bucketId),
        ));
        if ($file === null) {
            $this->notFound();
        }

        return $file;
    }

    private function bucketOf(FileEntry $file): Bucket
    {
        $bucket = $this->buckets->findById($file->bucket_id);
        if ($bucket === null) {
            $this->notFound();
        }

        return $bucket;
    }

    private function folderOf(FileEntry $file): ?Folder
    {
        return $file->folder_id === null ? null : $this->folders->findById($file->folder_id);
    }

    private function notFound(): never
    {
        throw new NotFoundException('File not found');
    }

    private function linkGone(): never
    {
        throw new NotFoundException('Link is invalid or has expired');
    }
}
