<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\Positive;
use Flytachi\Winter\Kernel\Http\Request\Validation\Required;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Main\Dto\Disposition;

final class ShareLinkRequest
{
    public function __construct(
        #[Required]
        #[Positive]
        #[Max(2592000)]
        public readonly int $ttl = 3600,

        public readonly Disposition $disposition = Disposition::INLINE,

        #[Positive]
        #[Max(1000)]
        public readonly ?int $maxDownloads = null,

        public readonly bool $revocable = false,

        #[Size(min: 0, max: 255)]
        public readonly string $note = '',
    ) {
    }
}
