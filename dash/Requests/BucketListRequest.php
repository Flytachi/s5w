<?php

namespace Dash\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\In;
use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\Min;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;

final class BucketListRequest
{
    public const array SORTS = ['name', 'used', 'quota', 'created'];

    public const int PER_PAGE = 15;

    public function __construct(
        #[Min(1)]
        public readonly int $page = 1,

        #[Min(5)]
        #[Max(100)]
        public readonly int $limit = self::PER_PAGE,

        #[Size(min: 0, max: 100)]
        public readonly ?string $search = null,

        #[In(self::SORTS)]
        public readonly string $sort = 'created',

        #[In(['asc', 'desc'])]
        public readonly string $dir = 'desc',
    ) {
    }

    public function orderBy(): string
    {
        $column = match ($this->sort) {
            'name' => 'name',
            'used' => 'used_bytes',
            'quota' => 'quota_bytes',
            default => 'created_at',
        };

        return $column . ' ' . ($this->dir === 'asc' ? 'ASC' : 'DESC');
    }
}
