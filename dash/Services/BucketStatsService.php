<?php

namespace Dash\Services;

use Dash\Dto\BlobCounts;
use Dash\Dto\BucketCounts;
use Dash\Dto\ExtUsage;
use Dash\Dto\FolderCount;
use Dash\Dto\FolderCounts;
use Dash\Dto\GroupCount;
use Dash\Dto\PlacementCounts;
use Dash\Dto\UploadCounts;
use Dash\Requests\BucketListRequest;
use Dash\Responses\BucketCardView;
use Dash\Responses\FolderCardView;
use Flytachi\Winter\Cdo\CDOBind;
use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Ppa\Pagination\Wrapper;
use Flytachi\Winter\Ppa\Pagination\WrapResult;
use Main\Dto\BucketStatus;
use Main\Dto\Retention;
use Main\Entities\Bucket;
use Main\Entities\Folder;
use Main\Repositories\BlobRepository;
use Main\Repositories\BucketRepository;
use Main\Repositories\FileEntryRepository;
use Main\Repositories\FolderRepository;
use Main\Repositories\UploadRepository;
use Main\Services\Buckets\BucketService;
use Main\Utils\Like;

/** What the panel shows of buckets and their content: cards, counters, usage. */
#[Singleton]
final class BucketStatsService
{
    #[Autowired]
    private BucketRepository $repo;

    #[Autowired]
    private BlobRepository $blobRepo;

    #[Autowired]
    private FileEntryRepository $fileRepo;

    #[Autowired]
    private FolderRepository $folderRepo;

    #[Autowired]
    private UploadRepository $uploadRepo;

    #[Autowired]
    private BucketService $bucketService;

    /** @return WrapResult<BucketCardView> */
    public function cardPage(BucketListRequest $request): WrapResult
    {
        $search = $request->search === null || $request->search === ''
            ? null
            : Qb::or(
                Qb::like('name', Like::contains($request->search), true),
                Qb::like('description', Like::contains($request->search), true),
            );

        $page = Wrapper::paginator(
            $this->repo->where($search)->orderBy($request->orderBy()),
            $request->limit,
            $request->page,
        );

        return new WrapResult(
            meta: $page->meta,
            data: $this->cardsOf($page->data),
        );
    }

    public function card(string $id): BucketCardView
    {
        return $this->cardsOf([$this->bucketService->get($id)])[0];
    }

    /** @return list<BucketCardView> */
    public function cards(int $limit = 200): array
    {
        return $this->cardsOf(
            $this->repo->orderBy('created_at DESC')->limit($limit)->findAll()
        );
    }

    public function counts(): BucketCounts
    {
        return $this->repo
            ->select(sprintf(
                'count(*) AS total,'
                . ' count(*) FILTER (WHERE status = %1$d) AS active,'
                . ' count(*) FILTER (WHERE status <> %1$d) AS pending,'
                . ' count(*) FILTER (WHERE quota_bytes > 0'
                . ' AND used_bytes::numeric / quota_bytes >= 0.9) AS full,'
                . ' coalesce(sum(used_bytes), 0)::bigint AS used,'
                . ' coalesce(sum(quota_bytes), 0)::bigint AS quota',
                BucketStatus::ACTIVE->value,
            ))
            ->find(BucketCounts::class) ?? new BucketCounts();
    }

    public function blobCounts(): BlobCounts
    {
        return $this->blobRepo
            ->select(
                'count(*) AS blobs,'
                . ' coalesce(sum(size_bytes), 0)::bigint AS stored,'
                . ' coalesce(sum(ref_count - 1) FILTER (WHERE ref_count > 1), 0)::bigint AS copies,'
                . ' coalesce(sum(size_bytes * (ref_count - 1)) FILTER (WHERE ref_count > 1), 0)::bigint AS saved'
            )
            ->find(BlobCounts::class) ?? new BlobCounts();
    }

    /** Upload sessions: how many, bytes in staging, expired. */
    public function uploadCounts(): UploadCounts
    {
        return $this->uploadRepo
            ->select(
                'count(*) AS total,'
                . ' coalesce(sum(offset_bytes), 0)::bigint AS staged,'
                . ' count(*) FILTER (WHERE expires_at <= now()) AS expired'
            )
            ->find(UploadCounts::class) ?? new UploadCounts();
    }

    /** @return list<ExtUsage> the space taken, by extension, largest first */
    public function usage(string $bucketId): array
    {
        return $this->blobRepo->rawFetch(
            sprintf(
                'SELECT coalesce(x.extension, \'\') AS ext, sum(b.size_bytes)::bigint AS bytes,'
                . ' count(*)::int AS total FROM %s b'
                . ' LEFT JOIN LATERAL (SELECT f.extension FROM %s f'
                . ' WHERE f.blob_id = b.id ORDER BY f.id LIMIT 1) x ON true'
                . ' WHERE b.bucket_id = :bucket GROUP BY 1 ORDER BY bytes DESC, total DESC',
                $this->blobRepo->originTable(),
                $this->fileRepo->originTable(),
            ),
            [new CDOBind('bucket', $bucketId)],
            ExtUsage::class,
        );
    }

    /**
     * Where the files lie, and by the sum of it how many there are.
     *
     * Files are counted by folder first and only then sorted into kinds: one pass over the
     * index, with the folder looked up once per folder and not once per file.
     */
    public function placement(string $bucketId): PlacementCounts
    {
        return $this->fileRepo->rawFetch(
            sprintf(
                'SELECT coalesce(sum(t.total) FILTER (WHERE t.folder_id IS NULL), 0)::bigint AS root,'
                . ' coalesce(sum(t.total) FILTER (WHERE d.retention = %3$d), 0)::bigint AS in_folders,'
                . ' coalesce(sum(t.total) FILTER (WHERE d.retention <> %3$d), 0)::bigint AS in_temp'
                . ' FROM (SELECT folder_id, count(*) AS total FROM %1$s'
                . ' WHERE bucket_id = :bucket GROUP BY folder_id) t'
                . ' LEFT JOIN %2$s d ON d.id = t.folder_id',
                $this->fileRepo->originTable(),
                $this->folderRepo->originTable(),
                Retention::NONE->value,
            ),
            [new CDOBind('bucket', $bucketId)],
            PlacementCounts::class,
        )[0] ?? new PlacementCounts();
    }

    public function folderCounts(string $bucketId): FolderCounts
    {
        return $this->folderRepo
            ->select(sprintf(
                'count(*) AS total, count(*) FILTER (WHERE retention <> %d) AS temp',
                Retention::NONE->value,
            ))
            ->findBy(Qb::eq('bucket_id', $bucketId), FolderCounts::class) ?? new FolderCounts();
    }

    /** @return list<FolderCardView> every folder of the bucket with its number of files */
    public function folderCards(string $bucketId): array
    {
        $folders = $this->folderRepo
            ->where(Qb::eq('bucket_id', $bucketId))
            ->orderBy('name')
            ->findAll();
        if ($folders === []) {
            return [];
        }

        $counts = [];
        $rows = $this->fileRepo
            ->select('folder_id, count(*) AS total')
            ->groupBy('folder_id')
            ->findAllBy(Qb::in('folder_id', array_column($folders, 'id')), FolderCount::class);
        foreach ($rows as $row) {
            $counts[$row->folder_id] = $row->total;
        }

        return array_map(
            static fn(Folder $folder) => new FolderCardView($folder, $counts[$folder->id] ?? 0),
            $folders,
        );
    }

    /**
     * The cards of a page of buckets: three grouped queries for the whole page, not three
     * per bucket.
     *
     * @param list<Bucket> $buckets
     * @return list<BucketCardView>
     */
    private function cardsOf(array $buckets): array
    {
        $ids = array_column($buckets, 'id');
        $stats = array_fill_keys($ids, ['files' => 0, 'blobs' => 0, 'folders' => 0]);

        if ($ids !== []) {
            $repos = [
                'files' => $this->fileRepo,
                'blobs' => $this->blobRepo,
                'folders' => $this->folderRepo,
            ];
            foreach ($repos as $key => $repo) {
                $rows = $repo
                    ->select('bucket_id, count(*) AS total')
                    ->groupBy('bucket_id')
                    ->findAllBy(Qb::in('bucket_id', $ids), GroupCount::class);
                foreach ($rows as $row) {
                    $stats[$row->bucket_id][$key] = $row->total;
                }
            }
        }

        return array_map(
            static fn(Bucket $bucket) => BucketCardView::from($bucket, $stats[$bucket->id]),
            $buckets,
        );
    }
}
