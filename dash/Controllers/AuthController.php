<?php

namespace Dash\Controllers;

use Dash\Requests\LoginRequest;
use Dash\Services\AuthService;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\PostMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;

#[RequestMapping('admin/auth')]
final class AuthController extends Controller
{
    #[Autowired]
    private AuthService $service;

    #[PostMapping('login')]
    public function login(#[RequestJson, Valid] LoginRequest $request, HttpRequest $http): ResponseEntity
    {
        $this->service->login($request, $http->getClientIp());
        return ResponseEntity::noContent();
    }

    #[AdminAuthMiddleware]
    #[PostMapping('logout')]
    public function logout(): ResponseEntity
    {
        $this->service->logout();
        return ResponseEntity::noContent();
    }
}
