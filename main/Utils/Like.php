<?php

namespace Main\Utils;

/**
 * A search string for `LIKE` / `ILIKE`: `%` and `_` of the query match themselves, not
 * any text — searching for `%` must not list everything.
 */
final class Like
{
    private function __construct()
    {
    }

    public static function contains(string $search): string
    {
        // PostgreSQL's LIKE escapes with a backslash by default.
        return '%' . addcslashes($search, '%_\\') . '%';
    }
}
