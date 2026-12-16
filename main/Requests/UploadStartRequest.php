<?php

namespace Main\Requests;

use Flytachi\Winter\Kernel\Http\Request\Validation\Max;
use Flytachi\Winter\Kernel\Http\Request\Validation\Min;
use Flytachi\Winter\Kernel\Http\Request\Validation\Positive;
use Flytachi\Winter\Kernel\Http\Request\Validation\Required;
use Flytachi\Winter\Kernel\Http\Request\Validation\Size;
use Main\Dto\ImageFormat;

final class UploadStartRequest
{
    public function __construct(
        #[Required]
        #[Size(min: 1, max: 255)]
        public readonly string $name,

        #[Required]
        #[Positive]
        public readonly int $size,

        #[Size(min: 0, max: 100)]
        public readonly ?string $folder = null,

        /** The hash of the source bytes: content already in the bucket needs no upload, unless
         *  image options are given — then it is only checked at the end. */
        #[Size(min: 64, max: 64)]
        public readonly ?string $sha256 = null,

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

    public function toFileRequest(): FileUploadRequest
    {
        return new FileUploadRequest(
            folder: $this->folder,
            name: $this->name,
            format: $this->format,
            quality: $this->quality,
            maxWidth: $this->maxWidth,
            maxHeight: $this->maxHeight,
        );
    }
}
