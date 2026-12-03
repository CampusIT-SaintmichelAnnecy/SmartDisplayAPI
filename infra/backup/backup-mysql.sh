#!/bin/bash
# Sauvegarde MySQL Smart Display : dump compresse + rotation 7 jours
# Planifie sur le serveur par /etc/cron.d/smartdisplay-backup :
#   30 2 * * * root /opt/smartdisplay/backup/backup-mysql.sh >> /var/log/smartdisplay-backup.log 2>&1
set -euo pipefail
cd /opt/smartdisplay/infra
ROOTPW=$(sed -n 's/^MYSQL_ROOT_PASSWORD=//p' .env)
D=/opt/smartdisplay/backups
F=$D/smartdisplay_$(date +%F_%H%M).sql.gz
docker exec -e MYSQL_PWD="$ROOTPW" smartdisplay-mysql mysqldump -uroot --single-transaction --routines --triggers --events smartdisplay | gzip > "$F.tmp"
mv "$F.tmp" "$F"; chmod 600 "$F"
find "$D" -name 'smartdisplay_*.sql.gz' -mtime +7 -delete
echo "$(date -Is) OK $F $(stat -c%s "$F") octets"
