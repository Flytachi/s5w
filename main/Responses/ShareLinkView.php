<?php

namespace Main\Responses;

use Main\Dto\Disposition;
use Main\Entities\FileEntry;
use Main\Entities\ShareLink;
use Main\Utils\Time;

final class ShareLinkView
{
    /**
     * @param array{id: string, name: string}|null $file   the link's file: its public id (slug) and name;
     *                                                     always there in the API (a file goes with its links)
     * @param array{id: int, name: string}    $disposition
     */
    public function __construct(
        public ?int $id,
        public string $url,
        public ?array $file,
        public string $expiresAt,
        public bool $revocable,
        public ?int $maxDownloads,
        public int $downloads,
        public bool $revoked,
        public array $disposition,
        public string $note,
    ) {
    }

    public static function from(ShareLink $link, string $url, ?FileEntry $file): self
    {
        return new self(
            id: $link->id,
            url: $url,
            file: $file === null ? null : self::fileOf($file),
            expiresAt: (string) Time::iso($link->expires_at),
            revocable: true,
            maxDownloads: $link->max_downloads,
            downloads: $link->downloads,
            revoked: $link->revoked,
            disposition: Disposition::from($link->disposition)->toArray(),
            note: $link->note,
        );
    }

    public static function stateless(string $url, string $expiresAt, Disposition $disposition, FileEntry $file): self
    {
        return new self(
            id: null,
            url: $url,
            file: self::fileOf($file),
            expiresAt: (string) Time::iso($expiresAt),
            revocable: false,
            maxDownloads: null,
            downloads: 0,
            revoked: false,
            disposition: $disposition->toArray(),
            note: '',
        );
    }

    /**
     * The file goes out by its slug — the id of `/v1/files/{id}`; the internal `file_id` is
     * never shown.
     *
     * @return array{id: string, name: string}
     */
    private static function fileOf(FileEntry $file): array
    {
        return ['id' => $file->slug, 'name' => $file->name];
    }
}
