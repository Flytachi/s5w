<div align="center">

<img src="frontend/public/favicon.svg" alt="S5W" width="96" height="96" />

# S5W

**Self-hosted file storage and CDN in a single container.**<br />
Upload API, file delivery with CDN headers, temporary links and an admin panel — one `docker run`, no external services.

[![Docker image version](https://img.shields.io/docker/v/flytachi/s5w?sort=semver&label=image&logo=docker&logoColor=white)](https://hub.docker.com/r/flytachi/s5w)
[![Docker pulls](https://img.shields.io/docker/pulls/flytachi/s5w?logo=docker&logoColor=white)](https://hub.docker.com/r/flytachi/s5w)
[![Image size](https://img.shields.io/docker/image-size/flytachi/s5w?sort=semver&label=size)](https://hub.docker.com/r/flytachi/s5w)
![Platforms](https://img.shields.io/badge/platforms-amd64%20%7C%20arm64-informational)
[![Docs](https://img.shields.io/badge/docs-winterframe.net-0ea5e9)](https://winterframe.net/apps/s5w)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue)](LICENSE)

[Documentation](https://winterframe.net/apps/s5w) ·
[Quick start](#quick-start) ·
[API](#api) ·
[Upgrading from 1.x](#upgrading-from-1x) ·
[Changelog](CHANGELOG.md) ·
[Security](SECURITY.md) ·
[Документация на русском](https://winterframe.net/ru/apps/s5w/overview)

</div>

---

S5W is the service your applications hand files to and ask for links back. Avatars, attachments,
documents, images for a website, exports — anything an application would rather not keep on its
own disk or in its database. It runs **on your server, inside your perimeter**: no external cloud,
no third party billing you for traffic.

## Features

- 📦 **One container, zero dependencies** — PostgreSQL, the scheduler and the admin panel are already inside.
- 🗂 **Buckets and folders** — per-bucket quota and tokens; per-folder visibility, retention and cache policy.
- 🔗 **Three delivery channels** — public links, access by token, and signed temporary links with an expiry and a download limit.
- ♻️ **Deduplication** — identical content is stored once per bucket; a copy costs neither disk space nor quota.
- ⏫ **Large files** — chunked uploads that resume after a broken connection.
- 🖼 **Images on the fly** — resize, EXIF rotation and re-encoding to `webp`, `avif`, `jpeg` or `png` at upload.
- ⚡ **CDN-ready** — `Range`, `ETag`, conditional requests and a configurable `Cache-Control`.
- 📊 **Traffic statistics** — egress, ingress and requests per bucket, per day.
- 🖥 **Admin panel** — a standalone web app on its own port: responsive, light and dark theme, English and Russian.

## What runs inside

One process supervises everything, as PID 1 — no init system, no shell scripts holding it together.

| Inside the container | Port | What it is |
|---|---|---|
| Application | **9090** | Client API `/v1/…` and file delivery `/o`, `/p`, `/t` |
| Admin panel | **9091** | Web management panel; can be turned off |
| PostgreSQL 18 | — | Metadata; created and migrated on start, reachable only through a socket inside |
| Scheduler | — | Retention, cleanup, quota recalculation, statistics |

PostgreSQL starts first and stops last; the database schema is brought up to date on every start.
The container runs as the unprivileged user `winter` (uid 1000).

Everything stateful — the database, the files, the signing key — lives in **one volume**, `/var/lib/s5w`.
Backing it up is backing up the whole service.

## Quick start

```bash
docker run -d --name s5w \
  -p 9090:9090 -p 9091:9091 \
  -e ADMIN_LOGIN=admin -e ADMIN_PASSWORD=change-me \
  -v s5w_data:/var/lib/s5w \
  --stop-timeout 70 --restart unless-stopped \
  flytachi/s5w:latest
```

1. Open the panel at `http://<host>:9091/` and sign in as `admin` / `change-me`.
2. Create a bucket and issue a token with **full access**.
3. Upload a file:

```bash
curl -H "Authorization: Bearer <token>" -F file=@photo.jpg http://<host>:9090/v1/files
```

The answer carries the file `id`, its `privateUrl` (download with the token) and, for a public file,
its `publicUrl` — ready for `<img src>` or a CDN.

> [!WARNING]
> **Mount the volume.** Without `/var/lib/s5w` the container is disposable: an image update or a
> recreate wipes the database, every file and the key that signs temporary links. And
> `docker compose down -v` deletes the volume too.

> [!TIP]
> Give the container time to stop — `--stop-timeout 70` or `stop_grace_period: 70s`. Requests in
> flight finish first, then PostgreSQL stops cleanly. With Docker's default 10 s the database is
> killed and recovers on the next start.

## Configuration

S5W is configured with environment variables only. None is required to store and serve files;
signing in to the panel needs the first two.

| Variable | Default | What it does |
|---|---|---|
| `ADMIN_LOGIN`, `ADMIN_PASSWORD` | — | The panel account. Without both, signing in is closed for everyone. Changing either signs every session out. |
| `PUBLIC_BASE_URL` | _(request address)_ | Base of every address the service returns, e.g. `https://files.example.com`. Set it behind a proxy. |
| `ADMIN_UI` | `true` | `false` — no panel, port 9091 unused, `/admin/…` answered on 9090. |
| `ADMIN_API` | `local` | With the panel on: `local` — `/admin/…` only on the panel's port; `public` — on 9090 as well, for scripts. |
| `TRUSTED_PROXIES` | `private` | Proxies whose `X-Forwarded-*` headers are believed: IPs and CIDRs, comma-separated. `private` — the private networks (any Docker or LAN proxy), `none` — nobody. |
| `TIME_ZONE` | `UTC` | Time zone of panel statistics when the browser does not send its own. |
| `CACHE_DEFAULT_MAX_AGE` | `86400` | Default `max-age` of the shared (CDN) cache. |
| `CACHE_PRIVATE_MAX_AGE` | `0` | Default `max-age` of the private (browser) cache. |
| `LOG_LEVEL` | `critical` | `debug` · `info` · `notice` · `warning` · `error` · `critical`. Set `info` to see what the service and its database do. |
| `UPDATE_CHECK` | `true` | Once a day the service asks Docker Hub for the list of its versions, and the panel says when a newer one is out. `false` — it asks nobody. |
| `SERVER_MEMORY_LIMIT` | `512M` | Memory ceiling of an application worker. |
| `WINTER_KEY` | _(generated)_ | Key that signs temporary links. Without it one is generated on the first start and kept in the volume (`/var/lib/s5w/.runtime_secrets`). |

Every variable — what it does, when to change it and what happens without it — is in
**[Configuration](https://winterframe.net/apps/s5w/configuration)**.

### docker compose

```yaml
services:
  s5w:
    image: flytachi/s5w:latest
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
    stop_grace_period: 70s
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "php", "call", "application", "health"]
      interval: 30s
      timeout: 5s
      start_period: 60s
      retries: 3

volumes:
  data:
```

### Behind a reverse proxy

The usual layout is two domains and no published ports: `s5.example.com → s5w:9090` (API and
delivery) and `s5w.example.com → s5w:9091` (panel), with TLS on the proxy. Set `PUBLIC_BASE_URL` to
the API domain and allow request bodies of at least 32 MiB. A proxy in a private network is trusted
as it is; one with a public address goes into `TRUSTED_PROXIES` (`private, 203.0.113.7`). Ready configs for nginx-proxy-manager, traefik and nginx:
**[Behind a reverse proxy](https://winterframe.net/apps/s5w/reverse-proxy)**.

## API

The client API is plain REST with a bearer token; the bucket is decided by the token.

| | |
|---|---|
| **OpenAPI 3.1** | [`docs/en/openapi.yaml`](docs/en/openapi.yaml) · [`docs/ru/openapi.yaml`](docs/ru/openapi.yaml) — for Swagger, Redoc and SDK generators |
| **Postman** | [`docs/en/s5w-api.postman_collection.json`](docs/en/s5w-api.postman_collection.json) · [`docs/ru/…`](docs/ru/s5w-api.postman_collection.json) — every request in order, with examples and checks |
| **Reference** | [Client API](https://winterframe.net/apps/s5w/api) — tokens, files, chunked upload, folders, links, delivery |
| **PHP SDK** | [`flytachi/winter-sdk-s5w`](https://packagist.org/packages/flytachi/winter-sdk-s5w) — buckets, folders, chunked uploads with resume |

```text
GET    /v1/check                 token, bucket and free space
POST   /v1/files                 upload up to 32 MiB
POST   /v1/uploads               chunked upload: start → PATCH chunks → /complete
GET    /v1/files                 list, search, sort
PUT    /v1/files/{id}            rename or move
POST   /v1/files/{id}/link       temporary link
GET    /o/{bucketId}/{id}        public delivery
GET    /p/{id}                   delivery with a token
GET    /t/{token}                temporary link
```

## Operations

```bash
docker logs -f s5w                                          # logs
docker exec s5w php call app status                         # components: state, PID, restarts
docker exec s5w php call application health                 # 0 while every critical component runs
docker exec s5w php call db status                          # schema versions applied
docker exec -it s5w psql -h /run/postgresql -U postgres s5w # the bundled database
```

- **Backup** — stop the container and archive the volume; restore by unpacking into a new volume:
  ```bash
  docker run --rm -v data:/var/lib/s5w -v "$PWD":/backup alpine \
    tar czf /backup/s5w-backup.tgz -C /var/lib/s5w .
  ```
- **Health** — `php call application health` for a container healthcheck; from outside,
  `GET /v1/check` without a token answers `401` while the application is up.
- **Upgrade** — pull the new image and recreate the container on the same volume. Read the
  [changelog](CHANGELOG.md) first.

Backup and restore commands, monitoring and troubleshooting:
**[Operations](https://winterframe.net/apps/s5w/operations)**.

## Upgrading from 1.x

2.0 keeps the volume, the database, the files, the tokens and every link already issued. The schema
of 1.x is recognised as the first version and taken over as it is. One thing has to be done by hand,
once: in 1.x the database files belonged to the container's `postgres` user and the signing key to
`root`, while 2.0 runs entirely as `winter` (uid 1000).

```bash
docker compose down                     # or: docker stop s5w
# back up the volume first (see Operations)
docker run --rm -v data:/var/lib/s5w alpine chown -R 1000:1000 /var/lib/s5w
docker compose pull && docker compose up -d
```

`chown` changes only who owns the files — nothing is rewritten or moved. Started on a 1.x volume
without it, the container stops at once and prints this command, rather than start with a new key
and break the links issued before. Also raise `stop_grace_period` to `70s`. Everything else that
changed is in the [changelog](CHANGELOG.md).

## Development

```bash
DEV=true docker compose up --build
```

`DEV=true` builds an image with Node and starts `call run dev`: a change to a `.php` file restarts
the application, the panel runs `nuxt dev` with live reload behind `:9091`. Without it the same
compose file builds the production image — the panel compiled in, no Node.

| Folder | What lives there |
|---|---|
| `main/` | The storage itself: entities, repositories, services, the schedule |
| `api/` | The client API `/v1` and file delivery `/o`, `/p`, `/t` |
| `dash/` | The admin panel's API `/admin`: sign-in, resources, summaries |
| `frontend/` | The admin panel (Nuxt, pnpm) |
| `ppa/` | Schema versions — after changing an entity: `php call db snapshot` |

Built on the [Winter](https://winterframe.net) framework: PostgreSQL and the panel are components of
the application (`bootstrap.php`), and what they need in the image is written into the `Dockerfile`
by `php call service docker`.

---

<div align="center">

Built on the [Winter](https://winterframe.net) framework · Swoole · PHP 8.5 · PostgreSQL 18<br />
Licensed under the [Apache License 2.0](LICENSE)

</div>
