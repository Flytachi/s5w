<?php

namespace Main\Services\Files;

use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Services\Maintenance\OrphanBlobFilesSweeper;

#[Singleton]
final class BlobStore
{
    private const string DATA_ROOT = '/var/lib/s5w';

    private const string ROOT = 'buckets';

    private const string UPLOADS = 'staging';

    private const string PREVIEWS = 'previews';

    public function rootPath(): string
    {
        return self::DATA_ROOT . '/' . self::ROOT;
    }

    public function bucketPath(string $bucketId): string
    {
        return $this->rootPath() . '/' . $bucketId;
    }

    public function createBucketDir(string $bucketId): void
    {
        $path = $this->bucketPath($bucketId);
        if (is_dir($path)) {
            return;
        }
        if (!@mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException("Failed to create the storage directory of bucket {$bucketId}");
        }
    }

    public function removeBucketDir(string $bucketId): void
    {
        $this->removeDir($this->previewRoot() . '/' . $bucketId);

        $path = $this->bucketPath($bucketId);
        $this->removeDir($path);
        if (is_dir($path)) {
            throw new \RuntimeException("Failed to remove the storage directory of bucket {$bucketId}");
        }
    }

    private function removeDir(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            /** @var \SplFileInfo $entry */
            $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        @rmdir($path);
        clearstatcache(true, $path);
    }

    public function blobPath(string $bucketId, string $hash): string
    {
        return $this->bucketPath($bucketId) . '/' . $hash;
    }

    public function blobExists(string $bucketId, string $hash): bool
    {
        return is_file($this->blobPath($bucketId, $hash));
    }

    public function blobWrite(string $bucketId, string $hash, string $srcPath): void
    {
        $this->createBucketDir($bucketId);
        $target = $this->blobPath($bucketId, $hash);

        if (@rename($srcPath, $target)) {
            @chmod($target, 0664);
            return;
        }

        $staging = $target . '.' . bin2hex(random_bytes(4)) . '.part';
        if (!@copy($srcPath, $staging)) {
            @unlink($staging);
            throw new \RuntimeException("Failed to stage file content in storage");
        }
        if (!@rename($staging, $target)) {
            @unlink($staging);
            throw new \RuntimeException("Failed to move file content into storage");
        }
        @chmod($target, 0664);
        @unlink($srcPath);
    }

    public function blobDelete(string $bucketId, string $hash): void
    {
        $path = $this->blobPath($bucketId, $hash);
        if (is_file($path)) {
            @unlink($path);
        }
        @unlink($this->previewPath($bucketId, $hash));
    }

    /**
     * Previews live outside `buckets/` too: there OrphanBlobFilesSweeper would delete them,
     * and they are no part of what the bucket stores.
     */
    public function previewRoot(): string
    {
        return self::DATA_ROOT . '/' . self::PREVIEWS;
    }

    public function previewPath(string $bucketId, string $hash): string
    {
        return $this->previewRoot() . '/' . $bucketId . '/' . $hash;
    }

    public function createPreviewDir(string $bucketId): void
    {
        $path = $this->previewRoot() . '/' . $bucketId;
        if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException("Failed to create the previews directory of bucket {$bucketId}");
        }
    }

    /**
     * Unfinished uploads live in staging, outside `buckets/`: there the weekly
     * OrphanBlobFilesSweeper would take them for garbage (files older than a day with no blob row).
     */
    public function uploadRoot(): string
    {
        return self::DATA_ROOT . '/' . self::UPLOADS;
    }

    public function uploadPath(string $uploadId): string
    {
        return $this->uploadRoot() . '/' . $uploadId;
    }

    public function uploadCreate(string $uploadId): void
    {
        $root = $this->uploadRoot();
        if (!is_dir($root) && !@mkdir($root, 0775, true) && !is_dir($root)) {
            throw new \RuntimeException('Failed to create the upload staging directory');
        }

        if (@file_put_contents($this->uploadPath($uploadId), '') === false) {
            throw new \RuntimeException('Failed to create the staging file of this upload');
        }
    }

    /**
     * Appends a chunk after cutting the file to the accepted offset: a repeated chunk does
     * not double the bytes, and a write that did not live to the database update leaves no
     * tail.
     *
     * @return int the file's size after the write
     */
    public function uploadAppend(string $uploadId, int $offset, string $bytes): int
    {
        $handle = @fopen($this->uploadPath($uploadId), 'c+b');
        if ($handle === false) {
            throw new \RuntimeException('Failed to open the staging file of this upload');
        }

        try {
            if (!ftruncate($handle, $offset) || fseek($handle, $offset) !== 0) {
                throw new \RuntimeException('Failed to position the staging file of this upload');
            }
            if (fwrite($handle, $bytes) !== strlen($bytes)) {
                throw new \RuntimeException('Failed to write the chunk into storage');
            }
            fflush($handle);

            return (int) ftell($handle);
        } finally {
            fclose($handle);
        }
    }

    public function uploadSize(string $uploadId): int
    {
        $path = $this->uploadPath($uploadId);

        return is_file($path) ? (int) filesize($path) : 0;
    }

    public function uploadDelete(string $uploadId): void
    {
        $path = $this->uploadPath($uploadId);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Staging and storage on one device: finishing an upload is then a rename. Across
     * devices it would be a copy, and on gigabytes that shows.

     */
    public function uploadRenames(): bool
    {
        $chestPath = $this->rootPath();
        $staging = @stat($this->uploadRoot());
        $chest = @stat(is_dir($chestPath) ? $chestPath : self::DATA_ROOT);

        return $staging === false || $chest === false || $staging['dev'] === $chest['dev'];
    }
}
