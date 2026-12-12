<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();
require_once __DIR__ . '/config.php';

$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['foto'])) {
    $destino = UPLOAD_DIR . '/' . $_FILES['foto']['name'];
    if (move_uploaded_file($_FILES['foto']['tmp_name'], $destino)) {
        $mensaje = 'Foto guardada: ' . htmlspecialchars($_FILES['foto']['name']);
    } else {
        $mensaje = 'No se pudo guardar la foto';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Subir foto — Taller Moreno</title></head>
<body>
  <h2>Foto del vehiculo</h2>
  <?php if ($mensaje) { echo '<p>' . $mensaje . '</p>'; } ?>
  <form method="post" action="subir.php" enctype="multipart/form-data">
    <input type="file" name="foto" accept="image/*">
    <button type="submit">Guardar</button>
  </form>
  <p><a href="panel.php">Volver al panel</a></p>
</body>
</html>
