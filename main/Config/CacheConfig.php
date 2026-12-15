<?php

namespace Main\Config;

use Flytachi\Winter\Kernel\Cache\CacheConfigurer;
use Flytachi\Winter\Kernel\Cache\Caches;

final class CacheConfig implements CacheConfigurer
{
    public const string ADMIN_SESSIONS = 'admin-sessions';
    public const string LOGIN_ATTEMPTS = 'login-attempts';

    public function configureCaches(Caches $caches): void
    {
        // A file survives a restart: the panel stays signed in across a deploy.
        $caches->file(self::ADMIN_SESSIONS, ttl: 86400);
        // Shared by every worker: a lockout counted in one worker's memory would let
        // through MAX_ATTEMPTS per worker.
        $caches->table(self::LOGIN_ATTEMPTS, rows: 1024, valueSize: 256, ttl: 900);
    }
}
