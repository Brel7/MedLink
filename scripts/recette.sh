#!/usr/bin/env bash
# Environnement de recette MedLink (pile « comme en production » derrière le WAF, https://medlink.localhost:8443).
#   scripts/recette.sh init        certificats mkcert et secrets dans ~/.medlink/recette (jamais écrasés)
#   scripts/recette.sh construire  image de production medlink/app:recette
#   scripts/recette.sh up          démarre la pile (données de démonstration au premier démarrage)
#   scripts/recette.sh status      état des conteneurs et contrôles C1 (TLS) et C5 (ports)
#   scripts/recette.sh down        arrête la pile ; reset la supprime avec ses volumes (confirmation tapée)
# À lancer depuis WSL, à la racine du dépôt. Aucune valeur de secret n'est jamais affichée.
set -euo pipefail

RACINE="$(cd "$(dirname "$0")/.." && pwd)"
SECRETS="$HOME/.medlink/recette"
CERTS="$SECRETS/certs"
CLE_DEMO="$HOME/medlink-hors-depot/cles/sauvegarde-demo.txt"
CLE_RECETTE="$HOME/medlink-hors-depot/cles/sauvegarde-recette.txt"
ESPACE_MIN_GO=5

erreur() { echo "recette : $*" >&2; exit 1; }

verifier_espace() {
    local libre
    libre=$(df --output=avail -BG /mnt/c | tail -1 | tr -dc '0-9')
    [ "${libre:-0}" -ge "$ESPACE_MIN_GO" ] \
        || erreur "seulement ${libre} Go libres sur C: (minimum ${ESPACE_MIN_GO} Go) : libérez de la place avant de continuer."
}

# L'autorité mkcert est celle de Windows : c'est elle que Chrome et Windows reconnaissent.
autorite_windows() {
    local utilisateur
    utilisateur=$(cmd.exe /c "echo %USERNAME%" </dev/null 2>/dev/null | tr -d '\r')
    echo "/mnt/c/Users/$utilisateur/AppData/Local/mkcert"
}

verifier_mkcert() {
    command -v mkcert >/dev/null || erreur "mkcert absent de WSL. Installez-le sans sudo :
  curl -fsSL -o ~/.local/bin/mkcert https://dl.filippo.io/mkcert/latest?for=linux/amd64 && chmod +x ~/.local/bin/mkcert"
    CAROOT="$(autorite_windows)" || erreur "nom de l'utilisateur Windows introuvable (cmd.exe)."
    [ -f "$CAROOT/rootCA.pem" ] || erreur "autorité mkcert de Windows introuvable ($CAROOT). Dans un terminal Windows :
  winget install FiloSottile.mkcert
  mkcert -install"
    export CAROOT
}

# Écrit un secret seulement s'il n'existe pas encore ; la valeur ne passe jamais par l'écran.
secret() {
    local nom="$1" valeur="$2"
    if [ -s "$SECRETS/$nom" ]; then
        return 0
    fi
    (umask 077 && printf '%s' "$valeur" > "$SECRETS/$nom")
    CREES=$((CREES + 1))
}

certificat() {
    local nom="$1"; shift
    if [ -s "$CERTS/$nom.pem" ] && [ -s "$CERTS/$nom-key.pem" ]; then
        return 0
    fi
    mkcert -cert-file "$CERTS/$nom.pem" -key-file "$CERTS/$nom-key.pem" "$@" </dev/null >/dev/null 2>&1 \
        || erreur "mkcert n'a pas pu créer le certificat $nom."
    CREES=$((CREES + 1))
}

cle_publique_age() {
    if [ -f "$CLE_DEMO" ]; then
        grep -o 'age1[0-9a-z]*' "$CLE_DEMO" | head -1
        return
    fi
    if [ ! -f "$CLE_RECETTE" ]; then
        mkdir -p "$(dirname "$CLE_RECETTE")"
        (umask 077 && docker run --rm medlink/app:dev age-keygen </dev/null > "$CLE_RECETTE" 2>/dev/null) \
            || erreur "impossible de créer la paire de clés age."
    fi
    grep -o 'age1[0-9a-z]*' "$CLE_RECETTE" | head -1
}

init() {
    verifier_espace
    verifier_mkcert
    install -d -m 700 "$SECRETS" "$CERTS"
    CREES=0

    certificat medlink.localhost medlink.localhost localhost
    certificat app app
    if [ ! -s "$CERTS/rootCA.pem" ]; then
        install -m 644 "$CAROOT/rootCA.pem" "$CERTS/rootCA.pem"   # jamais rootCA-key.pem
        CREES=$((CREES + 1))
    fi

    command -v openssl >/dev/null || erreur "openssl absent de WSL (sudo apt install openssl)."
    secret app_key "base64:$(openssl rand -base64 32)"
    secret files_key "base64:$(openssl rand -base64 32)"
    secret db_password "$(openssl rand -hex 20)"
    secret s3_secret "$(openssl rand -hex 20)"
    secret minio-root-user "medlink-admin"
    secret minio-root-password "$(openssl rand -hex 20)"
    if [ ! -s "$SECRETS/backup_recipient" ]; then
        local destinataire
        destinataire=$(cle_publique_age) || exit 1
        [ -n "$destinataire" ] || erreur "clé publique age introuvable dans la paire de clés de sauvegarde."
        secret backup_recipient "$destinataire"
    fi

    chmod 700 "$SECRETS" "$CERTS"
    find "$SECRETS" -type f ! -name rootCA.pem -exec chmod 600 {} +
    if [ "$CREES" -eq 0 ]; then
        echo "Recette : rien à créer, certificats et secrets déjà en place dans $SECRETS."
    else
        echo "Recette : $CREES élément(s) créé(s) dans $SECRETS (valeurs non affichées)."
    fi
}

dc() { docker compose -p medlink-recette -f "$RACINE/compose.recette.yaml" "$@"; }

# L'image prend l'uid de l'utilisateur courant : c'est lui qui possède les secrets (600) de ~/.medlink/recette.
construire() {
    verifier_espace
    docker build --build-arg "MEDLINK_UID=$(id -u)" --build-arg "MEDLINK_GID=$(id -g)" \
        -f "$RACINE/docker/production/Dockerfile" -t medlink/app:recette "$RACINE" </dev/null
}

up() {
    [ -s "$SECRETS/app_key" ] || erreur "secrets absents : lancer d'abord scripts/recette.sh init."
    docker image inspect medlink/app:recette >/dev/null 2>&1 \
        || erreur "image medlink/app:recette absente : lancer d'abord scripts/recette.sh construire."
    # La pile de développement occupe la mémoire de WSL et les mêmes noms de services : une seule à la fois.
    local dev
    dev=$(docker ps -q --filter label=com.docker.compose.project=medlink)
    [ -z "$dev" ] || erreur "la pile de développement tourne : l'arrêter d'abord (cd $RACINE && docker compose stop)."
    # Données d'abord : la file et le planificateur lisent des tables que les migrations créent.
    dc up -d --wait --wait-timeout 600 pgsql clamav minio mailpit </dev/null
    dc run --rm minio-init </dev/null >/dev/null
    # Premier démarrage (base vide) : migrations et données de démonstration, une seule fois. Les seeders de démo
    # ne tournent qu'en APP_ENV=local, d'où ce conteneur jetable ; l'application, elle, reste en production.
    if [ -z "$(dc exec -T pgsql psql -U medlink -d medlink -Atc "SELECT to_regclass('public.migrations')" </dev/null)" ]; then
        dc run --rm --no-deps -e APP_ENV=local app php artisan migrate --force --seed </dev/null
    else
        dc run --rm --no-deps app php artisan migrate --force </dev/null
    fi
    dc up -d --wait --wait-timeout 300 </dev/null
    echo "Recette prête : https://medlink.localhost:8443"
}

status() {
    dc ps </dev/null
    python3 "$RACINE/scripts/controle-recette.py" --seulement C1,C5 </dev/null
}

reset() {
    local reponse
    echo "Supprime la base, les documents, les sauvegardes et les signatures de la recette (les secrets restent)."
    read -r -p "Taper « reset » pour confirmer : " reponse
    [ "$reponse" = "reset" ] || erreur "abandon, rien n'a été supprimé."
    dc --profile init down -v </dev/null
}

cd "$RACINE"
case "${1:-}" in
    init) init ;;
    construire) construire ;;
    up) up ;;
    down) dc --profile init down </dev/null ;;
    status) status ;;
    reset) reset ;;
    *) echo "Usage : scripts/recette.sh init | construire | up | status | down | reset" >&2; exit 2 ;;
esac
