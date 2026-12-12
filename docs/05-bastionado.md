# 5. Bastionado del servidor web (requisito 8)

Aplicado al contenedor `tm-secure-web` (Apache 2.4 + PHP 8.3). Ficheros:

- `deploy/secure/app/apache-hardening.conf` → `/etc/apache2/conf-available/tm-hardening.conf`
- `deploy/secure/app/php-hardening.ini` → `/usr/local/etc/php/conf.d/zz-tm-hardening.ini` (prefijo `zz-` para que se cargue el último y gane)
- `deploy/secure/app/Dockerfile` (módulos, permisos, `apachectl configtest` en la construcción: si la configuración no es válida, la imagen no se construye)

El entorno vulnerable se deja **sin** bastionar a propósito, para comparar. La web pública tiene su
propio bastionado en §5.2.

**Nota para los comandos:** el panel ya va por HTTPS con certificado de cliente. Donde pone
`curl … .../ruta`, usar `curl --cacert pki/ca.crt --cert pki/adrian.crt --key pki/adrian.key https://192.168.57.10:8443/ruta`.

## 5.1 Checklist

Columna "Evidencia": ✅ = el fichero existe en `evidencias/`; ⚠ = falta capturarla (comando en la última columna).

| # | Punto | Configuración | Por qué | Evidencia | Cómo comprobarlo |
|---|---|---|---|---|---|
| B1 | **Versión del servidor oculta** | `ServerTokens Prod`, `ServerSignature Off` | La versión exacta permite buscar CVEs concretos sin probar nada. Con `Prod` solo sale `Server: Apache` | ⚠ (en local: `Server: Apache`) | `curl -sI .../login.php \| grep -i '^server'` → `Server: Apache` (comparar con `:8081` del vulnerable, que muestra `Apache/2.4.x (Debian)`) |
| B2 | **Versión de PHP oculta** | `expose_php = Off`, `Header unset X-Powered-By` | Igual que B1, para PHP | ⚠ | `curl -sI .../login.php \| grep -i x-powered-by` → nada |
| B3 | **Sin `phpinfo()`** | `info.php` reescrito: exige login y solo dice si app y BD responden | El original (H-10) volcaba rutas, módulos y variables de entorno, incluidas credenciales | ⚠ | `curl -sI .../info.php` → `302` a `login.php` |
| B4 | **Errores no visibles** | `display_errors=Off`, `display_startup_errors=Off`, `log_errors=On`, `error_log=/proc/self/fd/2` | Un error de SQL en pantalla fue lo que permitió la SQLi *error-based* (H-01, H-11). Los errores van al log, no al usuario | ⚠ (sustituir `04-php-configuracion.txt` por la versión depurada) | `sudo docker exec tm-secure-web php -i \| grep -E 'display_errors\|expose_php\|log_errors'` |
| B5 | **Sin listado de directorios** | `Options -Indexes` en `/var/www/html` | Evita que se vean ficheros que no están enlazados | ⚠ | `sudo docker exec tm-secure-web mkdir /var/www/html/prueba && curl -sI .../prueba/` → `403`; borrar después. Ver también B13 |
| B6 | **Métodos limitados** | `AllowMethods GET HEAD POST`, `TraceEnable Off` | La app solo usa GET y POST. `TRACE` permite *Cross-Site Tracing*; `PUT`/`DELETE` no tienen sentido aquí | ⚠ (en local: los 4 → `405`) | `for m in OPTIONS PUT DELETE TRACE PATCH; do curl -s -o /dev/null -w "$m %{http_code}\n" -X $m .../login.php; done` → todos `405` |
| B7 | **Timeouts** | `Timeout 30`, `KeepAliveTimeout 2`, `MaxKeepAliveRequests 100`, `RequestReadTimeout header=10-20,MinRate=500 body=10,MinRate=500`; PHP `max_execution_time=30`, `max_input_time=30` | Con `mpm_prefork` cada conexión ocupa un proceso; un cliente lento (Slowloris) agota los procesos. `RequestReadTimeout` corta cabeceras que no llegan en 10-20 s | ⚠ | `(printf 'GET / HTTP/1.1\r\nHost: x\r\n'; sleep 30) \| openssl s_client -quiet -connect 192.168.57.10:8443 -cert adrian.crt -key adrian.key -CAfile ca.crt` (en la web pública, igual con `nc 192.168.56.10 8080`) → Apache cierra con `408 Request Timeout` entre 10 y 20 s (sin la directiva, aguanta hasta `Timeout`) |
| B8 | **Tamaño de petición** | `LimitRequestBody 6291456` (6 MB), `post_max_size=6M`, `upload_max_filesize=5M`, `max_file_uploads=5`, `max_input_vars=1000`, `memory_limit=128M` | Las fotos de vehículos no pasan de 5 MB; todo lo mayor es abuso. Coherente en Apache y PHP para que se corte en Apache antes de llegar a PHP | ⚠ | `head -c 8M /dev/urandom > big.bin; curl -s -o /dev/null -w '%{http_code}' -F foto=@big.bin .../subir.php` → `413` |
| B9 | **Cabeceras de seguridad** | `X-Content-Type-Options nosniff`, `X-Frame-Options DENY`, `Referrer-Policy same-origin`, `Content-Security-Policy default-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'`, `Permissions-Policy` | CSP limita el impacto de un XSS (H-06) aunque se escape mal algo: no se cargan scripts de otros orígenes. `DENY`/`frame-ancestors` evitan *clickjacking* del panel. `nosniff` evita que una "imagen" se interprete como HTML | ⚠ | `curl -sI .../login.php` y guardar todas las cabeceras |
| B10 | **Ficheros ocultos** | `<FilesMatch "^\.">Require all denied</FilesMatch>`, `.dockerignore` (`.git`, `.env`, `.credentials`) | Un `.env` o `.git` en el DocumentRoot expone credenciales o el código | ⚠ | `curl -sI .../.env` → `403`/`404`; `sudo docker exec tm-secure-web ls -la /var/www/html` |
| B11 | **`.htaccess` deshabilitado** | `AllowOverride None` | Toda la configuración está en la imagen; nadie que escriba en el DocumentRoot puede cambiar la configuración de Apache | ✅ (en el `.conf`) | `apachectl -t -D DUMP_RUN_CFG` |
| B12 | **Permisos** | Código `root:www-data`, dirs `0750`, ficheros `0640`; `uploads` `www-data` `0750`; datos fuera del DocumentRoot | Apache (`www-data`) puede leer el código pero **no modificarlo**: una ejecución de código no puede dejar una webshell persistente en `/var/www/html` | ✅ `08-bastionado-apache/06-permisos.txt` | Nota: `budgets` aparece como `UNKNOWN:www-data` porque es un *bind mount* `:ro` y el UID del propietario existe en el host pero no en el contenedor. Es de solo lectura, así que no afecta |
| B13 | **Módulos** | Activados a propósito: `headers`, `reqtimeout`, `allowmethods`, `ssl`. Desactivados: `autoindex`, `status`, `negotiation` | Lo que no está cargado no se puede atacar ni mal configurar. `02-apache-modulos.txt` es de antes de este cambio | ⚠ volver a capturar | `sudo docker exec tm-secure-web apache2ctl -M`. En local, `/icons/` y `/icons/README` → `404` |
| B14 | **Sesiones** | `session.use_strict_mode=1`, `use_only_cookies=1`, `use_trans_sid=0`, cookie `HttpOnly`, `SameSite=Strict`, nombre propio `TMSECURESESSID`, `Secure` si hay HTTPS | Corrige la fijación de sesión (H-05) y las cookies inseguras (H-12) | ✅ `tests/Unit/SessionTest.php` + integración "Cookie de sesión HttpOnly y SameSite=Strict" | — |
| B15 | **Logs** | Apache de la imagen escribe *access* a stdout y *error* a stderr; PHP `error_log=/proc/self/fd/2` | Todo queda en `docker logs`, con la IP real del cliente (el DNAT conserva el origen). No se escribe dentro del contenedor, que puede ser destruido | ⚠ | `sudo docker logs --tail 20 tm-secure-web` después de un intento de SQLi y de un 405. **Falta rotación:** en `/etc/docker/daemon.json`, `{"log-driver":"json-file","log-opts":{"max-size":"10m","max-file":"5"}}` para que los logs no llenen los 40 GB |
| B16 | **Contenedor sin privilegios extra** | `no-new-privileges:true`, `mem_limit: 512m`, `pids_limit: 100` | Un proceso comprometido no puede ganar privilegios con binarios setuid ni hacer *fork bomb* que tumbe la VM | ⚠ | `sudo docker inspect tm-secure-web --format '{{.HostConfig.SecurityOpt}} {{.HostConfig.Memory}} {{.HostConfig.PidsLimit}}'` |
| B17 | **HTTPS + certificado de cliente** | `admin-ssl.conf`: TLS 1.2/1.3, ECDHE+AEAD, sin tickets ni compresión, HSTS, `SSLVerifyClient require`; sin puerto 80 | El login ya no viaja en claro y sin certificado no se ve ([03 §3.3](03-administracion.md#33-panel-web-verificación-adicional-con-certificado-de-cliente-mtls)) | ⚠ (en local ✅) | `openssl s_client -connect 192.168.57.10:8443 -tls1_1` → falla; `nmap --script ssl-enum-ciphers -p 8443 192.168.57.10` desde el host |

## 5.2 Web pública (`tm-public-web`)

Fichero: `deploy/public/httpd.conf`, escrito desde cero (no se parte del `httpd.conf` de la imagen).
Comprobado en local el 12-dic:

| Punto | Configuración | Por qué | Resultado en local |
|---|---|---|---|
| Módulos | Solo 9: `mpm_event`, `unixd`, `authz_core`, `mime`, `dir`, `log_config`, `headers`, `reqtimeout`, `allowmethods` | Sin PHP, CGI, autoindex, status, proxy, include: no hay nada que ejecute código | `nada.php` → 404 (no se interpreta) |
| Métodos | `AllowMethods GET HEAD` | No hay formularios: ni POST | POST, PUT, DELETE, TRACE, OPTIONS → 405 |
| Sistema de ficheros | `<Directory />` `Require all denied`; solo `htdocs` permitido; `Options None` | Por defecto se deniega; sin índices ni enlaces simbólicos | `.htaccess` → 403 |
| Información | `ServerTokens Prod`, `ServerSignature Off`, `FileETag None` | `FileETag` puede filtrar inodos | `Server: Apache` |
| Cabeceras | CSP `default-src 'none'; style-src 'self'; img-src 'self'; form-action 'none'; frame-ancestors 'none'`, `nosniff`, `DENY`, `no-referrer`, `Permissions-Policy`, `COOP` | CSP más estricta que el panel: no hay ni un script | Todas presentes |
| Límites | `LimitRequestBody 1024`, `LimitRequestFields 50`, `Timeout 20`, `RequestReadTimeout` | Una web estática no recibe cuerpos | — |
| Contenedor | `read_only: true` (solo `/tmp` en tmpfs de 8 MB), `cap_drop: ALL` + `NET_BIND_SERVICE`, `SETUID`, `SETGID`, `no-new-privileges`, `mem_limit: 128m`, `pids_limit: 50` | Aunque alguien encontrase un fallo en Apache, no puede escribir nada persistente ni ganar privilegios | Arranca y sirve con todo esto |
| Contenido | Propiedad de `root`, `0644` | Apache (`www-data`) no lo puede modificar | — |
| Logs | stdout/stderr | `docker logs tm-public-web` | — |

## 5.3 Comparativa para la defensa

Script recomendado: `evidencias/08-bastionado-apache/capturar.sh` (⚠ PENDIENTE) que lance B1, B2,
B6, B9 y B10 contra los dos entornos y guarde la salida en `08-bastionado-apache/07-comparativa.txt`.
Así en la defensa se enseña la misma prueba contra `:8081` (falla el bastionado) y contra `:8082` (pasa).
Ojo: desde el host de gestión no se llega a `:8081` (está en LAB-NET); la parte del vulnerable se lanza desde Kali.
