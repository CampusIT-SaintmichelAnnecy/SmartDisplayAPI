#!/bin/bash
# Sauvegarde MySQL Smart Display : dump compresse + rotation 7 jours + copie hors du serveur
# Planifie sur le serveur par /etc/cron.d/smartdisplay-backup :
#   30 2 * * * root /opt/smartdisplay/backup/backup-mysql.sh >> /var/log/smartdisplay-backup.log 2>&1
set -euo pipefail
cd /opt/smartdisplay/infra
ROOTPW=$(sed -n 's/^MYSQL_ROOT_PASSWORD=//p' .env)
D=/opt/smartdisplay/backups
F=$D/smartdisplay_$(date +%F_%H%M).sql.gz
docker exec -e MYSQL_PWD="$ROOTPW" smartdisplay-mysql mysqldump -uroot --single-transaction --routines --triggers --events smart_display | gzip > "$F.tmp"
mv "$F.tmp" "$F"; chmod 600 "$F"
find "$D" -name 'smartdisplay_*.sql.gz' -mtime +7 -delete
echo "$(date -Is) OK $F $(stat -c%s "$F") octets"
# Copie hors du serveur (Azure Blob Storage) : jeton en ecriture seule, il ne permet ni de lire ni d'effacer
O=/opt/smartdisplay/secrets/backup-offsite.env
if [ -f "$O" ]; then
  . "$O"   # definit OFFSITE_URL (https://<compte>.blob.core.windows.net/<conteneur>) et OFFSITE_SAS
  code=$(curl -s -o /dev/null -w '%{http_code}' -X PUT -H "x-ms-blob-type: BlockBlob" --data-binary @"$F" "$OFFSITE_URL/$(basename "$F")?$OFFSITE_SAS" || true)
  [ "$code" = 201 ] && echo "$(date -Is) OK copie hors serveur $(basename "$F")" || echo "$(date -Is) ECHEC copie hors serveur (HTTP $code)"
fi
