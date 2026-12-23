<?php

namespace Main\Threads;

use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Flytachi\Winter\Kernel\Schedule\Scheduled;
use Main\Services\Maintenance\ExpiredFilesSweeper;
use Main\Services\Maintenance\ExpiredLinksSweeper;
use Main\Services\Maintenance\ExpiredTrafficSweeper;
use Main\Services\Maintenance\ExpiredUploadsSweeper;
use Main\Services\Maintenance\OrphanBlobFilesSweeper;
use Main\Services\Maintenance\OrphanBlobsSweeper;
use Main\Services\Maintenance\OrphanBucketDirsSweeper;
use Main\Services\Maintenance\QuotaReconciler;
use Main\Services\Maintenance\StalePreviewsSweeper;
use Main\Services\Maintenance\Sweeper;
use Main\Services\Maintenance\SweepLock;
use Main\Services\Traffic\TrafficMeter;
use Main\Services\Updates\UpdateService;
use Psr\Log\LoggerInterface;

/**
 * The service's whole schedule in one place. What each pass does is in its class; here
 * only when, under which lock and what to say in the log.
 *
 * The names are those `SweepCmd` takes and those the scheduler locks by. `SweepCmd` runs
 * without the lock: a manual run may coincide with a scheduled one.
 */
#[Singleton]
final class Maintenance
{
    /** @var array<string, string> */
    private const array REPORT = [
        'retention' => 'removed %d expired file(s)',
        'uploads' => 'removed %d abandoned upload(s) and staging file(s)',
        'links' => 'removed %d dead share link(s)',
        'blobs' => 'removed %d unreferenced blob(s)',
        'blobs-disk' => 'removed %d stray file(s) from disk',
        'dirs' => 'removed %d orphaned bucket dir(s)',
        'traffic' => 'removed %d traffic row(s) older than a year',
        'quota' => 'corrected %d counter(s)',
        'previews' => 'removed %d stale preview(s)',
    ];

    #[Autowired]
    private TrafficMeter $meter;

    #[Autowired]
    private ExpiredFilesSweeper $expiredFiles;

    #[Autowired]
    private ExpiredUploadsSweeper $expiredUploads;

    #[Autowired]
    private ExpiredLinksSweeper $expiredLinks;

    #[Autowired]
    private ExpiredTrafficSweeper $expiredTraffic;

    #[Autowired]
    private OrphanBlobsSweeper $orphanBlobs;

    #[Autowired]
    private OrphanBlobFilesSweeper $orphanBlobFiles;

    #[Autowired]
    private OrphanBucketDirsSweeper $orphanDirs;

    #[Autowired]
    private QuotaReconciler $quota;

    #[Autowired]
    private StalePreviewsSweeper $stalePreviews;

    #[Autowired]
    private UpdateService $updates;

    #[Autowired]
    private SweepLock $lock;

    #[Autowired]
    private LoggerInterface $log;

    /**
     * Twenty seconds is the balance between what a crash of the container loses and the
     * number of writes: 180 updates of a row an hour a bucket, while the requests of the
     * same hour may be millions. Neither side is near a limit, so the number has room both
     * ways.
     */
    #[Scheduled(fixedDelay: 20.0, initialDelay: 20.0)]
    public function flushTraffic(): void
    {
        $this->meter->flush();
    }

    #[Scheduled(fixedDelay: 300.0, initialDelay: 60.0)]
    public function retention(): void
    {
        $this->run('retention');
    }

    // Counted from the start, not by the clock: the instances do not all ask at one minute.
    #[Scheduled(fixedDelay: 86400.0, initialDelay: 30.0)]
    public function updateCheck(): void
    {
        $this->updates->check();
    }

    #[Scheduled(cron: '0 * * * *')]
    public function uploads(): void
    {
        $this->run('uploads');
    }

    #[Scheduled(cron: '15 3 * * *')]
    public function links(): void
    {
        $this->run('links');
    }

    #[Scheduled(cron: '30 3 * * *')]
    public function blobs(): void
    {
        $this->run('blobs');
    }

    #[Scheduled(cron: '45 3 * * 0')]
    public function blobFiles(): void
    {
        $this->run('blobs-disk');
    }

    #[Scheduled(cron: '0 4 * * *')]
    public function dirs(): void
    {
        $this->run('dirs');
    }

    #[Scheduled(cron: '10 4 * * *')]
    public function traffic(): void
    {
        $this->run('traffic');
    }

    #[Scheduled(cron: '20 4 * * *')]
    public function quota(): void
    {
        $this->run('quota');
    }

    #[Scheduled(cron: '30 4 * * *')]
    public function previews(): void
    {
        $this->run('previews');
    }

    /**
     * @return array<string, Sweeper>
     */
    public function sweepers(): array
    {
        return [
            'retention' => $this->expiredFiles,
            'uploads' => $this->expiredUploads,
            'links' => $this->expiredLinks,
            'blobs' => $this->orphanBlobs,
            'blobs-disk' => $this->orphanBlobFiles,
            'dirs' => $this->orphanDirs,
            'traffic' => $this->expiredTraffic,
            'quota' => $this->quota,
            'previews' => $this->stalePreviews,
        ];
    }

    private function run(string $name): void
    {
        $this->lock->guard($name, function () use ($name): void {
            $count = $this->sweepers()[$name]->sweep();
            if ($count > 0) {
                $this->log->info(sprintf(self::REPORT[$name], $count));
            }
        });
    }
}
