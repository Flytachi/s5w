<?php

namespace Api\Controllers;

use Api\Dto\BucketContext;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestFile;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestForm;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestQuery;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\DeleteMapping;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PostMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PutMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Requests\FileListRequest;
use Main\Requests\FilePlacementRequest;
use Main\Requests\FileUploadRequest;
use Main\Services\Files\FileService;
use Main\Utils\BaseUrl;
use Main\Utils\Slug;

#[FullTokenMiddleware]
#[RequestMapping('v1/files')]
final class FileController extends Controller
{
    #[Autowired]
    private FileService $service;

    #[Autowired]
    private BucketContext $context;

    #[GetMapping]
    public function list(#[RequestQuery, Valid] FileListRequest $request, HttpRequest $http): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->getAll($this->context->bucketId(), $request, BaseUrl::of($http))
        );
    }

    #[PostMapping]
    public function upload(
        #[RequestFile('file')] array $file,
        #[RequestForm, Valid] FileUploadRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::created(
            $this->service->upload($this->context->bucketId(), $file, $request, BaseUrl::of($http))
        );
    }

    #[GetMapping('{slug}')]
    public function show(
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->getOne($this->context->bucketId(), $slug, BaseUrl::of($http))
        );
    }

    #[PutMapping('{slug}')]
    public function update(
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        #[RequestJson, Valid] FilePlacementRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->update($this->context->bucketId(), $slug, $request, BaseUrl::of($http))
        );
    }

    #[DeleteMapping('{slug}')]
    public function delete(#[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug): ResponseEntity
    {
        $this->service->delete($this->context->bucketId(), $slug);
        return ResponseEntity::noContent();
    }
}
