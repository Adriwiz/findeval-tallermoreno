# ---------------------------------------------------------------------------
# Cambios para /usr/local/sbin/taller-moreno-firewall.sh
# (web pública separada en br-tmpublic-f y panel en HTTPS 8443 con mTLS)
#
# NO es un script independiente: son las líneas que hay que AÑADIR o CAMBIAR en el
# script del firewall, cada bloque en el punto que se indica, para mantener el orden de
# evaluación de DOCKER-USER descrito en docs/02-red-y-flujos.md.
# ---------------------------------------------------------------------------

# === 1. Junto a las reglas de aislamiento entre entornos (las DROP entre bridges, reglas 3-10) ===
# La web pública no habla con ningún otro entorno, en ningún sentido.
for otro in br-tmsecure-f br-tmsecure-b br-tmvuln-f br-tmvuln-b; do
    iptables -A DOCKER-USER -i br-tmpublic-f -o "$otro" -j DROP
    iptables -A DOCKER-USER -i "$otro" -o br-tmpublic-f -j DROP
done

# === 2. Junto a los ACCEPT de entrada (reglas 11-12) ===
# 2a. CAMBIAR la regla 12 actual (8082 -> 8443, 80 -> 443): panel solo desde el host de gestión
iptables -A DOCKER-USER -i ens33 -o br-tmsecure-f -s 192.168.57.1 -d 172.30.30.2 \
    -p tcp --dport 443 -m conntrack --ctstate NEW,RELATED,ESTABLISHED \
    --ctorigdst 192.168.57.10 --ctorigdstport 8443 -j ACCEPT

# 2b. NUEVA: web pública accesible desde toda LAB-NET (el "Internet" del laboratorio)
iptables -A DOCKER-USER -i ens37 -o br-tmpublic-f -s 192.168.56.0/24 \
    -p tcp --dport 80 -m conntrack --ctstate NEW,RELATED,ESTABLISHED \
    --ctorigdst 192.168.56.10 --ctorigdstport 8080 -j ACCEPT

# === 3. Junto a las DROP de entrada hacia bridges (reglas 13-24) ===
for ifz in ens33 ens37 ens38; do
    iptables -A DOCKER-USER -i "$ifz" -o br-tmpublic-f -j DROP
done

# === 4. Después del RETURN de RELATED,ESTABLISHED, junto a las DROP de salida (reglas 26-37) ===
# La web pública no inicia conexiones hacia fuera (ni Internet ni redes del laboratorio).
for ifz in ens33 ens37 ens38; do
    iptables -A DOCKER-USER -i br-tmpublic-f -o "$ifz" -j DROP
done

# === 5. En la cadena INPUT, junto a las de los otros bridges ===
iptables -A INPUT -i br-tmpublic-f -m conntrack --ctstate RELATED,ESTABLISHED -j ACCEPT
iptables -A INPUT -i br-tmpublic-f -j DROP
