<?php

namespace Dash\Responses;

use Main\Responses\FileView;

final readonly class FileFeedView
{
    /**
     * @param list<FileView> $data
     * @param string|null $next the cursor of the next portion; null — the list is over
     */
    public function __construct(
        public array $data,
        public ?string $next,
    ) {
    }
}
