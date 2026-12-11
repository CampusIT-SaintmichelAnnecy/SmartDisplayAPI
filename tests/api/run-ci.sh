#!/bin/sh
# Tests d'integration de l'API : MySQL neuf + migrations/seeds de la base + API, puis collection Newman.
# Lance par la CI (job "Tests API"). En local : sh tests/api/run-ci.sh (Docker requis).
# Aucun mot de passe fixe : tout est genere a chaque lancement et detruit a la fin.
set -eu
cd "$(dirname "$0")/../.."

NET=sd-ci
ROOT_PW=$(openssl rand -hex 16)
ADMIN_PW=$(openssl rand -hex 16)
JWT=$(openssl rand -hex 32)

cleanup() {
    docker rm -f sd-ci-api sd-ci-mysql >/dev/null 2>&1 || true
    docker network rm "$NET" >/dev/null 2>&1 || true
}
trap cleanup EXIT
cleanup

docker network create "$NET" >/dev/null
docker run -d --name sd-ci-mysql --network "$NET" \
    -e MYSQL_ROOT_PASSWORD="$ROOT_PW" -e MYSQL_DATABASE=smart_display mysql:8.4 >/dev/null

echo "== Construction de l'image de l'API"
docker build -q -t smartdisplay-api:ci . >/dev/null

echo "== Attente de MySQL"
i=0
until docker logs sd-ci-mysql 2>&1 | grep -q "port: 3306  MySQL Community Server"; do
    i=$((i + 1))
    if [ "$i" -gt 90 ]; then docker logs sd-ci-mysql 2>&1 | tail -20; exit 1; fi
    sleep 2
done

echo "== Migrations et seeds (Role, Reference, Demo)"
docker run --rm --network "$NET" -v "$PWD/database:/app" -w /app \
    -e DB_HOST=sd-ci-mysql -e DB_NAME=smart_display -e DB_USER=root -e DB_PASS="$ROOT_PW" \
    -e DEMO_ADMIN_PASSWORD="$ADMIN_PW" -e DEMO_DAYS=1 \
    composer:2 sh -c 'docker-php-ext-install pdo_mysql >/dev/null 2>&1 \
        && composer install --no-interaction --quiet \
        && vendor/bin/phinx migrate -e development | tail -1 \
        && vendor/bin/phinx seed:run -e development -s RoleSeeder -s ReferenceSeeder -s DemoSeeder | tail -1'

echo "== Demarrage de l'API"
docker run -d --name sd-ci-api --network "$NET" \
    -e DB_HOST=sd-ci-mysql -e DB_PORT=3306 -e DB_NAME=smart_display \
    -e DB_USER=root -e DB_PASSWORD="$ROOT_PW" -e JWT_SECRET="$JWT" \
    smartdisplay-api:ci >/dev/null
i=0
until [ "$(docker run --rm --network "$NET" curlimages/curl:8.11.1 -s -o /dev/null -w '%{http_code}' http://sd-ci-api/api/zones)" = "401" ]; do
    i=$((i + 1))
    if [ "$i" -gt 30 ]; then docker logs sd-ci-api 2>&1 | tail -20; exit 1; fi
    sleep 2
done

echo "== Collection Newman"
docker run --rm --network "$NET" -v "$PWD/tests/api:/etc/newman" postman/newman:6-alpine \
    run smartdisplay.postman_collection.json \
    --env-var baseUrl=http://sd-ci-api \
    --env-var adminEmail=admin@smartdisplay.local \
    --env-var adminPassword="$ADMIN_PW"
