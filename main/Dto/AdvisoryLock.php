<?php

namespace Main\Dto;

/** The answer of `pg_try_advisory_lock` / `pg_advisory_unlock`, read by a query. */
final class AdvisoryLock
{
    public int $taken = 0;
}
