<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\NotBlank;
use Flytachi\Winter\Kernel\Http\Request\Validation\Required;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;

final class LoginRequest
{
    public function __construct(
        #[Required]
        #[NotBlank]
        #[Size(min: 1, max: 100)]
        public readonly string $login,
        #[Required]
        #[NotBlank]
        #[Size(min: 1, max: 255)]
        public readonly string $password,
    ) {
    }
}
