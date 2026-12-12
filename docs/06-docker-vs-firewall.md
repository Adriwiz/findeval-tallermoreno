# 6. Docker frente al firewall del host (requisito 9)

> "No lo busques en Google: PRUÉBALO y enséñame."

> Nota: el experimento se hizo cuando la web segura estaba en `:8082` por HTTP. Con el panel ya
> en `:8443` con mTLS el resultado es el mismo: el filtrado depende de `DOCKER-USER`, no de `INPUT`.

## 6.1 Pregunta

Si la política de `INPUT` es `DROP` y un puerto **no** está permitido, ¿un puerto publicado con
`ports:` en Compose sigue siendo accesible desde otra máquina?

## 6.2 Qué esperamos ver y por qué (hipótesis)

Docker publica un puerto con una regla **DNAT** en `nat/PREROUTING` (cadena `DOCKER`). El
paquete que llega a `192.168.56.10:8082` se reescribe a `172.30.30.2:80` **antes** de decidir la
ruta; como el destino ya no es el host sino un contenedor, el paquete va por `FORWARD`, no por
`INPUT`. Por tanto `INPUT DROP` (o `ufw deny 8082`, que trabaja en `INPUT`) **no lo para**. Solo
lo para una regla en `FORWARD` evaluada antes que las de Docker: la cadena `DOCKER-USER`.

## 6.3 Procedimiento

| Paso | Acción en TALLER01 | Prueba desde Kali (192.168.56.20) | Resultado esperado | Evidencia |
|---|---|---|---|---|
| 0 | Estado inicial: `INPUT DROP`, `DOCKER-USER` vacía, web segura publicada en **todas** las IPs (`ports: "8082:80"`) | `curl -m5 -o /dev/null -w '%{http_code}' http://192.168.56.10:8082/login.php` | **200**: el firewall de `INPUT` no ha servido | ⚠ `evidencias/07-aislamiento-red/01-antes-docker-salta-input.txt` |
| 0b | Misma situación + `sudo iptables -L INPUT -v -n` y `sudo iptables -t nat -L DOCKER -v -n` antes y después del curl | — | Los contadores de `INPUT` **no suben**; los del DNAT de `DOCKER` **sí** | ⚠ mismo fichero |
| 1 | Publicar solo en la IP de gestión: `"192.168.57.10:8082:80"` | El mismo `curl` | Timeout / *connection refused*: el socket ya no existe en `.56.10` | ✅ `04-publicacion-final.txt` (`ss -ltnp`: `8082` solo en `192.168.57.10`) |
| 2 | Volver a publicar en todas las IPs, pero con las reglas de `DOCKER-USER` cargadas | `curl` a `.56.10:8082` | Timeout: la regla 19 (`ens37 → br-tmsecure-f DROP`) lo tira | ✅ en parte: `05-firewall-definitivo.txt` muestra la regla 19 con **5 paquetes** descartados. ⚠ guardar el `curl` que los generó |
| 3 | Desde el host de gestión `.57.1` | `curl http://192.168.57.10:8082/login.php` | 200 (regla 12) | ✅ `03-persistencia-reinicio.txt` ("Segura: HTTP 200") |
| 4 | Reiniciar la VM | Repetir 2 y 3 | Igual: las reglas vuelven antes que Docker publique | ✅ `03-persistencia-reinicio.txt` (servicio `enabled`/`active`, reglas tras reinicio) |
| 5 | Contenedor vulnerable intenta llegar al seguro (simula un atacante con RCE en `:8081`) | `sudo docker exec tm-vulnerable-web curl -m3 http://172.30.40.x:3306` (o `bash -c '</dev/tcp/...'`) | Timeout | ✅ contadores de las reglas 18 y 21 (3 paquetes cada una) en `02-firewall-bloqueos.txt`. ⚠ guardar el comando lanzado |

Paso 0 a reproducir (si no se guardó en su día):

```bash
sudo cp ~/proyectos/findeval-tallermoreno/deploy/secure/compose.yaml /tmp/compose.bak
# editar ports: "8082:80" ; vaciar temporalmente DOCKER-USER
sudo iptables -S DOCKER-USER > /tmp/docker-user.bak
sudo iptables -F DOCKER-USER && sudo iptables -A DOCKER-USER -j RETURN
sudo docker compose up -d
{ date -Is; sudo iptables -S INPUT | head -3; sudo iptables -L INPUT -v -n -x | head -3;
  sudo iptables -t nat -L DOCKER -v -n -x; } | tee evidencias/07-aislamiento-red/01-antes-docker-salta-input.txt
# → lanzar el curl desde Kali y volver a capturar contadores (append con tee -a)
# Restaurar:
sudo systemctl restart taller-moreno-firewall.service && sudo cp /tmp/compose.bak deploy/secure/compose.yaml && sudo docker compose up -d
```

## 6.4 Conclusión (a completar con el resultado del paso 0)

1. El filtro de `INPUT` (y por tanto `ufw`) **no protege** los puertos publicados por Docker.
2. Hay dos barreras independientes y las usamos las dos:
   - **Dónde escucha:** publicar en una IP concreta, nunca en `0.0.0.0`.
   - **Quién pasa:** `DOCKER-USER`, filtrando por interfaz, IP de origen y puerto original (`ctorigdst`/`ctorigdstport`).
3. `DOCKER-USER` la crea Docker y **no la borra** al reiniciar el demonio, pero sí se pierde al
   reiniciar la VM si no se recarga: por eso `taller-moreno-firewall.service`.
4. ⚠ Confirmar el orden de arranque de la unidad: debe ir `After=docker.service` (la cadena
   `DOCKER-USER` existe cuando Docker arranca) o crear la cadena el propio script si no existe.
   Pegar aquí `systemctl cat taller-moreno-firewall.service`.

## 6.5 Para la defensa (cambios en vivo)

| Cambio que puede pedir el profesor | Cómo se hace | Cómo se demuestra |
|---|---|---|
| "Abre el panel a Kali" | `sudo iptables -I DOCKER-USER 12 -i ens37 -o br-tmsecure-f -s 192.168.56.20 -p tcp --dport 443 -m conntrack --ctorigdstport 8443 -j ACCEPT` y publicar también en `.56.10:8443` | Desde Kali **sin** certificado: llega al puerto pero el handshake falla (la segunda barrera sigue); con certificado: 200 |
| "Cierra la web pública" | `sudo docker compose -f deploy/public/compose.yaml stop` o quitar su ACCEPT | `curl` desde Kali → timeout; el panel sigue funcionando |
| "Ciérrala otra vez" | `sudo iptables -D DOCKER-USER 12` | `curl` → timeout; `iptables -L DOCKER-USER -v` muestra el contador del DROP subiendo |
| "Haz que sea permanente" | Añadir la regla al script y `systemctl restart taller-moreno-firewall` | Reiniciar y repetir |
| "Cambia el puerto" | `ports:` en `compose.yaml` + `ctorigdstport` en la regla | `ss -ltnp` + `curl` |
