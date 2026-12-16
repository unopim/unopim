# UnoPim, for Anthropic's OSS Scanner (https://red.anthropic.com/oss-scanner/)
#
# /src    the unopim/unopim checkout, with Composer dev dependencies (Pest, Larastan) installed and the
#         database installed with demo data. Built admin assets are committed in public/themes.
#
# Network access is only available while this image builds. Everything the test suite needs is installed here.
# Run `start-db` to start MariaDB (127.0.0.1:3306, database/user/password `unopim`). Elasticsearch is disabled.
FROM composer:2 AS composer
FROM php:8.4-cli-bookworm

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates git unzip mariadb-server mariadb-client \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev \
        libxml2-dev libonig-dev libicu-dev libgmp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath calendar exif gd gmp intl mbstring pcntl pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

# scanner contract: the checkout lives inside the image, at /src
COPY . /src
WORKDIR /src

RUN composer install --prefer-dist --no-interaction --no-progress --optimize-autoloader

RUN { echo 'memory_limit=-1'; echo 'error_reporting=E_ALL'; } > /usr/local/etc/php/conf.d/oss-scanner.ini

# start-db starts MariaDB. The container has no init system. You can run it again safely.
RUN printf '#!/bin/sh\nset -e\nmkdir -p /run/mysqld && chown mysql:mysql /run/mysqld\npgrep -x mariadbd >/dev/null || (mariadbd-safe --user=mysql >/dev/null 2>&1 &)\nuntil mariadb-admin ping --silent; do sleep 1; done\n' > /usr/local/bin/start-db \
    && chmod +x /usr/local/bin/start-db

# Install like CI does (.github/workflows/pest_tests_mariadb.yml), then smoke-test. A failing test does not stop
# the build. The server is shut down cleanly so the data directory in the image is consistent.
RUN cp .env.example .env \
    && sed -i \
        -e 's/^APP_ENV=.*/APP_ENV=testing/' \
        -e 's|^APP_URL=.*|APP_URL=http://127.0.0.1:8000|' \
        -e 's/^DB_CONNECTION=.*/DB_CONNECTION=mariadb/' \
        -e 's/^DB_HOST=.*/DB_HOST=127.0.0.1/' \
        -e 's/^DB_DATABASE=.*/DB_DATABASE=unopim/' \
        -e 's/^DB_USERNAME=.*/DB_USERNAME=unopim/' \
        -e 's/^DB_PASSWORD=.*/DB_PASSWORD=unopim/' \
        -e 's/^ELASTICSEARCH_ENABLED=.*/ELASTICSEARCH_ENABLED=false/' \
        .env \
    && start-db \
    && mariadb -e "CREATE DATABASE unopim; CREATE USER 'unopim'@'127.0.0.1' IDENTIFIED BY 'unopim'; CREATE USER 'unopim'@'localhost' IDENTIFIED BY 'unopim'; GRANT ALL ON *.* TO 'unopim'@'127.0.0.1'; GRANT ALL ON *.* TO 'unopim'@'localhost';" \
    && php artisan unopim:install --skip-env-check --skip-admin-creation --with-demo-data --no-interaction \
    && (vendor/bin/pest --testsuite "Core Unit Test" || echo "WARNING: pest reported failures") \
    && mariadb-admin shutdown
