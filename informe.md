# Informe de auditoría de seguridad — Taller Moreno

> **Material de laboratorio.** Todas las pruebas se han ejecutado en un entorno
> aislado de laboratorio (localhost / redes del aula) sobre la aplicación con
> vulnerabilidades deliberadas del Módulo 5023. Ninguna prueba se ha realizado
> contra sistemas en producción ni fuera del laboratorio.

- **Aplicación auditada:** Taller Moreno S.L. — monolito PHP 8 + Apache + MariaDB.
- **Repositorio original (no se modifica):** https://github.com/andriufit/findeval-tallermoreno
- **Fork con las correcciones:** https://github.com/Adriwiz/findeval-tallermoreno
- **Alcance:** código de la aplicación (`*.php`, `setup.sql`, `config.php`). No incluye
  el bastionado de Apache/SO/red, que se documenta aparte en la memoria.
- **Metodología:** revisión manual de código (fuente → sumidero) y verificación dinámica
  con prueba de concepto reproducible sobre el servidor PHP embebido levantado en el laboratorio.
- **Fecha:** 2026-12-12.

## 1. Resumen ejecutivo

La aplicación es un monolito PHP sin framework que concentra en el mismo espacio la web
de uso general y el panel de administración, usa un único usuario de base de datos con
privilegios totales y guarda sus secretos en el propio árbol web. El resultado es que
**un atacante no autenticado y en remoto puede tomar el control completo del servidor y de
la base de datos** encadenando varias de las vulnerabilidades halladas.

Se han confirmado **12 hallazgos**, de los cuales **4 son críticos** y explotables sin
credenciales. Todos se han reproducido con prueba de concepto en el laboratorio; no se
reporta ningún hallazgo sin evidencia.

**Estado de la remediación:** los 12 hallazgos están corregidos en `deploy/secure/` del fork
y **verificados reejecutando cada exploit contra ambas versiones** (vulnerable → explota;
segura → bloqueado). La matriz de verificación está en el apartado 3.

| ID | Hallazgo | Severidad | ¿Requiere autenticación? |
|----|----------|-----------|--------------------------|
| H-01 | Inyección SQL en el login (bypass de autenticación + exfiltración) | **Crítica** | No |
| H-02 | Subida de ficheros sin validación → ejecución remota de código (RCE) | **Crítica** | No* |
| H-03 | Path traversal / lectura arbitraria de ficheros en `presupuesto.php` | **Crítica** | No |
| H-04 | Inyección SQL de segundo orden en `panel.php` | **Crítica** | No* |
| H-05 | Session fixation mediante `login.php?sid=` | Alta | No |
| H-06 | XSS almacenado en el panel (notas, nombre de usuario) | Alta | No* |
| H-07 | Contraseñas almacenadas en MD5 sin sal | Alta | — |
| H-08 | Secretos y credenciales embebidos en el repositorio | Alta | — |
| H-09 | Control de acceso roto: falta `session_start()` en `panel.php` y `subir.php` | Alta | — |
| H-10 | Divulgación de información: `info.php` (`phpinfo()`) sin autenticación | Media | No |
| H-11 | Errores detallados en pantalla (`display_errors = 1`) | Media | No |
| H-12 | Cookies de sesión inseguras (sin `HttpOnly`, `Secure`, `SameSite`, `strict_mode`) | Media | No |

\* El control de acceso de `panel.php`/`subir.php` es inefectivo (ver **H-09**) y además se
puede saltar con **H-01** o **H-05**; a efectos prácticos estas vulnerabilidades son
alcanzables por un atacante no autenticado.

### Cadena de ataque completa (demostrada)

1. **H-03** → leer `config.php` sin autenticarse y obtener `DB_PASS` y `APP_SECRET`.
2. **H-01** → entrar en el panel sin credenciales (bypass de autenticación por SQLi).
3. **H-02** → subir un `webshell.php` y ejecutar comandos del sistema.

Con esto, **comprometer la web pública lleva directamente a la base de datos y al panel**,
lo que incumple de lleno el requisito 7 del enunciado. La causa de fondo es arquitectónica
(apartado 4).

---

## 2. Hallazgos detallados

> Formato por hallazgo: fuente · sumidero (o flujo de lógica) · evidencia · explotación ·
> severidad · corrección · verificación.

### H-01 · Inyección SQL en el login — Crítica

- **Fuente:** `$_POST['email']` y `$_POST['password']` (datos controlados por el cliente).
- **Sumidero:** concatenación directa en la consulta de `mysqli_query`.
- **Evidencia:** `login.php:12-15`
  ```php
  $email    = $_POST['email'];
  $password = md5($_POST['password']);
  $sql = "SELECT id, nombre, email FROM personal WHERE email = '$email' AND password = '$password'";
  $res = mysqli_query($conn, $sql);
  ```
  No hay consultas preparadas ni escapado; la entrada entra cruda en el SQL.
- **Explotación (reproducible en laboratorio):**
  - **Bypass de autenticación** (sin conocer ninguna credencial):
    ```
    POST /login.php
    email=x' OR 1=1 LIMIT 1-- -
    password=cualquiera
    ```
    Respuesta: `302 Location: panel.php` (el login entra en la rama de éxito y crea la sesión
    como el primer usuario de la tabla, "Antonio Moreno").
  - **Exfiltración de datos por error (error-based)**:
    ```
    email=' AND EXTRACTVALUE(1,CONCAT(0x7e,(SELECT password FROM personal LIMIT 1)))-- -
    ```
    Devuelve en el error XPATH el hash `~e10adc3949ba59abbe56e057f20f883e`
    (= `MD5('123456')`), confirmando lectura arbitraria de la base de datos.
- **Impacto:** acceso al panel sin credenciales y lectura completa de la base de datos
  (clientes, personal, hashes).
- **Corrección:** usar consultas preparadas con parámetros:
  ```php
  $stmt = $conn->prepare('SELECT id, nombre, email FROM personal WHERE email = ? AND password = ?');
  $stmt->bind_param('ss', $_POST['email'], $hash);
  $stmt->execute();
  ```
  (y ver **H-07** para el hash). Aplicado en `deploy/secure/app/login.php` (ver apartado 3).
- **Verificación:** repetir ambos payloads tras el parche. El bypass debe devolver
  "Credenciales incorrectas" (sin `302` a `panel.php`) y el `EXTRACTVALUE` no debe provocar
  ningún error SQL ni filtrar datos.

### H-02 · Subida de ficheros sin validación → RCE — Crítica

- **Fuente:** `$_FILES['foto']['name']` y el contenido del fichero subido.
- **Sumidero:** `move_uploaded_file()` al árbol web usando el **nombre original** del fichero.
- **Evidencia:** `subir.php:11-13`
  ```php
  $destino = RUTA_UPLOADS . '/' . $_FILES['foto']['name'];
  if (move_uploaded_file($_FILES['foto']['tmp_name'], $destino)) {
  ```
  No se valida extensión, tipo MIME real ni contenido, y el destino (`/uploads`) queda bajo
  la raíz web y es servido por PHP.
- **Explotación (reproducible):** subir un fichero `shell.php` con cuerpo
  `<?php echo system($_GET['c']); ?>` (declarando `Content-Type: image/jpeg`, que no se
  comprueba) y luego solicitar `GET /uploads/shell.php`. En el laboratorio se obtuvo
  ejecución de comandos del sistema operativo (`RCE-OK: uid=...`).
- **Impacto:** ejecución remota de código → control total del contenedor/servidor web.
- **Corrección:** validar extensión contra lista blanca de imágenes, comprobar el tipo real
  (`finfo`/`getimagesize`), **renombrar** el fichero con un nombre generado, y servir `uploads/`
  como contenido estático sin ejecución de PHP (p. ej. `php_admin_flag engine off` o un vhost
  separado). Aplicar también el control de acceso de **H-09**.
- **Verificación:** reintentar la subida de `shell.php`; debe rechazarse. Un `.jpg` legítimo
  debe guardarse con nombre neutro y no ser interpretable como PHP al solicitarlo.

### H-03 · Path traversal / lectura arbitraria de ficheros — Crítica

- **Fuente:** `$_GET['f']`.
- **Sumidero:** `readfile()` concatenando la entrada a una ruta base, **sin** autenticación
  previa ni saneado.
- **Evidencia:** `presupuesto.php:5-6`
  ```php
  $archivo = $_GET['f'] ?? 'PRES-2026-001.txt';
  readfile(RUTA_PRESUPUESTOS . '/' . $archivo);
  ```
- **Explotación (reproducible):**
  ```
  GET /presupuesto.php?f=../config.php
  ```
  Devuelve el contenido de `config.php`, incluyendo `DB_PASS = 'Moreno2026!'` y
  `APP_SECRET = 'tm-2026-clave-panel-7fa3'`. La misma técnica permite leer otros ficheros
  del sistema alcanzables por el usuario del servidor (`../../...`).
- **Impacto:** divulgación de credenciales de base de datos y del secreto de la aplicación a un
  atacante **no autenticado**; habilita el resto de la cadena.
- **Corrección:** exigir sesión válida; permitir solo nombres de la lista de presupuestos
  (p. ej. `basename()` + patrón `PRES-\d{4}-\d{3}\.txt`) y verificar con `realpath()` que la
  ruta resuelta queda dentro de `RUTA_PRESUPUESTOS`.
- **Verificación:** `?f=../config.php` y `?f=../../../../etc/passwd` deben devolver 404/403;
  un presupuesto legítimo debe seguir descargándose.

### H-04 · Inyección SQL de segundo orden en el panel — Crítica

- **Fuente:** `$_POST['cita_id']`, `$_POST['estado']`, `$_POST['nota_id']`, `$_POST['nota']`.
- **Sumidero:** concatenación en tres `UPDATE` de `mysqli_query`.
- **Evidencia:** `panel.php:13-23`
  ```php
  $id = $_POST['cita_id']; $estado = $_POST['estado'];
  mysqli_query($conn, "UPDATE citas SET estado = '$estado' WHERE id = $id");
  ...
  mysqli_query($conn, "UPDATE citas SET observaciones = CONCAT(observaciones, ' $nota') WHERE id = $id");
  ```
  `$id` entra **sin comillas** (inyección numérica) y `$estado`/`$nota` entre comillas
  (inyección de cadena).
- **Explotación (reproducible):**
  ```
  POST /panel.php
  cita_id=1
  estado=listo' , observaciones='PWNED-SQLI
  ```
  Resultado en BD: la cita 1 queda con `observaciones = 'PWNED-SQLI'`, demostrando escritura
  de una columna que el formulario no ofrece. El campo numérico `id` permite además
  subconsultas y modificaciones masivas (`WHERE id = 1 OR 1=1`).
- **Impacto:** modificación y lectura arbitraria de la base de datos por cualquiera que alcance
  el panel (alcanzable vía **H-01**/**H-05**).
- **Corrección:** consultas preparadas en los tres `UPDATE`, con `bind_param` tipando `id` como
  entero; validar `estado` contra una lista blanca.
- **Verificación:** repetir el payload; `observaciones` solo debe recibir el texto, con comillas
  tratadas como literales, y `estado` solo valores permitidos.

### H-05 · Session fixation mediante `login.php?sid=` — Alta

- **Fuente:** `$_GET['sid']`.
- **Flujo de lógica:** se fija el identificador de sesión **antes** de `session_start()` y sin
  regenerarlo tras autenticar.
- **Evidencia:** `login.php:5-8`
  ```php
  if (isset($_GET['sid'])) {
      session_id($_GET['sid']);
  }
  session_start();
  ```
- **Explotación (reproducible):** el atacante induce a la víctima a autenticarse con un
  identificador que él elige (`/login.php?sid=ATACANTEFIJO123`). Tras el login legítimo, el
  fichero de sesión `sess_ATACANTEFIJO123` contiene
  `usuario|s:14:"Antonio Moreno";usuario_id|s:1:"1";`, es decir, **el atacante conoce ya un
  identificador de sesión autenticado** y puede reutilizarlo.
- **Impacto:** secuestro de sesión del personal; combinado con **H-09** es la forma prevista de
  acceder al panel.
- **Corrección:** eliminar por completo la lectura de `sid` por GET; llamar a
  `session_regenerate_id(true)` justo después de autenticar; configurar
  `session.use_strict_mode = 1` (ver **H-12**).
- **Verificación:** `login.php?sid=X` no debe adoptar `X`; tras el login el identificador debe
  cambiar respecto al previo.

### H-06 · XSS almacenado en el panel — Alta

- **Fuente:** `$_POST['nota']` (persistido en `citas.observaciones`) y `$_SESSION['usuario']`
  (procedente de la BD, influible vía **H-01**/**H-04**).
- **Sumidero:** `echo` directo en el HTML del panel sin `htmlspecialchars`.
- **Evidencia:** `panel.php:33` y `panel.php:44`
  ```php
  <h2>Citas de la semana — bienvenido, <?php echo $_SESSION['usuario']; ?></h2>
  ...
  <td><?php echo $fila['observaciones']; ?></td>
  ```
- **Explotación (reproducible):** enviar como nota
  `<script>alert(document.cookie)</script>`. Al recargar el panel, el payload se devuelve
  sin escapar dentro de `<td>`, ejecutándose en el navegador del personal (robo de sesión,
  acciones en su nombre).
- **Impacto:** ejecución de JavaScript en el contexto del panel de administración.
- **Corrección:** escapar toda salida con `htmlspecialchars($valor, ENT_QUOTES, 'UTF-8')`;
  añadir una `Content-Security-Policy` restrictiva.
- **Verificación:** la nota debe mostrarse como texto literal (`&lt;script&gt;...`) y no ejecutarse.

### H-07 · Contraseñas en MD5 sin sal — Alta

- **Fuente/flujo:** almacenamiento y verificación de contraseñas.
- **Evidencia:** `setup.sql:31-33` (`MD5('123456')`) y `login.php:13` (`md5($_POST['password'])`).
- **Explotación:** los hashes MD5 sin sal se revierten de inmediato por diccionario/rainbow
  tables; `e10adc3949ba59abbe56e057f20f883e` es `123456`. Combinado con **H-01** (exfiltración),
  todas las contraseñas del personal quedan comprometidas.
- **Severidad:** Alta.
- **Corrección:** migrar a `password_hash()` (bcrypt/argon2) y verificar con `password_verify()`;
  forzar el cambio de las contraseñas actuales (que además son débiles: `123456`, `taller2026`).
- **Verificación:** inspeccionar la columna `password`: debe contener hashes `$2y$`/`$argon2`
  y el login seguir funcionando.

### H-08 · Secretos y credenciales embebidos en el repositorio — Alta

- **Evidencia:** `config.php:5,7` (`DB_PASS`, `APP_SECRET`) versionados en el repositorio.
- **Impacto:** cualquiera con acceso al código (o vía **H-03**) obtiene las credenciales de BD
  y el secreto de la aplicación; no hay forma de rotarlos sin tocar el código.
- **Severidad:** Alta.
- **Corrección:** mover los secretos a variables de entorno / fichero fuera de la raíz web y
  fuera de control de versiones (el `.gitignore` ya excluye `.env`); rotar los valores
  actuales, que deben considerarse comprometidos.
- **Verificación:** `config.php` no debe contener valores literales de secretos; la aplicación
  debe leerlos del entorno.

### H-09 · Control de acceso roto: falta `session_start()` — Alta

- **Flujo de lógica:** `panel.php` y `subir.php` comprueban `$_SESSION['usuario']` pero
  **nunca llaman a `session_start()`**, por lo que `$_SESSION` siempre está vacío.
- **Evidencia:** `panel.php:6` y `subir.php:5` (`if (empty($_SESSION['usuario']))`) sin
  `session_start()` en el fichero.
- **Doble problema:**
  1. **Funcional (requisito 1):** tal y como se entrega, el panel es inaccesible incluso para
     usuarios legítimos (redirige siempre a `login.php`); la aplicación no funciona de extremo
     a extremo sin corregirlo. *Nota de laboratorio: para demostrar H-02, H-04 y H-06 se levantó
     una instancia con `session.auto_start=1`, equivalente a añadir el `session_start()` que la
     app necesita para funcionar.*
  2. **Seguridad:** el control de acceso es, por tanto, puramente nominal; al corregirlo hay que
     asegurar que la verificación sea efectiva y no dependa de configuración implícita.
- **Severidad:** Alta (seguridad + funcional).
- **Corrección:** añadir `session_start()` al principio de ambos ficheros (idealmente un
  `require` común de arranque de sesión) y centralizar la verificación de autenticación.
- **Verificación:** sin sesión → redirección a login; con sesión válida → acceso; el panel debe
  ser navegable para un usuario legítimo.

### H-10 · `info.php` (`phpinfo()`) accesible sin autenticación — Media

- **Evidencia:** `info.php:3` (`phpinfo();`), enlazado desde `panel.php:63`.
- **Explotación:** `GET /info.php` (200) revela versión de PHP, módulos, rutas, variables de
  entorno y configuración — información muy útil para preparar otros ataques.
- **Corrección:** eliminar `info.php` del despliegue (o restringirlo a la red de gestión con la
  verificación adicional del requisito 4/6).
- **Verificación:** `info.php` debe devolver 403/404 desde la red pública.

### H-11 · Errores detallados en pantalla — Media

- **Evidencia:** `db.php:11-12` (`ini_set('display_errors', 1); error_reporting(E_ALL);`).
- **Impacto:** se muestran rutas, consultas y mensajes de error al usuario; habilita
  directamente la explotación error-based de **H-01**/**H-04** y filtra información interna.
- **Corrección:** `display_errors = Off` en producción; registrar errores en fichero
  (`log_errors = On`).
- **Verificación:** provocar un error SQL no debe mostrar detalles en la respuesta HTTP.

### H-12 · Cookies de sesión inseguras — Media

- **Flujo/evidencia:** configuración de sesión por defecto (`session.cookie_httponly = Off`,
  `session.use_strict_mode = Off`, sin `Secure` ni `SameSite`) y uso de `session_id()` desde GET
  en `login.php`.
- **Impacto:** las cookies son accesibles por JavaScript (agrava **H-06**), viajan sin forzar
  HTTPS y se aceptan identificadores arbitrarios (agrava **H-05**).
- **Corrección:** `session.cookie_httponly = 1`, `session.cookie_secure = 1`,
  `session.cookie_samesite = Strict`, `session.use_strict_mode = 1`.
- **Verificación:** inspeccionar la cabecera `Set-Cookie`: debe incluir `HttpOnly`, `Secure` y
  `SameSite`.

---

## 3. Remediación y verificación

Los 12 hallazgos están corregidos en `deploy/secure/` del fork `Adriwiz/findeval-tallermoreno`
(el repositorio original no se toca). La versión vulnerable se conserva en `deploy/vulnerable/`
para poder reejecutar cada exploit contra ambas.

### 3.1 Matriz de verificación (re-test contra ambas versiones)

Cada exploit se reejecutó en el laboratorio contra la versión vulnerable y la segura. "Explota"
= la prueba de concepto tiene éxito; "Bloqueado" = la misma petición es rechazada.

| Hallazgo | Vulnerable | Segura | Evidencia de la verificación |
|----------|-----------|--------|------------------------------|
| H-01 bypass login | **Explota** (`302 → panel.php`) | **Bloqueado** (`200`, "Credenciales incorrectas", incluso con token CSRF válido) | prepared statement + `password_verify` |
| H-01 exfiltración error-based | **Explota** (filtra el hash) | **Bloqueado** (sin fuga; además `display_errors=Off`) | H-01 + H-11 |
| H-02 subida webshell `.php` | **Explota** (RCE, `id`) | **Bloqueado** ("Formato no permitido"; 0 ficheros en `uploads/`) | validación `finfo` + nombre aleatorio |
| H-03 traversal `?f=../config.php` | **Explota** (filtra `DB_PASS`) | **Bloqueado** (`302 → login`; lista blanca + `realpath`) | H-03 + control de acceso |
| H-04 SQLi en panel (`estado=...`) | **Explota** (escribe `observaciones`) | **Bloqueado** (cita intacta; estado fuera de la lista rechazado) | prepared statement + lista blanca |
| H-05 session fixation `?sid=` | **Explota** (`Set-Cookie: PHPSESSID=ATACANTEFIJO`) | **Bloqueado** (ignora el `sid`, id nuevo aleatorio) | `use_strict_mode` + `regenerate_id` |
| H-06 XSS almacenado (`<script>`) | **Explota** (se ejecuta) | **Bloqueado** (sale escapado `&lt;script&gt;`) | `htmlspecialchars` en toda salida |
| H-07 MD5 | **Explota** (`e10adc…` = `123456`) | **Bloqueado** (bcrypt `$2y$`, contraseñas rotadas) | `password_hash`/`password_verify` |
| H-08 secretos en repo | Literales en `config.php` | **Corregido** (vía `getenv`) | secretos por entorno |
| H-09 falta `session_start()` | Panel inaccesible / gate nominal | **Corregido** (login legítimo llega al panel) | `secure_session_start` + `require_login` |
| H-10 `info.php` phpinfo | **Explota** (`200`, phpinfo) | **Bloqueado** (`302 → login`, sin phpinfo) | página de estado autenticada |
| H-11 `display_errors` | Errores en pantalla | **Corregido** (`display_errors=Off`, `log_errors`) | `php-hardening.ini` + `db.php` |
| H-12 cookies inseguras | Sin flags | **Corregido** (`HttpOnly; SameSite=Strict`; `Secure` bajo HTTPS) | `session_set_cookie_params` |

> Nota de laboratorio: para ejercitar los endpoints autenticados de la versión segura (H-02,
> H-04, H-06) se fijó una contraseña de prueba conocida en la base de datos del laboratorio; la
> contraseña real del fork es una nueva y robusta (ya no es `123456`). El flag `Secure` de la
> cookie solo se activa bajo HTTPS por diseño (`secure_session_start`), por lo que en el
> laboratorio en HTTP aparece sin él; con TLS delante (requisito de despliegue) se activa.

### 3.2 Trazabilidad fuente → corrección

Cada hallazgo tiene su propio commit en la rama `correcciones-por-hallazgo`, que parte de una
copia del código vulnerable y aplica una corrección por commit hasta llegar exactamente a la
misma versión que `deploy/secure/` de `trabajo-local` (comprobado: sin diferencias). La tabla
mapea cada hallazgo con su commit, fichero y mecanismo en `deploy/secure/app/`.

| Hallazgo | Corrección y ubicación en `deploy/secure/app/` | Commit |
|----------|-------------------------------------------------|--------|
| H-01 | `login.php` — `prepare()`/`bind_param` | `8168524` |
| H-02 | `subir.php` — `finfo` MIME, lista blanca, nombre aleatorio, `UPLOAD_DIR` fuera del webroot | `1ee87bf` |
| H-03 | `presupuesto.php` — lista blanca + `realpath()` con comprobación de contención | `a0aa5c0` |
| H-04 | `panel.php` — `prepare()`/`bind_param`, `FILTER_VALIDATE_INT`, lista blanca de estados | `f5eba50` |
| H-05 | `login.php` — sin `sid` por GET, `session_regenerate_id(true)` | `fed4afe` |
| H-06 | `security.php` (`e()`) aplicado a toda salida en `login.php`/`panel.php`/`subir.php` | `e9951fe` |
| H-07 | `login.php` + `db-init/01-setup.sql` — `password_hash`/`password_verify`, `needs_rehash`, hashes bcrypt | `11c81ff` |
| H-08 | `config.php` — secretos vía `getenv` | `ca7b08e` |
| H-09 | `security.php` — `secure_session_start()` + `require_login()` en las páginas protegidas | `79282a0` |
| H-10 | `info.php` — sustituido por un estado del servicio autenticado, sin `phpinfo()` | `b6df01a` |
| H-11 | `db.php` + `php-hardening.ini` — `display_errors=Off`, `log_errors`, `mysqli_report` | `2c77963` |
| H-12 | `security.php` — `HttpOnly`, `SameSite=Strict`, `Secure` bajo HTTPS, `use_strict_mode` | `5dfcf9e` |

Dos commits adicionales, fuera de la lista de hallazgos, completan la versión segura: la
**protección CSRF** de todos los formularios (`bf2a779`, mejora añadida sobre la auditoría) y el
**bastionado del contenedor** —Dockerfile, hardening de Apache con CSP y `compose.yaml`—
(`42ad122`, requisitos 8 y 9). El punto de partida vulnerable está en el commit `dae0b0d`.

> Nota: la rama `trabajo-local` (commit `5db14f1`) sigue siendo la de despliegue (incluye tests y
> evidencias). La rama `correcciones-por-hallazgo` reorganiza esas mismas correcciones en un
> commit por hallazgo para la trazabilidad del requisito 13; su versión final de `deploy/secure`
> es idéntica a la de `trabajo-local`.

---

## 4. Hallazgos de arquitectura (requisito 7)

Más allá de los fallos de código, el diseño del monolito favorece que un compromiso de la web
pública llegue a la base de datos y al panel:

1. **Panel y web pública en la misma aplicación y mismo contenedor/host.** No hay separación: el
   RCE de **H-02** o el XSS de **H-06** ocurren en el mismo espacio que el panel. *Propuesta:*
   servir el panel en un vhost/contenedor separado, accesible solo desde la red de gestión y con
   la verificación adicional del requisito 6 (sin ella, ni el login debe verse).
2. **Usuario de base de datos con privilegios totales.** `config.php` usa una única cuenta; con
   las credenciales (filtradas por **H-03**) se tiene control completo de la BD. *Propuesta:*
   usuario con `GRANT` mínimo (solo `SELECT/INSERT/UPDATE` sobre las tablas necesarias) y no
   publicar el puerto 3306.
3. **Secretos en el árbol web.** *Propuesta:* fuera de la raíz y del repositorio (**H-08**).

Estas decisiones alimentan el diseño de red y de despliegue de la memoria (política por defecto
en DROP, segmentación gestión/pública, BD no publicada), que justifica cada una técnicamente.

---

## 5. Qué cubre esta auditoría y qué no

- **Cubre:** revisión manual completa del código de la aplicación (12 ficheros) y verificación
  dinámica con PoC de los 12 hallazgos.
- **Verificación:** cada hallazgo se reejecutó contra las versiones vulnerable y segura
  (apartado 3.1); la remediación está confirmada, no solo propuesta.
- **No cubre (y se documenta aparte):** bastionado de Apache y del sistema operativo, reglas de
  firewall y segmentación de red, hardening de MariaDB y pruebas de carga/disponibilidad. El
  comportamiento de los puertos publicados por Docker frente al firewall se prueba y documenta
  en la memoria (requisito 9).
- **Sin falsos positivos:** no se reporta ningún hallazgo que no se haya reproducido en el
  laboratorio.

---
_Generado por [Claude Code](https://claude.ai/code)_
