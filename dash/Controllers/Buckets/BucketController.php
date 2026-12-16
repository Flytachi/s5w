<?php

namespace Dash\Controllers\Buckets;

use Dash\Controllers\AdminAuthMiddleware;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestQuery;
use Flytachi\Winter\Kernel\Http\Request\Validation\Uuid;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\DeleteMapping;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PatchMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PostMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PutMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Requests\BucketRequest;
use Main\Requests\CachePolicyRequest;
use Main\Requests\PageRequest;
use Main\Services\Buckets\BucketService;

/** Creating and deleting a bucket answers 202: its directory is made and removed in the background. */
#[AdminAuthMiddleware]
#[RequestMapping('admin/buckets')]
final class BucketController extends Controller
{
    #[Autowired]
    private BucketService $service;

    #[GetMapping]
    public function list(#[RequestQuery, Valid] PageRequest $request): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->getAll($request)
        );
    }

    #[PostMapping]
    public function create(#[RequestJson, Valid] BucketRequest $request): ResponseEntity
    {
        return ResponseEntity::accepted(
            $this->service->create($request)
        );
    }

    #[GetMapping('{id}')]
    public function show(#[PathVariable, Uuid] string $id): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->get($id)
        );
    }

    #[PutMapping('{id}')]
    public function update(#[PathVariable, Uuid] string $id, #[RequestJson, Valid] BucketRequest $request): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->update($id, $request)
        );
    }

    #[PatchMapping('{id}/cache')]
    public function setCachePolicy(
        #[PathVariable, Uuid] string $id,
        #[RequestJson, Valid] CachePolicyRequest $request,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->setCachePolicy($id, $request)
        );
    }

    #[DeleteMapping('{id}')]
    public function delete(#[PathVariable, Uuid] string $id): ResponseEntity
    {
        $this->service->delete($id);
        return ResponseEntity::accepted();
    }
}
