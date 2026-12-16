<?php

namespace Api\Controllers;

use Api\Dto\BucketContext;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestJson;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestQuery;
use Flytachi\Winter\Kernel\Http\Request\Validation\Positive;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\DeleteMapping;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\PostMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Requests\PageRequest;
use Main\Requests\ShareLinkRequest;
use Main\Services\Links\ShareLinkService;
use Main\Utils\BaseUrl;
use Main\Utils\Slug;

/** Temporary links: signed, with an expiry, and with a download limit when asked. */
#[FullTokenMiddleware]
#[RequestMapping('v1')]
final class LinkController extends Controller
{
    #[Autowired]
    private ShareLinkService $service;

    #[Autowired]
    private BucketContext $context;

    #[PostMapping('files/{slug}/link')]
    public function issue(
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        #[RequestJson, Valid] ShareLinkRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::created(
            $this->service->issue($this->context->bucketId(), $slug, $request, BaseUrl::of($http))
        );
    }

    #[GetMapping('files/{slug}/links')]
    public function ofFile(
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->forFile($this->context->bucketId(), $slug, BaseUrl::of($http))
        );
    }

    #[GetMapping('links')]
    public function list(#[RequestQuery, Valid] PageRequest $request, HttpRequest $http): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->getAll($this->context->bucketId(), $request, BaseUrl::of($http))
        );
    }

    #[DeleteMapping('links/{id}')]
    public function revoke(#[PathVariable, Positive] int $id): ResponseEntity
    {
        $this->service->revoke($this->context->bucketId(), $id);
        return ResponseEntity::noContent();
    }

    #[DeleteMapping('links')]
    public function revokeAll(): ResponseEntity
    {
        return ResponseEntity::ok([
            'epoch' => $this->service->revokeAll($this->context->bucketId()),
        ]);
    }
}
