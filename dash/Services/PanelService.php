<?php

namespace Dash\Services;

use Dash\Requests\BucketListRequest;
use Dash\Requests\FileFeedRequest;
use Dash\Requests\LinkListRequest;
use Dash\Requests\PanelListRequest;
use Dash\Requests\TokenListRequest;
use Dash\Requests\TrafficRangeRequest;
use Dash\Responses\BucketCardView;
use Dash\Responses\BucketContentsView;
use Dash\Responses\BucketOverviewView;
use Dash\Responses\CountedPageView;
use Dash\Responses\DashboardView;
use Dash\Responses\FileFeedView;
use Dash\Responses\FilePageView;
use Dash\Responses\TrafficView;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Dto\CacheVisibility;
use Main\Services\Buckets\BucketService;
use Main\Services\Files\FileService;
use Main\Services\Updates\UpdateService;

/**
 * The panel's summaries that belong to no single entity: the dashboard, a bucket's
 * overview, traffic over a span. Dates are in the viewer's time zone.
 */
#[Singleton]
final class PanelService
{
    public const int WINDOW = 30;

    public const int TOP = 6;

    #[Autowired]
    private BucketService $bucketService;

    #[Autowired]
    private BucketStatsService $bucketStatsService;

    #[Autowired]
    private TokenStatsService $tokenStatsService;

    #[Autowired]
    private LinkStatsService $linkStatsService;

    #[Autowired]
    private TrafficService $trafficService;

    #[Autowired]
    private FileService $fileService;

    #[Autowired]
    private UpdateService $updateService;

    /**
     * What the panel cannot know by itself: where the client API and delivery live.
     * `configured` is false when PUBLIC_BASE_URL is unset and the address is a guess from
     * the request — the panel says so.
     *
     * @return array{baseUrl: string, configured: bool, version: string, update: ?string}
     */
    public function info(string $baseUrl): array
    {
        return [
            'baseUrl' => $baseUrl,
            'configured' => (string) env('PUBLIC_BASE_URL', '') !== '',
            'version' => $this->updateService->version(),
            'update' => $this->updateService->available(),
        ];
    }

    public function bucketPage(BucketListRequest $request): CountedPageView
    {
        $page = $this->bucketStatsService->cardPage($request);

        return new CountedPageView($page->meta, $page->data, $this->bucketStatsService->counts());
    }

    public function filePage(string $bucketId, PanelListRequest $request, string $baseUrl): FilePageView
    {
        $card = $this->bucketStatsService->card($bucketId);
        $list = $request->toFileList();
        $page = $this->fileService->getAll($bucketId, $list, $baseUrl);

        return new FilePageView(
            $page->meta,
            $page->data,
            $this->bucketStatsService->folderCards($bucketId),
            $card->files,
            $page->meta->next === null ? null : $this->fileService->cursorAfter($list, $page->data[array_key_last($page->data)]),
        );
    }

    public function fileFeed(string $bucketId, FileFeedRequest $request, string $baseUrl): FileFeedView
    {
        $page = $this->fileService->getAfter($bucketId, $request->toFileList(), $request->cursor, $baseUrl);

        return new FileFeedView($page->data, $page->meta->cursorNext);
    }

    public function tokenPage(string $bucketId, TokenListRequest $request): CountedPageView
    {
        $this->bucketService->get($bucketId);
        $page = $this->tokenStatsService->page($bucketId, $request);

        return new CountedPageView($page->meta, $page->data, $this->tokenStatsService->counts($bucketId));
    }

    public function linkPage(string $bucketId, LinkListRequest $request, string $baseUrl): CountedPageView
    {
        $page = $this->linkStatsService->cardPage($bucketId, $request, $baseUrl);

        return new CountedPageView($page->meta, $page->data, $this->linkStatsService->counts($bucketId));
    }
    /** @param string|null $timezone the viewer's, as the request's `Timezone` header says */
    public function dashboard(?string $timezone): DashboardView
    {
        $tz = $this->timezone($timezone);
        $today = new \DateTimeImmutable('now', $tz);
        $traffic = $this->traffic(
            null,
            $today->modify('-' . (self::WINDOW - 1) . ' days')->format('Y-m-d'),
            $today->format('Y-m-d'),
            $tz,
        );

        $cards = $this->bucketStatsService->cards();
        usort($cards, static fn(BucketCardView $a, BucketCardView $b) => $b->percent() <=> $a->percent());
        $withQuota = array_values(array_filter(
            $cards,
            static fn(BucketCardView $card) => $card->bucket->quota_bytes > 0,
        ));

        $served = $this->trafficService->topBuckets($traffic->from, $traffic->to, $tz->getName());
        $loud = array_column($served, 'bucket_id');
        $quiet = array_values(array_map(
            static fn(BucketCardView $card) => $card->bucket->name,
            array_filter($cards, static fn(BucketCardView $card) => !in_array($card->bucket->id, $loud, true)),
        ));

        return new DashboardView(
            traffic: $traffic,
            top: array_slice($served, 0, self::TOP),
            topTotal: count($served),
            quiet: $quiet,
            fill: array_slice($withQuota, 0, self::TOP),
            fillTotal: count($withQuota),
            buckets: $this->bucketStatsService->counts(),
            blobs: $this->bucketStatsService->blobCounts(),
            tokens: $this->tokenStatsService->counts(),
            links: $this->linkStatsService->counts(),
            uploads: $this->bucketStatsService->uploadCounts(),
        );
    }

    public function overview(string $bucketId, ?string $timezone): BucketOverviewView
    {
        $tz = $this->timezone($timezone);
        $bucket = $this->bucketService->get($bucketId);
        $today = new \DateTimeImmutable('now', $tz);

        return new BucketOverviewView(
            bucket: $bucket,
            traffic: $this->traffic($bucketId, $today->format('Y-m-01'), $today->format('Y-m-d'), $tz),
            tokens: $this->tokenStatsService->counts($bucketId),
            links: $this->linkStatsService->counts($bucketId),
            cacheDefaultMaxAge: CacheVisibility::from($bucket->cache_visibility)->defaultMaxAge(),
        );
    }

    /**
     * Apart from {@see overview()}: millions of files take seconds to count, and neither the
     * rest of the page nor a change of the bucket's settings should wait for that.
     */
    public function contents(string $bucketId): BucketContentsView
    {
        $this->bucketService->get($bucketId);
        $placement = $this->bucketStatsService->placement($bucketId);
        $usage = $this->bucketStatsService->usage($bucketId);

        return new BucketContentsView(
            files: $placement->total(),
            blobs: array_sum(array_column($usage, 'total')),
            usage: $usage,
            placement: $placement,
            folderCounts: $this->bucketStatsService->folderCounts($bucketId),
        );
    }

    public function stats(string $bucketId, TrafficRangeRequest $request, ?string $timezone): TrafficView
    {
        $tz = $this->timezone($timezone);
        $this->bucketService->get($bucketId);
        [$from, $to] = $request->resolve($tz);

        return $this->traffic($bucketId, $from, $to, $tz);
    }

    private function traffic(?string $bucketId, string $from, string $to, \DateTimeZone $tz): TrafficView
    {
        $series = $this->trafficService->daily($bucketId, $from, $to, $tz->getName());

        return new TrafficView($from, $to, $tz->getName(), $series, $this->trafficService->totals($series));
    }

    /**
     * The hour is stored in UTC, but "the 20th of August" is a different day in UTC and in
     * Tashkent: the viewer's zone decides how the bars fall. The request's (already checked
     * by the kernel), then `TIME_ZONE`, then UTC.
     */
    private function timezone(?string $requested): \DateTimeZone
    {
        foreach ([$requested, (string) env('TIME_ZONE', 'UTC')] as $name) {
            if (is_string($name) && $name !== '' && in_array($name, timezone_identifiers_list(), true)) {
                return new \DateTimeZone($name);
            }
        }

        return new \DateTimeZone('UTC');
    }
}
