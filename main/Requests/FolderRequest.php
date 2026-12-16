<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\NotBlank;
use Flytachi\Winter\Kernel\Http\Request\Validation\Regex;
use Flytachi\Winter\Kernel\Http\Request\Validation\Required;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Main\Dto\Retention;

final class FolderRequest
{
    public function __construct(
        #[Required]
        #[NotBlank]
        #[Size(min: 1, max: 100)]
        #[Regex('/^[\p{L}\p{N}][\p{L}\p{N} ._-]*$/u', 'may contain letters, digits, space, dot, underscore, dash')]
        public readonly string $name,

        public readonly bool $public = false,

        public readonly Retention $retention = Retention::NONE,
    ) {
    }
}
