# 2. Red, flujos y política por defecto

> Este documento describe el **diseño final** (web pública separada y panel con mTLS). Las
> reglas comentadas de §2.4 son las que hay **hoy** en la VM (evidencia del 07-dic); los cambios
> para llegar al diseño final están en `deploy/host/reglas-publico-y-mtls.sh`.

## 2.1 Esquema

```mermaid
flowchart LR
    subgraph MGMT["MGMT-NET 192.168.57.0/24 (VMnet host-only, gestión)"]
        ADM["Host Windows 11<br/>192.168.57.1<br/>navegador + cliente SSH"]
    end
    subgraph LAB["LAB-NET 192.168.56.0/24 (VMnet host-only, 'Internet' del laboratorio)"]
        KALI["KALI01<br/>192.168.56.20"]
    end
    subgraph VM["TALLER01 — Ubuntu 24.04 — INPUT DROP / FORWARD DROP"]
        SSH["sshd<br/>192.168.57.10:22"]
        subgraph PUB["Web pública"]
            PF["tm-public-front 172.30.50.0/24<br/>br-tmpublic-f"]
            PW["tm-public-web<br/>172.30.50.2 / Apache estático :80"]
        end
        subgraph SEC["Entorno seguro (panel)"]
            SF["tm-secure-front 172.30.30.0/24<br/>br-tmsecure-f"]
            SW["tm-secure-web<br/>172.30.30.2 / Apache HTTPS :443 + mTLS"]
            SB["tm-secure-back 172.30.40.0/24<br/>br-tmsecure-b (internal)"]
            SD["tm-secure-db<br/>MariaDB :3306 (sin publicar)"]
        end
        subgraph VUL["Entorno vulnerable"]
            VF["tm-vuln-front 172.30.10.0/24<br/>br-tmvuln-f"]
            VW["tm-vulnerable-web<br/>172.30.10.2 / Apache :80"]
            VB["tm-vuln-back 172.30.20.0/24<br/>br-tmvuln-b (internal)"]
            VD["tm-vulnerable-db<br/>MariaDB :3306 (sin publicar)"]
        end
    end
    ADM -- "TCP 22 (SSH)" --> SSH
    ADM -- "TCP 8443 → DNAT :443 (cert. cliente)" --> SW
    KALI -- "TCP 8080 → DNAT :80" --> PW
    KALI -- "TCP 8081 → DNAT :80" --> VW
    SW -- "TCP 3306" --> SD
    VW -- "TCP 3306" --> VD
    KALI -. "DROP" .-x SW
    KALI -. "DROP" .-x SSH
    PW -. "DROP" .-x SD
    PW -. "DROP" .-x SW
```

Versión en texto (para el PDF si no se renderiza Mermaid):

```
 MGMT-NET 192.168.57.0/24                     LAB-NET 192.168.56.0/24
 ┌──────────────────────┐                     ┌──────────────────────┐
 │ Host Win11 .57.1     │                     │ KALI01 .56.20        │
 └─────────┬────────────┘                     └──────────┬───────────┘
   22, 8443│ (mTLS)                              8080, 8081│
 ┌─────────┴──────── TALLER01 (ens33 .57.10 | ens37 .56.10) ┴──────────────┐
 │  sshd :22 (solo .57.10)                                                  │
 │  ┌── PÚBLICO ─────────────────┐                                          │
 │  │ front 172.30.50.0/24       │  sin red hacia BD ni panel               │
 │  │   tm-public-web .2 :80 ◄─8080  (solo estáticos, sin credenciales)     │
 │  └────────────────────────────┘                                          │
 │  ┌── SEGURO (panel) ───────────────┐  ┌── VULNERABLE ─────────────┐      │
 │  │ front 172.30.30.0/24            │  │ front 172.30.10.0/24      │      │
 │  │   tm-secure-web .2 :443 ◄─8443  │  │   tm-vulnerable-web .2 :80◄─8081 │
 │  │ back 172.30.40.0/24 (internal)  │  │ back 172.30.20.0/24 (int.)│      │
 │  │   tm-secure-db :3306            │  │   tm-vulnerable-db :3306  │      │
 │  └─────────────────────────────────┘  └───────────────────────────┘      │
 │  Entre los tres entornos: DROP en ambos sentidos (DOCKER-USER)           │
 └──────────────────────────────────────────────────────────────────────────┘
```

## 2.2 Direccionamiento

| Red | Rango | Tipo | Miembros | Por qué existe |
|---|---|---|---|---|
| MGMT-NET | 192.168.57.0/24 | VMnet host-only | Host `.1`, TALLER01 `ens33` `.10` | Red de administración: SSH y web segura. Host-only para que nada fuera del PC llegue a ella |
| LAB-NET | 192.168.56.0/24 | VMnet host-only | Kali `.20`, TALLER01 `ens37` `.10` | Simula Internet / red no confiable. Separada de gestión para que el atacante no vea el SSH ni el panel |
| `ens38` | ⚠ PENDIENTE | ⚠ (¿NAT?) | TALLER01 | Confirmar con `ip -br a` y `ip route`. Si es NAT para `apt`, documentarlo y explicar que los contenedores no salen por ella (reglas 28, 31, 34, 37) |
| tm-public-front | 172.30.50.0/24 | bridge `br-tmpublic-f` | tm-public-web | Única red con algo publicado hacia LAB-NET. No la comparte ningún otro contenedor |
| tm-secure-front | 172.30.30.0/24 | bridge `br-tmsecure-f` | tm-secure-web | Red por la que entra el tráfico publicado al contenedor web |
| tm-secure-back | 172.30.40.0/24 | bridge **internal** `br-tmsecure-b` | tm-secure-web, tm-secure-db | Solo web↔BD. `internal: true` = Docker no le da salida ni permite publicar puertos |
| tm-vuln-front | 172.30.10.0/24 | bridge `br-tmvuln-f` | tm-vulnerable-web | Ídem, entorno vulnerable |
| tm-vuln-back | 172.30.20.0/24 | bridge internal `br-tmvuln-b` | tm-vulnerable-web, tm-vulnerable-db | Ídem |

**Por qué rangos y nombres de bridge fijos:** Docker asigna por defecto subredes 172.17-31.x y
bridges `br-<id aleatorio>`. Con subred e interfaz fijas (`com.docker.network.bridge.name`) las
reglas del firewall pueden referirse a `br-tmsecure-f` y siguen siendo válidas tras recrear las redes.

## 2.3 Tabla de flujos

Todo lo que no aparece en esta tabla está **denegado** (políticas `INPUT DROP`, `FORWARD DROP`
en IPv4 e IPv6 y DROP explícitos en `DOCKER-USER`).

| # | Origen | Destino | Puerto/proto | Acción | Regla que lo implementa | Por qué |
|---|---|---|---|---|---|---|
| F1 | Host 192.168.57.1 | TALLER01 192.168.57.10 | TCP 22 | ✅ Permitir | `TM-HOST-INPUT` ⚠ volcar; sshd escucha solo en `.57.10` | Administración del servidor solo desde gestión (req. 4) |
| F2 | Host 192.168.57.1 **con certificado de cliente** | tm-secure-web (172.30.30.2:443) vía 192.168.57.10:8443 | TCP (TLS) | ✅ Permitir | `DOCKER-USER` regla 12 (`ctorigdst 192.168.57.10 ctorigdstport 8443`) + `SSLVerifyClient require` | Panel solo desde el puesto de gestión y solo con el certificado emitido por nuestra CA (req. 4 y 6) |
| F2b | Cualquiera de LAB-NET | tm-public-web (172.30.50.2:80) vía 192.168.56.10:8080 | TCP | ✅ Permitir | `DOCKER-USER` nueva (`ctorigdstport 8080`) | Lo único público (req. 3) |
| F3 | Kali 192.168.56.20 | tm-vulnerable-web (172.30.10.2:80) vía 192.168.56.10:8081 | TCP | ✅ Permitir | `DOCKER-USER` regla 11 | Reproducir los exploits de la auditoría sin tocar el entorno seguro |
| F4 | tm-secure-web | tm-secure-db | TCP 3306 | ✅ Permitir | Tráfico dentro del bridge `br-tmsecure-b`: no casa con ninguna regla de `DOCKER-USER` y lo acepta la cadena de Docker para la misma red | La app necesita la BD |
| F5 | tm-vulnerable-web | tm-vulnerable-db | TCP 3306 | ✅ Permitir | Ídem en `br-tmvuln-b` | Ídem |
| F6 | Respuestas de F1-F5 | — | — | ✅ Permitir | `RELATED,ESTABLISHED` (regla 25 y reglas de `INPUT`) | Firewall con estado: solo pasan respuestas a conexiones permitidas |
| D1 | LAB-NET (Kali) | TALLER01 :22, :8443 y cualquier puerto del host | todos | ❌ DROP | `INPUT DROP` + `DOCKER-USER` 17-20 | El atacante no debe ver ni el SSH ni la app segura |
| D2 | MGMT-NET (salvo F2) | contenedores | todos | ❌ DROP | `DOCKER-USER` 13-16 | Aunque estés en gestión, solo el host `.57.1` entra a la web segura |
| D3 | LAB-NET ↔ MGMT-NET (enrutado a través de la VM) | — | todos | ❌ DROP | `DOCKER-USER` 1-2 | Docker activa `ip_forward`, lo que convierte la VM en router; sin estas reglas Kali podría alcanzar la red de gestión |
| D4b | Web pública ↔ cualquier otro bridge (panel, BD, vulnerable) | — | todos | ❌ DROP | `DOCKER-USER` nuevas (bloque 1 de `reglas-publico-y-mtls.sh`) | Req. 7: comprometer la web pública no da ruta hacia la BD ni el panel |
| D4 | Entorno vulnerable ↔ entorno seguro | — | todos | ❌ DROP | `DOCKER-USER` 3-10 | Un RCE en el vulnerable (H-02) no puede saltar al seguro. Hay contadores >0 en `02-firewall-bloqueos.txt` (reglas 18 y 21): se probó y se bloqueó |
| D5 | Cualquier contenedor | ens33 / ens37 / ens38 (salida) | todos | ❌ DROP | `DOCKER-USER` 26-37 | Sin salida a Internet: una webshell no puede descargar herramientas ni abrir una shell inversa |
| D6 | Contenedores | el propio host (INPUT) | todos | ❌ DROP | `INPUT -i br-* -j DROP` | Un contenedor comprometido no llega al sshd ni a otros servicios del host |
| D7 | Cualquiera | MariaDB 3306 | TCP | ❌ No publicado | `compose.yaml` sin `ports:` en `db` + red `internal` | Req. 3 y 5 |

## 2.4 Reglas comentadas

Fuente: `evidencias/07-aislamiento-red/05-firewall-definitivo.txt` (07-dic-2026, 22:46 UTC).

```text
-P INPUT DROP                       # Política por defecto: todo lo que llega al host se tira
-A INPUT -j TM-HOST-INPUT           # Cadena propia: loopback, ESTABLISHED, SSH desde .57.1 (⚠ volcar)
-A INPUT -i br-tm* --ctstate RELATED,ESTABLISHED -j ACCEPT   # respuestas que el host pidió a los contenedores
-A INPUT -i br-tm* -j DROP          # Contenedor → host: prohibido (D6)
-P FORWARD DROP                     # Política por defecto del tráfico enrutado
-A FORWARD -j DOCKER-USER           # Docker garantiza que DOCKER-USER se evalúa ANTES que sus propias reglas
```

`DOCKER-USER` (orden importante: se evalúa de arriba abajo y gana la primera que coincide):

| Reglas | Qué hacen | Por qué en este orden |
|---|---|---|
| 1-2 | DROP entre `ens37` y `ens33` | Primero lo más grave: impedir que la VM enrute LAB↔MGMT |
| 3-10 | DROP entre bridges de los dos entornos | Antes del ACCEPT de estado, para que ni siquiera una conexión "establecida" cruce entornos |
| 11 | ACCEPT Kali → vuln-web :80 si el destino original era `192.168.56.10:8081` | Se usa `conntrack --ctorigdst/--ctorigdstport` porque en FORWARD el paquete ya ha pasado por el DNAT de Docker y su destino es `172.30.10.2:80`; así se filtra por el puerto **publicado** y por **IP de origen** |
| 12 | ACCEPT host `.57.1` → secure-web :80 si el destino original era `192.168.57.10:8082` (pasa a `:443`/`8443` con mTLS) | Ídem; solo un equipo de gestión |
| 13-24 | DROP del resto de entradas desde ens33/ens37/ens38 hacia cualquier bridge | Lo que no casó con 11-12 se tira aquí, en vez de dejar que lo acepten las reglas de Docker |
| 25 | RETURN si `RELATED,ESTABLISHED` | Las respuestas de los contenedores a F2/F3 salen |
| 26-37 | DROP de todo lo nuevo que salga de un bridge hacia una interfaz física | Sin salida a Internet (D5) |

La política se aplica con `/usr/local/sbin/taller-moreno-firewall.sh`, lanzado por
`taller-moreno-firewall.service` (systemd, `enabled`). Persistencia verificada tras reinicio en
`03-persistencia-reinicio.txt`. **⚠ PENDIENTE:** copiar el script y la unidad al repo
(`deploy/host/`) para que formen parte de la entrega y del ZIP.

## 2.5 Justificación

| Decisión | Alternativa descartada | Por qué |
|---|---|---|
| Dos redes host-only separadas (gestión y laboratorio) | Una sola red, o NAT/bridged | Separar físicamente (a nivel de VMnet) gestión y tráfico no confiable: aunque se equivoque una regla, Kali no está en el mismo segmento L2 que el host de administración, así que no puede hacer ARP spoofing ni escanear el puesto del administrador. Host-only y no bridged para no exponer nada a la red real del aula ("nada fuera del aula") |
| Publicar cada puerto en **una IP concreta** (`192.168.57.10:8082`, `192.168.56.10:8081`) | `ports: "8082:80"` (= `0.0.0.0`) | Con `0.0.0.0` Docker escucha en todas las interfaces, también en LAB-NET. Ligando a una IP, el socket ni existe en la otra red (`04-publicacion-final.txt`). Es una primera barrera independiente del firewall |
| Puertos 8080 (pública), 8081 (vulnerable), 8443 (panel) | 80/443 | Varios entornos comparten la IP de la VM en LAB-NET y necesitan puertos distintos; 8443 deja claro que es HTTPS. En producción real la web pública iría a 443 con certificado público |
| iptables con `DOCKER-USER` | `ufw` | `ufw` filtra en INPUT, pero el tráfico a puertos publicados por Docker va por FORWARD tras el DNAT, así que `ufw deny 8082` **no** lo bloquea (ver [06](06-docker-vs-firewall.md)). `DOCKER-USER` es la cadena que Docker reserva para el usuario y no sobrescribe al reiniciar |
| Filtro por `ctorigdst` | Filtrar por IP interna del contenedor | La IP interna es un detalle de implementación; la regla expresa la política real ("quién puede usar el puerto publicado X") |
| Bloqueo de salida de contenedores | Permitir salida | La app no necesita Internet en ejecución (las imágenes se construyen antes). Cerrar la salida corta la segunda fase de casi cualquier ataque (descargar payloads, exfiltrar, shell inversa) |
| IPv6 con la misma política (`INPUT DROP`, `FORWARD DROP`) | Ignorar IPv6 | Un servicio puede quedar expuesto por IPv6 aunque IPv4 esté cerrado. Se cierra igual |
