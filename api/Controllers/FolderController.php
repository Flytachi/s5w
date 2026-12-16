<?php

namespace Api\Controllers;

use Api\Dto\BucketContext;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestQuery;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\DeleteMapping;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PatchMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PostMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PutMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Requests\CachePolicyRequest;
use Main\Requests\FolderRequest;
use Main\Requests\PageRequest;
use Main\Services\Files\FolderService;

/**
 * A folder is addressed by its name. The router hands the path segment over as it came,
 * percent-encoded: `rawurldecode()` turns `My%20photos` back into `My photos`.
 */
#[FullTokenMiddleware]
#[RequestMapping('v1/folders')]
final class FolderController extends Controller
{
    #[Autowired]
    private FolderService $service;

    #[Autowired]
    private BucketContext $context;

    #[GetMapping]
    public function list(#[RequestQuery, Valid] PageRequest $request): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->getAll($this->context->bucketId(), $request)
        );
    }

    #[PostMapping]
    public function create(#[RequestJson, Valid] FolderRequest $request): ResponseEntity
    {
        return ResponseEntity::created(
            $this->service->create($this->context->bucketId(), $request)
        );
    }

    #[GetMapping('{name}')]
    public function show(#[PathVariable] string $name): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->get($this->context->bucketId(), rawurldecode($name))
        );
    }

    #[PutMapping('{name}')]
    public function update(#[PathVariable] string $name, #[RequestJson, Valid] FolderRequest $request): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->update($this->context->bucketId(), rawurldecode($name), $request)
        );
    }

    #[PatchMapping('{name}/cache')]
    public function setCachePolicy(
        #[PathVariable] string $name,
        #[RequestJson, Valid] CachePolicyRequest $request,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->setCachePolicy($this->context->bucketId(), rawurldecode($name), $request)
        );
    }

    #[DeleteMapping('{name}')]
    public function delete(#[PathVariable] string $name): ResponseEntity
    {
        $this->service->delete($this->context->bucketId(), rawurldecode($name));
        return ResponseEntity::noContent();
    }
}
