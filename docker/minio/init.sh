#!/bin/sh
# Initialisation du stockage hors site (SEC-11), relancée sans effet de bord à chaque démarrage :
#  - compartiment versionné : un objet réécrit garde sa version précédente ;
#  - cycle de vie de 35 jours (7 quotidiennes + 4 hebdomadaires, appliqué par MinIO, pas par l'application) ;
#  - compte applicatif limité au dépôt et à la relecture : il ne peut ni supprimer ni changer les règles.
set -eu

until mc alias set medlink http://minio:9000 "$MINIO_ROOT_USER" "$MINIO_ROOT_PASSWORD" >/dev/null 2>&1; do
    sleep 1
done

mc mb --ignore-existing "medlink/$BACKUP_S3_BUCKET"
mc version enable "medlink/$BACKUP_S3_BUCKET"
mc ilm rule ls "medlink/$BACKUP_S3_BUCKET" 2>/dev/null | grep -q "35" \
    || mc ilm rule add --expire-days 35 --noncurrent-expire-days 35 "medlink/$BACKUP_S3_BUCKET"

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
