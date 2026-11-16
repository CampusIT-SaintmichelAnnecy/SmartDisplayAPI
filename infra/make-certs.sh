#!/usr/bin/env bash
# Génère une CA et le certificat du broker.
# Usage : ./make-certs.sh broker.lycee.local [IP_du_serveur]
# Les fichiers sont créés dans ./mosquitto/certs (JAMAIS dans Git, sauf ca.crt).
set -euo pipefail

NAME="${1:?Usage: $0 <nom_du_broker> [ip]}"
IP="${2:-}"
DIR="./mosquitto/certs"
mkdir -p "$DIR"

SAN="DNS:${NAME},DNS:mosquitto,DNS:localhost,IP:127.0.0.1"
[ -n "$IP" ] && SAN="${SAN},IP:${IP}"

# 1. CA (une seule fois : si ca.key existe déjà, on la garde)
if [ ! -f "$DIR/ca.key" ]; then
  openssl genrsa -out "$DIR/ca.key" 4096
  openssl req -new -x509 -days 365 -key "$DIR/ca.key" -out "$DIR/ca.crt" -subj "/CN=SmartDisplay-CA"
fi

# 2. Certificat du broker, signé par la CA
openssl genrsa -out "$DIR/server.key" 2048
openssl req -new -key "$DIR/server.key" -out "$DIR/server.csr" -subj "/CN=${NAME}" -addext "subjectAltName=${SAN}"
echo "subjectAltName=${SAN}" > "$DIR/server.ext"
openssl x509 -req -in "$DIR/server.csr" -CA "$DIR/ca.crt" -CAkey "$DIR/ca.key" -CAcreateserial \
  -out "$DIR/server.crt" -days 365 -extfile "$DIR/server.ext"

# 3. Droits : le conteneur Mosquitto tourne avec l'utilisateur 1883
chmod 600 "$DIR/ca.key"
chown 1883:1883 "$DIR/server.key" 2>/dev/null || echo "(lance avec sudo pour chown server.key en 1883:1883)"
chmod 640 "$DIR/server.key"

openssl verify -CAfile "$DIR/ca.crt" "$DIR/server.crt"
echo "ca.crt est public : à distribuer aux clients. ca.key et server.key restent secrets."
