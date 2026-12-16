<?php

namespace Dash\Services;

use Dash\Dto\TrafficBucket;
use Dash\Dto\TrafficDay;
use Dash\Dto\TrafficTotals;
use Flytachi\Winter\Cdo\CDOBind;
use Flytachi\Winter\DI\Attribute\Autowired;
use Flytachi\Winter\DI\Attribute\Singleton;
use Main\Repositories\BucketRepository;
use Main\Repositories\BucketTrafficRepository;

/**
 * Reading the usage statistics.
 *
 * Kept by the hour in UTC ({@see \Main\Entities\BucketTraffic}); days are assembled here,
 * in the viewer's time zone. Not a nicety: the same hour is the 20th of August in UTC and
 * the 21st in Tashkent, and days can be laid out after the fact only because the hour was
 * recorded, not the date.
 */
#[Singleton]
final class TrafficService
{
    #[Autowired]
    private BucketTrafficRepository $repo;

    #[Autowired]
    private BucketRepository $buckets;

    /**
     * A daily series over the span, without gaps. `null` for the bucket — the whole store.
     *
     * The database returns no row for a day without traffic, while a chart needs an
     * unbroken series — a quiet Tuesday would simply vanish from the axis. The missing days
     * are filled with zeros here.
     *
     * @return list<TrafficDay> from $from to $to inclusive
     */
    public function daily(?string $bucketId, string $from, string $to, string $timezone): array
    {
        $binds = [
            new CDOBind('tz', $timezone),
            new CDOBind('from', $from),
            new CDOBind('to', $to),
        ];
        if ($bucketId !== null) {
            $binds[] = new CDOBind('bucket', $bucketId);
        }

        $sql = sprintf(
            'SELECT to_char(date_trunc(\'day\', period AT TIME ZONE :tz), \'YYYY-MM-DD\') AS day,'
            . ' sum(egress_bytes)::bigint AS egress, sum(ingress_bytes)::bigint AS ingress,'
            . ' sum(delivery_hits)::bigint AS deliveries, sum(api_hits)::bigint AS api'
            . ' FROM %s WHERE %s'
            . ' AND period >= (:from::date)::timestamp AT TIME ZONE :tz'
            . ' AND period <  ((:to::date) + 1)::timestamp AT TIME ZONE :tz'
            . ' GROUP BY 1 ORDER BY 1',
            $this->repo->originTable(),
            $bucketId === null ? 'true' : 'bucket_id = :bucket',
        );

        $rows = [];
        foreach ($this->repo->rawFetch($sql, $binds, TrafficDay::class) as $row) {
            $rows[$row->day] = $row;
        }

        $series = [];
        $cursor = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
        $last = new \DateTimeImmutable($to, new \DateTimeZone('UTC'));
        while ($cursor <= $last) {
            $day = $cursor->format('Y-m-d');
            $series[] = $rows[$day] ?? TrafficDay::empty($day);
            $cursor = $cursor->modify('+1 day');
        }

        return $series;
    }

    /**
     * Who used the link over the span, largest first.
     *
     * Returns **every** bucket with traffic, not the first N: the rows are read and grouped
     * anyway, `LIMIT` would save only sending a dozen rows. The caller then knows how many
     * buckets were busy at all and tells "quiet" from "did not fit the list".
     *
     * @return list<TrafficBucket>
     */
    public function topBuckets(string $from, string $to, string $timezone): array
    {
        $sql = sprintf(
            'SELECT t.bucket_id, b.name,'
            . ' sum(t.egress_bytes)::bigint AS egress, sum(t.ingress_bytes)::bigint AS ingress,'
            . ' sum(t.delivery_hits)::bigint AS deliveries, sum(t.api_hits)::bigint AS api'
            . ' FROM %s t JOIN %s b ON b.id = t.bucket_id'
            . ' WHERE t.period >= (:from::date)::timestamp AT TIME ZONE :tz'
            . ' AND t.period <  ((:to::date) + 1)::timestamp AT TIME ZONE :tz'
            . ' GROUP BY 1, 2 HAVING sum(t.egress_bytes) + sum(t.ingress_bytes) > 0'
            . ' ORDER BY egress DESC, deliveries DESC',
            $this->repo->originTable(),
            $this->buckets->originTable(),
        );

        return $this->repo->rawFetch($sql, [
            new CDOBind('tz', $timezone),
            new CDOBind('from', $from),
            new CDOBind('to', $to),
        ], TrafficBucket::class);
    }

    /** @param list<TrafficDay> $series */
    public function totals(array $series): TrafficTotals
    {
        return new TrafficTotals(
            egress: array_sum(array_map(static fn(TrafficDay $d) => $d->egress, $series)),
            ingress: array_sum(array_map(static fn(TrafficDay $d) => $d->ingress, $series)),
            deliveries: array_sum(array_map(static fn(TrafficDay $d) => $d->deliveries, $series)),
            api: array_sum(array_map(static fn(TrafficDay $d) => $d->api, $series)),
        );
    }
}
