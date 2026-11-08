ARG RUNTIME_IMAGE=livestreamdb-benchmark-runtime
FROM ${RUNTIME_IMAGE} AS app
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --optimize-autoloader
COPY . .
RUN printf 'pcov.enabled=0\n' > /usr/local/etc/php/conf.d/zz-pcov.ini

FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY sandbox/Benchmark/nginx.conf /etc/nginx/nginx.conf

FROM mariadb:10.5 AS database
COPY database/migrations/*.sql /docker-entrypoint-initdb.d/
