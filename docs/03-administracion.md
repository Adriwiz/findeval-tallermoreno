# 3. Accesos de administración (requisitos 4 y 6)

## 3.1 Estado actual (comprobado)

| Acceso | Dónde escucha | Quién puede llegar | Evidencia |
|---|---|---|---|
| SSH | `192.168.57.10:22` (solo MGMT) | Lo que permita `TM-HOST-INPUT` ⚠ | `05-firewall-definitivo.txt`, sección SSH (`ss -ltnp`) |
| Web segura (login + panel) | `192.168.57.10:8082` (solo MGMT), HTTP | Solo `192.168.57.1` | `04-publicacion-final.txt`, `DOCKER-USER` regla 12 |

(Tabla del estado de la VM el 07-dic. El repo ya pasa el panel a `:8443` con mTLS, §3.3.)

Es decir: **el filtrado por red ya está** (requisito 4, primera mitad). Lo que falta es la
**verificación adicional** del requisito 4 y el 6: hoy, desde el host de gestión, cualquiera que
use ese PC ve el formulario de login por HTTP plano.

## 3.2 SSH

### Configuración propuesta / a confirmar

`/etc/ssh/sshd_config.d/10-tallermoreno.conf`:

```text
ListenAddress 192.168.57.10        # El socket solo existe en la red de gestión
PermitRootLogin no                  # Se entra con usuario nominal y se escala con sudo (queda en auth.log)
PasswordAuthentication no           # Solo clave: no hay contraseña que adivinar por fuerza bruta
KbdInteractiveAuthentication no
PubkeyAuthentication yes
AuthenticationMethods publickey     # (o "publickey,keyboard-interactive" si se añade TOTP)
AllowUsers <usuario>@192.168.57.1   # Además del firewall: sshd rechaza otro origen aunque el firewall falle
MaxAuthTries 3
LoginGraceTime 20
ClientAliveInterval 300
ClientAliveCountMax 2
X11Forwarding no
AllowTcpForwarding no               # El SSH no sirve de túnel hacia los contenedores
```

**⚠ PENDIENTE:** guardar en `evidencias/09-ssh/` la salida de
`sudo sshd -T | grep -Ei 'listenaddress|permitroot|passwordauth|authenticationmethods|allowusers|maxauthtries|allowtcpforwarding'`
y un intento fallido desde Kali (`ssh -v adrian@192.168.56.10` → timeout) y con contraseña desde el host
(`ssh -o PubkeyAuthentication=no ...` → `Permission denied (publickey)`).

| Decisión | Alternativa | Por qué |
|---|---|---|
| Verificación adicional de SSH = **clave Ed25519 con passphrase** (algo que tienes + algo que sabes) | Contraseña; TOTP con `libpam-google-authenticator` | Una clave no se puede adivinar por fuerza bruta y la passphrase protege si roban el fichero. TOTP añadiría un tercer factor pero depende de la hora de la VM y de un móvil en la defensa; se deja como mejora |
| Doble control de origen: firewall **y** `AllowUsers ...@192.168.57.1` | Solo firewall | Defensa en profundidad: si en la defensa se abre una regla por error, sshd sigue rechazando |
| `ListenAddress` en la IP de gestión | Escuchar en todas | Un servicio que no escucha en LAB-NET no puede ser atacado desde ahí aunque falle el firewall |

## 3.3 Panel web: verificación adicional con certificado de cliente (mTLS)

**Requisito 6:** "Sin ella, desde fuera no se tiene que ver ni la página de login." Con
`SSLVerifyClient require` en el VirtualHost, Apache corta en el **handshake TLS** si el navegador no
presenta un certificado firmado por nuestra CA: no llega ni una línea de HTML, así que el login no
se ve. Se hace en Apache, antes de PHP: aunque el código del login tuviera un fallo, sin
certificado no se llega a ejecutar.

### Implementación (en el repo, probada en laboratorio local; ⚠ falta aplicarla en la VM)

| Fichero | Qué hace |
|---|---|
| `deploy/secure/pki/generar-pki.sh` | Crea la CA "Taller Moreno Admin CA", el certificado del servidor (SAN `IP:192.168.57.10`) y un certificado de cliente `clientAuth` de 180 días, exportado a `.p12` con contraseña. Las claves no se versionan (`.gitignore`) |
| `deploy/secure/app/admin-ssl.conf` | VirtualHost `*:443`: solo TLS 1.2/1.3 con suites ECDHE+AEAD, `SSLVerifyClient require`, `SSLVerifyDepth 1`, HSTS y log con el CN del certificado de cada petición |
| `deploy/secure/app/Dockerfile` | `a2enmod ssl`, quita el VirtualHost y el `Listen` del puerto 80 (solo existe 443), desactiva `autoindex`, `status` y `negotiation`. Lleva un certificado **provisional** solo para que `apachectl configtest` valide la configuración al construir; la clave de su CA se borra, así que si faltaran los certificados reales ningún cliente podría entrar (falla en cerrado) |
| `deploy/secure/compose.yaml` | Publica `192.168.57.10:8443:443` y monta `pki/ca.crt`, `server.crt`, `server.key` de solo lectura |

Resultados en el laboratorio local (12-dic, misma imagen y compose, puerto local):

| Prueba | Resultado |
|---|---|
| `curl --cacert ca.crt https://…/login.php` (sin certificado) | `tlsv13 alert certificate required`, **sin respuesta HTTP** |
| Ídem forzando TLS 1.2 | `alert handshake failure` |
| Certificado autofirmado de otra CA | `alert unknown ca` |
| `curl --cert admin.crt --key admin.key …` | `200`, cabeceras de seguridad + HSTS, cookie `secure; HttpOnly; SameSite=Strict` |
| HTTP plano al 8443 | `400` (Apache no sirve nada por HTTP) |
| Log de Apache | `"HEAD /login.php" 200 cert="admin"`: cada acceso queda atribuido a un certificado |

Pasos en la VM:

```bash
cd ~/proyectos/findeval-tallermoreno/deploy/secure
./pki/generar-pki.sh adrian            # pide la contraseña del .p12
sudo docker compose up -d --build
# Copiar adrian.p12 y ca.crt al host Windows (scp desde el host) e importarlos en el navegador:
#   adrian.p12 → certificados personales;  ca.crt → entidades de certificación raíz de confianza
```

Pruebas a guardar en `evidencias/10-mtls/`: las tres primeras filas de la tabla anterior contra
`https://192.168.57.10:8443`, la de acceso válido y una captura del navegador pidiendo el certificado.

| Decisión | Alternativa | Por qué |
|---|---|---|
| **mTLS** (certificado de cliente) | HTTP Basic delante del login; VPN (WireGuard); lista de IPs | Basic Auth sí muestra un diálogo y viaja en cada petición (en HTTP, en claro). Una VPN es otra pieza que mantener y demostrar. La IP sola ya la tenemos y no identifica a la persona. mTLS identifica al **equipo** con una clave que no viaja, cifra el canal (el login ya no va en claro) y se comprueba antes de PHP |
| CA propia | Certificado público (Let's Encrypt) | Es una red de laboratorio sin dominio público, y la CA de cliente **tiene** que ser nuestra: queremos que solo valgan los certificados que emitimos nosotros |
| Validez 180 días para clientes | Sin caducidad | Un certificado perdido deja de valer solo; para revocarlo antes, CRL (`SSLCARevocationFile`) |

## 3.4 Qué es "público" (decisión tomada)

El código de Taller Moreno **no tiene ninguna página para clientes**: todas sus rutas son del
personal. Decisión (Adrian, 12-dic): **web pública estática separada + panel aparte**.

| Pieza | Contenedor | Publicado en | Contiene | Credenciales de BD |
|---|---|---|---|---|
| Web pública | `tm-public-web` (`httpd:2.4`, solo estáticos) | `192.168.56.10:8080` (LAB-NET = "Internet") | Horario, tarifas orientativas (las de `tarifas.php`), cita previa por teléfono | **Ninguna**; su red `tm-public-front` no la comparte nadie |
| Panel | `tm-secure-web` | `192.168.57.10:8443` con mTLS | login, panel, subir, presupuesto, info | Usuario de la app con privilegios mínimos ([04](04-base-de-datos-y-aislamiento.md)) |

El horario y el texto de la web pública son contenido de ejemplo: cámbialos si quieres.
Bastionado de la web pública en [05 §5.2](05-bastionado.md#52-web-pública-tm-public-web).
