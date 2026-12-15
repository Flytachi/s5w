<?php

namespace Main\Config;

use Flytachi\Winter\Cdo\Config\PgDbConfig;
use Flytachi\Winter\Ppa\Mapping\Attributes\Config\Migratable;
use Flytachi\Winter\Ppa\Pool\PpaPoolConfigInterface;
use Flytachi\Winter\Ppa\Pool\PpaPoolTrait;
use Flytachi\Winter\Service\Postgres\Postgres;

#[Migratable]
final class MainDbConfig extends PgDbConfig implements PpaPoolConfigInterface
{
    use PpaPoolTrait;

    public int $poolMaxConnections = 10;
    public float $keepaliveTime = 60.0;
    public float $idleTimeout = 300.0;
    public int $minimumIdle = 2;

    // The whole service's state lives in one volume, /var/lib/s5w — the cluster included,
    // as in 1.x: a backup of that volume is a backup of everything.
    public static function service(): Postgres
    {
        return new Postgres(
            version: 18,
            data: '/var/lib/s5w/postgresql',
            user: 's5w',
            database: 's5w',
        );
    }

    public function setUp(): void
    {
        $pg = self::service();
        // A socket directory is a host for libpq; through the socket no password is asked.
        $this->host = $pg->socket;
        $this->port = $pg->port;
        $this->database = $pg->database;
        $this->username = $pg->user();
        $this->password = $pg->password ?? '';
    }
}
