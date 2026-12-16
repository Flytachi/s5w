<?php

namespace Api\Controllers;

use Main\Dto\TokenAccess;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class FullTokenMiddleware extends TokenMiddleware
{
    protected function required(): TokenAccess
    {
        return TokenAccess::FULL;
    }
}
