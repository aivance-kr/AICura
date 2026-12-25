# 닫힌 테스트 사이트를 잠깐 여는 데모 이미지. 소스는 git archive 로 넘겨 .env 가 섞이지 않는다.
FROM php:8.5-apache AS base
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libicu-dev; \
    docker-php-ext-install -j"$(nproc)" intl mysqli; \
    rm -rf /var/lib/apt/lists/*

FROM base AS vendor
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist \
    && rm -rf tests docs docker app-mobile ui assets .claude .github .githooks .trail

FROM base
RUN a2enmod rewrite headers remoteip setenvif \
    && a2dissite 000-default \
    && a2disconf serve-cgi-bin docker-php other-vhosts-access-log \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-demo.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-demo.conf
COPY docker/ports.conf /etc/apache2/ports.conf
# 코드는 root 소유로 두어 www-data 가 고칠 수 없다
COPY --from=vendor /app /app
RUN mkdir -p /app/writable/cache /app/writable/logs /app/writable/session /app/writable/uploads/boards /app/public/uploads/campaigns \
    && chown -R www-data:www-data /app/writable /app/public/uploads
# compose 에서 no-new-privileges 를 쓸 수 없어, root 로 올라갈 수 있는 setuid·setgid 파일을 없앤다
RUN find / -xdev -type f -perm /6000 -exec chmod a-s {} + \
    && test -z "$(find / -xdev -type f -perm /6000)"
WORKDIR /app
USER www-data
EXPOSE 8080
ARG GIT_SHA=unknown
LABEL org.opencontainers.image.revision=$GIT_SHA
HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=4 \
    CMD curl -fsS -o /dev/null http://127.0.0.1:8080/favicon.ico || exit 1
