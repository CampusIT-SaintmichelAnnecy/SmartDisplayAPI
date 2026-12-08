#!/bin/bash
# Deploiement continu Smart Display (serveur Azure)
# Toutes les 5 min (cron) : si main a bouge sur GitHub, met a jour infra/ et relance la stack.
# Acces au depot en lecture seule (deploy key), aucun port entrant, aucun secret Azure dans GitHub.
set -euo pipefail
B=/opt/smartdisplay; R=$B/repo; I=$B/infra; D=$B/deploy
exec 9>$D/.lock; flock -n 9 || exit 0
export GIT_SSH_COMMAND="ssh -i $D/id_ed25519 -o UserKnownHostsFile=$D/known_hosts -o IdentitiesOnly=yes"
log(){ echo "$(date -Is) $*"; }
[ -d $R/.git ] || git clone -q --branch main git@github.com:CampusIT-SaintmichelAnnecy/SmartDisplayAPI.git $R
cd $R && git fetch -q origin main
NEW=$(git rev-parse origin/main); OLD=$(cat $D/deployed 2>/dev/null || echo aucun)
if [ "$NEW" = "$OLD" ] && [ "${1:-}" != "--force" ]; then exit 0; fi
git checkout -q --force "$NEW"
h(){ (cd $I && find mosquitto/config caddy -type f ! -name passwd 2>/dev/null | sort | xargs -r cat | sha256sum); }
BEFORE=$(h)
# Les secrets et les certificats du serveur ne viennent jamais du depot
rsync -a --exclude .env --exclude mosquitto/config/passwd --exclude mosquitto/certs/ --exclude backup/ $R/infra/ $I/
[ -f $I/docker-compose.azure.yml ] && cp $I/docker-compose.azure.yml $I/docker-compose.override.yml
[ -d $R/infra/backup ] && cp $R/infra/backup/*.sh $B/backup/ && chmod 700 $B/backup/*.sh
chown 1883:1883 $I/mosquitto/config/acl $I/mosquitto/config/passwd; chmod 640 $I/mosquitto/config/acl $I/mosquitto/config/passwd
cd $I
if ! docker compose config -q; then log "ECHEC $NEW : docker-compose invalide, rien n'est relance"; exit 1; fi
docker compose up -d --remove-orphans >/dev/null 2>&1
[ "$BEFORE" != "$(h)" ] && docker compose restart mosquitto caddy >/dev/null 2>&1 || true
echo "$NEW" > $D/deployed
log "OK deploye ${NEW:0:7} (avant : ${OLD:0:7}) $(cd $R && git log -1 --format='%s' | cut -c1-60)"
