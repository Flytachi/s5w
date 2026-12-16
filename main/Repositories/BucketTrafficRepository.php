<?php

namespace Main\Repositories;

use Flytachi\Winter\Ppa\Stereotype\Repository;
use Main\Config\MainDbConfig;
use Main\Entities\BucketTraffic;

/**
 * @extends Repository<BucketTraffic>
 */
final class BucketTrafficRepository extends Repository
{
    protected string $dbConfigClassName = MainDbConfig::class;
    protected string $entityClassName = BucketTraffic::class;
    public static string $table = 'bucket_traffic';
}
