# syntax=docker/dockerfile:1
# Image unique de la boutique : la même en local et en production (voir README.md).
#   application : PHP-FPM + le code (services app, worker, taches)
#   web         : Caddy (HTTPS automatique) + les fichiers publics

ARG PHP_VERSION=8.4

# ── Socle : PHP et ses extensions, outils de sauvegarde ─────────────────────────────────────
FROM php:${PHP_VERSION}-fpm-bookworm AS socle
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl gd zip opcache bcmath \
 && apt-get update \
 && apt-get install -y --no-install-recommends mariadb-client age rclone ca-certificates \
 && rm -rf /var/lib/apt/lists/*
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-perline.ini
COPY docker/php/zz-perline.conf /usr/local/etc/php-fpm.d/zz-perline.conf
WORKDIR /app

# ── Styles : Tailwind recompilé à partir des gabarits (le fichier suivi par Git est ainsi toujours à jour) ─
FROM node:22-alpine AS styles
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY tailwind.config.js ./
COPY assets ./assets
COPY templates ./templates
COPY public/js ./public/js
COPY src ./src
RUN node node_modules/tailwindcss/lib/cli.js -c tailwind.config.js -i assets/tailwind.css -o public/css/tailwind.css --minify

# ── Construction : dépendances PHP (sans les outils de développement) ──────────────────────
FROM socle AS construction
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction
COPY . .
COPY --from=styles /app/public/css/tailwind.css public/css/tailwind.css
# Variables factices, seulement pour construire : les vraies viennent du fichier .env du serveur
RUN echo "# Configuration fournie par Docker Compose (voir .env.example)" > .env \
 && composer dump-autoload --classmap-authoritative --no-dev \
 && APP_ENV=prod APP_DEBUG=0 APP_SECRET=construction DATABASE_URL="mysql://x:x@localhost:3306/x?serverVersion=8.4.0" \
    MAILER_DSN=null://null MESSENGER_TRANSPORT_DSN=sync:// LOCK_DSN=flock STRIPE_PUBLIC_KEY=x STRIPE_SECRET_KEY=x \
    php bin/console assets:install public --no-interaction \
 && rm -rf var/cache var/log

# ── Application (PHP-FPM) ───────────────────────────────────────────────────────────────────
FROM socle AS application
COPY --from=construction /app /app
COPY docker/php/entrypoint.sh /usr/local/bin/demarrer
# Tout tourne sous l'utilisateur www-data (jamais root) : aucun fichier créé à la main ne peut devenir illisible
# pour le site. Les dossiers des volumes existent dans l'image avec ce propriétaire : un volume neuf en hérite.
RUN chmod +x /usr/local/bin/demarrer bin/console \
 && mkdir -p var/cache var/log var/factures var/sauvegardes var/verrous \
             public/uploads/produits public/uploads/boxs public/uploads/accueil public/uploads/avatars \
 && chown -R www-data:www-data var public/uploads
USER www-data
ENTRYPOINT ["demarrer"]
CMD ["php-fpm"]

# ── Serveur web (Caddy) ─────────────────────────────────────────────────────────────────────
FROM caddy:2-alpine AS web
COPY --from=construction /app/public /app/public
COPY docker/caddy/Caddyfile /etc/caddy/Caddyfile
