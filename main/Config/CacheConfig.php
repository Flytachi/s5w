<?php

namespace Main\Config;

use Flytachi\Winter\Kernel\Cache\CacheConfigurer;
use Flytachi\Winter\Kernel\Cache\Caches;

final class CacheConfig implements CacheConfigurer
{
    public const string ADMIN_SESSIONS = 'admin-sessions';
    public const string LOGIN_ATTEMPTS = 'login-attempts';
    public const string TOKENS = 'tokens';
    public const string LATEST_RELEASE = 'latest-release';

    public function configureCaches(Caches $caches): void
    {
        // A file survives a restart: the panel stays signed in across a deploy.
        $caches->file(self::ADMIN_SESSIONS, ttl: 86400);
        // Shared by every worker: a lockout counted in one worker's memory would let
        // through MAX_ATTEMPTS per worker.
        $caches->table(self::LOGIN_ATTEMPTS, rows: 1024, valueSize: 256, ttl: 900);
        // Access tokens by hash: a handful per bucket. 1 KB a value — `serialize(AccessToken)`
        // with a 100-character Cyrillic name is 630 bytes at worst.
        $caches->table(self::TOKENS, rows: 4096, valueSize: 1024, ttl: 60);
        // Written by the scheduler's process and read by the HTTP workers. Longer than a day
        // between the checks: a few failed ones do not hide a release already known.
        $caches->file(self::LATEST_RELEASE, ttl: 7 * 86400);
    }
}
