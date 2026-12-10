#!/bin/bash
# Test de restauration : remonte la derniere sauvegarde dans une base temporaire et compare les tables
set -euo pipefail
cd /opt/smartdisplay/infra
ROOTPW=$(sed -n 's/^MYSQL_ROOT_PASSWORD=//p' .env)
M="docker exec -i -e MYSQL_PWD=$ROOTPW smartdisplay-mysql mysql -uroot -N -B"
L=$(ls -1t /opt/smartdisplay/backups/smartdisplay_*.sql.gz | head -1)
echo "Sauvegarde testee : $L"
$M -e "DROP DATABASE IF EXISTS restore_test; CREATE DATABASE restore_test"
gunzip -c "$L" | $M restore_test
for t in $($M -e "SELECT table_name FROM information_schema.tables WHERE table_schema='smart_display' AND table_type='BASE TABLE' ORDER BY 1"); do
  a=$($M -e "SELECT COUNT(*) FROM smart_display.\`$t\`"); b=$($M -e "SELECT COUNT(*) FROM restore_test.\`$t\`")
  [ "$a" = "$b" ] && echo "OK   $t : $a lignes" || { echo "ECART $t : $a vs $b"; R=1; }
done
$M -e "DROP DATABASE restore_test"
[ -z "${R:-}" ] && echo "RESTAURATION VALIDEE" || { echo "RESTAURATION EN ECHEC"; exit 1; }
