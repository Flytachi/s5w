<?php

namespace Dash\Responses;

use Main\Entities\Bucket;

/** The part of a bucket's overview that is known at once, however many files it holds. */
final readonly class BucketOverviewView
{
    /**
     * @param array{total: int, active: int, full: int, inactive: int, expired: int} $tokens
     * @param array{total: int, active: int, revoked: int, expired: int} $links
     * @param int $cacheDefaultMaxAge `max-age` when the bucket sets none: CACHE_DEFAULT_MAX_AGE or the private one
     */
    public function __construct(
        public Bucket $bucket,
        public TrafficView $traffic,
        public array $tokens,
        public array $links,
        public int $cacheDefaultMaxAge,
    ) {
    }
}
