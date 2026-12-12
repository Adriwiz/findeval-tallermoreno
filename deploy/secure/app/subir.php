<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();
require_once __DIR__ . '/config.php';

$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        $mensaje = 'No se ha podido recibir la fotografía.';
    } elseif ($_FILES['foto']['size'] < 1 || $_FILES['foto']['size'] > 5 * 1024 * 1024) {
        $mensaje = 'La fotografía debe ocupar como máximo 5 MB.';
    } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES['foto']['tmp_name']);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

        if (!isset($allowed[$mime]) || !is_uploaded_file($_FILES['foto']['tmp_name'])) {
            $mensaje = 'Formato de imagen no permitido.';
        } else {
            if (!is_dir(UPLOAD_DIR)) {
                mkdir(UPLOAD_DIR, 0750, true);
            }
            $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
            $destination = UPLOAD_DIR . '/' . $filename;
            if (move_uploaded_file($_FILES['foto']['tmp_name'], $destination)) {
                chmod($destination, 0640);
                $mensaje = 'Fotografía recibida correctamente.';
            } else {
                $mensaje = 'No se pudo guardar la fotografía.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Subir foto — Taller Moreno</title></head>
<body>
  <h2>Foto del vehiculo</h2>
  <?php if ($mensaje) { echo '<p>' . e($mensaje) . '</p>'; } ?>
  <form method="post" action="subir.php" enctype="multipart/form-data">
    <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
    <input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp" required>
    <button type="submit">Guardar</button>
  </form>
  <p><a href="panel.php">Volver al panel</a></p>
</body>
</html>
