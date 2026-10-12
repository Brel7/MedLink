#!/bin/sh
# Démarrage de l'image de production (environnement de recette, SEC-07) : les clés et mots de passe viennent des
# secrets Docker (/run/secrets), jamais d'un fichier .env ni de l'image. Un secret absent ou vide arrête le conteneur.
set -eu

charger() {
    variable="$1"
    fichier="/run/secrets/$2"
    if [ ! -f "$fichier" ] || [ -z "$(tr -d '[:space:]' < "$fichier")" ]; then
        echo "Recette non démarrée : secret $2 absent ou vide. Lancer scripts/recette.sh init." >&2
        exit 1
    fi
    valeur=$(cat "$fichier")
    export "$variable=$valeur"
}

charger APP_KEY app_key
charger MEDLINK_FILES_KEY files_key
charger DB_PASSWORD db_password
charger BACKUP_S3_SECRET s3_secret
charger MEDLINK_BACKUP_RECIPIENT backup_recipient
unset valeur

exec docker-php-serversideup-entrypoint "$@"
