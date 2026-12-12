# 9. Resumen de la auditoría (requisitos 12 a 14)

El informe completo, con fuente, sumidero, evidencia, explotación, severidad, corrección y
verificación de cada hallazgo, está en [`informe.md`](../informe.md) (PR #1 del fork). Aquí solo
se resume para el PDF.

| ID | Hallazgo | Severidad | Corrección en `deploy/secure/app` | Verificación | Commit |
|---|---|---|---|---|---|
| H-01 | SQLi en login (bypass + exfiltración) | Crítica | Consultas preparadas (`login.php`) | Integración bloque 4 | ⚠ pendiente |
| H-02 | Subida sin validar → RCE | Crítica | MIME real con `finfo`, lista blanca, nombre aleatorio, fuera del DocumentRoot (`subir.php`) | ⚠ manual, falta test | ⚠ pendiente |
| H-03 | Path traversal en `presupuesto.php` | Crítica | Lista blanca + `realpath()` dentro de `BUDGET_DIR` | Integración bloque 8 | ⚠ pendiente |
| H-04 | SQLi de segundo orden en `panel.php` | Crítica | Consultas preparadas, estados en lista blanca | ⚠ falta test HTTP | ⚠ pendiente |
| H-05 | Session fixation `?sid=` | Alta | Sin `sid` por GET, `use_strict_mode`, `session_regenerate_id(true)` | `SessionTest` | ⚠ pendiente |
| H-06 | XSS almacenado | Alta | `e()` en todas las salidas + CSP | `SecurityTest` + cabecera CSP | ⚠ pendiente |
| H-07 | MD5 sin sal | Alta | `password_hash`/`password_verify` (bcrypt) y rehash | Hashes `$2y$` en `01-setup.sql` | ⚠ pendiente |
| H-08 | Secretos en el repo | Alta | Variables de entorno, `.env` fuera de Git | `config.php` sin valores | ⚠ pendiente |
| H-09 | Falta `session_start()` (panel inaccesible) | Alta | `require_login()` centralizado | Integración bloques 1 y 7 | ⚠ pendiente |
| H-10 | `phpinfo()` público | Media | `info.php` reescrito tras login | Integración bloque 1 | ⚠ pendiente |
| H-11 | `display_errors` | Media | `php-hardening.ini` | [05 B4](05-bastionado.md) | ⚠ pendiente |
| H-12 | Cookies inseguras | Media | Flags `HttpOnly`, `SameSite`, `Secure` | `SessionTest` + integración bloque 2 | ⚠ pendiente |

La columna **Commit** se rellena cuando las correcciones estén en el fork, un commit por hallazgo,
para que el informe pueda citar cada uno (requisito 13).

Hallazgos de arquitectura que se proponen y no se han corregido todavía: privilegios de BD
([04](04-base-de-datos-y-aislamiento.md)), separación público/panel y mTLS ([03](03-administracion.md)).
