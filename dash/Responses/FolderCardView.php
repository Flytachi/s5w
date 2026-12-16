<?php

namespace Dash\Responses;

use Main\Entities\Folder;

final readonly class FolderCardView
{
    public function __construct(
        public Folder $folder,
        public int $files,
    ) {
    }
}
