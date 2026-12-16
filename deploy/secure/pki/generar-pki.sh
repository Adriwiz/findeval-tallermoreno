#!/usr/bin/env bash
# Genera la CA de administración, el certificado del panel y un certificado de cliente.
# Uso:   ./generar-pki.sh [nombre-cliente]      (por defecto: admin)
# Salida: en este mismo directorio. Las claves (*.key) y los .p12 NO se versionan (.gitignore).
#   ca.crt / ca.key        CA propia "Taller Moreno Admin CA" (ca.key: guárdala fuera de la VM)
#   server.crt / server.key certificado TLS del panel (IP 192.168.57.10)
#   <cliente>.p12          certificado de cliente para importar en el navegador del puesto de gestión
set -Eeuo pipefail
cd "$(dirname "$0")"
umask 077

CLIENTE="${1:-admin}"
PANEL_IP="${PANEL_IP:-192.168.57.10}"
PANEL_DNS="${PANEL_DNS:-panel.tallermoreno.lab}"

if [[ ! -f ca.key ]]; then
    # Base de datos mínima de la CA para poder revocar certificados (CRL)
    cat > ca.cnf <<'CNF'
[ ca ]
default_ca = tm_ca
[ tm_ca ]
database         = index.txt
crlnumber        = crlnumber
certificate      = ca.crt
private_key      = ca.key
default_md       = sha256
default_crl_days = 365
CNF
    : > index.txt
    echo 1000 > crlnumber
    openssl req -x509 -newkey rsa:3072 -sha256 -days 730 -nodes \
        -keyout ca.key -out ca.crt -subj "/O=Taller Moreno/CN=Taller Moreno Admin CA" \
        -addext "basicConstraints=critical,CA:TRUE,pathlen:0" \
        -addext "keyUsage=critical,keyCertSign,cRLSign"
fi

if [[ ! -f server.key ]]; then
    openssl req -newkey rsa:3072 -nodes -keyout server.key -out server.csr \
        -subj "/O=Taller Moreno/CN=${PANEL_DNS}"
    openssl x509 -req -in server.csr -CA ca.crt -CAkey ca.key -CAcreateserial \
        -days 365 -sha256 -out server.crt \
        -extfile <(printf 'subjectAltName=IP:%s,DNS:%s\nextendedKeyUsage=serverAuth\nkeyUsage=critical,digitalSignature,keyEncipherment\n' "$PANEL_IP" "$PANEL_DNS")
    rm -f server.csr
fi

openssl req -newkey rsa:3072 -nodes -keyout "${CLIENTE}.key" -out "${CLIENTE}.csr" \
    -subj "/O=Taller Moreno/CN=${CLIENTE}"
openssl x509 -req -in "${CLIENTE}.csr" -CA ca.crt -CAkey ca.key -CAcreateserial \
    -days 180 -sha256 -out "${CLIENTE}.crt" \
    -extfile <(printf 'extendedKeyUsage=clientAuth\nkeyUsage=critical,digitalSignature\n')
rm -f "${CLIENTE}.csr"

# .p12 para el navegador. Pide una contraseña para protegerlo
# (o la toma de la variable P12_PASS, sin que quede en el historial).
P12_OPTS=()
[[ -n "${P12_PASS:-}" ]] && P12_OPTS=(-passout env:P12_PASS)
openssl pkcs12 -export -inkey "${CLIENTE}.key" -in "${CLIENTE}.crt" -certfile ca.crt \
    -name "Taller Moreno - ${CLIENTE}" -out "${CLIENTE}.p12" "${P12_OPTS[@]}"

# Lista de revocación (CRL). Apache la exige: sin ella no arranca el panel.
# Para revocar un cliente:  ./revocar-cliente.sh <nombre>
openssl ca -config ca.cnf -gencrl -out ca.crl 2>/dev/null

# Apache (root en el contenedor) lee estos ficheros al arrancar
chmod 0644 ca.crt server.crt ca.crl
chmod 0600 server.key

echo "Listo: ca.crt, server.crt, server.key y ${CLIENTE}.p12"
echo "Importa ${CLIENTE}.p12 en el navegador del puesto de gestión y ca.crt como autoridad de confianza."
