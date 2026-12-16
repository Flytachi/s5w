<?php

namespace Main\Utils;

final class Slug
{
    public const int LENGTH = 16;

    private const int BYTES = 12;

    public static function generate(): string
    {
        return self::BYTES
                |> random_bytes(...)
                |> base64_encode(...)
                |> (fn($x) => strtr($x, '+/', '-_'));
    }
}
