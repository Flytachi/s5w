<?php

namespace Main\Config;

use Flytachi\Winter\Kernel\App\ApplicationArguments;
use Flytachi\Winter\Kernel\App\Config\ServerSettings;
use Flytachi\Winter\Kernel\App\Config\WebConfigurerAdapter;

final class WebConfig extends WebConfigurerAdapter
{
    public function configureServer(ServerSettings $server, ApplicationArguments $args): void
    {
        $proxies = explode(',', (string) env('TRUSTED_PROXIES', '172.16.0.0/12'))
                |> (fn($x) => array_map('trim', $x))
                |> array_filter(...)
                |> array_values(...);
        if ($proxies) {
            $server->trustedProxies(...$proxies);
        }
    }
}
