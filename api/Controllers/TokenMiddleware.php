<?php

namespace Api\Controllers;

use Api\Dto\BucketContext;
use Flytachi\Winter\Base\HttpCode;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;
use Flytachi\Winter\Kernel\Http\Contracts\HttpResponse;
use Flytachi\Winter\Kernel\Http\Header;
use Flytachi\Winter\Kernel\Http\Middleware\MiddlewareException;
use Flytachi\Winter\Kernel\Http\Stereotype\Middleware;
use Main\Dto\TokenAccess;
use Main\Dto\TokenStatus;
use Main\Entities\AccessToken;
use Main\Services\Tokens\AccessTokenLookup;
use Main\Services\Traffic\TrafficMeter;
use Main\Utils\TokenGenerator;

/**
 * A bucket's access token from `Authorization: Bearer …`: the token decides the bucket.
 * Delivery-only (`BASIC`) is enough here; {@see FullTokenMiddleware} asks for `FULL`.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
class TokenMiddleware extends Middleware
{
    private const int TOUCH_INTERVAL = 300;

    #[Autowired]
    private AccessTokenLookup $tokens;

    #[Autowired]
    private BucketContext $context;

    #[Autowired]
    private TrafficMeter $traffic;

    public function before(HttpRequest $request, HttpResponse $response): void
    {
        $token = Header::getBearerToken();
        if ($token === null || $token === '') {
            MiddlewareException::throw('Access token required', HttpCode::UNAUTHORIZED);
        }

        $model = $this->tokens->find(TokenGenerator::hash($token));
        if ($model === null) {
            MiddlewareException::throw('Access token is invalid', HttpCode::UNAUTHORIZED);
        }
        if ($model->status !== TokenStatus::ACTIVE->value) {
            MiddlewareException::throw('Access token is disabled', HttpCode::FORBIDDEN);
        }
        if ($model->expires_at !== null && strtotime($model->expires_at) <= time()) {
            MiddlewareException::throw('Access token has expired', HttpCode::FORBIDDEN);
        }

        $required = $this->required();
        if (!TokenAccess::from($model->access)->allows($required)) {
            MiddlewareException::throw(
                sprintf('This endpoint requires a token with "%s" access', strtolower($required->name)),
                HttpCode::FORBIDDEN,
            );
        }

        $this->touch($model);
        // Private delivery `/p/{id}` shows a token and sends a file, so it is counted here
        // and among the deliveries too. Not double counting: the numbers answer different
        // questions and are not meant to be added up.
        $this->traffic->apiHit($model->bucket_id);
        $this->context->setToken($model);
    }

    protected function required(): TokenAccess
    {
        return TokenAccess::BASIC;
    }

    /** Marks the token as used — no more often than once in {@see TOUCH_INTERVAL}. */
    private function touch(AccessToken $model): void
    {
        $lastUsedAt = $model->last_used_at;
        if ($lastUsedAt !== null && (time() - (int) strtotime($lastUsedAt)) < self::TOUCH_INTERVAL) {
            return;
        }

        $this->tokens->touch($model, date('Y-m-d H:i:s P'));
    }
}
