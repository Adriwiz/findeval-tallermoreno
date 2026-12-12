#!/usr/bin/env bash
set -Eeuo pipefail

BASE="${TM_BASE_URL:-http://192.168.57.10:8082}"
TMP="$(mktemp -d)"
JAR="$TMP/cookies.txt"
BODY="$TMP/body.html"
HEADERS="$TMP/headers.txt"
PASSFILE="$TMP/password.txt"

trap 'rm -rf "$TMP"' EXIT
umask 077

OK=0
FAIL=0

pass() {
    echo "[OK] $1"
    OK=$((OK + 1))
}

fail() {
    echo "[FALLO] $1"
    FAIL=$((FAIL + 1))
}

assert_code() {
    local expected="$1"
    local actual="$2"
    local label="$3"

    if [[ "$actual" == "$expected" ]]; then
        pass "$label (HTTP $actual)"
    else
        fail "$label (esperado HTTP $expected, recibido $actual)"
    fi
}

assert_location() {
    local target="$1"
    local label="$2"

    if grep -qi "Location: .*${target}" "$HEADERS"; then
        pass "$label"
    else
        fail "$label"
    fi
}

assert_body() {
    local phrase="$1"
    local label="$2"

    if grep -Fq "$phrase" "$BODY"; then
        pass "$label"
    else
        fail "$label"
    fi
}

request() {
    curl -sS --max-time 10 \
        -b "$JAR" -c "$JAR" \
        -D "$HEADERS" -o "$BODY" \
        -w '%{http_code}' "$@"
}

get_token() {
    grep -oE 'name="csrf_token" value="[a-f0-9]{64}"' "$BODY" \
        | head -n1 | cut -d '"' -f4 || true
}

echo "======================================"
echo " INTEGRACION TALLER MORENO"
echo " Destino: $BASE"
echo "======================================"
echo

read -r -p "Correo de usuario de laboratorio: " EMAIL
read -r -s -p "Contraseña de laboratorio: " PASSWORD
echo

if [[ -z "$EMAIL" || -z "$PASSWORD" ]]; then
    echo "ERROR: correo y contraseña son obligatorios."
    exit 1
fi

printf '%s' "$PASSWORD" > "$PASSFILE"
unset PASSWORD

echo
echo "===== 1. ACCESO SIN AUTENTICAR ====="

for route in panel.php subir.php presupuesto.php info.php; do
    CODE=$(curl -sS --max-time 10 \
        -D "$HEADERS" -o /dev/null \
        -w '%{http_code}' "$BASE/$route")

    assert_code 302 "$CODE" "Acceso anónimo a $route"

    if grep -qi 'Location: .*login.php' "$HEADERS"; then
        pass "$route redirige al login"
    else
        fail "$route no redirige al login"
    fi
done

echo
echo "===== 2. FORMULARIO Y COOKIE ====="

CODE=$(request "$BASE/login.php")
assert_code 200 "$CODE" "Carga del formulario de login"

if grep -qi 'Set-Cookie: TMSECURESESSID=' "$HEADERS" \
   && grep -qi 'HttpOnly' "$HEADERS" \
   && grep -qi 'SameSite=Strict' "$HEADERS"; then
    pass "Cookie de sesión HttpOnly y SameSite=Strict"
else
    fail "Atributos de cookie de sesión"
fi

TOKEN=$(get_token)

if [[ -n "$TOKEN" ]]; then
    pass "Token CSRF presente en login"
else
    fail "Token CSRF no encontrado"
    exit 1
fi

echo
echo "===== 3. RECHAZO CSRF EN LOGIN ====="

CODE=$(request -X POST \
    -d 'email=prueba@example.invalid' \
    -d 'password=incorrecta' \
    "$BASE/login.php")

assert_code 403 "$CODE" "Login POST sin token CSRF"

echo
echo "===== 4. INYECCION SQL ====="

CODE=$(request \
    --data-urlencode "csrf_token=$TOKEN" \
    --data-urlencode "email=' OR 1=1 -- " \
    --data-urlencode "password=incorrecta" \
    "$BASE/login.php")

assert_code 200 "$CODE" "Intento de inyección SQL"
assert_body "Credenciales incorrectas" "Inyección SQL rechazada"

echo
echo "===== 5. ENUMERACION DE USUARIOS ====="

CODE=$(request \
    --data-urlencode "csrf_token=$TOKEN" \
    --data-urlencode "email=$EMAIL" \
    --data-urlencode "password=incorrecta" \
    "$BASE/login.php")

STATUS_EXISTENTE="$CODE"
MSG_EXISTENTE=$(grep -o 'Credenciales incorrectas' "$BODY" || true)
assert_code 200 "$CODE" "Cuenta existente con contraseña incorrecta"

CODE=$(request \
    --data-urlencode "csrf_token=$TOKEN" \
    --data-urlencode "email=no-existe-987@example.invalid" \
    --data-urlencode "password=incorrecta" \
    "$BASE/login.php")

STATUS_INEXISTENTE="$CODE"
MSG_INEXISTENTE=$(grep -o 'Credenciales incorrectas' "$BODY" || true)
assert_code 200 "$CODE" "Cuenta inexistente"

if [[ "$STATUS_EXISTENTE" == "$STATUS_INEXISTENTE" \
   && -n "$MSG_EXISTENTE" \
   && "$MSG_EXISTENTE" == "$MSG_INEXISTENTE" ]]; then
    pass "Mismo mensaje para cuentas existentes e inexistentes"
else
    fail "Las respuestas permiten distinguir cuentas"
fi

echo
echo "===== 6. AUTENTICACION VALIDA ====="

CODE=$(request \
    --data-urlencode "csrf_token=$TOKEN" \
    --data-urlencode "email=$EMAIL" \
    --data-urlencode "password@$PASSFILE" \
    "$BASE/login.php")

assert_code 302 "$CODE" "Login con credenciales válidas"
assert_location "panel.php" "Redirección al panel"

unset TOKEN

echo
echo "===== 7. PAGINAS PROTEGIDAS ====="

for route in panel.php subir.php presupuesto.php info.php; do
    CODE=$(request "$BASE/$route")
    assert_code 200 "$CODE" "Acceso autenticado a $route"
done

echo
echo "===== 8. PROTECCION DE PRESUPUESTOS ====="

CODE=$(request "$BASE/presupuesto.php")
assert_code 200 "$CODE" "Presupuesto autorizado"

CODE=$(request --get \
    --data-urlencode 'f=../../etc/passwd' \
    "$BASE/presupuesto.php")

assert_code 404 "$CODE" "Rechazo de path traversal en presupuesto"

echo
echo "===== 9. CSRF EN EL PANEL ====="

CODE=$(request "$BASE/panel.php")
assert_code 200 "$CODE" "Carga del panel autenticado"

TOKEN=$(get_token)

if [[ -z "$TOKEN" ]]; then
    fail "Token CSRF del panel no encontrado"
    exit 1
fi

CODE=$(request \
    --data-urlencode 'action=update_status' \
    --data-urlencode 'cita_id=1' \
    --data-urlencode 'estado=listo' \
    "$BASE/panel.php")

assert_code 403 "$CODE" "Modificación sin token CSRF rechazada"

echo
echo "===== 10. CIERRE DE SESION ====="

CODE=$(request -X POST "$BASE/salir.php")
assert_code 403 "$CODE" "Logout sin token CSRF rechazado"

CODE=$(request "$BASE/panel.php")
assert_code 200 "$CODE" "Sesión sigue activa tras logout inválido"

TOKEN=$(get_token)

CODE=$(request \
    --data-urlencode "csrf_token=$TOKEN" \
    "$BASE/salir.php")

assert_code 302 "$CODE" "Logout con token válido"
assert_location "login.php" "Redirección al login tras logout"

unset TOKEN

CODE=$(request "$BASE/panel.php")
assert_code 302 "$CODE" "Panel bloqueado después del logout"

echo
echo "======================================"
echo " RESULTADO FINAL"
echo "======================================"
echo "Pruebas superadas: $OK"
echo "Pruebas fallidas:  $FAIL"

if [[ "$FAIL" -gt 0 ]]; then
    exit 1
fi

echo "RESULTADO: TODAS LAS PRUEBAS SUPERADAS"
