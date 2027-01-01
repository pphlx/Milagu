# Milagu — Production Docker Image (PHP 8.5 + Apache + PQC OpenSSL 3.5+)
FROM php:8.5-apache

# Install system dependencies and PHP extensions required by Milagu:
#   pdo_mysql (prod default), pdo_pgsql, pdo_sqlite (dev), mbstring, zip, sodium
# (openssl and fileinfo are built into the official php:8.5-apache image)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libzip-dev \
        libpq-dev \
        libsqlite3-dev \
        libsodium-dev \
        libonig-dev \
        zlib1g-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_mysql \
        pdo_pgsql \
        pdo_sqlite \
        mbstring \
        zip \
        sodium \
    && apt-get purge -y --auto-remove \
        libzip-dev \
        libpq-dev \
        libsqlite3-dev \
        libsodium-dev \
        libonig-dev \
        zlib1g-dev \
    && rm -rf /var/lib/apt/lists/*

# Enable required Apache modules and harden server headers
RUN a2enmod rewrite headers \
    && printf "ServerTokens Prod\nServerSignature Off\n" > /etc/apache2/conf-available/milagu-hardening.conf \
    && a2enconf milagu-hardening

# Point Apache DocumentRoot strictly to public/ (never expose core/, site/, or releases/)
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/milagu-docroot.conf \
    && a2enconf milagu-docroot

# Production PHP defaults (post_max_size fits 32 MB /_milagu/deploy limit)
RUN printf '%s\n' \
    'expose_php = Off' \
    'display_errors = Off' \
    'display_startup_errors = Off' \
    'log_errors = On' \
    'upload_max_filesize = 12M' \
    'post_max_size = 34M' \
    'memory_limit = 256M' \
    'opcache.enable = 1' \
    'opcache.validate_timestamps = 1' \
    'opcache.revalidate_freq = 2' \
    > /usr/local/etc/php/conf.d/milagu.ini

WORKDIR /var/www/html

COPY core/ ./core/
COPY modules/ ./modules/
COPY public/ ./public/
COPY themes/ ./themes/
COPY tools/ ./tools/
COPY milagu.manifest.example.json ./
COPY docker/entrypoint.sh /usr/local/bin/milagu-entrypoint

# Strip CRLF in case built from a Windows checkout and prepare writable runtime paths
RUN sed -i 's/\r$//' /usr/local/bin/milagu-entrypoint \
    && chmod +x /usr/local/bin/milagu-entrypoint \
    && mkdir -p /var/www/html/site/storage /var/www/html/site/uploads /var/www/html/releases \
    && chown -R www-data:www-data /var/www/html/site /var/www/html/releases

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS http://127.0.0.1/_milagu/health >/dev/null || exit 1

ENTRYPOINT ["milagu-entrypoint"]
CMD ["apache2-foreground"]
