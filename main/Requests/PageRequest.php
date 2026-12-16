<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\Min;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;

final class PageRequest
{
    public function __construct(
        #[Min(1)]
        public readonly int $page = 1,

        #[Min(1)]
        #[Max(100)]
        public readonly int $limit = 25,

        #[Size(min: 0, max: 100)]
        public readonly ?string $search = null,
    ) {
    }
}
