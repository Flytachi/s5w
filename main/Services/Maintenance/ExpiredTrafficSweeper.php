<?php

namespace Main\Services\Maintenance;

use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Entities\BucketTraffic;
use Main\Repositories\BucketTrafficRepository;

/**
 * Drops the hourly statistics older than a year.
 *
 * An hour a bucket is 8 760 rows a year; a hundred buckets, 876 thousand. Little by itself,
 * but it grows for ever while almost everyone looks at the last month. A year is room
 * enough to "compare with last August".
 *
 * The edge is computed by the database (`now() - interval '1 year'`), not by PHP: the
 * sweeper runs in the scheduler's process, with no request and no client time zone;
 * `date()` there returns what `TIME_ZONE` says, and "a year ago" would depend on the
 * environment. The database's now() and interval depend on nothing.
 */
#[Singleton]
final class ExpiredTrafficSweeper implements Sweeper
{
    /** No more at once — so that one pass does not hold the table for minutes. */
    private const int BATCH = 50000;

    #[Autowired]
    private BucketTrafficRepository $repo;

    public function sweep(bool $force = false): int
    {
        $sql = sprintf(
            'DELETE FROM %1$s WHERE id IN ('
            . ' SELECT id FROM %1$s WHERE period < now() - interval \'1 year\' LIMIT %2$d'
            . ') RETURNING id',
            $this->repo->originTable(),
            self::BATCH,
        );

        return count($this->repo->rawFetch($sql, [], BucketTraffic::class));
    }
}
