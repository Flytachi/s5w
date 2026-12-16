<?php

namespace Api\Controllers\Delivery;

use Api\Controllers\TokenMiddleware;
use Api\Dto\BucketContext;
use Api\Services\DeliveryService;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Request\Annotation\PathVariable;
use Flytachi\Winter\Kernel\Http\Request\Annotation\RequestParam;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Flytachi\Winter\Kernel\Http\Response\ResponseStreamFile;
use Flytachi\Winter\Kernel\Http\Stereotype\Controller;
use Flytachi\Winter\Kernel\Route\Annotation\GetMapping;
use Flytachi\Winter\Kernel\Route\Annotation\RequestMapping;
use Main\Utils\Slug;

/** Any file of the token's bucket, public or not. `?download=1` asks for an attachment. */
#[TokenMiddleware]
#[RequestMapping('p')]
final class PrivateController extends Controller
{
    #[Autowired]
    private DeliveryService $service;

    #[Autowired]
    private BucketContext $context;

    #[GetMapping('{slug}')]
    public function download(
        #[PathVariable, Size(min: Slug::LENGTH, max: Slug::LENGTH)] string $slug,
        #[RequestParam] ?string $download = null,
    ): ResponseStreamFile {
        return $this->service->private($this->context->bucketId(), $slug, $download === '1');
    }
}
