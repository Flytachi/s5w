<?php

namespace Dash\Responses;

use Dash\Dto\TrafficDay;
use Dash\Dto\TrafficTotals;

final readonly class TrafficView
{
    /** @param list<TrafficDay> $series a day for every day of the span, empty ones too */
    public function __construct(
        public string $from,
        public string $to,
        public string $timezone,
        public array $series,
        public TrafficTotals $totals,
    ) {
    }
}
