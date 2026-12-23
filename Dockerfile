# syntax=docker/dockerfile:1

# vendor/ — built apart, so composer never ships in the final image
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# The release tag (deploy.yml), for the panel: there is no .git here for composer to read it from.
ARG COMPOSER_ROOT_VERSION=
RUN composer install --no-dev --no-interaction --optimize-autoloader --ignore-platform-reqs

# winter:frontend-build — written by `call service docker`; change the frontends, not this block
FROM node:24-alpine AS frontend-frontend
WORKDIR /front
RUN corepack enable
COPY frontend/package.json frontend/pnpm-lock.yaml frontend/pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile
COPY frontend/ ./
RUN pnpm run generate
# winter:frontend-build end

# the application — on the Winter runtime image: Swoole, pcntl, bcmath, pgsql, mysql,
# redis, opcache, user winter. https://hub.docker.com/r/flytachi/winter
FROM flytachi/winter:8.5

# What the image lacks, installed as root, then back to winter:
#   - gd (jpeg, png, webp, avif) and exif — image processing at upload; the build tools
#     leave with the layer, the runtime libraries stay;
#   - /var/lib/s5w with buckets/ and staging/ — winter's, or the first upload fails. They
#     must share one filesystem: finishing a chunked upload is a rename.
# Before the services block: `call service docker` rewrites only its own block, and the
# `mkdir -p` there leaves this parent as it is.
USER root
RUN apk add --no-cache libjpeg-turbo libpng libwebp libavif \
    && apk add --no-cache --virtual .gd-deps $PHPIZE_DEPS \
        libjpeg-turbo-dev libpng-dev libwebp-dev libavif-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" gd exif \
    && apk del .gd-deps \
    && install -d -o winter -g winter -m 775 /var/lib/s5w /var/lib/s5w/buckets /var/lib/s5w/staging
USER winter

# winter:services — written by `call service docker`; change the services, not this block
USER root
RUN apk add --no-cache postgresql18 postgresql18-client postgresql18-contrib \
    && mkdir -p /var/lib/s5w/postgresql /run/postgresql \
    && chown -R winter:winter /var/lib/s5w/postgresql /run/postgresql \
    && chmod 700 /var/lib/s5w/postgresql \
    && chmod 755 /run/postgresql
ARG DEV=false
RUN if [ "$DEV" = "true" ]; then apk add --no-cache nodejs npm \
    && npm install -g corepack \
    && corepack enable \
    && mkdir -p /home/winter && chown winter:winter /home/winter; fi
USER winter
# winter:services end

# The files are winter's: the application runs as winter and writes .winter/ (and logs/).
COPY --from=vendor --chown=winter:winter /app/vendor ./vendor
COPY --chown=winter:winter . .

# winter:frontend-output — written by `call service docker`; change the frontends, not this block
RUN find ./frontend -mindepth 1 -delete
COPY --from=frontend-frontend --chown=winter:winter /front/.output/public ./frontend/.output/public
ARG DEV=false
RUN if [ "$DEV" = "true" ]; then mkdir -p ./frontend/node_modules; fi
# winter:frontend-output end

# WINTER_KEY signs temporary links: without it they would be signed with an empty key and
# could be forged by anyone. Runs as winter, before the application: the key is taken from
# the environment, else from the volume, else generated once and kept in the volume — as
# 1.x did, in the same file, so links issued before an upgrade stay valid.
#
# A 1.x volume is root's and the old postgres's (uid 70) until it is handed over once:
#   docker run --rm -v data:/var/lib/s5w alpine chown -R 1000:1000 /var/lib/s5w
# The script stops with that line rather than start on it — a new key would break every
# link issued before.
COPY --chmod=755 <<'SCRIPT' /usr/local/bin/s5w-entrypoint
#!/bin/sh
set -eu
DATA=/var/lib/s5w
SECRETS="$DATA/.runtime_secrets"

for path in "$DATA/postgresql" "$SECRETS"; do
    if [ -e "$path" ] && [ ! -O "$path" ]; then
        echo "s5w: $path is not winter's — a volume of 1.x? Hand it over once:" >&2
        echo "  docker run --rm -v <volume>:/var/lib/s5w alpine chown -R 1000:1000 /var/lib/s5w" >&2
        exit 1
    fi
done

if [ -z "${WINTER_KEY:-}" ] && [ -f "$SECRETS" ]; then
    # Read, not sourced: the file is data, and only this line of it is wanted.
    WINTER_KEY="$(sed -n 's/^WINTER_KEY=//p' "$SECRETS" | head -n 1)"
fi
if [ -z "${WINTER_KEY:-}" ]; then
    WINTER_KEY="$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')"
    tmp="$(mktemp "$DATA/.runtime_secrets.XXXXXX")"
    printf 'WINTER_KEY=%s\n' "$WINTER_KEY" > "$tmp"
    mv -f "$tmp" "$SECRETS"
    echo "s5w: WINTER_KEY generated and kept in $SECRETS"
fi
export WINTER_KEY

# The application as PID 1: `call application start` (`… dev` with DEV=true), after
# `call di build` in production — the image's own entrypoint.
exec winter-entrypoint "$@"
SCRIPT
ENTRYPOINT ["s5w-entrypoint"]
