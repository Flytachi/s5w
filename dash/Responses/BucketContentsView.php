<?php

namespace Dash\Responses;

use Dash\Dto\ExtUsage;
use Dash\Dto\FolderCounts;
use Dash\Dto\PlacementCounts;

/** What a bucket holds. Counted from its files, so it takes the longer the more there are. */
final readonly class BucketContentsView
{
    /** @param list<ExtUsage> $usage space taken by extension, largest first */
    public function __construct(
        public int $files,
        public int $blobs,
        public array $usage,
        public PlacementCounts $placement,
        public FolderCounts $folderCounts,
    ) {
    }
}
