<?php

namespace Dash\Controllers\Panel;

use Dash\Controllers\AdminAuthMiddleware;
use Dash\Requests\BucketListRequest;
use Dash\Requests\FileFeedRequest;
use Dash\Requests\LinkListRequest;
use Dash\Requests\PanelListRequest;
use Dash\Requests\TokenListRequest;
use Dash\Requests\TrafficRangeRequest;
use Dash\Services\PanelService;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestQuery;
use Flytachi\Winter\Kernel\Http\Request\Validation\Uuid;
use Flytachi\Winter\Kernel\Http\Request\Validation\Valid;
use Flytachi\Winter\Kernel\Http\Response\ResponseEntity;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Utils\BaseUrl;

/**
 * Reading for the panel: one screen, one request, the data already assembled. Few labels —
 * keys and numbers; the frontend translates and formats. Changes go through the resource
 * API `/admin/buckets/…`.
 */
#[AdminAuthMiddleware]
#[RequestMapping('admin/panel')]
final class PanelController extends Controller
{
    #[Autowired]
    private PanelService $service;

    #[GetMapping('info')]
    public function info(HttpRequest $http): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->info(BaseUrl::of($http))
        );
    }

    #[GetMapping('dashboard')]
    public function dashboard(HttpRequest $http): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->dashboard($http->getClientTimezone())
        );
    }

    #[GetMapping('buckets')]
    public function buckets(#[RequestQuery, Valid] BucketListRequest $request): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->bucketPage($request)
        );
    }

    #[GetMapping('buckets/{id}')]
    public function overview(#[PathVariable, Uuid] string $id, HttpRequest $http): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->overview($id, $http->getClientTimezone())
        );
    }

    /** What the bucket holds: the slow part of the overview, asked beside it. */
    #[GetMapping('buckets/{id}/contents')]
    public function contents(#[PathVariable, Uuid] string $id): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->contents($id)
        );
    }

    #[GetMapping('buckets/{id}/stats')]
    public function stats(
        #[PathVariable, Uuid] string $id,
        #[RequestQuery, Valid] TrafficRangeRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->stats($id, $request, $http->getClientTimezone())
        );
    }

    #[GetMapping('buckets/{id}/files')]
    public function files(
        #[PathVariable, Uuid] string $id,
        #[RequestQuery, Valid] PanelListRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->filePage($id, $request, BaseUrl::of($http))
        );
    }

    /** What follows a page of the list: the tiles load it as they are scrolled. */
    #[GetMapping('buckets/{id}/files/feed')]
    public function fileFeed(
        #[PathVariable, Uuid] string $id,
        #[RequestQuery, Valid] FileFeedRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->fileFeed($id, $request, BaseUrl::of($http))
        );
    }

    #[GetMapping('buckets/{id}/tokens')]
    public function tokens(#[PathVariable, Uuid] string $id, #[RequestQuery, Valid] TokenListRequest $request): ResponseEntity
    {
        return ResponseEntity::ok(
            $this->service->tokenPage($id, $request)
        );
    }

    #[GetMapping('buckets/{id}/links')]
    public function links(
        #[PathVariable, Uuid] string $id,
        #[RequestQuery, Valid] LinkListRequest $request,
        HttpRequest $http,
    ): ResponseEntity {
        return ResponseEntity::ok(
            $this->service->linkPage($id, $request, BaseUrl::of($http))
        );
    }
}
