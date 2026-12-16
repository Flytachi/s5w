<?php

namespace Dash\Responses;

use Dash\Dto\BlobCounts;
use Dash\Dto\BucketCounts;
use Dash\Dto\TrafficBucket;
use Dash\Dto\UploadCounts;

final readonly class DashboardView
{
    /**
     * @param list<TrafficBucket> $top the busiest buckets of the span
     * @param list<string> $quiet buckets with no traffic in bytes over the span (egress + ingress = 0);
     *                            requests without a body (304, HEAD, API) do not count here
     * @param list<BucketCardView> $fill buckets with a quota, fullest first
     * @param array{total: int, active: int, full: int, inactive: int, expired: int} $tokens
     * @param array{total: int, active: int, revoked: int, expired: int} $links
     */
    public function __construct(
        public TrafficView $traffic,
        public array $top,
        public int $topTotal,
        public array $quiet,
        public array $fill,
        public int $fillTotal,
        public BucketCounts $buckets,
        public BlobCounts $blobs,
        public array $tokens,
        public array $links,
        public UploadCounts $uploads,
    ) {
    }
}
