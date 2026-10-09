# Image de développement MedLink : PHP 8.4 (serversideup) + Node 22 (requis par Wayfinder/Vite).
FROM node:22-bookworm-slim AS node

FROM serversideup/php:8.4-cli
USER root
RUN install-php-extensions intl pcov
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
USER www-data
