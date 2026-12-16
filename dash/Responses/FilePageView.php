<?php

namespace Dash\Responses;

use Flytachi\Winter\Ppa\Pagination\WrapMeta;
use Main\Responses\FileView;

final readonly class FilePageView
{
    /**
     * @param list<FileView> $data
     * @param list<FolderCardView> $folders
     * @param int $total every file of the bucket, whatever the filter: the "All files" count
     */
    public function __construct(
        public WrapMeta $meta,
        public array $data,
        public array $folders,
        public int $total,
    ) {
    }
}
