<?php

namespace Main\Services\Updates;

use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Cache\Attribute\Cacheable;
use Flytachi\Winter\Kernel\Cache\Attribute\CacheConfig;
use Flytachi\Winter\Kernel\Cache\Attribute\CachePut;
use Main\Config\CacheConfig as CacheNames;

/**
 * The newest published release, as the last check saw it: written by the scheduler, read
 * by the panel.
 *
 * Not final: the cache works through a proxy subclass.
 */
#[Singleton]
#[CacheConfig(CacheNames::LATEST_RELEASE)]
class LatestRelease
{
    #[CachePut(key: 'version')]
    public function save(string $version): string
    {
        return $version;
    }

    /** The body runs only on a miss — nothing is known yet. */
    #[Cacheable(key: 'version', cacheNull: false)]
    public function find(): ?string
    {
        return null;
    }
}
