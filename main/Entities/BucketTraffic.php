<?php

namespace Main\Entities;

use Flytachi\Winter\Ppa\Mapping\Attributes\Constraint\ForeignRepo;
use Flytachi\Winter\Ppa\Mapping\Attributes\Entity\Table;
use Flytachi\Winter\Ppa\Mapping\Attributes\Hybrid\BigId;
use Flytachi\Winter\Ppa\Mapping\Attributes\Idx\Unique;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\BigInteger;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Timestamp;
use Flytachi\Winter\Ppa\Mapping\Attributes\Primal\Uuid;
use Flytachi\Winter\Ppa\Mapping\Constants\FKAction;
use Main\Repositories\BucketRepository;

#[Table]
class BucketTraffic
{
    #[BigId]
    public ?int $id = null;

    #[Uuid]
    #[ForeignRepo(
        BucketRepository::class,
        FKAction::CASCADE,
        FKAction::CASCADE,
    )]
    #[Unique(['period'])]
    public string $bucket_id;

    /** The start of an hour, always in UTC: the viewer's time zone is applied when it is read. */
    #[Timestamp]
    public string $period;

    /** Bytes sent to clients — the resource a host bills for. */
    #[BigInteger]
    public int $egress_bytes = 0;

    /**
     * Bytes received from clients.
     *
     * Not the growth of storage: a deduplicated upload is traffic with no growth, and an
     * abandoned chunked upload spends the link and staging space without ever becoming a
     * file. Neither shows in `used_bytes`.
     */
    #[BigInteger]
    public int $ingress_bytes = 0;

    /** Delivery requests: `/o`, `/p`, `/t` — 304, HEAD and 416 included. */
    #[BigInteger]
    public int $delivery_hits = 0;

    /** Requests with an access token — all of `/v1` and private delivery `/p` (counted in `delivery_hits` too). */
    #[BigInteger]
    public int $api_hits = 0;
}
