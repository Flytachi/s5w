# Changelog

All notable changes to S5W are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/). Images are published as
[`flytachi/s5w`](https://hub.docker.com/r/flytachi/s5w) with the same tags.

Upgrading means pulling the new image and recreating the container **on the same volume** —
data, tokens and issued links are kept. Notes marked **⚠ Upgrade** need attention.

## [Unreleased]

### Fixed

- **A dark rectangle around the panel's header** no longer shows when a page is scrolled on a
  desktop: what hides the page behind the header is now painted as the background itself.

## [2.2.0] — 2026-12-24

Large buckets and a calmer panel. The client API, delivery and the settings are as they were.

**⚠ Upgrade:** the database gets three indexes on the files, built by the service itself on the first
start. With millions of files that start takes longer than usual, and the indexes take about 200 MB
of the volume per million files. Smaller storages will not notice either.

### Added

- **Tiles go on by themselves:** the next files load as the list is scrolled, with no pages to turn,
  and the viewer's arrows go on past what has been scrolled to.
- **The system's theme on the sign-in page:** the button there goes through the system's, the light
  and the dark theme. One theme fades into another.

### Changed

- **Buckets with millions of files** open and scroll fast in the panel: the list by date no longer
  slows down with the size of the bucket, and a bucket's overview comes at once, the count of its
  files a moment later.
- **Pages stand in place from the first frame:** cards, search and buttons are there at once, only
  the figures and rows wait. On a new page, order or search the previous rows stay, pale, till the
  answer comes.
- **After an action on files** only the folders it touched are asked for again, and the files already
  shown stay in place.
- **Forms are locked while they are sent,** the sign-in included. If the server refuses, the focus
  returns to the field it was in.
- **A missing `PUBLIC_BASE_URL`** is told by a sign in the header instead of a banner over the page.
  It stays until the variable is set.
- **A link's actions** in the panel's list moved to its menu.

### Fixed

- **Signing out that failed** — no network, an error of the server — showed the sign-in page while
  the session was still alive. The panel now stays where it is and says so.
- **The files of the bucket's root** were shown for a moment while a folder was being opened.
- **The sidebar** said there were no buckets while their list was still loading, or had failed to.

## [2.1.0] — 2026-12-23

The panel release: the client API, delivery and the database are as they were. Nothing to do when
upgrading from 2.0.0.

### Added

- **Image previews in the panel's tiles**, private files included. The small copies are made on the
  first showing and kept in `previews/` on the volume; they count neither towards the bucket's quota
  nor its traffic. Those not shown for 30 days are removed nightly.
- **A viewer in the panel:** a click on a file shows it — pictures, video, audio, text, PDF — and
  the arrows walk the list; anything else is offered as a download. Viewing or downloading through
  the panel is not counted in the bucket's statistics, and private files no longer need a temporary
  link for it. The file's card has a button to it in place of its own small preview.
- **The panel says when a newer version is out:** a note above "Sign out" with a link to what is new
  in it, hidden by its cross until the next version. Once a day the service asks Docker Hub for the
  list of its versions; `UPDATE_CHECK=false` turns this off, and without the internet nothing
  changes.

### Changed

- **Choosing a folder** on upload and on move: the list has a search, and shows which folders are
  private, keep files for a limited time or have a cache policy of their own.
- **The sidebar** is denser: every bucket you open stays unfolded, as a card of its own, a folded one
  says how full it is, folders are no longer listed, and a bucket's icon has the colour of its
  status. The used space follows uploads and deletions at once. Below it, a link to the image on Docker Hub.
- **The version by the logo** is that of the image, taken from its release tag, and opens what
  is new in it; a build that is not a release says `dev`.
- **The panel's size** follows the window: from 1600px wide it grows, up to 120% at 2560px. If you
  zoomed the browser in, reset the zoom.
- **Menus and dialogs** are smaller under a mouse, in step with the list they are opened from.
- **One set of sizes** across the panel, that of the files' list: the text of tables is larger, while
  their rows, the buttons, the fields and the figures are smaller.
- **Icon buttons name themselves** at once, in the panel's own look, on hover and on keyboard focus.
- **The files' search finds folders too**, ahead of the files.
- **Uploads go on in the background:** the header of every page shows how far they are and, on a
  click, which file goes where, with a cancel and a retry. Closing the tab meanwhile asks first.
- **Files can be dropped right on the list**, or on a folder in it: the upload dialog opens with
  them and with that folder chosen.
- **The upload dialog:** files can be dropped anywhere on the page or pasted (a screenshot too),
  pictures show themselves, the rows are half as high and go in the order they are uploaded in, and
  the queue can be cleared at once. Files added during an upload are uploaded too.
- **Buckets, tokens and links on a phone:** the figures take a line each and the search with its
  buttons one row, so the list itself starts on the first screen.
- **A link's note** in the panel stands under the file's name instead of a column of its own, and
  the file's ID there is copied by a press.
- **The statistics' period** is two compact controls: 7, 30 or 90 days, and dates of your own in a
  small window.
- **The general overview** leads with the space allocated to buckets, names the bucket that is at its
  limit and opens it; the charts' scales have round numbers.
- **The overviews:** dates in words, less than 1% is no longer shown as 0%, buttons of the cards
  line up with their text.
- **The list of buckets:** a bucket's sign has the colour of its status, as in the sidebar; its ID is
  copied from the menu; the default cache age moved to a hint.
- **Files on a phone:** the toolbar keeps to two rows whatever the folder's name, the search is
  wider and takes the whole row while it is used. The files' count moved to the foot of the list, and
  the new-folder button to the bucket's menu.
- **Files on a desktop:** the toolbar is one row from a 1280px window up, with all its controls of
  one height, and the list's rows are closer together.
- **The panel's temporary link form:** revoking is on by default, so a new link is in the list.
  Turned off with no download limit set, the form says at once that the link will be in no list, and
  the note, which such a link never kept, cannot be typed. The API is as it was.

## [2.0.0] — 2026-12-17

The 2.0 release: the same service on a new foundation. The client API `/v1`, delivery `/o`, `/p`,
`/t`, the volume and everything in it are kept as they were — tokens, files and links issued by 1.x
keep working. What changes is how the container is put together, and with it a few things to do
once when upgrading.

### Changed

- **⚠ Upgrade — the container runs as `winter` (uid 1000), not as root.** In 1.x the database files
  belonged to the image's `postgres` user and the signing key to `root`; hand the volume over once,
  with the container stopped:
  ```bash
  docker run --rm -v <volume>:/var/lib/s5w alpine chown -R 1000:1000 /var/lib/s5w
  ```
  `chown` changes only who owns the files. Started on a 1.x volume without it, the container stops
  at once and prints this command, rather than start with a new key and break the links issued
  before.
- **⚠ Upgrade — 70 seconds to stop.** Requests in flight finish first, then PostgreSQL stops with a
  fast shutdown: `--stop-timeout 70` / `stop_grace_period: 70s` (was 45).
- **⚠ Upgrade — commands inside the container** no longer need `su-exec`:
  `docker exec s5w php call app status`. The bundled database:
  `docker exec -it s5w psql -h /run/postgresql -U postgres s5w`.
- **⚠ Upgrade — `LOG_LEVEL` is `critical` by default** (was `info`): without it only what stops
  the service is logged. Set `LOG_LEVEL=info` for the usual log.
- **⚠ Upgrade — sign in to the panel again** after the upgrade: sessions are kept differently.
- **One process supervises everything** as PID 1 — PostgreSQL, the HTTP server, the scheduler and
  the panel — and starts them in order: the database first, the server once it answers. The init
  system (s6) and the shell scripts around it are gone. Runtime image
  [`flytachi/winter:8.5`](https://hub.docker.com/r/flytachi/winter) on the Winter 4.8 framework;
  PostgreSQL stays at 18, so the volume needs no `pg_upgrade`.
- **The database schema is versioned** and brought up to date on every start, not only on the
  first one. A 1.x database is recognised as the first version and taken over as it is.
- **The admin panel is served by the application's own HTTP server** on 9091 — no separate proxy
  process in between. Rebuilt on Nuxt 4.7.
- **Signing out of the panel ends the session on the server.** In 1.x the session token stayed
  valid until it expired; only a changed password ended it. Changing `ADMIN_LOGIN` or
  `ADMIN_PASSWORD` still signs every session out.
- **The login lockout is shared by every worker** — five failures per address, whichever worker
  takes them.
- `/admin/…` accepts the panel's session cookie only.
- `ADMIN_API=local` without the panel (`ADMIN_UI=false`) no longer limits `/admin/…` to loopback:
  without the panel it is answered on 9090, as with the default.

### Fixed

- **Search** in files, folders, buckets and tokens (API and panel): `%` and `_` in the query are
  matched literally. 1.2.0 fixed it for links only.
- **Addresses made in the panel behind a reverse proxy** — a file's URL, a temporary link — used
  the panel's host with the API's port (`https://panel.example.com:9090`). They follow the
  proxy's address now; `PUBLIC_BASE_URL` still has the last word.

### Added

- Image processing (`gd`: jpeg, png, webp, avif; `exif`) and the data directories are part of the
  image's own build — nothing to install at start.
- `TRUSTED_PROXIES` takes `private` and `none` as before, and may mix them with addresses:
  `private, 203.0.113.7`.
- A healthcheck for compose: `php call application health` exits 0 while every critical component
  runs.

### Removed

- The `docker/` scripts and s6 from the image.

## [1.2.0] — 2026-11-14

### Added

- **API:** a temporary link now carries its file — `"file": { "id", "name" }` — in every answer:
  `POST /v1/files/{id}/link`, `GET /v1/files/{id}/links` and `GET /v1/links`. The bucket-wide list
  used to give no way to tell which file a link leads to. The files of a page are loaded in one
  query.
- **API:** `GET /v1/links` now applies `search` — part of a link's note or of its file's name,
  case-insensitive, the same as the admin panel. The parameter used to be accepted and ignored.

### Fixed

- **Link search** (API and panel): `%` and `_` in the query are matched literally instead of
  working as `LIKE` wildcards — searching for `%` no longer lists every link.
- **Link lists:** links created within the same second are ordered newest first too (ties are
  broken by id).

## [1.1.3] — 2026-11-08

### Added

- **License:** S5W is now released under the [Apache License 2.0](LICENSE) (`LICENSE`, `NOTICE`).

### Fixed

- **Admin panel:** a request for a missing `/_nuxt/` asset now answers `404` with
  `Cache-Control: no-store`. It used to get the app shell with a one-year `immutable` cache, so a
  browser holding a page from a previous build could cache HTML under a script URL.
- **Bucket deletion:** the token cache is cleared again after the bucket rows are gone. A request
  arriving during the asynchronous purge could put a token back into the cache and keep it valid
  for up to 60 seconds after the bucket was deleted.
- **`DemoStatsCmd`** only touches the `demo-stats` bucket it created itself (recognized by its
  description). A bucket with that name created by someone else is left alone, both on refill
  and on `--drop`.

### Removed

- Unused code left from the old server-rendered panel: `TrafficDay::label()`/`title()`,
  `TrafficTotals::isEmpty()`/`averageServed()`, `TrafficBucket::averageServed()`,
  `CacheVisibility::label()`/`labelKey()`/`tone()`, `BlobCounts::ratio()`,
  `BlobStore::bucketExists()`/`blobSize()`.

### Documentation

- OpenAPI and Postman (`docs/{en,ru}`) checked against the code and corrected: download counting
  happens only with `maxDownloads`; `ttl` is optional; `Range` is not served by a temporary link
  with a download limit; an upload expires 24 h after its last chunk; any completion error deletes
  the upload; links are kept for 7 days after expiry; `PATCH …/cache` replaces both fields;
  `416` and `501` added to the status table.
- Code comments that no longer matched the code were corrected.

## [1.1.2] — 2026-11-08

### Changed

- **⚠ Upgrade — time format.** Every timestamp in API responses is now RFC 3339:
  `2026-11-08T17:10:44+00:00`. Before, three forms were returned: `2026-11-08 17:10:44 +00:00`
  for freshly created objects and `2026-11-08 17:10:44+00` (sometimes with fractions of a
  second) for objects read from the database. Clients that parse time with their own pattern for
  the space-separated form need a fix; standard date parsers read the new form as is.

### Fixed

- **File names on rename** are cleaned the same way as on upload: `/`, `\` and control
  characters become `-` (renaming to `a/b.txt` stores `a-b.txt`).

### Added

- OpenAPI 3.1 specification of the client API, in English and Russian: `docs/{en,ru}/openapi.yaml`.
- Postman collections rebuilt from scratch, in English and Russian:
  `docs/{en,ru}/s5w-api.postman_collection.json` — every request in order, real example responses
  including errors, automatic checks and a cleanup section.

## [1.1.1] — 2026-11-07

### Fixed

- **`POST /v1/uploads` with `sha256` and image options** no longer silently skips processing. The
  hash is of the source bytes while the processed result is what gets stored, so with `format`,
  `quality`, `maxWidth` or `maxHeight` the hash lookup is skipped and the upload goes the normal
  way; the hash is still verified on completion.

## [1.1.0] — 2026-11-01

### Added

- **New admin panel** — a standalone web app on its own port **9091**: overview, buckets, files
  with folders and image processing, tokens, temporary links, traffic statistics and cache
  policy. Responsive, light and dark theme, English and Russian. It reaches the API inside the
  container, so neither CORS nor outside access to `/admin` is needed.
- `ADMIN_UI` — turns the panel off (`false`): the container only stores and delivers files.
- `ADMIN_API` — where the admin API `/admin/…` is accepted from: `local` (only the panel inside
  the container) or `public`. Unset, it follows `ADMIN_UI`: `local` with the panel, `public`
  without it.
- `TRUSTED_PROXIES` — which proxies to believe in `X-Forwarded-For`; the default `private`
  covers any Docker network, so nginx-proxy-manager or traefik need no setting.
- The panel warns when `PUBLIC_BASE_URL` is not set.

### Changed

- **⚠ Upgrade — the panel moved.** The old panel at `:9090/admin` is gone; the new one is on
  `9091`. Publish the port (`-p 9091:9091`) or add a proxy host for it. Sign in again after the
  upgrade.
- **⚠ Upgrade — admin API is local by default.** With the panel on, `/admin/…` on 9090 answers
  `404` from outside. Scripts that call it from outside need `ADMIN_API=public`.
- **⚠ Upgrade — code path.** The application lives in `/app` instead of `/var/www/html`. This
  matters only if you mount the source tree (`./:/app/`).
- Runtime image is [`flytachi/winter:8.5`](https://hub.docker.com/r/flytachi/winter) (PHP 8.5,
  Swoole) on the Winter 4.4 framework; PostgreSQL stays at 18, so the volume needs no
  `pg_upgrade`.
- Graceful shutdown: the application finishes requests first (up to 35 s), then PostgreSQL stops
  with a fast shutdown. Give the container `--stop-timeout 45` / `stop_grace_period: 45s`.
- Behind a private-network proxy, the login lockout now counts the real client address instead
  of the proxy's.

### Removed

- The old server-rendered admin panel on port 9090.

## [1.0.1] — 2026-09-11

### Changed

- Dependency updates.
- Postman collection updated.

## [1.0.0] — 2026-08-25

First release.

- Buckets with quotas and access tokens (`BASIC` for delivery, `FULL` for everything).
- Folders with visibility, retention and cache policy.
- Single-request upload and resumable chunked upload, deduplication by SHA-256.
- Image processing at upload: resize, EXIF rotation, `webp` / `avif` / `jpeg` / `png`.
- Delivery: public `/o`, by token `/p`, signed temporary links `/t` with expiry and download limit;
  `Range`, `ETag`, conditional requests and `Cache-Control`.
- Traffic statistics per bucket and day.
- Bundled PostgreSQL and scheduled maintenance in one container, all data in one volume.

[Unreleased]: https://github.com/Flytachi/s5w/compare/v2.2.0...HEAD
[2.2.0]: https://github.com/Flytachi/s5w/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/Flytachi/s5w/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/Flytachi/s5w/compare/v1.2.0...v2.0.0
[1.2.0]: https://github.com/Flytachi/s5w/compare/v1.1.3...v1.2.0
[1.1.3]: https://github.com/Flytachi/s5w/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/Flytachi/s5w/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/Flytachi/s5w/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Flytachi/s5w/compare/v1.0.1...v1.1.0
[1.0.1]: https://github.com/Flytachi/s5w/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Flytachi/s5w/releases/tag/v1.0.0
