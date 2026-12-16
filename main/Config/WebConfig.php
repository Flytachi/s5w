<?php

namespace Main\Config;

use Flytachi\Winter\Kernel\App\ApplicationArguments;
use Flytachi\Winter\Kernel\App\Config\Profile;
use Flytachi\Winter\Kernel\App\Config\ServerSettings;
use Flytachi\Winter\Kernel\App\Config\WebConfigurerAdapter;
use Main\Services\Files\UploadService;
use Main\Services\Traffic\CacheRegistry;
use Main\Utils\BaseUrl;

final class WebConfig extends WebConfigurerAdapter
{
    /**
     * The ceiling of one request body.
     *
     * Not a setting on purpose: a file's size no longer runs into it — big files come in
     * chunks through {@see UploadService}. Its price is memory: Swoole assembles a body in
     * the worker's heap whole, about twice its size, shared by every request in flight.
     * Measured: 190 MiB in one body took 384 MB of heap.
     *
     * Must exceed {@see UploadService::CHUNK_MAX}, or the server promises a chunk it refuses.
     */
    private const int MAX_BODY = 32 * 1_048_576;

    private const string MEMORY_LIMIT = '512M';

    public function configureServer(ServerSettings $server, ApplicationArguments $args): void
    {
        $proxies = explode(',', (string) env('TRUSTED_PROXIES', '172.16.0.0/12'))
                |> (fn($x) => array_map('trim', $x))
                |> array_filter(...)
                |> array_values(...);
        if ($proxies) {
            $server->trustedProxies(...$proxies);
        }

        // The counters' shared memory is made here: the configurer runs in the application's
        // process before HTTP and the scheduler fork from it. A Swoole\Table made after the
        // fork would belong to one process, and the HTTP count would never reach the
        // scheduler that drains it into the database.
        CacheRegistry::boot();
        BaseUrl::servedOn($server->getPort());

        // A request here is heavy: an upload's chunk is megabytes in the heap, an image's
        // processing as much again. The profile answers exactly that, and derives the
        // ceiling of concurrent requests and of client connections from it.
        $server->profile(Profile::Stable)
            ->maxRequestSize(self::MAX_BODY);

        // A worker's ceiling: a chunk in the heap plus an image being processed — up to
        // 25 megapixels, 100–200 MB as a GD bitmap. The image's 256M is not enough; 512M as
        // in 1.x. `SERVER_MEMORY_LIMIT` still has the last word, so only the default is set.
        if ($server->getMemoryLimit() === null) {
            $server->memoryLimit(self::MEMORY_LIMIT);
        }
    }
}
