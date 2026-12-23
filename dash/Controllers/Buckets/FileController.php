<?php

namespace Dash\Controllers\Buckets;

use Dash\Controllers\AdminAuthMiddleware;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestFile;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestForm;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestParam;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestQuery;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Flytachi\Winter\Kernel\Http\Request\Validation\Uuid;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Response\ResponseStreamFile;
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
use Main\Services\Files\PreviewService;
use Main\Utils\BaseUrl;
use Main\Utils\Slug;

#[AdminAuthMiddleware]
#[RequestMapping('admin/buckets/{bucketId}/files')]
final class FileController extends Controller
{
    #[Autowired]
    private FileService $service;

    #[Autowired]
    private PreviewService $previews;

    #[GetMapping]
    public function list(
        #[PathVariable, Uuid] string $bucketId,
        #[RequestQuery, Valid] FileListRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->getAll($bucketId, $request, BaseUrl::of($http))
        );
    }

    #[PostMapping]
    public function upload(
        #[PathVariable, Uuid] string $bucketId,
        #[RequestFile('file')] array $file,
        #[RequestForm, Valid] FileUploadRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::created(
            $this->service->upload($bucketId, $file, $request, BaseUrl::of($http))
        );
    }

    #[GetMapping('{slug}')]
    public function show(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->getOne($bucketId, $slug, BaseUrl::of($http))
        );
    }

    #[GetMapping('{slug}/preview')]
    public function preview(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
    ): ResponseStreamFile {
        return $this->previews->open($bucketId, $slug);
    }

    #[GetMapping('{slug}/content')]
    public function content(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        #[RequestParam] ?string $download = null,
    ): ResponseStreamFile {
        return $this->previews->content($bucketId, $slug, $download === '1');
    }

    #[PutMapping('{slug}')]
    public function update(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        #[RequestJson, Valid] FilePlacementRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->update($bucketId, $slug, $request, BaseUrl::of($http))
        );
    }

    #[DeleteMapping('{slug}')]
    public function delete(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
    ): ResponseEntity {
        $this->service->delete($bucketId, $slug);
        return ResponseEntity::noContent();
    }
}
