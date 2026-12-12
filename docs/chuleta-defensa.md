# Chuleta de defensa — auditoría y correcciones de Taller Moreno

Guía rápida para repasar los 12 hallazgos antes de la defensa en vivo. Por cada uno:
**qué era el fallo**, **cómo se explota**, **qué cambia el commit**, **por qué esa corrección**
y **cómo demostrar en directo que ya no funciona**.

## Montaje para la demo

- **Entorno vulnerable** y **entorno seguro** levantados a la vez (los dos `compose.yaml`).
- En los ejemplos: `VULN` = URL del entorno vulnerable, `SEC` = URL del entorno seguro.
  ```bash
  VULN=http://<ip-o-host-vulnerable>
  SEC=http://192.168.57.10:8082      # el seguro solo responde desde gestión
  ```
- La versión segura exige **token CSRF** en cada POST: para una demo de formulario, primero se
  lee el token de la página (campo `csrf_token`) y se reenvía. Los exploits de abajo que son GET
  o que deben ser *rechazados* no necesitan token (se rechazan igual).
- Idea clave que repetir en la defensa: **"el mismo ataque funciona en la vulnerable y queda
  bloqueado en la segura"**. Eso es lo que pide el enunciado (reejecutar el exploit).

---

## H-01 · Inyección SQL en el login — commit `8168524`

- **Fallo (1 frase):** el login mete `$_POST['email']` y `$_POST['password']` directamente en la
  consulta SQL, así que se puede manipular la consulta.
- **Explotar (bypass de autenticación, sin credenciales):**
  ```bash
  curl -s -i --data-urlencode "email=x' OR 1=1 LIMIT 1-- -" --data-urlencode "password=x" $VULN/login.php
  ```
  → responde `302 Location: panel.php` (ha entrado). Exfiltración del hash por error:
  ```bash
  curl -s --data-urlencode "email=' AND EXTRACTVALUE(1,CONCAT(0x7e,(SELECT password FROM personal LIMIT 1)))-- -" -d password=x $VULN/login.php
  ```
- **Antes → después:**
  ```php
  // ANTES
  $sql = "SELECT id, nombre, email FROM personal WHERE email = '$email' AND password = '$password'";
  $res = mysqli_query($conn, $sql);
  // DESPUÉS
  $stmt = $conn->prepare('SELECT id, nombre, email, password FROM personal WHERE email = ? LIMIT 1');
  $stmt->bind_param('s', $email);
  ```
- **Por qué:** con consulta preparada los datos viajan separados del SQL; el `' OR 1=1` se trata
  como texto, no como lógica. Es el estándar contra SQLi.
- **Demostrar que ya no va:** el mismo `curl` contra `$SEC/login.php` responde `200` con
  "Credenciales incorrectas", nunca `302` al panel.

## H-02 · Subida de ficheros → ejecución de código (RCE) — commit `1ee87bf`

- **Fallo:** `subir.php` guarda el fichero con su nombre original y sin comprobar el tipo, en una
  carpeta que Apache ejecuta como PHP.
- **Explotar:** subir un `shell.php` con `<?php system($_GET['c']); ?>` y luego abrir
  `$VULN/uploads/shell.php?c=id` → ejecuta comandos del servidor.
- **Antes → después:**
  ```php
  // ANTES
  $destino = RUTA_UPLOADS . '/' . $_FILES['foto']['name'];
  // DESPUÉS
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['foto']['tmp_name']);
  $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  // ...valida $mime, tamaño, y renombra:
  $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
  ```
  Además `UPLOAD_DIR` queda **fuera del webroot** y Apache no ejecuta PHP en `uploads`.
- **Por qué:** comprobar el tipo real (no la extensión ni el `Content-Type` que manda el cliente)
  + nombre aleatorio + ruta no servible = no se puede plantar ni ejecutar un webshell.
- **Demostrar:** intentar subir `shell.php` en el seguro → "Formato de imagen no permitido" y
  no aparece nada en `uploads`. Una imagen real sí se guarda, con nombre aleatorio.

## H-03 · Path traversal / lectura de ficheros — commit `a0aa5c0`

- **Fallo:** `presupuesto.php` hace `readfile(RUTA.'/'.$_GET['f'])` sin validar, y sin pedir login.
- **Explotar:**
  ```bash
  curl -s "$VULN/presupuesto.php?f=../config.php"      # filtra DB_PASS y APP_SECRET
  ```
- **Antes → después:**
  ```php
  // ANTES
  $archivo = $_GET['f'] ?? 'PRES-2026-001.txt';
  readfile(RUTA_PRESUPUESTOS . '/' . $archivo);
  // DESPUÉS
  require_login();
  $allowedFiles = ['PRES-2026-001.txt' => 'PRES-2026-001.txt'];
  // ...y realpath() comprobando que la ruta resuelta cae dentro de BUDGET_DIR
  ```
- **Por qué:** lista blanca + `realpath()` impiden salir de la carpeta de presupuestos; además
  ahora exige sesión.
- **Demostrar:** `curl "$SEC/presupuesto.php?f=../config.php"` → `302` a login / `404`, nunca el
  contenido de `config.php`.

## H-04 · Inyección SQL en el panel — commit `f5eba50`

- **Fallo:** los `UPDATE` de estado y de notas concatenan `$_POST` en el SQL.
- **Explotar (autenticado):** enviar `estado=listo' , observaciones='PWNED` → escribe una columna
  que el formulario ni ofrece.
- **Antes → después:**
  ```php
  // ANTES
  mysqli_query($conn, "UPDATE citas SET estado = '$estado' WHERE id = $id");
  // DESPUÉS
  $id = filter_var($_POST['cita_id'], FILTER_VALIDATE_INT);
  if (in_array($estado, ['pendiente','en_taller','listo','entregado'], true)) { ... }
  $stmt = $conn->prepare('UPDATE citas SET estado = ? WHERE id = ?');
  $stmt->bind_param('si', $estado, $id);
  ```
- **Por qué:** consulta preparada + `id` validado como entero + lista blanca de estados: no se
  puede inyectar ni poner un estado inventado.
- **Demostrar:** el mismo POST en el seguro deja la cita intacta (el estado fuera de la lista se
  rechaza).

## H-05 · Session fixation — commit `fed4afe`

- **Fallo:** `login.php` aceptaba el id de sesión por la URL (`?sid=`) antes de arrancarla.
- **Explotar:** `$VULN/login.php?sid=ATACANTEFIJO` → la cookie pasa a ser `PHPSESSID=ATACANTEFIJO`;
  si la víctima entra con ese enlace, el atacante ya conoce su id de sesión.
- **Antes → después:**
  ```php
  // ANTES
  if (isset($_GET['sid'])) { session_id($_GET['sid']); }
  session_start();
  // DESPUÉS: fuera el sid por GET; y al autenticar:
  session_regenerate_id(true);
  ```
  (más `session.use_strict_mode=1` en `security.php`).
- **Por qué:** nunca se acepta un id de fuera y el id se renueva al iniciar sesión, así que un id
  conocido de antemano no sirve.
- **Demostrar:** `curl -i "$SEC/login.php?sid=ATACANTEFIJO"` → la cookie `TMSECURESESSID` es un id
  nuevo aleatorio, no `ATACANTEFIJO`.

## H-06 · XSS almacenado — commit `e9951fe`

- **Fallo:** las notas y el nombre de usuario se imprimían en el HTML sin escapar.
- **Explotar:** guardar como nota `<script>alert(document.cookie)</script>` → se ejecuta al abrir
  el panel.
- **Antes → después:**
  ```php
  // ANTES
  <td><?php echo $fila['observaciones']; ?></td>
  // DESPUÉS  (e() = htmlspecialchars con ENT_QUOTES)
  <td><?= e($fila['observaciones']) ?></td>
  ```
- **Por qué:** escapar la salida convierte `<script>` en texto inofensivo. Se añade también una
  CSP en Apache como segunda barrera.
- **Demostrar:** en el seguro, la nota con `<script>` aparece como texto (`&lt;script&gt;`) y no
  se ejecuta (ver el código fuente de la página).

## H-07 · Contraseñas en MD5 — commit `11c81ff`

- **Fallo:** las contraseñas se guardaban en MD5 sin sal (`e10adc39...` = `123456`), reversibles al
  instante.
- **Explotar:** con el hash filtrado (H-01) se busca en cualquier tabla rainbow y sale el texto.
- **Antes → después:**
  ```php
  // ANTES
  $password = md5($_POST['password']);   // y comparaba en el SQL
  // DESPUÉS
  if (password_verify($password, $user['password'])) { ... }   // bcrypt $2y$
  ```
  y el `db-init` ya trae hashes bcrypt + contraseñas nuevas robustas.
- **Por qué:** bcrypt es lento y con sal; no se revierte con diccionario. `password_hash` es el
  estándar de PHP.
- **Demostrar:** `SELECT password FROM personal` en el seguro muestra hashes `$2y$...`, no MD5.

## H-08 · Secretos en el repositorio — commit `ca7b08e`

- **Fallo:** `config.php` llevaba `DB_PASS` y `APP_SECRET` escritos en el código versionado.
- **Antes → después:**
  ```php
  // ANTES
  define('DB_PASS', 'Moreno2026!');
  // DESPUÉS
  define('DB_PASS', getenv('DB_PASS') ?: '');
  ```
  Los valores los inyecta `compose.yaml` por variables de entorno.
- **Por qué:** los secretos no deben estar en el código (cualquiera con el repo los ve y no se
  pueden rotar). Fuera del repo y por entorno.
- **Demostrar:** abrir `config.php` del seguro: no hay ningún valor de secreto, solo `getenv`.

## H-09 · Control de acceso roto (faltaba `session_start`) — commit `79282a0`

- **Fallo:** `panel.php` y `subir.php` comprobaban `$_SESSION['usuario']` **sin iniciar la sesión**,
  así que la comprobación no servía (y de hecho el panel era inaccesible tal cual).
- **Antes → después:**
  ```php
  // ANTES
  if (empty($_SESSION['usuario'])) { header('Location: login.php'); exit; }  // sin session_start()
  // DESPUÉS  (security.php centraliza)
  secure_session_start();
  require_login();   // redirige si no hay usuario_id en sesión
  ```
- **Por qué:** sin `session_start()` `$_SESSION` siempre está vacío; centralizar el arranque y la
  comprobación hace que el control de acceso funcione de verdad.
- **Demostrar:** en el seguro, pedir `$SEC/panel.php` sin cookie → `302` a login; con login válido
  → se ve el panel (la app funciona de principio a fin).

## H-10 · `info.php` exponía `phpinfo()` — commit `b6df01a`

- **Fallo:** `info.php` llamaba a `phpinfo()` sin login, revelando versiones, rutas y configuración.
- **Antes → después:** `phpinfo()` sustituido por una página de estado (app/BD operativa) que
  exige login y no revela nada sensible.
- **Por qué:** la info de `phpinfo` es un mapa para el atacante; no debe ser pública.
- **Demostrar:** `curl -i "$SEC/info.php"` sin sesión → `302` a login; no aparece `phpinfo`.

## H-11 · Errores detallados en pantalla — commit `2c77963`

- **Fallo:** `db.php` hacía `ini_set('display_errors', 1)`; los errores (rutas, SQL) salían al
  usuario y ayudaban al SQLi error-based.
- **Antes → después:** `display_errors=Off` + `log_errors=On` (`php-hardening.ini`) y `mysqli_report`
  + `error_log` en `db.php`.
- **Por qué:** los errores se registran en el log del servidor, no se enseñan al usuario.
- **Demostrar:** provocar un error en el seguro no muestra traza ni SQL en la respuesta.

## H-12 · Cookies de sesión inseguras — commit `5dfcf9e`

- **Fallo:** la cookie de sesión no tenía `HttpOnly`, `SameSite` ni `Secure`, y se aceptaban ids
  arbitrarios.
- **Antes → después:** `session_set_cookie_params` con `httponly`, `samesite=Strict`, `secure`
  bajo HTTPS, y `use_strict_mode`/`use_only_cookies`.
- **Por qué:** `HttpOnly` evita que un XSS lea la cookie; `SameSite` corta CSRF; `Secure` la ata a
  HTTPS; `strict_mode` descarta ids de sesión no generados por el servidor.
- **Demostrar:** `curl -i "$SEC/login.php"` → `Set-Cookie: TMSECURESESSID=...; HttpOnly; SameSite=Strict`.

---

## Extras del fork (súmanlos en la defensa)

- **CSRF (commit `bf2a779`):** todos los formularios llevan un token por sesión que se valida con
  `hash_equals`. Demo: un POST sin token válido devuelve `403`.
- **Bastionado (commit `42ad122`):** Apache con CSP y cabeceras de seguridad, métodos limitados a
  GET/HEAD/POST, sin índices de directorio, `uploads` sin ejecución de PHP; `compose.yaml` con red
  de backend interna (la BD no se publica) y secretos por entorno.

---

## Preguntas típicas del profesor (respuesta corta)

- **¿Por qué consulta preparada y no `mysqli_real_escape_string`?** Porque la preparada separa
  datos de código siempre; el escapado depende del contexto y es fácil equivocarse.
- **¿Por qué bcrypt y no SHA-256?** SHA es rápido (bueno para hashear ficheros, malo para
  contraseñas). bcrypt es lento y con sal, pensado para frenar fuerza bruta.
- **La subida comprueba el `Content-Type`, ¿no basta?** No: el cliente lo controla. Por eso se
  valida el tipo real con `finfo` del contenido del fichero.
- **¿Por qué el panel en gestión y no público (req 7)?** Para que comprometer la web pública no dé
  acceso al panel ni a la BD. El seguro solo responde en la red de gestión (`192.168.57.10:8082`).
- **¿Y si alguien roba la cookie?** `HttpOnly` impide leerla por JS (XSS), `SameSite=Strict` evita
  que se mande desde otro sitio, y `Secure` la limita a HTTPS.
- **¿Por qué Docker (req 9)?** Aísla el servicio, fija la configuración y permite separar redes;
  se ha probado que los puertos publicados por Docker esquivan las reglas normales de `iptables`,
  por eso el filtrado va en la cadena `DOCKER-USER` (ver memoria/evidencias).
- **¿Cómo sé que la corrección funciona y no es "verde mágico"?** Porque el mismo exploit se
  reejecuta contra las dos versiones: funciona en la vulnerable y es rechazado en la segura
  (matriz de verificación en `informe.md`).
- **¿Un solo usuario de BD con todo (req 5)?** Pendiente de ajustar: el usuario de la app debería
  tener solo `SELECT/INSERT/UPDATE` sobre sus tablas, no todos los privilegios.

---
_Generado por [Claude Code](https://claude.ai/code)_
