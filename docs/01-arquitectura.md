# 1. Arquitectura

## 1.1 Qué se despliega

Taller Moreno es un monolito PHP procedural (sin framework ni API) con Apache y una única base de
datos. La opción A pide "Apache + MySQL en 1 VM". En la VM se despliegan **dos entornos independientes**:

| Entorno | Para qué | Dónde se publica | Código |
|---|---|---|---|
| **Público** (`deploy/public`) | Web del taller para clientes: horario, tarifas, contacto. Solo HTML/CSS | `192.168.56.10:8080` (LAB-NET = "Internet") | `deploy/public/site/` |
| **Seguro** (`deploy/secure`) | Panel del personal: código corregido y bastionado (login, citas, fotos, presupuestos) | `192.168.57.10:8443` HTTPS + certificado de cliente (red de gestión) | `deploy/secure/app/` |
| **Vulnerable** (`deploy/vulnerable`) | Copia del original, para reproducir los exploits de la auditoría y comprobar que en el seguro fallan | `192.168.56.10:8081` (red de laboratorio, solo Kali) | `deploy/vulnerable/app/` |

Cada entorno es un `compose.yaml` propio (el público, un solo servicio; los otros dos, web + BD):

| Servicio | Imagen | Contenedor | Redes |
|---|---|---|---|
| web (público) | `tm-public-web:local` (`FROM httpd:2.4`) | `tm-public-web` | `tm-public-front` |
| web (seguro) | `tm-secure-web:local` (`FROM php:8.3-apache`) | `tm-secure-web` | `tm-secure-front`, `tm-secure-back` |
| db (seguro) | `mariadb:11.4` | `tm-secure-db` | `tm-secure-back` (interna) |
| web (vulnerable) | `tm-vulnerable-web:local` (`FROM php:8.3-apache`) | `tm-vulnerable-web` | `tm-vuln-front`, `tm-vuln-back` |
| db (vulnerable) | `mariadb:11.4` | `tm-vulnerable-db` | `tm-vuln-back` (interna) |

## 1.2 Máquinas

| Máquina | SO | Recursos | Interfaces | Papel |
|---|---|---|---|---|
| Host físico | Windows 11 + VMware Workstation Pro | AMD, 16 GB RAM, SSD 1 TB | VMnet de gestión `192.168.57.1` | Puesto de administración |
| `TALLER01` (hostname `tallermoreno`) | Ubuntu Server 24.04 LTS | 2 vCPU, 5 GB RAM, 40 GB | `ens33` 192.168.57.10 (MGMT-NET), `ens37` 192.168.56.10 (LAB-NET), `ens38` ⚠ PENDIENTE (probablemente NAT para actualizaciones) | Servidor: Docker Engine con los dos entornos |
| `KALI01` | Kali Linux | 3 GB RAM, 35 GB | 192.168.56.20 (LAB-NET) | Atacante / "Internet" del laboratorio. Solo alcanza el entorno vulnerable |

## 1.3 Justificación de las decisiones

| Decisión | Alternativa descartada | Por qué |
|---|---|---|
| **Web pública estática separada del panel** | Publicar el login en Internet; hacer una cita previa pública en PHP | El código original solo tiene páginas para el personal. Lo que el cliente necesita ver (horario, tarifas, contacto) es información fija: sin PHP ni BD no hay nada que inyectar ni credenciales que robar, y comprometerla no da camino hacia el panel ni la BD (req. 7). Un formulario público en PHP sería más realista pero añade superficie, código y tests |
| **Imagen `httpd:2.4` con un `httpd.conf` propio y mínimo** para la web pública | Reutilizar la imagen PHP | 9 módulos cargados, nada que ejecute código. Contenedor `read_only`, `cap_drop: ALL` (solo los 3 permisos para abrir el puerto 80 y bajar a `www-data`) |
| **Una VM** para la aplicación | Separar web y BD en dos VMs | La opción A define Apache + MySQL en 1 VM. Con 16 GB en el host y Kali (3 GB) levantado a la vez, una segunda VM de BD dejaría al host sin margen. El aislamiento entre web y BD se consigue con redes Docker separadas (la de BD `internal: true`) y reglas en `DOCKER-USER`, que se pueden demostrar en vivo. El coste es que la VM es punto único de fallo (ver [07](07-analisis-de-fallos.md)). |
| **Ubuntu Server 24.04 LTS** | Debian 12, Rocky | LTS con soporte hasta 2029, paquetes de Docker oficiales, sin entorno gráfico (menos superficie y menos RAM). Es además el sistema que pide el README del proyecto para el despliegue ("Apache en Ubuntu"). |
| **Docker** (Engine + Compose) | Apache, PHP y MariaDB instalados directamente en el sistema | 1) Permite tener **dos versiones de la misma app** (vulnerable y corregida) en la misma VM sin que compartan PHP, Apache, usuarios de BD ni ficheros. 2) La configuración de bastionado está en ficheros versionados (`Dockerfile`, `apache-hardening.conf`, `php-hardening.ini`) que se reconstruyen igual cada vez; en la defensa un cambio pedido se aplica con `docker compose up -d --build`. 3) Límites por contenedor (`mem_limit`, `pids_limit`, `no-new-privileges`) que en una instalación nativa costarían más. **Contra:** Docker manipula iptables y puede saltarse el firewall del host; por eso existe el experimento de [06](06-docker-vs-firewall.md) y las reglas en `DOCKER-USER`. |
| **Docker solo con `sudo`** (el usuario no está en el grupo `docker`) | Añadir el usuario al grupo `docker` | Pertenecer al grupo `docker` equivale a ser root sin contraseña (se puede montar `/` en un contenedor). Con `sudo` cada uso queda registrado en `/var/log/auth.log` y pide contraseña. |
| **Imagen `php:8.3-apache`** | `php-fpm` + Nginx; Apache del sistema | El enunciado de la opción A es Apache. La imagen oficial trae Apache + mod_php con PHP 8.3 (soporte de seguridad hasta finales de 2027); un solo proceso por contenedor y sin FPM simplifica. Contra: `mpm_prefork` consume más memoria que FPM, aceptable para el volumen de un taller. |
| **MariaDB 11.4** | MySQL 8 | 11.4 es LTS (soporte hasta 2029), compatible con el `setup.sql` del proyecto y su imagen oficial trae `healthcheck.sh`, que usamos para que la web no arranque antes que la BD (`depends_on: condition: service_healthy`). |
| **Versiones fijadas** (`mariadb:11.4`, `php:8.3-apache`) | `latest` | `latest` puede cambiar de versión mayor entre dos `docker compose pull` y romper la app el día de la defensa. Fijar la rama menor mantiene parches de seguridad sin saltos mayores. |
| **Secretos por variables de entorno desde `.env`** (no versionado) | Credenciales en `config.php` (como el original, hallazgo H-08) | `compose.yaml` falla si falta una variable (`${VAR:?Falta ...}`), el `.env` está en `.gitignore` y en `.dockerignore`, así que no entra ni en Git ni en la imagen. |
| **Datos fuera del DocumentRoot** (`/var/lib/tallermoreno/{uploads,budgets}`) | `uploads/` y `presupuestos/` dentro de `/var/www/html` (original) | Lo que no está bajo el DocumentRoot no se puede pedir por URL: una foto subida con código PHP no se puede ejecutar (H-02) y los presupuestos solo salen por `presupuesto.php` con lista blanca (H-03). |
| **Volúmenes con nombre** (`tm-secure-db-data`, `tm-secure-uploads`) | Bind mounts a carpetas del host | Sobreviven a `docker compose down` y a reconstruir la imagen; los datos no dependen de la ruta del repositorio. Los presupuestos sí van como bind mount de solo lectura (`:ro`) porque son ficheros que se gestionan desde fuera. |
| **`restart: unless-stopped`** | `always` / sin política | La app vuelve sola tras reinicio de la VM o caída del proceso (demostrado en `03-persistencia-reinicio.txt`), pero si un administrador la para a propósito se queda parada. |

## 1.4 Arranque

```bash
cd ~/proyectos/findeval-tallermoreno/deploy/secure
sudo docker compose --env-file .env up -d --build
sudo docker compose ps          # web Up, db Up (healthy)
```

Orden garantizado: `db` arranca, `healthcheck.sh --connect --innodb_initialized` pasa, y entonces
arranca `web`. El firewall lo carga antes el servicio `taller-moreno-firewall.service` (ver [02](02-red-y-flujos.md)).
