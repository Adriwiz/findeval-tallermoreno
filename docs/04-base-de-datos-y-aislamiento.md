# 4. Base de datos y contención (requisitos 5 y 7)

## 4.1 Quién toca la base de datos hoy

| Control | Estado | Evidencia |
|---|---|---|
| MariaDB sin puerto publicado | ✅ | `compose.yaml` sin `ports:` en `db`; `03-persistencia-reinicio.txt` muestra `3306/tcp` sin mapeo a IP del host |
| Red de BD `internal: true` | ✅ | `tm-secure-back` solo la comparten `web` y `db`; Docker no le da gateway hacia fuera |
| Web vulnerable no llega a la BD segura | ✅ | `DOCKER-USER` 3-10; contadores de bloqueo en `02-firewall-bloqueos.txt` |
| Credenciales fuera del código | ✅ | `config.php` lee `getenv()`; `.env` fuera de Git y de la imagen |
| La app no usa root | ✅ | Usa `MARIADB_USER`. El root solo lo usa el script de inicialización |
| **Privilegios mínimos del usuario de la app** | ✅ en repo (`02-privilegios.sh`), ⚠ aplicar en la VM | La imagen oficial de MariaDB concede a `MARIADB_USER` **`ALL PRIVILEGES` sobre `MARIADB_DATABASE`**: puede hacer `DROP TABLE`, `ALTER`, `CREATE`… |
| Root solo desde localhost del contenedor | ✅ en repo (`MARIADB_ROOT_HOST: localhost`), ⚠ aplicar en la VM | Sin `MARIADB_ROOT_HOST` la imagen crea `root@'%'`: accesible desde `tm-secure-web` si alguien conoce la contraseña |

## 4.2 Lo que la aplicación necesita realmente

Sacado del código de `deploy/secure/app/` (todas las consultas):

| Fichero | Consulta | Privilegio necesario |
|---|---|---|
| `login.php` | `SELECT id, nombre, email, password FROM personal WHERE email = ?` | `SELECT` en `personal` |
| `login.php` | `UPDATE personal SET password = ? WHERE id = ?` (rehash) | `UPDATE (password)` en `personal` |
| `panel.php` | `SELECT ... FROM citas JOIN clientes` | `SELECT` en `citas`, `clientes` |
| `panel.php` | `UPDATE citas SET estado = ?` / `SET observaciones = CONCAT(...)` | `UPDATE (estado, observaciones)` en `citas` |
| `info.php` | `SELECT 1` | ninguno extra |

No hay `INSERT`, `DELETE` ni DDL en ninguna parte.

## 4.3 Corrección (implementada y probada en laboratorio local)

1. `compose.yaml` (servicio `db`): añadir `MARIADB_ROOT_HOST: localhost`.
2. Nuevo `deploy/secure/db-init/02-privilegios.sh`, montado en `/docker-entrypoint-initdb.d/`.
   La imagen ejecuta los scripts de esa carpeta **después** de crear el usuario de `MARIADB_USER`,
   y solo en la primera inicialización (con el volumen ya creado hay que lanzarlo a mano o recrear
   el volumen). Se hace en `.sh` y no en `.sql` porque así lee el nombre del usuario y de la BD del
   entorno en lugar de escribirlos en el repo:

```bash
#!/usr/bin/env bash
# Quita el ALL PRIVILEGES que concede la imagen y deja solo lo que usa el código
set -euo pipefail
mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" <<SQL
REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${MARIADB_USER}'@'%';
GRANT SELECT                                 ON \`${MARIADB_DATABASE}\`.personal TO '${MARIADB_USER}'@'%';
GRANT UPDATE (password)                      ON \`${MARIADB_DATABASE}\`.personal TO '${MARIADB_USER}'@'%';
GRANT SELECT                                 ON \`${MARIADB_DATABASE}\`.clientes TO '${MARIADB_USER}'@'%';
GRANT SELECT, UPDATE (estado, observaciones) ON \`${MARIADB_DATABASE}\`.citas    TO '${MARIADB_USER}'@'%';
SQL
```

   Nota: `SELECT` en `citas` y `personal` hace falta también para los `UPDATE ... WHERE id = ?`,
   porque MariaDB exige leer las columnas del `WHERE`. Se puede afinar más restringiendo el host
   a la subred del backend (`'usuario'@'172.30.40.%'`).

Resultado en el laboratorio local (12-dic, volumen nuevo):

```text
GRANT USAGE ON *.* TO `tm_app`@`%`
GRANT SELECT ON `tallermoreno_secure`.`clientes` TO `tm_app`@`%`
GRANT SELECT, UPDATE (`password`) ON `tallermoreno_secure`.`personal` TO `tm_app`@`%`
GRANT SELECT, UPDATE (`observaciones`, `estado`) ON `tallermoreno_secure`.`citas` TO `tm_app`@`%`
mysql.user: root solo en localhost (+ healthcheck en 127.0.0.1/::1/localhost, tm_app en %)
Desde tm-secure-web:  DROP command denied to user 'tm_app'@'172.30.40.3' for table `citas`
Desde tm-secure-web:  Access denied for user 'root'@'172.30.40.3'
```

La suite de integración completa pasa con estos privilegios (login, cambio de estado, notas, rehash).

**En la VM:** el script solo se ejecuta al inicializar un volumen vacío. Con el volumen actual, o
se recrea (`sudo docker compose down -v && sudo docker compose up -d`, se pierden los datos de
prueba) o se ejecuta una vez a mano:
`sudo docker exec tm-secure-db bash /docker-entrypoint-initdb.d/02-privilegios.sh` (tras `up -d` con el nuevo montaje).
Para `MARIADB_ROOT_HOST`, que también solo actúa al inicializar, a mano: `DROP USER 'root'@'%';`.

**Prueba a guardar en `evidencias/11-bd-privilegios/`:**

```bash
sudo docker exec -it tm-secure-db mariadb -uroot -p -e "SHOW GRANTS FOR '<usuario>'@'%'; SELECT user, host FROM mysql.user;"
# Desde el contenedor web, con el usuario de la app: tiene que fallar
sudo docker exec -it tm-secure-web php -r '$c=new mysqli("db",getenv("DB_USER"),getenv("DB_PASS"),getenv("DB_NAME"));$c->query("DROP TABLE citas");'
# → ERROR 1142: DROP command denied to user ...
```

| Decisión | Alternativa | Por qué |
|---|---|---|
| Privilegios por columna | `SELECT, UPDATE` en toda la BD | Si alguien consigue una SQLi nueva o ejecuta código en la web, no puede borrar tablas, crear usuarios ni cambiar a qué cliente pertenece una cita. El coste es mantener el script cuando cambie el código |
| `MARIADB_ROOT_HOST=localhost` | `root@'%'` | El root solo hace falta para administrar, desde dentro del contenedor de BD (`docker exec`), lo que ya exige `sudo` en la VM |

## 4.4 Requisito 7: si comprometen la web, ¿llegan a la BD o al panel?

**Con el diseño original (un único contenedor web publicado) sí llegaban.** Era el punto débil del
monolito de la opción A. Si alguien ejecuta código en `tm-secure-web`:

| Qué obtiene | Por qué |
|---|---|
| Las credenciales de BD | Están en el entorno del proceso (`getenv('DB_PASS')`, `/proc/self/environ`) |
| Conexión a la BD | `tm-secure-web` está en `tm-secure-back` |
| El panel | Es el mismo código y el mismo proceso |

Lo que **ya** limita el daño:

- No puede salir a Internet (D5) ni tocar el host (D6) ni el otro entorno (D4).
- El contenedor no tiene privilegios: `no-new-privileges`, Apache como `www-data`, código propiedad de `root` con `0640` (no lo puede modificar: `06-permisos.txt`), `pids_limit` y `mem_limit`.
- Con 4.3 aplicado, a la BD solo puede hacer lo mismo que el panel.

Con el diseño final ([03 §3.4](03-administracion.md#34-qué-es-público-decisión-tomada)) el servidor público es `tm-public-web`, y comprometerlo da:

| Qué obtiene | Por qué no llega más lejos |
|---|---|
| Ficheros HTML/CSS de solo lectura | No hay PHP ni CGI cargados: aunque subiera un fichero, no se ejecuta. El sistema de ficheros es `read_only` |
| Ninguna credencial | El contenedor no tiene variables de BD ni secretos |
| Ninguna ruta hacia la BD | No está en `tm-secure-back`; y `DOCKER-USER` tira todo `br-tmpublic-f → br-tmsecure-*` |
| Ninguna ruta hacia el panel | Ídem (`br-tmpublic-f → br-tmsecure-f` DROP) y, aunque llegase, el panel pide certificado de cliente |
| Ni salida a Internet ni al host | DROP `br-tmpublic-f → ens*` e `INPUT -i br-tmpublic-f -j DROP` |

**Demostración (⚠ en la VM):** `sudo docker run --rm --network tm-public-front alpine sh -c 'nc -zv -w3 172.30.40.2 3306; nc -zv -w3 172.30.30.2 443'`
→ ambos *timeout* (simula un atacante con shell en la red de la web pública).

| Decisión | Alternativa | Por qué |
|---|---|---|
| Separar público y panel en contenedores y redes distintas | Dejar un solo contenedor y confiar en el código corregido | El req. 7 pide contención aunque el código falle. Una corrección de código protege contra los fallos que conocemos; la separación de red protege contra los que no |
| Separar en contenedores (misma VM) | Otra VM para el panel | Misma garantía de red con menos RAM; con una VM más el host (16 GB) no aguanta Kali + 2 VMs con margen |
