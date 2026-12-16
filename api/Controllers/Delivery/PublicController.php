<?php

namespace Api\Controllers\Delivery;

use Api\Services\DeliveryService;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestParam;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Flytachi\Winter\Kernel\Http\Request\Validation\Uuid;
use Flytachi\Winter\Kernel\Http\Response\ResponseStreamFile;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Utils\Slug;

/** A public file by its bucket and id, for `<img src>` or a CDN. `?download=1` asks for an attachment. */
#[RequestMapping('o')]
final class PublicController extends Controller
{
    #[Autowired]
    private DeliveryService $service;

    #[GetMapping('{bucketId}/{slug}')]
    public function download(
        #[PathVariable, Uuid] string $bucketId,
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        #[RequestParam] ?string $download = null,
    ): ResponseStreamFile {
        return $this->service->public($bucketId, $slug, $download === '1');
    }
}
