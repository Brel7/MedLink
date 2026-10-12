# Image de production MedLink (environnement de recette, SEC-07) : PHP-FPM et Nginx (serversideup), code et assets
# compilés, sans Node, sans outils de développement ni secrets. Les clés arrivent au démarrage par /run/secrets.

# Étape de construction : l'image de développement a déjà PHP 8.4 et Node 22.
FROM medlink/app:dev AS construction
USER root
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
USER www-data
# Clé jetable, le temps de la construction : Artisan démarre l'application pour générer les routes du front.
# storage/ est exclu du contexte (.dockerignore) : ses dossiers sont recréés avant le premier appel à Artisan.
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" \
    && composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
    && php artisan wayfinder:generate --with-form \
    && npm ci --no-audit --no-fund \
    && npm run build \
    && rm -rf node_modules tests

FROM serversideup/php:8.4-fpm-nginx
USER root
# intl pour l'application ; pg_dump 18 et age pour les sauvegardes chiffrées (SEC-11), comme l'image de développement.
RUN install-php-extensions intl \
    && apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl age \
    && install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && . /etc/os-release \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${VERSION_CODENAME}-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client-18 \
    && rm -rf /var/lib/apt/lists/*
# Docker Compose ignore uid et mode des secrets lus depuis un fichier : www-data prend l'uid du propriétaire des
# fichiers de ~/.medlink/recette (600), seul moyen de les lire sans les ouvrir aux autres comptes de l'hôte.
ARG MEDLINK_UID=1000
ARG MEDLINK_GID=1000
RUN docker-php-serversideup-set-id www-data "${MEDLINK_UID}:${MEDLINK_GID}" \
    && docker-php-serversideup-set-file-permissions --owner "${MEDLINK_UID}:${MEDLINK_GID}" --service fpm-nginx
COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-medlink.ini
COPY --chmod=755 docker/production/secrets.sh /usr/local/bin/medlink-secrets
COPY --from=construction --chown=www-data:www-data /var/www/html /var/www/html
RUN rm -rf /var/www/html/docker

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning \
    SSL_MODE=full \
    PHP_OPCACHE_ENABLE=1 \
    PHP_UPLOAD_MAX_FILE_SIZE=10M \
    PHP_POST_MAX_SIZE=12M \
    NGINX_CLIENT_MAX_BODY_SIZE=12M \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=false

USER www-data
ENTRYPOINT ["medlink-secrets"]
CMD ["/init"]
