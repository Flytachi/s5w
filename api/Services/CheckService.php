<?php

namespace Api\Services;

use Api\Responses\CheckView;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Entities\AccessToken;
use Main\Services\Buckets\BucketService;

#[Singleton]
final class CheckService
{
    #[Autowired]
    private BucketService $bucketService;

    public function describe(AccessToken $token): CheckView
    {
        return CheckView::from(
            $token,
            $this->bucketService->get($token->bucket_id),
        );
    }
}
