# S5W — file storage and CDN in one container

**Self-hosted file storage for your applications.** S5W accepts files over an API, stores them
and delivers them to users — with CDN headers, temporary links and an admin panel. PostgreSQL,
the scheduler and the panel are inside the image: one `docker run`, no external services.

[Documentation](https://winterframe.net/apps/s5w) ·
[GitHub](https://github.com/Flytachi/s5w) ·
[Changelog](https://github.com/Flytachi/s5w/blob/main/CHANGELOG.md) ·
[API (OpenAPI)](https://github.com/Flytachi/s5w/blob/main/docs/en/openapi.yaml)

## Tags

| Tag | What it is |
|---|---|
| `2.0.0`, `2.0.1`, … | An exact release — **pin one of these in production** |
| `2.0` | The latest `2.0.x` patch release |
| `latest` | The latest release |

Platforms: `linux/amd64`, `linux/arm64`.

## Quick start

```bash
docker run -d --name s5w \
  -p 9090:9090 -p 9091:9091 \
  -e ADMIN_LOGIN=admin -e ADMIN_PASSWORD=change-me \
  -v s5w_data:/var/lib/s5w \
  --stop-timeout 70 --restart unless-stopped \
  flytachi/s5w:2.0
```

1. Open the panel at `http://<host>:9091/` and sign in as `admin` / `change-me`.
2. Create a bucket and issue a token with **full access**.
3. Upload a file:

```bash
curl -H "Authorization: Bearer <token>" -F file=@photo.jpg http://<host>:9090/v1/files
```

> **Mount the volume.** Without `/var/lib/s5w` the container is disposable: an image update or a
> recreate wipes the database, every file and the key that signs temporary links.
>
> **Give it time to stop:** `--stop-timeout 70` / `stop_grace_period: 70s`. Requests in flight
> finish first, then PostgreSQL stops cleanly. With the default 10 s the database is killed and
> recovers on the next start.

## What runs inside

One process supervises everything as PID 1, running as the unprivileged user `winter` (uid 1000).

| Inside the container | Port | What it is |
|---|---|---|
| Application | **9090** | Client API `/v1/…` and file delivery `/o`, `/p`, `/t` |
| Admin panel | **9091** | Web management panel; `ADMIN_UI=false` turns it off |
| PostgreSQL 18 | — | Metadata; created and migrated on start, reachable only through a socket inside |
| Scheduler | — | Retention, cleanup, quota recalculation, statistics |

Ports inside the container are fixed; to use another port outside, change only the mapping:
`-p 8080:9090` — and set `PUBLIC_BASE_URL`, since the service cannot know the outside port.

## Volume

Everything stateful lives in **one volume**, `/var/lib/s5w`:

```text
/var/lib/s5w/
  postgresql/        the PostgreSQL cluster — metadata
  buckets/           files, one directory per bucket
  staging/           unfinished chunked uploads
  previews/          small copies of images for the panel, made again when missing
  .runtime_secrets   the WINTER_KEY generated on the first start
```

Mount it whole: `buckets/` and `staging/` must be on the same filesystem. Backing up this volume
backs up the whole service — stop the container and archive it.

## Environment variables

| Variable | Default | What it does |
|---|---|---|
| `ADMIN_LOGIN`, `ADMIN_PASSWORD` | — | The panel account. Without both, signing in is closed for everyone. |
| `PUBLIC_BASE_URL` | _(request address)_ | Base of every address the service returns, e.g. `https://files.example.com`. Set it behind a proxy. |
| `ADMIN_UI` | `true` | `false` — no panel, port 9091 unused, `/admin/…` answered on 9090. |
| `ADMIN_API` | `local` | With the panel on: `local` — `/admin/…` only on the panel's port; `public` — on 9090 as well. |
| `TRUSTED_PROXIES` | `private` | Proxies whose `X-Forwarded-*` headers are believed: IPs and CIDRs, comma-separated. `private` — the private networks (any Docker or LAN proxy), `none` — nobody. |
| `TIME_ZONE` | `UTC` | Time zone of panel statistics when the browser does not send its own. |
| `CACHE_DEFAULT_MAX_AGE` | `86400` | Default `max-age` of the shared (CDN) cache. |
| `CACHE_PRIVATE_MAX_AGE` | `0` | Default `max-age` of the private (browser) cache. |
| `LOG_LEVEL` | `critical` | `debug` · `info` · `notice` · `warning` · `error` · `critical`. Set `info` for the usual log. |
| `UPDATE_CHECK` | `true` | Once a day the service asks Docker Hub for the list of its versions, and the panel says when a newer one is out. `false` — it asks nobody. |
| `SERVER_MEMORY_LIMIT` | `512M` | Memory ceiling of an application worker. |
| `WINTER_KEY` | _(generated)_ | Key that signs temporary links; generated on the first start and kept in the volume. |

There are no database settings: the database is bundled. Changes apply when the container is
recreated, not on `docker restart`. Every variable in detail:
[Configuration](https://winterframe.net/apps/s5w/configuration).

## docker compose

```yaml
services:
  s5w:
    image: flytachi/s5w:2.0
    ports:
      - "9090:9090"   # API and delivery
      - "9091:9091"   # admin panel
    environment:
      ADMIN_LOGIN: admin
      ADMIN_PASSWORD: ${S5W_ADMIN_PASSWORD}
      PUBLIC_BASE_URL: https://files.example.com
      LOG_LEVEL: info
    volumes:
      - data:/var/lib/s5w
    healthcheck:
      test: ["CMD", "php", "call", "application", "health"]
      interval: 30s
      timeout: 5s
      start_period: 60s
      retries: 3
    stop_grace_period: 70s
    restart: unless-stopped

volumes:
  data:
```

`php call application health` exits `0` while every critical component — the database, the HTTP
server, the scheduler — runs. From outside, `GET /v1/check` without a token answers `401` while
the application is up.

## Behind a reverse proxy

The usual layout is two domains and no published ports: `s5.example.com → s5w:9090` (API and
delivery) and `s5w.example.com → s5w:9091` (panel), with TLS on the proxy. Set `PUBLIC_BASE_URL`
to the API domain and allow request bodies of at least 32 MiB. A proxy in a private network is
trusted as it is; one with a public address goes into `TRUSTED_PROXIES` (`private, 203.0.113.7`).
Ready configs for nginx-proxy-manager, traefik and nginx:
[Behind a reverse proxy](https://winterframe.net/apps/s5w/reverse-proxy).

## Upgrading

Pull the new tag and recreate the container **on the same volume** — data, tokens and issued links
are kept. Read the [changelog](https://github.com/Flytachi/s5w/blob/main/CHANGELOG.md) first.

**From 1.x**, once, with the container stopped — 2.0 runs as `winter`, while 1.x left the database
files to its `postgres` user and the signing key to `root`:

```bash
docker run --rm -v <volume>:/var/lib/s5w alpine chown -R 1000:1000 /var/lib/s5w
```

`chown` changes only who owns the files. Started on a 1.x volume without it, the container stops
and prints this command. Then raise the stop timeout to 70 s and sign in to the panel again; the
rest is in [Upgrading from 1.x](https://github.com/Flytachi/s5w#upgrading-from-1x).

## License

[Apache License 2.0](https://github.com/Flytachi/s5w/blob/main/LICENSE). Security issues:
[SECURITY.md](https://github.com/Flytachi/s5w/blob/main/SECURITY.md).
