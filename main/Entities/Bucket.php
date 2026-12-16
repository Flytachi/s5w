<?php

namespace Main\Entities;

use Flytachi\Winter\Ppa\Mapping\Attributes\Constraint\CheckEnum;
use Flytachi\Winter\Ppa\Mapping\Attributes\Entity\Table;
use Flytachi\Winter\Ppa\Mapping\Attributes\Hybrid\UuidPk;
use Flytachi\Winter\Ppa\Mapping\Attributes\Idx\Unique;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\BigInteger;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Integer;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\SmallInteger;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Timestamp;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Varchar;
use JsonSerializable;
use Main\Dto\BucketStatus;
use Main\Dto\CacheVisibility;
use Main\Utils\Time;

#[Table]
class Bucket implements JsonSerializable
{
    #[UuidPk]
    public ?string $id = null;

    #[Unique]
    #[Varchar(100)]
    public string $name;

    #[Varchar(255)]
    public string $description = '';

    #[BigInteger]
    public int $quota_bytes = 104857600;

    #[BigInteger]
    public int $used_bytes = 0;

    #[SmallInteger]
    #[CheckEnum(BucketStatus::class)]
    public int $status = BucketStatus::CREATED->value;

    #[Integer]
    public ?int $cache_max_age = null;

    #[SmallInteger]
    #[CheckEnum(CacheVisibility::class)]
    public int $cache_visibility = CacheVisibility::SHARED->value;

    #[BigInteger]
    public int $link_epoch = 1;

    #[Timestamp]
    public string $created_at;

    #[Timestamp]
    public string $updated_at;

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'bytes' => [
                'quota' => $this->quota_bytes,
                'used' => $this->used_bytes,
                'free' => max(0, $this->quota_bytes - $this->used_bytes),
            ],
            'status' => BucketStatus::from($this->status)->toArray(),
            'cache' => [
                'maxAge' => $this->cache_max_age,
                'visibility' => CacheVisibility::from($this->cache_visibility)->toArray(),
            ],
            'createdAt' => Time::iso($this->created_at),
            'updatedAt' => Time::iso($this->updated_at),
        ];
    }
}
