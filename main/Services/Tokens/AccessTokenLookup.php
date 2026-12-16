<?php

namespace Main\Services\Tokens;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Cache\Attribute\Cacheable;
use Flytachi\Winter\Kernel\Cache\Attribute\CacheConfig;
use Flytachi\Winter\Kernel\Cache\Attribute\CachePut;
use Flytachi\Winter\Kernel\Cache\CacheManager;
use Main\Config\CacheConfig as CacheNames;
use Main\Entities\AccessToken;
use Main\Repositories\AccessTokenRepository;

/**
 * The `access_tokens` row by the token's hash — through the cache.
 *
 * Why: checking the token is the first thing every request to `/v1/*` does, and it costs
 * a database query. Measured with `wrk` on `/v1/check`, the database on loopback,
 * production mode: no queries 18 765 rps, one 7 543, two 5 086 — one query takes ~79 µs
 * of the budget and 60% of the throughput. With the cache the endpoint gave 7 396 against
 * 5 086 — **+45%**.
 *
 * The TTL is a safety net, not the mechanism. The mechanism is explicit eviction through
 * {@see forget()} and {@see forgetAll()} on every path that takes a token's power away:
 * {@see AccessTokenService::rotate()}, `changeStatus()`, `delete()` and a bucket's
 * deletion. A revoked token living on for a minute is not "slightly stale data", it is a
 * hole; the TTL only covers a new write path that forgot to evict.
 *
 * Negative answers are not kept (`cacheNull: false`): a new token would not work for a
 * minute, and the cache does not protect from garbage tokens anyway — that is the job of
 * a layer in front of the service.
 *
 * Not final on purpose: the kernel's cache works through a proxy subclass.
 */
#[Singleton]
#[CacheConfig(CacheNames::TOKENS)]
class AccessTokenLookup
{
    #[Autowired]
    private AccessTokenRepository $repo;

    #[Cacheable(key: '{hash}', cacheNull: false)]
    public function find(string $hash): ?AccessToken
    {
        return $this->repo->findBy(Qb::eq('hash', $hash));
    }

    /**
     * Writes the mark to the database and to the cache. Otherwise a trap: the cached row
     * keeps the old `last_used_at`, every later request within the TTL sees it as stale
     * and writes again — a write per request into one row. Measured with pgbench: 16
     * writers into one row 1 390 tps against 10 216 into different rows, 7.3 times, plus
     * dead row versions and work for autovacuum.
     */
    #[CachePut(key: '{result.hash}')]
    public function touch(AccessToken $token, string $at): AccessToken
    {
        $this->repo->update(['last_used_at' => $at], Qb::eq('id', $token->id));
        $token->last_used_at = $at;

        return $token;
    }

    public function forget(string $hash): void
    {
        CacheManager::evict(CacheNames::TOKENS, $hash);
    }

    /**
     * For tokens that lose their power without being known by name: a bucket's deletion
     * takes them by cascade in the database, and the cache is not indexed by bucket. Tokens
     * are few and a bucket deletion rare — not worth an index.
     */
    public function forgetAll(): void
    {
        CacheManager::clear(CacheNames::TOKENS);
    }
}
