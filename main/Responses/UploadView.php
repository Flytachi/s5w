<?php

namespace Main\Responses;

use Main\Entities\Upload;
use Main\Utils\Time;

final class UploadView
{
    public function __construct(
        public string $id,
        public string $name,
        public int $size,
        public int $offset,
        public int $chunkSize,
        public string $expiresAt,
        public ?FileView $file = null,
    ) {
    }

    public static function from(Upload $upload, int $chunkSize): self
    {
        return new self(
            id: (string) $upload->id,
            name: $upload->name,
            size: $upload->size_bytes,
            offset: $upload->offset_bytes,
            chunkSize: $chunkSize,
            expiresAt: (string) Time::iso($upload->expires_at),
        );
    }

    /** The content was found by its hash: nothing to upload, the file is ready. */
    public static function deduplicated(FileView $file): self
    {
        $size = (int) ($file->content['size'] ?? 0);

        return new self(
            id: '',
            name: $file->name,
            size: $size,
            offset: $size,
            chunkSize: 0,
            expiresAt: '',
            file: $file,
        );
    }
}
