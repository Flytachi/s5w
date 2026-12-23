<?php

namespace Main\Services\Files;

use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Exception\ClientError;
use Flytachi\Winter\Kernel\Exception\ServerError;
use Flytachi\Winter\Kernel\Http\Response\ResponseStreamFile;
use Main\Entities\Blob;
use Main\Entities\FileEntry;
use Main\Exceptions\NotFoundException;
use Main\Repositories\BlobRepository;

/**
 * What the panel itself shows of a file, public or private. Not a delivery: neither the
 * traffic nor the quota counts it.
 *
 * A tile gets a small copy: made on the first request, kept by the content's hash. SVG and
 * ICO, which GD cannot read, go as they are: the browser draws them.
 */
#[Singleton]
final class PreviewService
{
    /** The longer side, px: a tile is under 250 wide, so a dense screen has enough. */
    private const int SIDE = 480;

    /** How many are made at once by all the workers: a 25 MP bitmap is 100 MB. */
    private const int SLOTS = 2;

    private const float WAIT = 20.0;

    private const int DAY = 86400;

    private const array AS_IS = [
        'image/svg+xml',
        'image/vnd.microsoft.icon',
        'image/x-icon',
    ];

    private const int AS_IS_LIMIT = 1_048_576;

    #[Autowired]
    private FileService $files;

    #[Autowired]
    private BlobRepository $blobs;

    #[Autowired]
    private BlobStore $store;

    #[Autowired]
    private ImageProcessor $images;

    /** @throws NotFoundException */
    public function open(string $bucketId, string $slug): ResponseStreamFile
    {
        $file = $this->files->get($bucketId, $slug);
        $blob = $this->blobOf($file);

        return in_array($file->mime_type, self::AS_IS, true)
            ? $this->original($file, $blob)
            : $this->copy($file, $blob->hash);
    }

    /**
     * The file itself, for the viewer.
     *
     * @throws NotFoundException
     */
    public function content(string $bucketId, string $slug, bool $download): ResponseStreamFile
    {
        $file = $this->files->get($bucketId, $slug);

        return $this->whole($file, $this->blobOf($file), $download);
    }

    /** @throws NotFoundException */
    private function blobOf(FileEntry $file): Blob
    {
        $blob = $this->blobs->findById($file->blob_id);
        if ($blob === null || !$this->store->blobExists($file->bucket_id, $blob->hash)) {
            throw new NotFoundException('File content does not exist');
        }

        return $blob;
    }

    private function original(FileEntry $file, Blob $blob): ResponseStreamFile
    {
        if ($blob->size_bytes > self::AS_IS_LIMIT) {
            ClientError::throw('This file is too large for a preview', HttpCode::UNPROCESSABLE_ENTITY);
        }

        return $this->whole($file, $blob, false);
    }

    private function whole(FileEntry $file, Blob $blob, bool $download): ResponseStreamFile
    {
        // The panel's origin carries the admin's session: a page or an SVG somebody uploaded
        // must not run here. What is not media only downloads, and the sandbox covers an SVG
        // opened by its address; inside <img>, <video> and <audio> it changes nothing. A PDF
        // goes without it: the browser's viewer keeps the PDF's scripts away from the origin
        // itself, and does not start in a sandbox.
        $pdf = $file->mime_type === 'application/pdf';
        $media = preg_match('#^(image|video|audio)/#', $file->mime_type) === 1;

        return ResponseStreamFile::open(
            $this->store->blobPath($file->bucket_id, $blob->hash),
            isAttachment: $download || !($media || $pdf),
        )
            ->fileName($file->name)
            ->contentType($file->mime_type)
            ->header('Content-Security-Policy', $pdf
                ? "frame-ancestors 'self'"
                : "sandbox; default-src 'none'; style-src 'unsafe-inline'")
            ->header('Cache-Control', 'private, max-age=' . self::DAY);
    }

    private function copy(FileEntry $file, string $hash): ResponseStreamFile
    {
        $bucketId = $file->bucket_id;
        $path = $this->store->previewPath($bucketId, $hash);
        // The sweeper deletes in another process, and this one remembers what it saw.
        clearstatcache(true, $path);
        if (!is_file($path)) {
            $this->make($bucketId, $hash);
        } elseif (filemtime($path) < time() - self::DAY) {
            // The time of the last showing, to a day: StalePreviewsSweeper goes by it.
            @touch($path);
        }

        return ResponseStreamFile::open($path)
            ->fileName($file->name . '.webp')
            ->contentType('image/webp')
            ->header('Cache-Control', 'private, max-age=' . self::DAY);
    }

    private function make(string $bucketId, string $hash): void
    {
        $path = $this->store->previewPath($bucketId, $hash);
        $this->store->createPreviewDir($bucketId);

        // One content always takes the same slot, so two requests for it do not both make it.
        $slot = $this->occupy(hexdec($hash[0]) % self::SLOTS);
        try {
            clearstatcache(true, $path);
            if (is_file($path)) {
                return;
            }

            $part = $path . '.' . bin2hex(random_bytes(4)) . '.part';
            try {
                $this->images->preview($this->store->blobPath($bucketId, $hash), $part, self::SIDE);
                if (!@rename($part, $path)) {
                    throw new \RuntimeException('Failed to move the preview into storage');
                }
            } finally {
                @unlink($part);
            }
        } finally {
            fclose($slot);
        }
    }

    /**
     * @return resource closing it frees the slot
     */
    private function occupy(int $slot)
    {
        $handle = @fopen($this->store->previewRoot() . '/.slot-' . $slot, 'c');
        if ($handle === false) {
            throw new \RuntimeException('Failed to open the lock of previews');
        }

        // Asked again and again, not waited for: a blocking flock would stop the whole
        // worker, the coroutine holding the slot included.
        $deadline = microtime(true) + self::WAIT;
        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) > $deadline) {
                fclose($handle);
                ServerError::throw('Too many previews are being made, try again later', HttpCode::SERVICE_UNAVAILABLE);
            }
            usleep(20_000);
        }

        return $handle;
    }
}
