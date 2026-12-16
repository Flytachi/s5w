<?php

namespace Main\Services\Traffic;

use Swoole\Table;

/**
 * Counters in the workers' shared memory: they add up here and go to the database in a
 * batch.
 *
 * For what must be counted on every request but cannot be written on every request.
 * Measured with pgbench, 16 writers: into **one** row 1 390 tps at 11.5 ms, into different
 * rows 10 216 tps at 1.57 ms. A bucket's counter is exactly the one-row case: every
 * download of the bucket fights for it, and it would become the service's narrowest
 * point — 1 390 rps, below what the whole `/v1/check` path gives today. And every `+= n`
 * leaves a dead row version and work for autovacuum: 92 793 updates grew a hundred-row
 * table to 184 KB.
 *
 * {@see Table::incr()} costs 0.33 µs — measured, three million operations a second, 0.4%
 * of one database query.
 */
final class SharedCounters
{
    /** A Swoole\Table key is at most 63 bytes; the key is kept in a column, with a margin. */
    private const int KEY_BYTES = 64;

    private ?Table $table = null;

    private bool $warned = false;

    /**
     * @param string $name A name for the log.
     * @param int $rows How many keys are declared. Up to 65% are useful: beyond that
     *                  {@see capacity()} takes the table for full.
     */
    public function __construct(
        private readonly string $name,
        private readonly int $rows,
    ) {
    }

    /** Must be called in the master before the workers fork — or each counts on its own. */
    public function create(): void
    {
        if ($this->table !== null) {
            return;
        }

        $table = new Table($this->rows);
        // The source key lives in the table itself, not in a process array: a worker adds up,
        // the scheduler drains — another process, whose array would be empty.
        $table->column('key', Table::TYPE_STRING, self::KEY_BYTES);
        $table->column('value', Table::TYPE_INT, 8);
        $table->create();

        $this->table = $table;
    }

    public function add(string $key, int $delta): void
    {
        if ($this->table === null || $delta === 0) {
            return;
        }

        if (strlen($key) > self::KEY_BYTES) {
            $this->warn(sprintf('key of %d bytes does not fit the %d-byte column', strlen($key), self::KEY_BYTES));
            return;
        }

        $slot = $this->slot($key);
        if (!$this->table->exists($slot) && $this->table->count() >= $this->capacity()) {
            // No room, and nothing to throw out: a counter has no stale entries. Losing the
            // count silently is not an option — this must be known.
            $this->warn(sprintf('full at %d keys, "%s" is no longer counted', $this->table->count(), $key));
            return;
        }

        $this->table->incr($slot, 'value', $delta);
        // A partial set updates only the named column — checked, the counter's value
        // survives it. Written every time: cheaper than a branch, and it removes the race of
        // "the row was made but not yet labelled".
        $this->table->set($slot, ['key' => $key]);
    }

    /**
     * Takes what has added up and zeroes it — atomically against concurrent {@see add()}.
     *
     * Zeroing subtracts what was read instead of writing a zero: between the read and the
     * write another worker may add, and an assigned zero would erase it. Exactly what was
     * taken is subtracted, so another's addition stays in the table and leaves with the
     * next drain.
     *
     * @return array<string, int> key => how much added up; zeros are not returned
     */
    public function drain(): array
    {
        if ($this->table === null) {
            return [];
        }

        $taken = [];
        foreach ($this->table as $slot => $row) {
            $value = (int) $row['value'];
            if ($value <= 0) {
                continue;
            }

            $this->table->decr((string) $slot, 'value', $value);

            $key = (string) $row['key'];
            if ($key !== '') {
                $taken[$key] = $value;
            }
        }

        return $taken;
    }

    /** Swoole does not fill its hash to the end, so the table counts as full early. */
    private function capacity(): int
    {
        return (int) ($this->rows * 0.65);
    }

    /** A key of any length into a short one: Swoole\Table refuses longer than 63 bytes. */
    private function slot(string $key): string
    {
        return substr(hash('sha256', $this->name . '|' . $key), 0, 32);
    }

    /** Said once in a process's life: the trouble is lasting, the log is not endless. */
    private function warn(string $message): void
    {
        if ($this->warned) {
            return;
        }

        $this->warned = true;
        error_log(sprintf('[counters:%s] %s', $this->name, $message));
    }
}
