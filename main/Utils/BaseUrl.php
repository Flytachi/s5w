<?php

namespace Main\Utils;

use Flytachi\Winter\Kernel\Http\Contracts\HttpRequest;

/**
 * The base of every address the service gives out — a file's URL, a temporary link.
 * `PUBLIC_BASE_URL` when set; otherwise the address the request came to, which behind a
 * trusted proxy is the proxy's public one.
 *
 * A request to the panel's port gets the HTTP port instead: `/o`, `/p` and `/t` are served
 * there, and a link made in the panel must lead to them, not back to the panel.
 */
final class BaseUrl
{
    private static ?int $httpPort = null;

    private function __construct()
    {
    }

    /** Called from {@see \Main\Config\WebConfig} before the server forks: every worker inherits it. */
    public static function servedOn(int $httpPort): void
    {
        self::$httpPort = $httpPort;
    }

    public static function of(HttpRequest $request): string
    {
        $configured = (string) env('PUBLIC_BASE_URL', '');
        if ($configured !== '') {
            return $configured;
        }

        $base = $request->getBaseUrl();
        $port = (int) $request->getServerParam('server_port');
        $parts = parse_url($base);
        // Only an address that still names the panel's port is the panel reached directly.
        // Behind a proxy the address is the proxy's — its own domain and port — and stays.
        if (self::$httpPort === null || $port === self::$httpPort || ($parts['port'] ?? null) !== $port) {
            return $base;
        }

        $host = str_contains($parts['host'] ?? '', ':') ? '[' . $parts['host'] . ']' : ($parts['host'] ?? '');

        return ($parts['scheme'] ?? 'http') . '://' . $host . ':' . self::$httpPort;
    }
}
