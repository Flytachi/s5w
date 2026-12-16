<?php

namespace Dash\Responses;

use Dash\Dto\ExtUsage;
use Dash\Dto\FolderCounts;
use Dash\Dto\PlacementCounts;

final readonly class BucketOverviewView
{
    /**
     * @param list<FolderCardView> $folders
     * @param list<ExtUsage> $usage space taken by extension, largest first
     * @param array{total: int, active: int, full: int, inactive: int, expired: int} $tokens
     * @param array{total: int, active: int, revoked: int, expired: int} $links
     * @param int $cacheDefaultMaxAge `max-age` when the bucket sets none: CACHE_DEFAULT_MAX_AGE or the private one
     */
    public function __construct(
        public BucketCardView $card,
        public TrafficView $traffic,
        public array $folders,
        public array $usage,
        public PlacementCounts $placement,
        public FolderCounts $folderCounts,
        public array $tokens,
        public array $links,
        public int $cacheDefaultMaxAge,
    ) {
    }
}
