<?php

namespace Dash\Dto;

/**
 * A day of statistics. Filled by PDO through FETCH_CLASS, so the properties are public
 * and there is no constructor: the names are the query's column aliases.
 */
final class TrafficDay
{
    public string $day = '';
    public int $egress = 0;
    public int $ingress = 0;
    public int $deliveries = 0;
    public int $api = 0;

    public static function empty(string $day): self
    {
        $row = new self();
        $row->day = $day;

        return $row;
    }
}
