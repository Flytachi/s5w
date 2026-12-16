<?php

namespace Main\Services\Traffic;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Entities\BucketTraffic;
use Main\Repositories\BucketRepository;
use Main\Repositories\BucketTrafficRepository;
use Psr\Log\LoggerInterface;

/**
 * A bucket's usage: traffic both ways and the number of requests.
 *
 * Counted in the workers' shared memory, written to the database in a batch. Otherwise
 * every delivery would be a write into one row — measured with pgbench: 16 writers into
 * one row give 1 390 tps against 10 216 into different rows, the counter would become the
 * service's narrowest point. Here {@see SharedCounters::add()} costs 0.33 µs.
 *
 * Bytes and requests are counted at **different** points, on purpose: `beforeSend()` fires
 * only when content goes — not on a 304, a HEAD or a 416 — while the request happened
 * anyway. The difference between the two is the client cache's effectiveness.
 *
 * @see BucketTraffic what the fields mean
 */
#[Singleton]
final class TrafficMeter
{
    private const string EGRESS = 'egress_bytes';
    private const string INGRESS = 'ingress_bytes';
    private const string DELIVERY = 'delivery_hits';
    private const string API = 'api_hits';

    /** @var list<string> The order does not matter; that every one is listed does. */
    private const array METRICS = [self::EGRESS, self::INGRESS, self::DELIVERY, self::API];

    #[Autowired]
    private BucketTrafficRepository $repo;

    #[Autowired]
    private BucketRepository $buckets;

    #[Autowired]
    private LoggerInterface $log;

    private SharedCounters $counters;

    public function __construct()
    {
        $this->counters = CacheRegistry::traffic();
    }

    /** Bytes sent to a client. Called from the delivery hook — only when content goes. */
    public function egress(string $bucketId, int $bytes): void
    {
        $this->counters->add($bucketId . '|' . self::EGRESS, $bytes);
    }

    /** Bytes received from a client: a chunk of an upload or a file's body. */
    public function ingress(string $bucketId, int $bytes): void
    {
        $this->counters->add($bucketId . '|' . self::INGRESS, $bytes);
    }

    /** A delivery request — counted before it is decided whether content goes. */
    public function deliveryHit(string $bucketId): void
    {
        $this->counters->add($bucketId . '|' . self::DELIVERY, 1);
    }

    /** A request with an access token. */
    public function apiHit(string $bucketId): void
    {
        $this->counters->add($bucketId . '|' . self::API, 1);
    }

    /**
     * Moves what has added up into the database — one batch for every bucket and metric.
     *
     * The hour is taken in UTC and written with an explicit offset: the drain runs in the
     * scheduler's process, where there is no request and so no client time zone — the
     * session's default cannot be relied on.
     */
    public function flush(): void
    {
        $taken = $this->counters->drain();
        if ($taken === []) {
            return;
        }

        $period = gmdate('Y-m-d H:00:00 +00:00');
        $rows = [];

        foreach ($taken as $key => $value) {
            [$bucketId, $metric] = array_pad(explode('|', $key, 2), 2, '');
            if (!in_array($metric, self::METRICS, true)) {
                continue;
            }

            $rows[$bucketId] ??= $this->blank($bucketId, $period);
            $rows[$bucketId]->$metric += $value;
        }

        if ($rows === []) {
            return;
        }

        try {
            $this->repo->db()->transaction(function () use (&$rows): void {
                // A bucket deleted in these twenty seconds failed the whole batch on its
                // foreign key — and everyone else's count went with it. The live buckets are
                // held under KEY SHARE to the end of the transaction: a deletion waits for the
                // write instead of slipping between the check and the insert. A deleted one's
                // count is dropped — its rows would go by cascade anyway.
                $alive = array_flip(array_column(
                    $this->buckets->select('id')
                        ->where(Qb::in('id', array_keys($rows)))
                        ->orderBy('id')
                        ->forBy('KEY SHARE')
                        ->findAll(),
                    'id',
                ));
                $rows = array_intersect_key($rows, $alive);
                if ($rows === []) {
                    return;
                }

                // A conflict on (bucket_id, period) adds instead of replacing: a drain comes
                // about 180 times an hour, and every time the hour's row must grow.
                $this->repo->upsertBatch(
                    $rows,
                    ['bucket_id', 'period'],
                    array_combine(
                        self::METRICS,
                        array_fill(0, count(self::METRICS), ':current + :new'),
                    ),
                );
            });
        } catch (\Throwable $e) {
            // What added up is already taken from shared memory, there is nowhere to return
            // it: one interval of counting is lost, and said. Failing the scheduler for a
            // metric would be worse.
            $this->log->warning(
                'traffic flush failed, ' . count($rows) . ' bucket(s) lost: ' . $e->getMessage(),
            );
        }
    }

    private function blank(string $bucketId, string $period): BucketTraffic
    {
        $row = new BucketTraffic();
        $row->bucket_id = $bucketId;
        $row->period = $period;

        return $row;
    }
}
