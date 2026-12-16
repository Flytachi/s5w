<?php

namespace Main\Repositories;

use Flytachi\Winter\Ppa\Stereotype\Repository;
use Main\Config\MainDbConfig;
use Main\Entities\AccessToken;

/**
 * @extends Repository<AccessToken>
 */
final class AccessTokenRepository extends Repository
{
    protected string $dbConfigClassName = MainDbConfig::class;
    protected string $entityClassName = AccessToken::class;
    public static string $table = 'access_tokens';
}
