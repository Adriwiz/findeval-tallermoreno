# Memoria técnica — Taller Moreno (Opción A)

Documentación de infraestructura y configuración para la entrega `Apellido_Nombre_FinEval.pdf`.
Cubre los requisitos 1 a 11 y el 15 del enunciado. La auditoría de código (requisitos 12 a 14)
está en [`informe.md`](../informe.md) (PR #1) y aquí solo se resume.

> **Convención de esta memoria.** Todo lo que aparece como hecho está respaldado por un fichero
> del repositorio (configuración o evidencia, enlazado). Lo que todavía no se ha comprobado en la
> VM aparece marcado como **⚠ PENDIENTE** con el comando exacto para obtener la prueba. No hay
> resultados inventados: si una prueba no está en `evidencias/`, no se da por cumplida.

## Índice

| Doc | Contenido | Requisitos |
|---|---|---|
| [01-arquitectura.md](01-arquitectura.md) | Componentes, por qué una VM, por qué Docker, imágenes y versiones | 1, 9 (parte), 15 |
| [02-red-y-flujos.md](02-red-y-flujos.md) | Diagrama, direccionamiento, tabla de flujos, política por defecto, reglas comentadas | 2, 3, 15 |
| [03-administracion.md](03-administracion.md) | SSH y panel solo desde gestión, verificación adicional | 4, 6, 15 |
| [04-base-de-datos-y-aislamiento.md](04-base-de-datos-y-aislamiento.md) | Quién toca la BD, privilegios mínimos, qué pasa si cae la web | 5, 7, 15 |
| [05-bastionado.md](05-bastionado.md) | Checklist de bastionado Apache/PHP con evidencias | 8, 15 |
| [06-docker-vs-firewall.md](06-docker-vs-firewall.md) | Experimento: puertos publicados frente al firewall del host | 9 |
| [07-analisis-de-fallos.md](07-analisis-de-fallos.md) | Qué se pierde y qué no si falla cada pieza | 10 |
| [08-estrategia-de-tests.md](08-estrategia-de-tests.md) | Suite unitaria + integración, qué cubre y qué no | 11 |
| [09-resumen-auditoria.md](09-resumen-auditoria.md) | Resumen de hallazgos y correcciones (enlaza a `informe.md`) | 12-14 (resumen) |
| [10-pendientes.md](10-pendientes.md) | Lo que falta para cumplir, con comandos para capturar evidencias | todos |

## Estado de los requisitos

Leyenda: ✅ hecho y con evidencia · 🟡 hecho pero falta evidencia o documentación · ❌ no cumple todavía.

| # | Requisito | Estado | Dónde se demuestra / qué falta |
|---|---|---|---|
| 1 | Aplicación completa funcionando | ✅ | `tests/run-all.sh` (login, panel, subida, presupuesto, logout) y `evidencias/07-aislamiento-red/03-persistencia-reinicio.txt` (HTTP 200 tras reinicio) |
| 2 | Red diseñada, documentada, DROP por defecto | 🟡 | Políticas `INPUT DROP` y `FORWARD DROP` en IPv4 e IPv6 (`05-firewall-definitivo.txt`). Falta volcar la cadena `TM-HOST-INPUT` y el papel de `ens38` |
| 3 | Solo lo público publicado; lo interno no | 🟡 | Web pública estática nueva (`deploy/public`) en LAB-NET; panel solo en gestión; MariaDB sin puerto y red `internal`. Probado en laboratorio local; falta aplicarlo en la VM y capturar evidencias |
| 4 | Admin y SSH solo desde gestión con verificación adicional | 🟡 | Panel: solo `192.168.57.1` + certificado de cliente (mTLS, implementado y probado en local). SSH: escucha solo en `192.168.57.10:22`; falta confirmar solo-clave y guardar evidencia |
| 5 | BD solo para quien la necesita | 🟡 | Red de BD interna y sin puerto; `02-privilegios.sh` deja al usuario de la app solo con lo que usa el código y `root` solo en localhost. Probado en local (`DROP TABLE` denegado); falta aplicarlo en la VM |
| 6 | Panel con verificación adicional; sin ella no se ve ni el login | 🟡 | HTTPS en `:8443` con `SSLVerifyClient require`: sin certificado el handshake falla (`alert certificate required`). Test automático en la integración (bloque 0). Falta aplicarlo en la VM |
| 7 | Si cae la web pública, no se llega directo a BD ni panel | 🟡 | La web pública es otro contenedor, sin PHP, sin credenciales, en su propia red y con DROP hacia los demás bridges. Falta aplicarlo en la VM y demostrarlo |
| 8 | Bastionado con evidencias | 🟡 | Configuración hecha (`apache-hardening.conf`, `php-hardening.ini`). Faltan capturas de cabeceras, métodos, índices, timeouts y logs |
| 9 | Docker justificado y probado contra el firewall | 🟡 | Reglas `DOCKER-USER` y persistencia probadas. Falta la evidencia del "antes" (el puerto publicado se salta `INPUT DROP`) |
| 10 | Análisis de fallo | ✅ (documental) | Una sola VM; análisis en [07](07-analisis-de-fallos.md) |
| 11 | Tests unitarios + integración, qué cubre y qué no | 🟡 | 20 unitarios + 34 integración (2 nuevas de mTLS). Falta guardar la salida en `evidencias/` |
| 15 | Justificación técnica | ✅ (este documento) | Cada doc tiene su tabla "Decisión / Alternativa / Por qué" |
