# syntax=docker/dockerfile:1

# vendor/ — built apart, so composer never ships in the final image
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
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

# Starts the application as PID 1: `call application start` (`… dev` with DEV=true),
# after `call di build` in production. Inherited from the image — repeated to be seen.
ENTRYPOINT ["winter-entrypoint"]
