<?php

namespace Main\Utils;

/**
 * Time in API answers is always RFC 3339: `2026-11-08T17:10:44+00:00`.
 *
 * A freshly made object carries the string of `date()` (`2026-11-08 17:10:44 +00:00`), one
 * read from the database what PostgreSQL returned (`2026-11-08 17:10:44+00`, sometimes with
 * fractions of a second). Every form is brought to one on the way out.
 */
final class Time
{
    private function __construct()
    {
    }

    public static function iso(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value)->format(\DATE_ATOM);
        } catch (\Exception) {
            // Not a time: given back as it is rather than lost.
            return $value;
        }
    }

    public static function isoAt(int $timestamp): string
    {
        return date(\DATE_ATOM, $timestamp);
    }
}
