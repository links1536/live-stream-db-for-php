FROM php:8.5.14-fpm-bookworm

RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		git \
		unzip \
		libzip-dev \
		libcurl4-openssl-dev \
	&& docker-php-ext-install \
		pdo_mysql \
		zip \
		curl \
	&& pecl install pcov \
	&& docker-php-ext-enable pcov \
	&& rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/php/conf.d/pcov.ini /usr/local/etc/php/conf.d/zz-pcov.ini

WORKDIR /var/www/html
