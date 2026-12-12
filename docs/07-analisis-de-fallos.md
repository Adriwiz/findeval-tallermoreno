# 7. Análisis de fallos (requisito 10)

El diseño tiene **una VM** para la aplicación (opción A). El requisito habla de "más de una máquina";
aun así se documenta qué pasa si falla cada pieza, porque es parte del diseño y lo pueden preguntar.

| Falla | Qué se pierde | Qué NO se pierde | Recuperación | Cómo se demuestra |
|---|---|---|---|---|
| Contenedor `tm-public-web` | La web pública (horario y tarifas) | Todo el panel y la BD: no dependen de ella | `restart: unless-stopped` | `sudo docker kill tm-public-web` → el panel sigue en `:8443` |
| Certificado de cliente perdido o caducado | Acceso al panel desde ese navegador | Servicio y datos; el resto de certificados | Emitir otro con `generar-pki.sh` (la CA se guarda fuera de la VM) | — |
| Contenedor `tm-secure-web` (proceso muere) | La web segura durante unos segundos | Datos (BD y fotos en volúmenes); entorno vulnerable | `restart: unless-stopped` lo relanza solo | `sudo docker kill tm-secure-web; sleep 5; sudo docker ps` → vuelve a `Up` |
| Contenedor `tm-secure-db` | Login y panel: `db.php` devuelve **500 "Servicio temporalmente no disponible"** sin detalles; `info.php` responde 503 | Los datos (volumen `tm-secure-db-data`); la web sigue sirviendo y no filtra el error | Docker reinicia la BD; la web reconecta en la siguiente petición | `sudo docker stop tm-secure-db` + `curl` al login → 500 genérico; `docker logs tm-secure-web` muestra el error real |
| Volumen de BD corrupto o borrado | **Todos los datos** del taller | El código y la configuración (en Git) | ⚠ No hay copia de seguridad todavía. Propuesta: `mariadb-dump` diario a `/var/backups/tallermoreno/` vía `systemd timer`, fuera del volumen | — |
| `taller-moreno-firewall.service` no arranca | **Seguridad**: quedan solo las reglas de Docker (todo lo publicado accesible desde donde escuche) | Que el puerto seguro solo escuche en `.57.10` (la publicación por IP no depende del firewall) | `systemctl status`; las políticas `DROP` del script | Es la razón de la doble barrera (ver [06](06-docker-vs-firewall.md)) |
| Docker Engine | Las dos aplicaciones | SSH (está en el host), datos en volúmenes | `systemctl restart docker`; los contenedores vuelven por su política de reinicio | — |
| VM `TALLER01` completa | Todo el servicio | Código y configuración en GitHub; snapshot de VMware | Revertir snapshot (minutos) | Snapshot antes de la defensa |
| Kali | Nada del servicio | Todo | — | — |
| Host Windows / VMware | Todo el laboratorio | GitHub | Reinstalar VMware y volver a importar las VMs | — |

## Justificación

| Decisión | Alternativa | Por qué |
|---|---|---|
| Aceptar la VM como punto único de fallo | Réplica o segunda VM | Lo marca la opción A y los recursos del host. Lo compensamos con recuperación rápida (snapshots, reconstrucción desde Git en minutos) |
| Fallo de BD = error genérico 500 | Mostrar el error de MySQL | El error real va a los logs; al usuario no se le da información del sistema (H-11) |
| Backups fuera del volumen de Docker | Confiar en el volumen | Un `docker compose down -v` o un error borra el volumen y la copia a la vez |
