<?php

namespace Dash\Dto;

final class PlacementCounts
{
    public int $root = 0;
    public int $in_folders = 0;
    public int $in_temp = 0;

    public function total(): int
    {
        return $this->root + $this->in_folders + $this->in_temp;
    }
}
