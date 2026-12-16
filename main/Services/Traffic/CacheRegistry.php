<?php

namespace Main\Services\Traffic;

/**
 * Shared memory for counters — what the kernel's cache lacks: an atomic `incr`. Caches of
 * values are declared in {@see \Main\Config\CacheConfig}.
 *
 * The instances live in statics on purpose. The container builds singletons lazily, inside
 * a worker already, while a {@see \Swoole\Table} must be made in the master **before the
 * fork** — otherwise every worker counts on its own, and only part reaches the database. A
 * static filled at the server's start survives the fork and gives every worker the same
 * memory.
 *
 * The CLI does not call {@see boot()}: no table, the counters are silent, commands and
 * sweepers work as they did.
 */
final class CacheRegistry
{
    private static ?SharedCounters $traffic = null;

    private function __construct()
    {
    }

    /** Called from {@see \Main\Config\WebConfig}, before the server starts. */
    public static function boot(): void
    {
        self::traffic()->create();
    }

    /**
     * The buckets' usage counters.
     *
     * Four keys a bucket — one per metric — and the table counts as full at 65% of the
     * declared size ({@see SharedCounters::capacity()}): 16384 rows are about 10 600 useful,
     * 2 600 buckets. Once full, a new key would silently stop counting, so
     * {@see SharedCounters::add()} says so in the log.
     */
    public static function traffic(): SharedCounters
    {
        return self::$traffic ??= new SharedCounters('traffic', 16384);
    }
}
