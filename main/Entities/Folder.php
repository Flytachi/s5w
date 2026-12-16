<?php

namespace Main\Entities;

use Flytachi\Winter\Ppa\Mapping\Attributes\Constraint\CheckEnum;
use Flytachi\Winter\Ppa\Mapping\Attributes\Constraint\ForeignRepo;
use Flytachi\Winter\Ppa\Mapping\Attributes\Entity\Table;
use Flytachi\Winter\Ppa\Mapping\Attributes\Hybrid\BigId;
use Flytachi\Winter\Ppa\Mapping\Attributes\Idx\Unique;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Boolean;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Integer;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\SmallInteger;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Timestamp;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Uuid;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Varchar;
use Flytachi\Winter\Ppa\Mapping\Constants\FKAction;
use JsonSerializable;
use Main\Dto\CacheVisibility;
use Main\Dto\Retention;
use Main\Repositories\BucketRepository;
use Main\Utils\Time;

#[Table]
class Folder implements JsonSerializable
{
    #[BigId]
    public ?int $id = null;

    #[Uuid]
    #[ForeignRepo(
        BucketRepository::class,
        FKAction::CASCADE,
        FKAction::CASCADE,
    )]
    #[Unique(['name'])]
    public string $bucket_id;

    #[Varchar(100)]
    public string $name;

    #[Boolean]
    public bool $public = false;

    #[SmallInteger]
    #[CheckEnum(Retention::class)]
    public int $retention = Retention::NONE->value;

    #[Integer]
    public ?int $cache_max_age = null;

    #[SmallInteger]
    #[CheckEnum(CacheVisibility::class)]
    public ?int $cache_visibility = null;

    #[Timestamp]
    public string $created_at;

    #[Timestamp]
    public string $updated_at;

    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'public' => $this->public,
            'retention' => Retention::from($this->retention)->toArray(),
            'cache' => [
                'maxAge' => $this->cache_max_age,
                'visibility' => $this->cache_visibility === null
                    ? null
                    : CacheVisibility::from($this->cache_visibility)->toArray(),
            ],
            'createdAt' => Time::iso($this->created_at),
            'updatedAt' => Time::iso($this->updated_at),
        ];
    }
}
