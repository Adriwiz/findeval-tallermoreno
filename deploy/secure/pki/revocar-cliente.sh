#!/usr/bin/env bash
# Revoca el certificado de un cliente y regenera la CRL que comprueba Apache.
# Uso: ./revocar-cliente.sh <nombre>      (el mismo nombre que se dio a generar-pki.sh)
# Después: sudo docker compose restart web   (desde deploy/secure)
set -Eeuo pipefail
cd "$(dirname "$0")"
CLIENTE="${1:?Uso: $0 <nombre-cliente>}"
[[ -f "${CLIENTE}.crt" ]] || { echo "No existe ${CLIENTE}.crt"; exit 1; }
openssl ca -config ca.cnf -revoke "${CLIENTE}.crt" 2>&1 | grep -v '^Using configuration'
openssl ca -config ca.cnf -gencrl -out ca.crl 2>/dev/null
chmod 0644 ca.crl
echo "Revocado ${CLIENTE}. Certificados revocados en la CRL:"
openssl crl -in ca.crl -noout -text | grep -A1 'Serial Number' || echo "(ninguno)"
