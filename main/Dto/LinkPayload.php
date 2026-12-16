<?php

namespace Main\Dto;

final class LinkPayload
{
    public function __construct(
        public int $fileId,
        public int $expiresAt,
        public bool $attachment,
        public int $epoch,
        public ?int $jti = null,
    ) {
    }
}
