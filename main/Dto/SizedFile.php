<?php

namespace Main\Dto;

use Main\Entities\FileEntry;

/** A file with the size of its content next to it: a list by size continues from it. */
final class SizedFile extends FileEntry
{
    public int $size_bytes = 0;
}
