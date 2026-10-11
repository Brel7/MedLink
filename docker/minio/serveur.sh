#!/bin/sh
# Démarrage de MinIO (SEC-11). Les identifiants administrateur viennent des secrets Docker Compose
# (/run/secrets, fichiers ~/.medlink/minio-root-user et ~/.medlink/minio-root-password de l'hôte), jamais du .env.
# MinIO ignore un secret absent ou vide et démarre alors avec minioadmin:minioadmin, connu de tous : on refuse.
set -eu

for secret in minio-root-user minio-root-password; do
    if [ ! -f "/run/secrets/$secret" ] || [ -z "$(tr -d '[:space:]' < "/run/secrets/$secret")" ]; then
        echo "MinIO non démarré : secret $secret absent ou vide. Créer le fichier ~/.medlink/$secret sur l'hôte" \
            "(si Docker a créé un dossier à sa place, le supprimer d'abord), voir README." >&2
        exit 1
    fi
done

exec /usr/bin/docker-entrypoint.sh "$@"
