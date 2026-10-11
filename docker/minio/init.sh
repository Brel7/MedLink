#!/bin/sh
# Initialisation du stockage hors site (SEC-11), relancée sans effet de bord à chaque démarrage :
#  - compartiment versionné : un objet réécrit garde sa version précédente ;
#  - cycle de vie appliqué par MinIO, pas par l'application : chaque version est gardée 35 jours, et les objets
#    des tests (préfixe tests/) un jour, ce qui évite aux tests tout identifiant administrateur ;
#  - compte applicatif limité au dépôt et à la relecture : il ne peut ni supprimer ni changer les règles.
# Les identifiants administrateur viennent des secrets Docker Compose (/run/secrets), jamais du .env.
set -eu

secret() {
    if [ ! -f "/run/secrets/$1" ] || [ -z "$(tr -d '[:space:]' < "/run/secrets/$1")" ]; then
        echo "Secret $1 absent ou vide. Créer le fichier ~/.medlink/$1 sur l'hôte" \
            "(si Docker a créé un dossier à sa place, le supprimer d'abord), voir README." >&2
        exit 1
    fi
    cat "/run/secrets/$1"
}

administrateur=$(secret minio-root-user)
mot_de_passe=$(secret minio-root-password)

# Un premier démarrage de MinIO peut prendre près d'une minute : on attend au plus trois minutes.
limite=$(($(date +%s) + 180))
until mc alias set medlink http://minio:9000 "$administrateur" "$mot_de_passe" >/dev/null 2>&1; do
    if [ "$(date +%s)" -ge "$limite" ]; then
        echo "MinIO injoignable, ou identifiants administrateur refusés (fichiers ~/.medlink/minio-root-*)." >&2
        exit 1
    fi
    sleep 1
done

mc mb --ignore-existing "medlink/$BACKUP_S3_BUCKET"
mc version enable "medlink/$BACKUP_S3_BUCKET"

# Configuration complète remplacée à chaque lancement (identifiants de règle fixes) : ni test d'existence,
# ni règle en double. L'image de mc n'a pas grep.
mc ilm rule import "medlink/$BACKUP_S3_BUCKET" <<'EOF'
{
  "Rules": [
    {
      "ID": "sauvegardes-35-jours",
      "Status": "Enabled",
      "Expiration": { "Days": 35 },
      "NoncurrentVersionExpiration": { "NoncurrentDays": 35 }
    },
    {
      "ID": "tests-1-jour",
      "Status": "Enabled",
      "Filter": { "Prefix": "tests/" },
      "Expiration": { "Days": 1 },
      "NoncurrentVersionExpiration": { "NoncurrentDays": 1 }
    }
  ]
}
EOF

cat > /tmp/medlink-sauvegardes.json <<EOF
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": ["s3:PutObject", "s3:GetObject"],
      "Resource": ["arn:aws:s3:::${BACKUP_S3_BUCKET}/*"]
    },
    {
      "Effect": "Allow",
      "Action": ["s3:ListBucket", "s3:GetBucketLocation"],
      "Resource": ["arn:aws:s3:::${BACKUP_S3_BUCKET}"]
    }
  ]
}
EOF

mc admin policy create medlink medlink-sauvegardes /tmp/medlink-sauvegardes.json
mc admin user add medlink "$BACKUP_S3_KEY" "$BACKUP_S3_SECRET"
mc admin policy attach medlink medlink-sauvegardes --user "$BACKUP_S3_KEY" 2>/dev/null || true
echo "MinIO prêt : compartiment $BACKUP_S3_BUCKET, compte $BACKUP_S3_KEY sans droit de suppression."
