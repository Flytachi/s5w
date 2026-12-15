<?php

namespace Main\Controllers;

use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Contracts\HttpResponse;
use Flytachi\Winter\Kernel\Http\Middleware\MiddlewareException;
use Flytachi\Winter\Kernel\Http\Stereotype\Middleware;
use Main\Services\AuthService;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class AdminAuthMiddleware extends Middleware
{
    #[Autowired]
    private AuthService $auth;

    public function before(HttpRequest $request, HttpResponse $response): void
    {
        if (!$this->auth->check()) {
            MiddlewareException::throw('Authentication required', HttpCode::UNAUTHORIZED);
        }
    }
}
