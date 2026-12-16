<?php

namespace Dash\Responses;

use Main\Entities\FileEntry;
use Main\Entities\ShareLink;
use Main\Responses\ShareLinkView;
use Main\Utils\Time;

/** A row of the panel's link list: the link, its file and its state. */
final readonly class LinkCardView
{
    public const string ACTIVE = 'active';
    public const string REVOKED = 'revoked';
    public const string EXPIRED = 'expired';
    public const string EXHAUSTED = 'exhausted';

    /** @param array{slug: string, name: string}|null $file null — the file is gone */
    public function __construct(
        public ShareLinkView $link,
        public ?array $file,
        public string $state,
        public string $createdAt,
    ) {
    }

    public static function from(ShareLink $link, ?FileEntry $file, string $url): self
    {
        return new self(
            ShareLinkView::from($link, $url, $file),
            $file === null ? null : ['slug' => $file->slug, 'name' => $file->name],
            self::stateOf($link),
            (string) Time::iso($link->created_at),
        );
    }

    private static function stateOf(ShareLink $link): string
    {
        return match (true) {
            $link->revoked => self::REVOKED,
            strtotime($link->expires_at) <= time() => self::EXPIRED,
            $link->max_downloads !== null && $link->downloads >= $link->max_downloads => self::EXHAUSTED,
            default => self::ACTIVE,
        };
    }
}
