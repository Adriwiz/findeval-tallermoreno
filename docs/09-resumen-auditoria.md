# 9. Resumen de la auditoría (requisitos 12 a 14)

El informe completo, con fuente, sumidero, evidencia, explotación, severidad, corrección y
verificación de cada hallazgo, está en [`informe.md`](../informe.md) (PR #1 del fork). Aquí solo
se resume para el PDF.

| ID | Hallazgo | Severidad | Corrección en `deploy/secure/app` | Verificación | Commit |
|---|---|---|---|---|---|
| H-01 | SQLi en login (bypass + exfiltración) | Crítica | Consultas preparadas (`login.php`) | Integración bloque 4 | `5db14f1` |
| H-02 | Subida sin validar → RCE | Crítica | MIME real con `finfo`, lista blanca, nombre aleatorio, fuera del DocumentRoot (`subir.php`) | ⚠ manual, falta test | `5db14f1` |
| H-03 | Path traversal en `presupuesto.php` | Crítica | Lista blanca + `realpath()` dentro de `BUDGET_DIR` | Integración bloque 8 | `5db14f1` |
| H-04 | SQLi de segundo orden en `panel.php` | Crítica | Consultas preparadas, estados en lista blanca | ⚠ falta test HTTP | `5db14f1` |
| H-05 | Session fixation `?sid=` | Alta | Sin `sid` por GET, `use_strict_mode`, `session_regenerate_id(true)` | `SessionTest` | `5db14f1` |
| H-06 | XSS almacenado | Alta | `e()` en todas las salidas + CSP | `SecurityTest` + cabecera CSP | `5db14f1` |
| H-07 | MD5 sin sal | Alta | `password_hash`/`password_verify` (bcrypt) y rehash | Hashes `$2y$` en `01-setup.sql` | `5db14f1` |
| H-08 | Secretos en el repo | Alta | Variables de entorno, `.env` fuera de Git | `config.php` sin valores | `5db14f1` |
| H-09 | Falta `session_start()` (panel inaccesible) | Alta | `require_login()` centralizado | Integración bloques 1 y 7 | `5db14f1` |
| H-10 | `phpinfo()` público | Media | `info.php` reescrito tras login | Integración bloque 1 | `5db14f1` |
| H-11 | `display_errors` | Media | `php-hardening.ini` | [05 B4](05-bastionado.md) | `5db14f1` |
| H-12 | Cookies inseguras | Media | Flags `HttpOnly`, `SameSite`, `Secure` | `SessionTest` + integración bloque 2 | `5db14f1` |

Los 12 exploits se reprodujeron contra el entorno vulnerable y fallan contra el seguro
(matriz de verificación en `informe.md`). Hoy todas las correcciones están en un único commit,
`5db14f1` (rama `trabajo-local`). El requisito 13 pide referenciar el commit de cada cambio: queda
pendiente decidir si se reconstruye la historia con un commit por hallazgo.

Hallazgos de arquitectura que se proponen y no se han corregido todavía: privilegios de BD
([04](04-base-de-datos-y-aislamiento.md)), separación público/panel y mTLS ([03](03-administracion.md)).
