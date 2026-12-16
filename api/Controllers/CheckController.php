<?php

namespace Api\Controllers;

use Api\Dto\BucketContext;
use Api\Services\CheckService;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;

#[TokenMiddleware]
#[RequestMapping('v1')]
final class CheckController extends Controller
{
    #[Autowired]
    private CheckService $service;

    #[Autowired]
    private BucketContext $context;

    #[GetMapping('check')]
    public function check(): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->describe($this->context->token())
        );
    }
}
