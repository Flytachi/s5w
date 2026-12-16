<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\PositiveOrZero;
use Main\Dto\CacheVisibility;

final class CachePolicyRequest
{
    public function __construct(
        #[PositiveOrZero]
        #[Max(31536000)]
        public readonly ?int $maxAge = null,

        public readonly ?CacheVisibility $visibility = null,
    ) {
    }
}
