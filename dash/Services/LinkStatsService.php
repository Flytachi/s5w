<?php

namespace Dash\Services;

use Dash\Dto\LinkCounts;
use Dash\Requests\LinkListRequest;
use Dash\Responses\LinkCardView;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Entities\ShareLink;
use Main\Repositories\FileEntryRepository;
use Main\Repositories\ShareLinkRepository;
use Main\Services\Buckets\BucketService;
use Main\Services\Links\ShareLinkService;

/** The panel's list of links: sorting by file and state, and the counters above it. */
#[Singleton]
final class LinkStatsService
{
    private const string ALIVE = 'NOT revoked AND expires_at > now()'
        . ' AND (max_downloads IS NULL OR downloads < max_downloads)';

    private const string STATE_RANK = 'CASE WHEN revoked THEN 0'
        . ' WHEN expires_at <= now() THEN 1'
        . ' WHEN max_downloads IS NOT NULL AND downloads >= max_downloads THEN 2'
        . ' ELSE 3 END';

    #[Autowired]
    private ShareLinkRepository $repo;

    #[Autowired]
    private FileEntryRepository $fileRepo;

    #[Autowired]
    private ShareLinkService $shareLinkService;

    #[Autowired]
    private BucketService $bucketService;

    /** @return WrapResult<LinkCardView> */
    public function cardPage(string $bucketId, LinkListRequest $request, string $baseUrl): WrapResult
    {
        $where = [Qb::eq('bucket_id', $bucketId)];
        $search = $this->shareLinkService->searchCondition($request->search);
        if ($search !== null) {
            $where[] = $search;
        }

        $page = Wrapper::paginator(
            $this->repo->where(Qb::and(...$where))->orderBy($this->orderBy($request)),
            $request->limit,
            $request->page,
        );

        /** @var list<ShareLink> $links */
        $links = $page->data;
        $epoch = $this->bucketService->get($bucketId)->link_epoch;
        $files = $this->shareLinkService->filesOf($links);

        return new WrapResult(
            meta: $page->meta,
            data: array_map(
                fn(ShareLink $link) => LinkCardView::from(
                    $link,
                    $files[$link->file_id] ?? null,
                    $this->shareLinkService->urlFor($baseUrl, $link, $epoch),
                ),
                $links,
            ),
        );
    }

    /** @return array{total: int, active: int, revoked: int, expired: int} */
    public function counts(?string $bucketId = null): array
    {
        $query = $this->repo->select(
            'count(*) AS total,'
            . ' count(*) FILTER (WHERE ' . self::ALIVE . ') AS active,'
            . ' count(*) FILTER (WHERE revoked) AS revoked,'
            . ' count(*) FILTER (WHERE NOT revoked AND expires_at <= now()) AS expired'
        );

        $row = ($bucketId === null
            ? $query->find(LinkCounts::class)
            : $query->findBy(Qb::eq('bucket_id', $bucketId), LinkCounts::class)) ?? new LinkCounts();

        return [
            'total' => $row->total,
            'active' => $row->active,
            'revoked' => $row->revoked,
            'expired' => $row->expired,
        ];
    }

    private function orderBy(LinkListRequest $request): string
    {
        $dir = $request->dir === 'asc' ? 'ASC' : 'DESC';
        $tail = "created_at {$dir}, id {$dir}";

        return match ($request->sort) {
            'file' => sprintf(
                '(SELECT f.name FROM %s f WHERE f.id = file_id) %s, %s',
                $this->fileRepo->originTable(),
                $dir,
                $tail,
            ),
            'mode' => "disposition {$dir}, {$tail}",
            'state' => sprintf('%s %s, %s', self::STATE_RANK, $dir, $tail),
            default => $tail,
        };
    }
}
