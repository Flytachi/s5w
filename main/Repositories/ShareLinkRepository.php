<?php

namespace Main\Repositories;

use Flytachi\Winter\Ppa\Stereotype\Repository;
use Main\Config\MainDbConfig;
use Main\Entities\ShareLink;

/**
 * @extends Repository<ShareLink>
 */
final class ShareLinkRepository extends Repository
{
    protected string $dbConfigClassName = MainDbConfig::class;
    protected string $entityClassName = ShareLink::class;
    public static string $table = 'share_links';
}
