# Image de développement MedLink : PHP 8.4 (serversideup) + Node 22 (requis par Wayfinder/Vite).
FROM node:22-bookworm-slim AS node

FROM serversideup/php:8.4-cli
USER root
RUN install-php-extensions intl pcov
# Sauvegardes (SEC-11) : pg_dump et pg_restore de la même version majeure que le serveur (dépôt PGDG),
# age pour chiffrer avec la clé publique du DSI.
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl age \
    && install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && . /etc/os-release \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${VERSION_CODENAME}-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client-18 \
    && rm -rf /var/lib/apt/lists/*
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
USER www-data
