<?php

namespace Main\Services\Maintenance;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Repositories\BlobRepository;
use Main\Services\Files\BlobStore;

/**
 * Previews not shown for a month and those left without their content. No safety catch, as
 * the other disk sweepers have: a preview is made again from the file.
 */
#[Singleton]
final class StalePreviewsSweeper implements Sweeper
{
    private const int BATCH = 500;
    private const int UNUSED = 30 * 86400;

    /** Younger ones are left alone: one may be being written right now. */
    private const int AGE = 3600;

    #[Autowired]
    private BlobRepository $blobs;

    #[Autowired]
    private BlobStore $store;

    public function sweep(bool $force = false): int
    {
        $root = $this->store->previewRoot();
        if (!is_dir($root)) {
            return 0;
        }

        $removed = 0;
        foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $dir) {
            /** @var \SplFileInfo $dir */
            if ($dir->isDir()) {
                $removed += $this->sweepBucket($dir->getFilename(), $dir->getPathname());
                // Only an empty one goes: the bucket is deleted, or nobody looks into it.
                @rmdir($dir->getPathname());
            }
        }

        return $removed;
    }

    private function sweepBucket(string $bucketId, string $path): int
    {
        $now = time();
        $removed = 0;
        $chunk = [];

        foreach (new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS) as $entry) {
            /** @var \SplFileInfo $entry */
            $age = $now - $entry->getMTime();
            if ($age > self::UNUSED) {
                $removed += (int) @unlink($entry->getPathname());
                continue;
            }
            if ($age < self::AGE) {
                continue;
            }

            $chunk[$entry->getFilename()] = $entry->getPathname();
            if (count($chunk) >= self::BATCH) {
                $removed += $this->dropStray($bucketId, $chunk);
                $chunk = [];
            }
        }

        return $chunk === [] ? $removed : $removed + $this->dropStray($bucketId, $chunk);
    }

    /**
     * @param array<string, string> $chunk hash => pathname
     */
    private function dropStray(string $bucketId, array $chunk): int
    {
        $known = array_column(
            $this->blobs->select('hash')->findAllBy(Qb::and(
                Qb::eq('bucket_id', $bucketId),
                Qb::in('hash', array_keys($chunk)),
            )),
            'hash',
            'hash',
        );

        $removed = 0;
        foreach (array_diff_key($chunk, $known) as $pathname) {
            $removed += (int) @unlink($pathname);
        }

        return $removed;
    }
}
