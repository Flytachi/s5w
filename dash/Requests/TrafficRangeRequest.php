<?php

namespace Dash\Requests;

/**
 * The span of the statistics tab.
 *
 * Both edges are dates in the viewer's time zone, inclusive. Thirty days by default: a
 * month is what is looked at almost always, while "today" alone says almost nothing.
 */
final class TrafficRangeRequest
{
    private const int DEFAULT_DAYS = 29;

    /** Nothing older than a year exists — {@see \Main\Services\Maintenance\ExpiredTrafficSweeper} drops it. */
    private const int MAX_DAYS = 366;

    public function __construct(
        public readonly ?string $from = null,
        public readonly ?string $to = null,
    ) {
    }

    /**
     * The edges, put in order and to a sensible length.
     *
     * Corrected silently, not refused — so no validation attribute here. Swapped dates,
     * ten years asked, garbage instead of a date — a typo in the address bar, and a 422 on
     * a panel page would be a dead end instead of the nearest sensible span.
     *
     * @return array{0: string, 1: string}
     */
    public function resolve(\DateTimeZone $tz): array
    {
        $today = new \DateTimeImmutable('now', $tz);
        $to = $this->parse($this->to, $tz) ?? $today;
        $from = $this->parse($this->from, $tz) ?? $to->modify('-' . self::DEFAULT_DAYS . ' days');

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if ($from < $to->modify('-' . self::MAX_DAYS . ' days')) {
            $from = $to->modify('-' . self::MAX_DAYS . ' days');
        }

        return [$from->format('Y-m-d'), $to->format('Y-m-d')];
    }

    private function parse(?string $value, \DateTimeZone $tz): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);

        return $date === false ? null : $date;
    }
}
