<?php

namespace Main\Responses;

use Main\Entities\AccessToken;

/** A token as it is issued: the secret is shown once, here, and never again. */
final readonly class AccessTokenSecretView
{
    public function __construct(
        public string $token,
        public AccessToken $accessToken,
    ) {
    }
}
