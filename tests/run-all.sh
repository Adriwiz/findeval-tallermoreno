#!/usr/bin/env bash
set -Eeuo pipefail

ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

echo "======================================"
echo " TALLER MORENO - SUITE COMPLETA"
echo "======================================"

echo
echo "===== 1. PRUEBAS UNITARIAS ====="

sudo docker run --rm \
  --network none \
  --user "$(id -u):$(id -g)" \
  -v "$ROOT_DIR":/app \
  -w /app \
  --entrypoint php \
  tm-secure-web:local \
  vendor/bin/phpunit --configuration phpunit.xml --cache-directory /tmp/tm-phpunit-cache

echo
echo "===== 2. PRUEBAS DE INTEGRACIÓN ====="

"$ROOT_DIR/tests/Integration/http-integration.sh"

echo
echo "======================================"
echo " TODAS LAS SUITES HAN TERMINADO BIEN"
echo "======================================"
