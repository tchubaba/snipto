FROM php:8.6-cli@sha256:9bc69093cdff73d2dcf12bc34f4c308b8496a27dc3e6a4d0c332877289c6bf13

USER root

# Arguments defined in docker-compose.yml
# Defaults provided for standalone/CI builds
ARG user=snipto
ARG uid=1000
ARG APP_ENV=production

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    libzip-dev \
    libicu-dev \
    gnupg \
    procps \
    autoconf \
    g++ \
    make

# Clear cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip intl

# Install Xdebug if in local environment. The official PHP 8.6 images removed the
# pecl binary, and docker-php-ext-install only builds bundled extensions, so we
# build from a release tarball directly. PHP 8.6 needs the 3.6 line (3.5.x rejects
# >=8.6 in configure) and PECL lists no 8.6-capable stable yet, so the 3.6.0alpha1
# tag is pinned here and should move back to PECL stable once 3.6 ships.
RUN if [ "$APP_ENV" = "local" ]; then \
    XDEBUG_VER=3.6.0alpha1 && \
    curl -fsSL -o /tmp/xdebug.tgz "https://github.com/xdebug/xdebug/archive/refs/tags/${XDEBUG_VER}.tar.gz" && \
    mkdir -p /tmp/xdebug && tar xzf /tmp/xdebug.tgz -C /tmp/xdebug --strip-components=1 && \
    cd /tmp/xdebug && phpize && ./configure --enable-xdebug && make -j"$(nproc)" && make install && \
    docker-php-ext-enable xdebug && \
    rm -rf /tmp/xdebug /tmp/xdebug.tgz; \
fi

# Ensure PHP parses environment variables (fixes missing env vars in php artisan serve)
RUN echo 'variables_order = "EGPCS"' > /usr/local/etc/php/conf.d/docker-php-env.ini

# Belt-and-braces alongside nginx's fastcgi_hide_header: no X-Powered-By header
# (pentest Info: fingerprinting surface).
RUN echo 'expose_php = Off' > /usr/local/etc/php/conf.d/expose-php.ini

# File mode: a 50 MiB upload held as string + PDO parameter copies peaks near
# 150 MB; PHP's 128M default memory_limit cannot hold it.
# post_max_size must also clear the 50 MiB file uploads: Laravel's global
# ValidatePostSize middleware rejects ANY request body over post_max_size
# (PostTooLargeException) before routing ever sees the PUT. 128M keeps
# nginx's per-location 64M cap the first line of defense in prod.
RUN { echo 'memory_limit = 384M'; echo 'post_max_size = 128M'; } > /usr/local/etc/php/conf.d/memory-limit.ini

# PHP2Shell follow-up (Oct 23 2026 PoC family): no session-upload-progress
# feature in Snipto; dead surface, disabled per PHP guidance. Also guards the
# Docker Hub image (php -S serves it).
RUN echo 'session.upload_progress.enabled = 0' > /usr/local/etc/php/conf.d/harden-session.ini

# Install Node.js (needed for building assets). Node 24 LTS bundles npm 11,
# which is what enforces the min-release-age supply-chain cooldown in .npmrc
# (npm 10 parses the key but ignores it). Node 20 is EOL.
RUN mkdir -p /etc/apt/keyrings \
    && curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor -o /etc/apt/keyrings/nodesource.gpg \
    && echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_24.x nodistro main" | tee /etc/apt/sources.list.d/nodesource.list \
    && apt-get update \
    && apt-get install -y nodejs

# Get Composer. 2.11.2 is the first release that can enforce the
# config.policy.cooldown supply-chain period; 2.10.2 and older parse and print
# the setting but ignore it during dependency resolution. composer:latest is
# currently pinned at 2.10.2 upstream, so the tag is set explicitly.
COPY --from=composer:2.11.2@sha256:50ea4d33fdcde1adb0f045547295faa1548b33872e5f789dae5b02ce2fb5de93 /usr/bin/composer /usr/bin/composer

# Create system user to run Composer and Artisan Commands
# Robust check to prevent build failure if UID exists
RUN if [ "$uid" != "0" ]; then \
    if getent passwd "$uid" > /dev/null; then \
        existing_user=$(getent passwd "$uid" | cut -d: -f1); \
        if [ "$existing_user" != "$user" ]; then \
            userdel -f "$existing_user"; \
        fi; \
    fi; \
    if ! getent passwd "$user" > /dev/null; then \
        useradd -G sudo,www-data -u "$uid" -d /home/"$user" "$user"; \
    fi; \
fi

RUN mkdir -p /home/$user/.composer && \
    chown -R $user:$user /home/$user

# Pre-create /data so a mounted named volume inherits $user ownership.
# Without this, Docker creates the mountpoint as root:root and SQLite init fails.
RUN mkdir -p /data && chown $user:$user /data

# Set working directory
WORKDIR /var/www/html

# Copy project files and set ownership
COPY --chown=$user:$user . .

# Install dependencies and build assets based on APP_ENV.
# Production (incl. Docker Hub image): bake deps + built assets into the image for fast startup.
# Local (development): skip — the bind mount hides image contents; entrypoint handles install on boot.
USER $user
RUN if [ "$APP_ENV" = "local" ]; then \
        echo "Local/development build — deferring composer install and asset build to entrypoint."; \
    else \
        composer install --no-dev --optimize-autoloader --no-interaction \
        && npm ci \
        && npm run build \
        && rm -rf node_modules \
        && touch vendor/.snipto-baked; \
    fi

# Copy entrypoint script and make it executable
USER root
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

USER $user

ENTRYPOINT ["entrypoint.sh"]
