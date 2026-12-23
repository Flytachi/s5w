<?php

namespace Dash\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\In;
use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\Min;
use Flytachi\Winter\Kernel\Http\Request\Validation\NotBlank;
use Flytachi\Winter\Kernel\Http\Request\Validation\Required;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Main\Requests\FileListRequest;

/** The same question as the list's, and where its last portion ended. */
final class FileFeedRequest
{
    public function __construct(
        #[Required]
        #[NotBlank]
        #[Size(min: 1, max: 4096)]
        public readonly string $cursor,

        #[Min(5)]
        #[Max(100)]
        public readonly int $limit = PanelListRequest::PER_PAGE,

        #[Size(min: 0, max: 255)]
        public readonly ?string $search = null,

        #[Size(min: 0, max: 100)]
        public readonly ?string $folder = null,

        #[In(FileListRequest::SORTS)]
        public readonly string $sort = 'created',

        #[In(['asc', 'desc'])]
        public readonly string $dir = 'desc',
    ) {
    }

    public function toFileList(): FileListRequest
    {
        return new FileListRequest(
            limit: $this->limit,
            search: $this->search,
            folder: $this->folder === '/' ? '' : $this->folder,
            sort: $this->sort,
            dir: $this->dir,
        );
    }
}
