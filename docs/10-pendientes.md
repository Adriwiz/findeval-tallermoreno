# 10. Pendientes para cumplir y demostrar

Ordenados por impacto en la nota. Cada línea dice qué falta y qué prueba hay que guardar.

## A. Hecho en el repo y probado en local: falta aplicarlo en la VM

| # | Qué hacer | Req. | Evidencia que hay que guardar |
|---|---|---|---|
| A1 | Aplicar en la VM la web pública (`deploy/public`) y las reglas de `deploy/host/reglas-publico-y-mtls.sh` ([03 §3.4](03-administracion.md#34-qué-es-público-decisión-tomada)) | 3, 7 | `curl` desde Kali a la web pública (200) y al panel (timeout); `docker exec` del contenedor público sin ruta a la BD |
| A2 | Generar la PKI, reconstruir el panel con mTLS e importar el `.p12` en el navegador ([03 §3.3](03-administracion.md#33-panel-web-verificación-adicional-con-certificado-de-cliente-mtls)) | 4, 6 | `curl` sin certificado (fallo de handshake) y con certificado (200) → `evidencias/10-mtls/` |
| A3 | Aplicar los privilegios mínimos y quitar `root@'%'` ([04 §4.3](04-base-de-datos-y-aislamiento.md#43-corrección-implementada-y-probada-en-laboratorio-local)) | 5 | `SHOW GRANTS` y `DROP TABLE` denegado → `evidencias/11-bd-privilegios/` |

### Cómo aplicarlo en la VM (orden recomendado)

Antes: **snapshot de TALLER01**. Así, si algo falla, se vuelve atrás en un minuto.

```bash
cd ~/proyectos/findeval-tallermoreno && git fetch && git checkout <rama del PR> && git pull
# 1. Firewall: añadir los bloques de deploy/host/reglas-publico-y-mtls.sh al script, en su sitio
sudo nano /usr/local/sbin/taller-moreno-firewall.sh
sudo systemctl restart taller-moreno-firewall.service && sudo iptables -L DOCKER-USER -v -n --line-numbers
# 2. Panel con mTLS + privilegios de BD
cd deploy/secure && ./pki/generar-pki.sh adrian
sudo docker compose up -d --build
sudo docker exec tm-secure-db bash /docker-entrypoint-initdb.d/02-privilegios.sh
# 3. Web pública
cd ../public && sudo docker compose up -d --build
# 4. Comprobar
sudo ss -ltnp | grep -E '8080|8081|8443'
cd ../.. && ./tests/run-all.sh        # unitarios + integración con mTLS
```

Desde Kali: `curl http://192.168.56.10:8080/` → 200; `curl -k https://192.168.56.10:8443/` y `curl -k https://192.168.57.10:8443/` → timeout.
Desde el host: navegador a `https://192.168.57.10:8443/` → pide el certificado → login.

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
| C4 | ~~`deploy/secure/.env.example`~~ | Hecho |

## D. Mejoras (suman, no son mínimas)

- ~~Desactivar `autoindex`, `status` y `negotiation` en la imagen segura~~ (hecho); comprobar `/icons/`.
- Rotación de logs de Docker (`/etc/docker/daemon.json`).
- Copia de seguridad diaria de la BD con un `systemd timer`.
- Tests de integración para subida de ficheros (H-02) y XSS en notas (H-06).
- Limitar intentos de login.

## E. Para la defensa

- Snapshot de `TALLER01` y `KALI01` con todo levantado y probado.
- Ensayar los cambios en vivo de [06 §6.5](06-docker-vs-firewall.md#65-para-la-defensa-cambios-en-vivo).
- Tener a mano el `.p12` del certificado de cliente importado en el navegador del host.
