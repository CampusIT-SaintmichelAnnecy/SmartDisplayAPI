#!/bin/bash
# Etat de la stack Smart Display : conteneurs, MySQL, MQTT (aller-retour TLS + ACL), HTTPS
cd /opt/smartdisplay/infra
S=/opt/smartdisplay/secrets/mqtt-passwords.txt; R=0
ok(){ echo "OK    $*"; }; ko(){ echo "ECHEC $*"; R=1; }
for c in smartdisplay-mysql smartdisplay-mosquitto smartdisplay-api smartdisplay-caddy; do
  st=$(docker inspect -f '{{.State.Status}}{{if .State.Health}}/{{.State.Health.Status}}{{end}}' $c 2>/dev/null || echo absent)
  case "$st" in running|running/healthy) ok "$c ($st)";; *) ko "$c ($st)";; esac
done
RP=$(sed -n 's/^MYSQL_ROOT_PASSWORD=//p' .env)
docker exec -e MYSQL_PWD="$RP" smartdisplay-mysql mysqladmin -uroot ping >/dev/null 2>&1 && ok "MySQL repond" || ko "MySQL ne repond pas"
W=$(sed -n 's/^worker=//p' $S); C=$(sed -n 's/^capteurs-f101=//p' $S)
N="--network infra_backend -v $PWD/mosquitto/certs:/certs:ro eclipse-mosquitto:2"
M="check-$(date +%s)"
( docker run --rm $N mosquitto_sub -h mosquitto -p 8883 --cafile /certs/ca.crt -u worker -P "$W" -t sensors/f101/check -C 1 -W 12 > /tmp/chk.out 2>&1 & )
sleep 4
docker run --rm $N mosquitto_pub -h mosquitto -p 8883 --cafile /certs/ca.crt -u capteurs-f101 -P "$C" -q 1 -t sensors/f101/check -m "$M" >/dev/null 2>&1
sleep 3
grep -q "$M" /tmp/chk.out && ok "MQTT TLS : capteurs-f101 -> worker" || ko "MQTT TLS : message non recu"
code=$(curl -s -o /dev/null -w '%{http_code}' https://smartdisplay-houda.denmarkeast.cloudapp.azure.com/mqtt-ca.crt)
[ "$code" = 200 ] && ok "HTTPS (Let's Encrypt) : $code" || ko "HTTPS : $code"
exit $R
