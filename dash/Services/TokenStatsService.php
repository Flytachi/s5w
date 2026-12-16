<?php

namespace Dash\Services;

use Dash\Dto\TokenCounts;
use Dash\Requests\TokenListRequest;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Dto\TokenAccess;
use Main\Dto\TokenStatus;
use Main\Entities\AccessToken;
use Main\Repositories\AccessTokenRepository;
use Main\Utils\Like;

/** The panel's list of tokens: sorting by state and use, and the counters above it. */
#[Singleton]
final class TokenStatsService
{
    #[Autowired]
    private AccessTokenRepository $repo;

    /** @return WrapResult<AccessToken> */
    public function page(string $bucketId, TokenListRequest $request): WrapResult
    {
        $where = [Qb::eq('bucket_id', $bucketId)];
        if ($request->search !== null && $request->search !== '') {
            $where[] = Qb::like('name', Like::contains($request->search), true);
        }

        return Wrapper::paginator(
            $this->repo->where(Qb::and(...$where))->orderBy($this->orderBy($request)),
            $request->limit,
            $request->page,
        );
    }

    /** @return array{total: int, active: int, full: int, inactive: int, expired: int} */
    public function counts(?string $bucketId = null): array
    {
        $active = sprintf(
            'status = %d AND (expires_at IS NULL OR expires_at > now())',
            TokenStatus::ACTIVE->value,
        );

        $query = $this->repo->select(sprintf(
            'count(*) AS total,'
            . ' count(*) FILTER (WHERE %1$s) AS active,'
            . ' count(*) FILTER (WHERE %1$s AND access = %2$d) AS full,'
            . ' count(*) FILTER (WHERE status <> %3$d) AS inactive,'
            . ' count(*) FILTER (WHERE status = %3$d AND expires_at <= now()) AS expired',
            $active,
            TokenAccess::FULL->value,
            TokenStatus::ACTIVE->value,
        ));

        $row = ($bucketId === null
            ? $query->find(TokenCounts::class)
            : $query->findBy(Qb::eq('bucket_id', $bucketId), TokenCounts::class)) ?? new TokenCounts();

        return [
            'total' => $row->total,
            'active' => $row->active,
            'full' => $row->full,
            'inactive' => $row->inactive,
            'expired' => $row->expired,
        ];
    }

    private function orderBy(TokenListRequest $request): string
    {
        $dir = $request->dir === 'asc' ? 'ASC' : 'DESC';

        return match ($request->sort) {
            'name' => "name {$dir}",
            'access' => "access {$dir}, name ASC",
            'state' => sprintf(
                'CASE WHEN status = %d THEN 0 WHEN expires_at IS NOT NULL AND expires_at <= now() THEN 1 ELSE 2 END %s, name ASC',
                TokenStatus::INACTIVE->value,
                $dir,
            ),
            'used' => "last_used_at {$dir} NULLS LAST",
            default => "created_at {$dir}, id {$dir}",
        };
    }
}
