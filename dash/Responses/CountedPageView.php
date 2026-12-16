<?php

namespace Dash\Responses;

use Flytachi\Winter\Ppa\Pagination\WrapMeta;

/** A page of a list with the counters above it: one screen of the panel, one request. */
final readonly class CountedPageView
{
    public function __construct(
        public WrapMeta $meta,
        public array $data,
        public object|array $counts,
    ) {
    }
}
