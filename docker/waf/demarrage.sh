#!/bin/sh
# Démarrage du WAF de recette (SEC-07). Docker Compose ignore uid et mode des secrets lus depuis un fichier : le
# certificat et sa clé (600, propriétaire de l'hôte) sont copiés en root dans un tmpfs réservé à nginx, puis le
# conteneur rend la main à nginx, comme le fait l'image PostgreSQL. Un secret absent ou vide arrête le WAF.
set -eu

TLS=/run/medlink-tls
for secret in cert_facade cle_facade autorite; do
    if [ ! -f "/run/secrets/$secret" ] || [ -z "$(tr -d '[:space:]' < "/run/secrets/$secret")" ]; then
        echo "WAF non démarré : secret $secret absent ou vide. Lancer scripts/recette.sh init." >&2
        exit 1
    fi
    cp "/run/secrets/$secret" "$TLS/$secret"
done
chown -R nginx:nginx "$TLS"
chmod 700 "$TLS"
chmod 600 "$TLS"/*
# Les journaux de Nginx et l'audit de ModSecurity vont sur /dev/stdout et /dev/stderr, tubes créés par Docker au nom
# de root : nginx doit pouvoir les rouvrir après le changement d'utilisateur.
chown nginx /proc/self/fd/1 /proc/self/fd/2

exec setpriv --reuid=nginx --regid=nginx --init-groups /docker-entrypoint.sh "$@"
