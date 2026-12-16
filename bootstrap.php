<?php

declare(strict_types=1);

use Flytachi\Winter\Front\Nuxt\Nuxt;
use Flytachi\Winter\Kernel\App\Attribute\EnableAsync;
use Flytachi\Winter\Kernel\App\Attribute\EnableCaching;
use Flytachi\Winter\Kernel\App\Attribute\EnableHttp;
use Flytachi\Winter\Kernel\App\Attribute\EnablePpaMigration;
use Flytachi\Winter\Kernel\App\Attribute\EnableScheduler;
use Flytachi\Winter\Kernel\App\Components;
use Flytachi\Winter\Kernel\WinterApplication;
use Main\Config\MainDbConfig;

require __DIR__ . '/vendor/autoload.php';

#[EnableAsync]
#[EnableCaching]
#[EnableScheduler]
#[EnablePpaMigration]
#[EnableHttp(port: 9090)]
final class Application extends WinterApplication
{
    public static function main(array $argv): never
    {
        parent::run($argv);
    }

    protected static function components(Components $components): void
    {
        $components->service(MainDbConfig::service());

        // The panel on 9091 with /admin; on 9090 /admin is closed unless ADMIN_API=public
        // (scripts that call the admin API from outside). Without the panel it is open.
        if (env('ADMIN_UI', true)) {
            $components->frontend(
                Nuxt::spa(
                    'frontend',
                    port: 9091,
                    routes: '/admin',
                    exclusive: strtolower((string) env('ADMIN_API', 'local')) !== 'public',
                )
            );
        }
    }
}
