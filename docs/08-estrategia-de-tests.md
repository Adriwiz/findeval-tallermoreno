# 8. Estrategia de tests (requisito 11)

El repositorio original no tenía tests. Se ha creado una suite en dos niveles, que se lanza con:

```bash
./tests/run-all.sh
```

Resultado: **20 pruebas unitarias y 34 comprobaciones de integración, todas en verde** (34 desde que se añadió el bloque 0 de mTLS; comprobado el 12-dic en un laboratorio local con la misma imagen y compose. Los unitarios no cambian: no se tocó el código PHP que prueban).
⚠ PENDIENTE: guardar la salida completa en `evidencias/12-tests/run-all-AAAAMMDD.txt` (sin la contraseña: el script la pide de forma interactiva y no la imprime).

## 8.1 Pruebas unitarias (PHPUnit 11.5)

Se ejecutan dentro de la **misma imagen** que producción (`tm-secure-web:local`, PHP 8.3) con
`--network none` y el UID del usuario: prueban exactamente la versión de PHP desplegada, sin
acceso a red ni a la BD, y sin escribir como root en el repo.

| Fichero | Qué prueba | Riesgo que cubre |
|---|---|---|
| `tests/Unit/TarifasTest.php` | `tarifa_por_tipo()` para cada tipo (con *data provider*), `calcular_precio()` con mano de obra y el descuento a partir del tercer año (límite 2 → 3 años) | Errores de negocio en el precio |
| `tests/Unit/SecurityTest.php` | `e()`: escapa `<script>`, comillas simples, valores no string, UTF-8 inválido. `csrf_token()`: 64 hex, estable en la sesión, se regenera si se borra | XSS (H-06), CSRF |
| `tests/Unit/SessionTest.php` | `secure_session_start()` aplica `use_strict_mode`, `use_only_cookies`, `HttpOnly`, `SameSite=Strict`, nombre de sesión | Fijación de sesión (H-05), cookies (H-12) |

## 8.2 Pruebas de integración (HTTP, `tests/Integration/http-integration.sh`)

Contra la aplicación desplegada (`TM_BASE_URL`, por defecto `https://192.168.57.10:8443`), usando el certificado de cliente de `deploy/secure/pki/` (`TM_PKI_DIR`, `TM_CLIENT`, por defecto `admin`), con la BD
real del entorno seguro. Usan `curl` con *cookie jar*: es como lo vería un navegador.

| Bloque | Comprueba | Relación con la auditoría |
|---|---|---|
| 0 | Sin certificado de cliente la conexión se rechaza y no llega ninguna respuesta HTTP; el puerto no responde por HTTP plano | Req. 6 |
| 1 | `panel`, `subir`, `presupuesto`, `info` sin sesión → `302` a `login.php` | H-09, H-10 |
| 2 | Cookie `TMSECURESESSID` con `Secure`, `HttpOnly` y `SameSite=Strict`; token CSRF en el formulario | H-12 |
| 3 | Login POST sin token CSRF → `403` | CSRF |
| 4 | `email=' OR 1=1 -- ` → "Credenciales incorrectas" (no entra) | **Reintento del exploit H-01** |
| 5 | Mismo código y mensaje para cuenta existente e inexistente | Enumeración de usuarios |
| 6 | Login válido → `302` a `panel.php` | Funcional |
| 7 | Páginas protegidas con sesión → `200` | Funcional (H-09 arreglado: el panel ya funciona) |
| 8 | `presupuesto.php?f=../../etc/passwd` → `404` | **Reintento del exploit H-03** |
| 9 | Cambio de estado en el panel sin token → `403` | CSRF en acciones |
| 10 | Logout sin token → `403` y la sesión sigue; con token → `302`; después el panel → `302` | Cierre de sesión real |

## 8.3 Qué NO cubre la suite (y por qué)

| No cubierto | Por qué | Cómo se cubre o se cubriría |
|---|---|---|
| Subida de ficheros (H-02): que un `.php` disfrazado de imagen se rechace | El script de integración no envía `multipart` | ⚠ Añadir: `curl -F foto=@shell.php.jpg` con CSRF → "Formato de imagen no permitido", y comprobar que la URL del fichero no existe. Mientras, se verifica a mano (informe.md) |
| SQLi de segundo orden y XSS almacenado en el panel (H-04, H-06) a nivel HTTP | Requiere escribir una nota y releer el panel | ⚠ Añadir: nota con `<script>` → el HTML devuelto contiene `&lt;script&gt;` |
| Consultas reales a BD en unitarios | El código es procedural y abre la conexión en `db.php` al incluirse; para aislarlo habría que refactorizar a funciones que reciban la conexión | La integración sí pasa por la BD real |
| Bastionado de Apache (cabeceras, métodos, timeouts) | Es configuración, no código | Comprobaciones de [05](05-bastionado.md) (ver script propuesto `capturar.sh`) |
| La web pública | Es estática; se prueba con las comprobaciones de [05 §5.2](05-bastionado.md#52-web-pública-tm-public-web) | — |
| Red y firewall | Fuera del alcance de PHPUnit | Pruebas de [06](06-docker-vs-firewall.md) desde Kali y el host |
| Fuerza bruta en login / limitación de intentos | No hay limitación implementada | Se documenta como mejora (p. ej. `mod_evasive` o contador en BD) |
| Rendimiento, concurrencia, carga | No es objetivo del trabajo | — |
| Cobertura de código medida | La imagen de producción no lleva Xdebug/PCOV (y no se debe instalar en producción) | Se podría medir con una imagen de test aparte |
| El entorno vulnerable | Los tests verifican el seguro. El vulnerable se prueba con los exploits de la auditoría | Ejecutar la suite con `TM_BASE_URL=http://192.168.56.10:8081` desde Kali demostraría que allí **fallan** (buena demo para la defensa) |

## 8.4 Justificación

| Decisión | Alternativa | Por qué |
|---|---|---|
| PHPUnit | Pest, Codeception | Es el estándar de PHP y el "framework que toca" para el lenguaje; Pest se apoya en él |
| Ejecutar en la imagen de producción con `--network none` | PHP instalado en la VM | Misma versión y extensiones que producción, sin instalar PHP en el host. Sin red: una prueba unitaria no debe depender de nada externo |
| Integración por HTTP con `curl` | Tests PHP con un cliente HTTP (Guzzle) | Prueba la pila completa (Apache + bastionado + PHP + BD), que es lo que ve el usuario, sin añadir dependencias |
| Credenciales pedidas por teclado, a un fichero temporal `umask 077` | Credenciales en el script o en variables de entorno | No quedan en el repo ni en el historial de la shell ni en `ps` |
