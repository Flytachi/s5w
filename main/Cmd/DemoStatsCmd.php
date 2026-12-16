<?php

namespace Main\Cmd;

use Flytachi\Winter\Cdo\Qb;
use Flytachi\Winter\Console\Inc\Cmd;
use Flytachi\Winter\DI\Attribute\Autowired;
use Main\Dto\BucketStatus;
use Main\Entities\Bucket;
use Main\Entities\BucketTraffic;
use Main\Repositories\BucketRepository;
use Main\Repositories\BucketTrafficRepository;

/**
 * A bucket with a made-up usage history — to see how the charts look without waiting for
 * real traffic.
 *
 * Writes only into the bucket `demo-stats` and its `bucket_traffic` rows; a second run
 * rewrites the same bucket's history. Its own bucket is told by the name and by the mark in
 * the description that create() sets: a `demo-stats` bucket without it is someone else's,
 * and the command touches it neither on a fill nor on `--drop`.
 * To remove it whole, delete the bucket: the statistics rows go by cascade.
 *
 *   call sc main.Cmd.DemoStatsCmd            90 days
 *   call sc main.Cmd.DemoStatsCmd 30         another span
 *   call sc main.Cmd.DemoStatsCmd --drop     the bucket and all its history gone
 *
 * The numbers are not random in shape, and that matters more than realism: they carry the
 * weekly dip at weekends, an overall growth and rare spikes. On flat white noise a chart
 * looks the same with any error in its scale; on such a history a wrong scale shows at once.
 */
final class DemoStatsCmd extends Cmd
{
    public static string $title = 'fill a demo bucket with made-up traffic history';

    private const string NAME = 'demo-stats';

    /**
     * The mark of its own bucket, set by create(); a bucket of the same name without it is
     * someone else's. Kept as 1.x wrote it, so a demo bucket made then is still recognised.
     */
    private const string DESCRIPTION = 'придуманная история расхода для просмотра графиков';

    /** The peak is in the evening; at night it is nearly quiet. The index is the UTC hour. */
    private const array HOURLY = [
        3, 2, 2, 1, 1, 1, 2, 4, 7, 11, 14, 16,
        17, 16, 15, 16, 18, 22, 26, 28, 25, 18, 11, 6,
    ];

    #[Autowired]
    private BucketRepository $buckets;

    #[Autowired]
    private BucketTrafficRepository $traffic;

    public function handle(): void
    {
        $days = (int) ($this->args['arguments'][1] ?? 90);
        $days = max(1, min(366, $days));

        $bucket = $this->buckets->findBy(Qb::eq('name', self::NAME));
        if ($bucket !== null && $bucket->description !== self::DESCRIPTION) {
            self::printWarning('bucket "' . self::NAME . '" exists but was not created by this command — left untouched');
            self::printInfo('rename or delete it in the panel, then run again');
            return;
        }

        if (array_key_exists('drop', $this->args['options'])) {
            if ($bucket === null) {
                self::printWarning('bucket "' . self::NAME . '" does not exist');
                return;
            }
            $this->buckets->delete(Qb::eq('id', $bucket->id));
            self::printSuccess('dropped bucket ' . self::NAME . ' with its history');
            return;
        }

        if ($bucket === null) {
            $bucket = $this->create();
            self::printInfo('created bucket ' . self::NAME . ' (' . $bucket->id . ')');
        } else {
            $removed = $this->traffic->delete(Qb::eq('bucket_id', $bucket->id));
            self::printInfo('reusing bucket ' . $bucket->id . ', dropped ' . $removed . ' old row(s)');
        }

        $rows = $this->history((string) $bucket->id, $days);
        // Spread, not one array argument: insertBatch() takes an iterable but unpacks only a
        // Traversable — a plain array would go to the database as one "entity" with the
        // columns 0, 1, 2…
        $this->traffic->insertBatch(...$rows);

        self::printSuccess(sprintf('%d hour(s) of history over %d day(s)', count($rows), $days));
        self::printInfo('in the panel: /buckets/' . $bucket->id . '/stats');
    }

    private function create(): Bucket
    {
        $bucket = new Bucket();
        $bucket->name = self::NAME;
        $bucket->description = self::DESCRIPTION;
        $bucket->quota_bytes = 50 * 1024 * 1024 * 1024;
        $bucket->used_bytes = 0;
        $bucket->status = BucketStatus::ACTIVE->value;
        $bucket->created_at = gmdate('Y-m-d H:i:s +00:00');
        $bucket->updated_at = $bucket->created_at;
        $id = $this->buckets->insert($bucket);
        $bucket->id = is_string($id) ? $id : (string) $id;

        return $bucket;
    }

    /**
     * @return list<BucketTraffic>
     */
    private function history(string $bucketId, int $days): array
    {
        $rows = [];
        $start = new \DateTimeImmutable('-' . ($days - 1) . ' days', new \DateTimeZone('UTC'));
        $start = $start->setTime(0, 0);

        for ($day = 0; $day < $days; $day++) {
            $date = $start->modify('+' . $day . ' days');
            $weekday = (int) $date->format('N');

            // Weekends are about half as busy as weekdays — as almost any service used from
            // work looks.
            $weekly = $weekday >= 6 ? 0.45 : 1.0;
            // A slow growth from the start of the span to its end: one and a half times.
            $trend = 1.0 + 0.5 * ($day / max(1, $days - 1));
            // A spike every couple of weeks: without them the chart is too tidy and the
            // scale's peak is never tested. Two or three times, not seven: a day five times
            // its neighbours is an incident, not a spike, and on a linear scale it would
            // squash every other day into slivers.
            $spike = random_int(1, 100) <= 5 ? random_int(2, 3) : 1;

            for ($hour = 0; $hour < 24; $hour++) {
                $weight = self::HOURLY[$hour] * $weekly * $trend * $spike;
                $jitter = random_int(70, 130) / 100;
                $deliveries = (int) round($weight * 12 * $jitter);
                if ($deliveries === 0) {
                    continue;
                }

                $row = new BucketTraffic();
                $row->bucket_id = $bucketId;
                $row->period = $date->setTime($hour, 0)->format('Y-m-d H:i:s P');
                // An average file sent is hundreds of kilobytes, with spread.
                $row->egress_bytes = $deliveries * random_int(180_000, 900_000);
                // Ingress is far below egress: a file is put once and sent many times.
                $row->ingress_bytes = (int) round($row->egress_bytes * random_int(2, 9) / 100);
                $row->delivery_hits = $deliveries;
                $row->api_hits = (int) round($deliveries * random_int(5, 20) / 100);
                $rows[] = $row;
            }
        }

        return $rows;
    }

    public static function help(): void
    {
        self::printInfo('call script main.Cmd.DemoStatsCmd [days=90] [--drop]');
        self::printInfo('  creates or refills the "' . self::NAME . '" bucket; --drop removes it entirely');
        self::printInfo('  touches only its own bucket: a "' . self::NAME . '" bucket it did not create is left alone');
    }
}
