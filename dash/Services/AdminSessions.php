<?php

namespace Dash\Services;

use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Cache\Attribute\Cacheable;
use Flytachi\Winter\Kernel\Cache\Attribute\CacheConfig;
use Flytachi\Winter\Kernel\Cache\Attribute\CacheEvict;
use Flytachi\Winter\Kernel\Cache\Attribute\CachePut;
use Main\Config\CacheConfig as CacheNames;

/**
 * Panel sessions, kept in the kernel's cache: the key is the hash of the cookie's token,
 * the value — the fingerprint of the credentials it was opened with.
 *
 * Not final: the cache works through a proxy subclass.
 */
#[Singleton]
#[CacheConfig(CacheNames::ADMIN_SESSIONS)]
class AdminSessions
{
    #[CachePut(key: '{hash}')]
    public function open(string $hash, string $fingerprint): string
    {
        return $fingerprint;
    }

    /** The body runs only on a miss — there is no such session. */
    #[Cacheable(key: '{hash}', cacheNull: false)]
    public function find(string $hash): ?string
    {
        return null;
    }

    #[CacheEvict(key: '{hash}')]
    public function close(string $hash): void
    {
    }
}
