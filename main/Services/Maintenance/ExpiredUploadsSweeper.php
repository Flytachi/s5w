<?php

namespace Main\Services\Maintenance;

use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Services\Files\UploadService;

/**
 * Removes abandoned uploads. What keeps a session alive is its last chunk, not its age:
 * every chunk received moves the expiry forward, so an upload in its third day is not
 * expired for this pass.
 */
#[Singleton]
final class ExpiredUploadsSweeper implements Sweeper
{
    private const int BATCH = 500;

    private const int MAX_BATCHES = 20;

    /** A file without a session goes only after it idles: a chunk may be going into a fresh one. */
    private const int STRAY_IDLE = 3600;

    #[Autowired]
    private UploadService $uploads;

    public function sweep(bool $force = false): int
    {
        $removed = 0;

        for ($pass = 0; $pass < self::MAX_BATCHES; $pass++) {
            $purged = $this->uploads->purgeExpired(self::BATCH);
            $removed += $purged;

            if ($purged === 0) {
                break;
            }
        }

        return $removed + $this->uploads->purgeStray(self::STRAY_IDLE);
    }
}
