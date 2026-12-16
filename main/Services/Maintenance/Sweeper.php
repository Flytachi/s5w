<?php

namespace Main\Services\Maintenance;

interface Sweeper
{
    /**
     * @param bool $force Lift the safety catch where there is one; the other sweepers ignore it.
     * @return int How much was removed or corrected.
     */
    public function sweep(bool $force = false): int;
}
