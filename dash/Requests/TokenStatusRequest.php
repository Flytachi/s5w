<?php

namespace Dash\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\Required;
use Main\Dto\TokenStatus;

final class TokenStatusRequest
{
    public function __construct(
        #[Required]
        public readonly TokenStatus $status,
    ) {
    }
}
