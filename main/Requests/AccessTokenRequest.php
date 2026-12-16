<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\NotBlank;
use Flytachi\Winter\Kernel\Http\Request\Validation\Positive;
use Flytachi\Winter\Kernel\Http\Request\Validation\Required;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Main\Dto\TokenAccess;

final class AccessTokenRequest
{
    public function __construct(
        #[Required]
        #[NotBlank]
        #[Size(min: 1, max: 100)]
        public readonly string $name,

        public readonly TokenAccess $access = TokenAccess::BASIC,

        #[Positive]
        #[Max(3650)]
        public readonly ?int $expiresInDays = null,
    ) {
    }
}
