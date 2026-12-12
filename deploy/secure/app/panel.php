<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();

include_once __DIR__ . '/db.php';
include_once __DIR__ . '/tarifas.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cita_id'], $_POST['estado'])) {
    $id = $_POST['cita_id'];
    $estado = $_POST['estado'];
    mysqli_query($conn, "UPDATE citas SET estado = '$estado' WHERE id = $id");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nota_id'], $_POST['nota'])) {
    $id = $_POST['nota_id'];
    $nota = $_POST['nota'];
    mysqli_query($conn, "UPDATE citas SET observaciones = CONCAT(observaciones, ' $nota') WHERE id = $id");
}

$res = mysqli_query($conn, 'SELECT c.id, c.fecha, c.matricula, c.tipo, c.estado, c.observaciones, cl.nombre AS cliente
                            FROM citas c JOIN clientes cl ON cl.id = c.cliente_id ORDER BY c.fecha');
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Panel de citas — Taller Moreno</title></head>
<body>
  <h2>Citas de la semana — bienvenido, <?php echo $_SESSION['usuario']; ?></h2>
  <table border="1" cellpadding="6">
    <tr><th>Fecha</th><th>Cliente</th><th>Matrícula</th><th>Tipo</th><th>Precio</th><th>Estado</th><th>Observaciones</th></tr>
    <?php while ($fila = mysqli_fetch_assoc($res)) { ?>
    <tr>
      <td><?php echo $fila['fecha']; ?></td>
      <td><?php echo $fila['cliente']; ?></td>
      <td><?php echo $fila['matricula']; ?></td>
      <td><?php echo $fila['tipo']; ?></td>
      <td><?php echo calcular_precio($fila['tipo'], 60, 2); ?> EUR</td>
      <td><?php echo $fila['estado']; ?></td>
      <td><?php echo $fila['observaciones']; ?></td>
    </tr>
    <?php } ?>
  </table>
  <p><a href="subir.php">Subir foto</a> · <a href="presupuesto.php">Presupuesto</a> · <a href="info.php">Estado</a> · <a href="salir.php">Salir</a></p>
</body>
</html>
