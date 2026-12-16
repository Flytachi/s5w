<?php

namespace Main\Repositories;

use Flytachi\Winter\Ppa\Stereotype\Repository;
use Main\Config\MainDbConfig;
use Main\Entities\Blob;

/**
 * @extends Repository<Blob>
 */
final class BlobRepository extends Repository
{
    protected string $dbConfigClassName = MainDbConfig::class;
    protected string $entityClassName = Blob::class;
    public static string $table = 'blobs';
}
