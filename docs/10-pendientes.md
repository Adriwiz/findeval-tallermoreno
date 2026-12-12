# 10. Pendientes para cumplir y demostrar

Ordenados por impacto en la nota. Cada línea dice qué falta y qué prueba hay que guardar.

## A. Requisitos que no se cumplen todavía

| # | Qué hacer | Req. | Evidencia que hay que guardar |
|---|---|---|---|
| A1 | Decidir y montar la parte pública separada del panel ([03 §3.4](03-administracion.md#34-decisión-pendiente-qué-es-público)) | 3, 7 | `curl` desde Kali a la web pública (200) y al panel (timeout); `docker exec` del contenedor público sin ruta a la BD |
| A2 | mTLS en el panel ([03 §3.3](03-administracion.md#33-panel-web-verificación-adicional-con-certificado-de-cliente-mtls)) | 4, 6 | `curl` sin certificado (fallo de handshake) y con certificado (200) → `evidencias/10-mtls/` |
| A3 | Privilegios mínimos del usuario de BD y `MARIADB_ROOT_HOST=localhost` ([04 §4.3](04-base-de-datos-y-aislamiento.md#43-corrección-propuesta--pendiente-de-aplicar)) | 5 | `SHOW GRANTS` y `DROP TABLE` denegado → `evidencias/11-bd-privilegios/` |

## B. Hecho, pero falta la prueba

| # | Qué capturar | Req. | Dónde |
|---|---|---|---|
| B1 | `sudo iptables -S TM-HOST-INPUT` y `sudo ip6tables -S TM-HOST-INPUT6` | 2, 4 | `evidencias/07-aislamiento-red/06-host-input.txt` |
| B2 | Paso 0 del experimento Docker vs firewall (el "antes") | 9 | `evidencias/07-aislamiento-red/01-antes-docker-salta-input.txt` |
| B3 | `sshd -T` filtrado + intentos fallidos desde Kali y con contraseña | 4 | `evidencias/09-ssh/` |
| B4 | Cabeceras, métodos, timeouts, índices, tamaño, ficheros ocultos, logs (B1-B16 de [05](05-bastionado.md)) | 8 | `evidencias/08-bastionado-apache/07-comparativa.txt` |
| B5 | Sustituir `04-php-configuracion.txt` por la versión depurada (sin variables de entorno) | 8 | `evidencias/08-bastionado-apache/` |
| B6 | Salida de `./tests/run-all.sh` | 11 | `evidencias/12-tests/` |
| B7 | `ip -br a`, `ip route` (aclarar qué es `ens38`) | 2 | `evidencias/07-aislamiento-red/00-interfaces.txt` |

## C. Ficheros que faltan en el repositorio (para el ZIP)

| # | Fichero | Por qué |
|---|---|---|
| C1 | `/usr/local/sbin/taller-moreno-firewall.sh` → `deploy/host/taller-moreno-firewall.sh` | Es la configuración más importante de la red y hoy solo está en la VM |
| C2 | `/etc/systemd/system/taller-moreno-firewall.service` → `deploy/host/` | Ídem; confirmar `After=docker.service` |
| C3 | `/etc/ssh/sshd_config.d/*.conf` → `deploy/host/sshd/` | Configuración de SSH comentada |
| C4 | `deploy/secure/.env.example` con los **nombres** de las variables, sin valores | Para que se pueda desplegar desde el repo sin publicar secretos |

## D. Mejoras (suman, no son mínimas)

- Desactivar `autoindex`, `status` y `negotiation` en la imagen segura; comprobar `/icons/`.
- Rotación de logs de Docker (`/etc/docker/daemon.json`).
- Copia de seguridad diaria de la BD con un `systemd timer`.
- Tests de integración para subida de ficheros (H-02) y XSS en notas (H-06).
- Limitar intentos de login.

## E. Para la defensa

- Snapshot de `TALLER01` y `KALI01` con todo levantado y probado.
- Ensayar los cambios en vivo de [06 §6.5](06-docker-vs-firewall.md#65-para-la-defensa-cambios-en-vivo).
- Tener a mano el `.p12` del certificado de cliente importado en el navegador del host.
