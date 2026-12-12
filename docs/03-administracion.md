# 3. Accesos de administración (requisitos 4 y 6)

## 3.1 Estado actual (comprobado)

| Acceso | Dónde escucha | Quién puede llegar | Evidencia |
|---|---|---|---|
| SSH | `192.168.57.10:22` (solo MGMT) | Lo que permita `TM-HOST-INPUT` ⚠ | `05-firewall-definitivo.txt`, sección SSH (`ss -ltnp`) |
| Web segura (login + panel) | `192.168.57.10:8082` (solo MGMT), HTTP | Solo `192.168.57.1` | `04-publicacion-final.txt`, `DOCKER-USER` regla 12 |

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

### Pasos (⚠ PENDIENTE de implementar)

```bash
# En TALLER01, fuera del repo (las claves privadas NO se versionan: *.key y *.pem están en .gitignore)
mkdir -p ~/pki-tallermoreno && cd ~/pki-tallermoreno && umask 077
# 1. CA propia del taller
openssl req -x509 -newkey rsa:3072 -sha256 -days 365 -nodes \
  -keyout ca.key -out ca.crt -subj "/CN=Taller Moreno Admin CA"
# 2. Certificado de servidor para el panel
openssl req -newkey rsa:3072 -nodes -keyout server.key -out server.csr -subj "/CN=panel.tallermoreno.lab"
openssl x509 -req -in server.csr -CA ca.crt -CAkey ca.key -CAcreateserial -days 365 -sha256 \
  -extfile <(printf "subjectAltName=IP:192.168.57.10,DNS:panel.tallermoreno.lab") -out server.crt
# 3. Certificado de cliente para el administrador (se importa en el navegador del host como .p12)
openssl req -newkey rsa:3072 -nodes -keyout adrian.key -out adrian.csr -subj "/CN=adrian-admin"
openssl x509 -req -in adrian.csr -CA ca.crt -CAkey ca.key -CAcreateserial -days 180 -sha256 \
  -extfile <(printf "extendedKeyUsage=clientAuth") -out adrian.crt
openssl pkcs12 -export -inkey adrian.key -in adrian.crt -certfile ca.crt -out adrian.p12
```

VirtualHost del panel (`deploy/secure/app/admin-ssl.conf`, montando `server.crt`, `server.key`
y `ca.crt` como secretos de solo lectura):

```apache
<VirtualHost *:443>
    ServerName panel.tallermoreno.lab
    SSLEngine on
    SSLProtocol -all +TLSv1.2 +TLSv1.3        # Sin SSLv3/TLS1.0/1.1 (vulnerables)
    SSLCertificateFile    /run/secrets/server.crt
    SSLCertificateKeyFile /run/secrets/server.key
    SSLCACertificateFile  /run/secrets/ca.crt
    SSLVerifyClient require                   # Sin certificado de cliente válido: no hay respuesta HTTP
    SSLVerifyDepth 1
    Header always set Strict-Transport-Security "max-age=31536000"
</VirtualHost>
```

En el Dockerfile: `a2enmod ssl` y en `compose.yaml` publicar `192.168.57.10:8443:443` en lugar de `:8082:80`
(y actualizar `ctorigdstport` de la regla 12).

**Prueba a guardar en `evidencias/10-mtls/`:**

```bash
curl -vk https://192.168.57.10:8443/login.php                     # → handshake failure / alert certificate required
curl -vk --cert adrian.crt --key adrian.key https://192.168.57.10:8443/login.php   # → 200 y el formulario
```

| Decisión | Alternativa | Por qué |
|---|---|---|
| **mTLS** (certificado de cliente) | HTTP Basic delante del login; VPN (WireGuard); lista de IPs | Basic Auth sí muestra un diálogo y viaja en cada petición (en HTTP, en claro). Una VPN es otra pieza que mantener y demostrar. La IP sola ya la tenemos y no identifica a la persona. mTLS identifica al **equipo** con una clave que no viaja, cifra el canal (el login ya no va en claro) y se comprueba antes de PHP |
| CA propia | Certificado público (Let's Encrypt) | Es una red de laboratorio sin dominio público, y la CA de cliente **tiene** que ser nuestra: queremos que solo valgan los certificados que emitimos nosotros |
| Validez 180 días para clientes | Sin caducidad | Un certificado perdido deja de valer solo; para revocarlo antes, CRL (`SSLCARevocationFile`) |

## 3.4 Decisión pendiente: qué es "público"

El código de Taller Moreno **no tiene ninguna página para clientes**: todas las rutas (`login`,
`panel`, `subir`, `presupuesto`, `info`, `tarifas`) son del personal. Por eso en el entorno seguro
hoy no hay nada publicado en LAB-NET, y los requisitos 3, 6 y 7 (que hablan de "servidor público" y
de "panel") no se pueden demostrar tal cual. Propuesta recomendada:

| Pieza | Contenedor | Publicado en | Contiene | Credenciales de BD |
|---|---|---|---|---|
| Web pública | `tm-public-web` (Apache, solo estáticos) | `192.168.56.10:8080` (LAB-NET = "Internet") | Página del taller: horario, contacto, tarifas orientativas | **Ninguna**, y no está en `tm-secure-back` |
| Panel | `tm-secure-web` (el actual) | `192.168.57.10:8443` con mTLS | login, panel, subir, presupuesto, info | Usuario de la app con privilegios mínimos ([04](04-base-de-datos-y-aislamiento.md)) |

Con esto: el req. 3 se demuestra (lo público se ve desde Kali; la BD y el panel no), el 6 con mTLS, y el 7
porque comprometer `tm-public-web` no da ni credenciales ni ruta de red hacia la BD ni hacia el panel
(redes distintas + `DOCKER-USER` 3-10 ampliado al nuevo bridge).
