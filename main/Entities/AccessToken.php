<?php

namespace Main\Entities;

use Flytachi\Winter\Ppa\Mapping\Attributes\Constraint\CheckEnum;
use Flytachi\Winter\Ppa\Mapping\Attributes\Constraint\ForeignRepo;
use Flytachi\Winter\Ppa\Mapping\Attributes\Entity\Table;
use Flytachi\Winter\Ppa\Mapping\Attributes\Hybrid\BigId;
use Flytachi\Winter\Ppa\Mapping\Attributes\Idx\Unique;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Char;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\SmallInteger;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Timestamp;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Uuid;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Varchar;
use Flytachi\Winter\Ppa\Mapping\Constants\FKAction;
use JsonSerializable;
use Main\Dto\TokenAccess;
use Main\Dto\TokenStatus;
use Main\Repositories\BucketRepository;
use Main\Utils\Time;

#[Table]
class AccessToken implements JsonSerializable
{
    #[BigId]
    public ?int $id = null;

    #[Uuid]
    #[ForeignRepo(
        BucketRepository::class,
        FKAction::CASCADE,
        FKAction::CASCADE,
    )]
    public string $bucket_id;

    #[Unique]
    #[Char(64)]
    public string $hash;

    #[Varchar(100)]
    public string $name;

    #[SmallInteger]
    #[CheckEnum(TokenStatus::class)]
    public int $status = TokenStatus::ACTIVE->value;

    #[SmallInteger]
    #[CheckEnum(TokenAccess::class)]
    public int $access = TokenAccess::BASIC->value;

    #[Varchar(4)]
    public string $tail = '';

    #[Timestamp]
    public ?string $expires_at = null;

    #[Timestamp]
    public ?string $last_used_at = null;

    #[Timestamp]
    public string $created_at;

    // The hash is left out: it is what a token is checked against.
    public function jsonSerialize(): array
    {
        $access = TokenAccess::from($this->access);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'access' => $access->toArray(),
            'accessLabel' => $access->label(),
            'tail' => $this->tail,
            'status' => TokenStatus::from($this->status)->toArray(),
            'expired' => $this->expires_at !== null && strtotime($this->expires_at) <= time(),
            'expiresAt' => Time::iso($this->expires_at),
            'lastUsedAt' => Time::iso($this->last_used_at),
            'createdAt' => Time::iso($this->created_at),
        ];
    }
}
