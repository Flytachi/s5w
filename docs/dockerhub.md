# S5W

**Self-hosted file storage and CDN in a single container.** Your applications upload files over an API
and get links back; S5W stores the files and delivers them. PostgreSQL, the scheduler and the admin
panel are already inside: one `docker run`, no external services.

| [![Version](https://img.shields.io/docker/v/flytachi/s5w?sort=semver&label=version&logo=docker&logoColor=white)](https://hub.docker.com/r/flytachi/s5w/tags) | [![Docs](https://img.shields.io/badge/docs-winterframe.net-0ea5e9)](https://winterframe.net/apps/s5w) | [![GitHub](https://img.shields.io/badge/GitHub-s5w-181717?logo=github)](https://github.com/Flytachi/s5w) | [![License](https://img.shields.io/badge/license-Apache--2.0-blue)](https://github.com/Flytachi/s5w/blob/main/LICENSE) |
| :---: | :---: | :---: | :---: |

**Latest release:** `{{version}}` — [what is new](https://winterframe.net/apps/s5w/upgrading) ·
**Page updated:** {{updated}}

[![The admin panel: space, traffic and requests of all buckets](https://raw.githubusercontent.com/Flytachi/s5w/main/docs/images/overview.png)](https://winterframe.net/apps/s5w/admin-panel)

## Why S5W

- 📦 **One container** — the database, the scheduler and the panel are inside, nothing else to install.
- 🗂 **Buckets and folders** — quota and tokens per bucket; visibility, retention and cache per folder.
- 🔗 **Three ways to deliver** — public links, access by token, temporary links with an expiry and a download limit.
- ⚡ **Ready for a CDN** — `Range`, `ETag`, conditional requests, a configurable `Cache-Control`.
- ⏫ **Large files** — chunked uploads that resume after a broken connection.
- 🖼 **Images on the fly** — resize, rotate and convert to `webp`, `avif`, `jpeg` or `png` at upload.
- ♻️ **Deduplication** — the same content takes space once per bucket.
- 📊 **Statistics** — traffic and requests of every bucket, day by day.

## Quick start

```bash
docker run -d --name s5w \
  -p 9090:9090 -p 9091:9091 \
  -e ADMIN_LOGIN=admin -e ADMIN_PASSWORD=change-me \
  -v s5w_data:/var/lib/s5w \
  --stop-timeout 70 --restart unless-stopped \
  flytachi/s5w:{{minor}}
```

1. Open the panel at `http://<host>:9091/` and sign in as `admin` / `change-me`.
2. Create a bucket and issue a token with **full access**.
3. Upload a file:

```bash
curl -H "Authorization: Bearer <token>" -F file=@photo.jpg http://<host>:9090/v1/files
```

> ⚠️ **Mount the volume.** Without `/var/lib/s5w` an image update or a recreate wipes the database,
> every file and the key that signs temporary links.
>
> ⏱ **Give it time to stop:** `--stop-timeout 70`, or `stop_grace_period: 70s` in compose. With
> Docker's default 10 s the database is killed and recovers on the next start.

[![Files of a bucket in the panel, dark theme](https://raw.githubusercontent.com/Flytachi/s5w/main/docs/images/files.png)](https://winterframe.net/apps/s5w/admin-panel)

## Tags

| Tag | Moves? |
| --- | --- |
| `{{version}}` | never, an exact release — **pin this in production** |
| `{{minor}}` | to the newest `{{minor}}.x` patch |
| `latest` | to the newest release |

Platforms: `linux/amd64`, `linux/arm64`.

## Docker Compose

```yaml
services:
  s5w:
    image: flytachi/s5w:{{minor}}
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

## Settings

Environment variables only, and none is required to store and serve files; signing in to the panel
needs the first two.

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

## What is inside

One process supervises everything as PID 1, running as the unprivileged user `winter` (uid 1000).

| Inside the container | Port | What it is |
|---|---|---|
| Application | **9090** | Client API `/v1/…` and file delivery `/o`, `/p`, `/t` |
| Admin panel | **9091** | Web management panel; `ADMIN_UI=false` turns it off |
| PostgreSQL 18 | — | Metadata; created and migrated on start, reachable only through a socket inside |
| Scheduler | — | Retention, cleanup, quota recalculation, statistics |

Ports inside the container are fixed; to use another port outside, change only the mapping:
`-p 8080:9090` — and set `PUBLIC_BASE_URL`, since the service cannot know the outside port.

## One volume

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

## Behind a reverse proxy

The usual layout is two domains and no published ports: `s5.example.com → s5w:9090` (API and
delivery) and `s5w.example.com → s5w:9091` (panel), with TLS on the proxy. Set `PUBLIC_BASE_URL`
to the API domain and allow request bodies of at least 32 MiB. A proxy in a private network is
trusted as it is; one with a public address goes into `TRUSTED_PROXIES` (`private, 203.0.113.7`).
Ready configs for nginx-proxy-manager, traefik and nginx:
[Behind a reverse proxy](https://winterframe.net/apps/s5w/reverse-proxy).

## Updating

Pull the new tag and recreate the container **on the same volume**: data, tokens and issued links are
kept. What changed in each version: [Updates](https://winterframe.net/apps/s5w/upgrading).

**From 1.x** there is one extra step, once — see
[Upgrading from 1.x](https://github.com/Flytachi/s5w#upgrading-from-1x) before you start.

## Links

[Documentation](https://winterframe.net/apps/s5w) ·
[Документация на русском](https://winterframe.net/ru/apps/s5w/overview) ·
[API (OpenAPI)](https://github.com/Flytachi/s5w/blob/main/docs/en/openapi.yaml) ·
[Changelog](https://github.com/Flytachi/s5w/blob/main/CHANGELOG.md) ·
[Issues](https://github.com/Flytachi/s5w/issues) ·
[Security](https://github.com/Flytachi/s5w/blob/main/SECURITY.md)

## License

[Apache License 2.0](https://github.com/Flytachi/s5w/blob/main/LICENSE). Security issues:
[SECURITY.md](https://github.com/Flytachi/s5w/blob/main/SECURITY.md).
