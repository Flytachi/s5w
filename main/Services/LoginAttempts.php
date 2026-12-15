<?php

namespace Main\Services;

use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Cache\Attribute\CacheConfig;
use Flytachi\Winter\Kernel\Cache\Attribute\Cacheable;
use Flytachi\Winter\Kernel\Cache\Attribute\CacheEvict;
use Flytachi\Winter\Kernel\Cache\Attribute\CachePut;
use Main\Config\CacheConfig as CacheNames;

/**
 * Failed sign-ins per client address, kept in the kernel's cache.
 *
 * Not final: the cache works through a proxy subclass.
 */
#[Singleton]
#[CacheConfig(CacheNames::LOGIN_ATTEMPTS)]
class LoginAttempts
{
    /**
     * @param array{fails: int, since: int, until: int} $state
     * @return array{fails: int, since: int, until: int}
     */
    #[CachePut(key: '{ip}')]
    public function save(string $ip, array $state): array
    {
        return $state;
    }

    /**
     * The body runs only on a miss — no failures from this address.
     *
     * @return array{fails: int, since: int, until: int}|null
     */
    #[Cacheable(key: '{ip}', cacheNull: false)]
    public function find(string $ip): ?array
    {
        return null;
    }

    #[CacheEvict(key: '{ip}')]
    public function forget(string $ip): void
    {
    }
}
