<?php

namespace Dash\Controllers\Buckets;

use Dash\Controllers\AdminAuthMiddleware;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestQuery;
use Flytachi\Winter\Kernel\Http\Request\Validation\Positive;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Flytachi\Winter\Kernel\Http\Request\Validation\Uuid;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\DeleteMapping;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PostMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Dto\LinkPurge;
use Main\Requests\PageRequest;
use Main\Requests\ShareLinkRequest;
use Main\Services\Links\ShareLinkService;
use Main\Utils\BaseUrl;
use Main\Utils\Slug;

#[AdminAuthMiddleware]
#[RequestMapping('admin/buckets/{bucketId}')]
final class LinkController extends Controller
{
    #[Autowired]
    private ShareLinkService $service;

    #[PostMapping('files/{slug}/link')]
    public function issue(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        #[RequestJson, Valid] ShareLinkRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::created(
            $this->service->issue($bucketId, $slug, $request, BaseUrl::of($http))
        );
    }

    #[GetMapping('files/{slug}/links')]
    public function ofFile(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->forFile($bucketId, $slug, BaseUrl::of($http))
        );
    }

    #[GetMapping('links')]
    public function list(
        #[PathVariable, Uuid] string $bucketId,
        #[RequestQuery, Valid] PageRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->getAll($bucketId, $request, BaseUrl::of($http))
        );
    }

    #[DeleteMapping('links/purge/{state}')]
    public function purge(#[PathVariable, Uuid] string $bucketId, #[PathVariable] LinkPurge $state): ResponseEntity
    {
        return ResponseEntity::ok([
            'removed' => $this->service->purge($bucketId, $state),
        ]);
    }

    #[DeleteMapping('links/{id}')]
    public function revoke(#[PathVariable, Uuid] string $bucketId, #[PathVariable, Positive] int $id): ResponseEntity
    {
        $this->service->revoke($bucketId, $id);
        return ResponseEntity::noContent();
    }

    #[DeleteMapping('links')]
    public function revokeAll(#[PathVariable, Uuid] string $bucketId): ResponseEntity
    {
        return ResponseEntity::ok([
            'epoch' => $this->service->revokeAll($bucketId),
        ]);
    }
}
