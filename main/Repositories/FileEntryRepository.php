<?php

namespace Main\Repositories;

use Flytachi\Winter\Ppa\Stereotype\Repository;
use Main\Config\MainDbConfig;
use Main\Entities\FileEntry;

/**
 * @extends Repository<FileEntry>
 */
final class FileEntryRepository extends Repository
{
    protected string $dbConfigClassName = MainDbConfig::class;
    protected string $entityClassName = FileEntry::class;
    public static string $table = 'files';
}
