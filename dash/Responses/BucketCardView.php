<?php

namespace Dash\Responses;

use Main\Entities\Bucket;

/** A bucket with what it holds: the card of the bucket list and the overview. */
final readonly class BucketCardView
{
    public function __construct(
        public Bucket $bucket,
        public int $files,
        public int $blobs,
        public int $folders,
    ) {
    }

    /** @param array{files: int, blobs: int, folders: int} $stats */
    public static function from(Bucket $bucket, array $stats): self
    {
        return new self(
            $bucket,
            $stats['files'],
            $stats['blobs'],
            $stats['folders'],
        );
    }

    public function percent(): float
    {
        $quota = $this->bucket->quota_bytes;

        return $quota > 0 ? min(100, $this->bucket->used_bytes / $quota * 100) : 0.0;
    }
}
