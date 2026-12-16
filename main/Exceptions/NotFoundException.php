<?php

namespace Main\Exceptions;

use Flytachi\Winter\Kernel\Exception\ClientError;

final class NotFoundException extends ClientError
{
    protected $code = 404;
}
