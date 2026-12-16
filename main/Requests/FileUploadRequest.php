<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\Min;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Main\Dto\ImageFormat;

final class FileUploadRequest
{
    public function __construct(
        #[Size(min: 0, max: 100)]
        public readonly ?string $folder = null,

        #[Size(min: 0, max: 255)]
        public readonly ?string $name = null,

        public readonly ImageFormat $format = ImageFormat::ORIGINAL,

        #[Min(1)]
        #[Max(100)]
        public readonly ?int $quality = null,

        #[Min(16)]
        #[Max(10000)]
        public readonly ?int $maxWidth = null,

        #[Min(16)]
        #[Max(10000)]
        public readonly ?int $maxHeight = null,
    ) {
    }

    public function wantsImageWork(): bool
    {
        return $this->format !== ImageFormat::ORIGINAL
            || $this->quality !== null
            || $this->maxWidth !== null
            || $this->maxHeight !== null;
    }
}
