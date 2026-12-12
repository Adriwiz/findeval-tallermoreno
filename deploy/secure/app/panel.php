<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/tarifas.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_status') {
        $id = filter_var($_POST['cita_id'] ?? null, FILTER_VALIDATE_INT);
        $estado = (string)($_POST['estado'] ?? '');
        $allowedStates = ['pendiente', 'en_taller', 'listo', 'entregado'];
        if ($id && $id >= 1 && in_array($estado, $allowedStates, true)) {
            $stmt = $conn->prepare('UPDATE citas SET estado = ? WHERE id = ?');
            $stmt->bind_param('si', $estado, $id);
            $stmt->execute();
        }
    } elseif ($action === 'add_note') {
        $id = filter_var($_POST['nota_id'] ?? null, FILTER_VALIDATE_INT);
        $nota = trim((string)($_POST['nota'] ?? ''));
        if ($id && $id >= 1 && $nota !== '' && strlen($nota) <= 500) {
            $nota = ' ' . $nota;
            $stmt = $conn->prepare("UPDATE citas SET observaciones = CONCAT(COALESCE(observaciones, ''), ?) WHERE id = ?");
            $stmt->bind_param('si', $nota, $id);
            $stmt->execute();
        }
    }

    header('Location: panel.php');
    exit;
}

$result = $conn->query('SELECT c.id, c.fecha, c.matricula, c.tipo, c.estado, c.observaciones, cl.nombre AS cliente
                        FROM citas c JOIN clientes cl ON cl.id = c.cliente_id ORDER BY c.fecha');
$citas = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Panel de citas — Taller Moreno</title></head>
<body>
  <h2>Citas de la semana — bienvenido, <?php echo e($_SESSION['usuario']); ?></h2>
  <table border="1" cellpadding="6">
    <tr><th>Fecha</th><th>Cliente</th><th>Matrícula</th><th>Tipo</th><th>Precio</th><th>Estado</th><th>Observaciones</th></tr>
    <?php foreach ($citas as $fila) { ?>
    <tr>
      <td><?php echo e($fila['fecha']); ?></td>
      <td><?php echo e($fila['cliente']); ?></td>
      <td><?php echo e($fila['matricula']); ?></td>
      <td><?php echo e($fila['tipo']); ?></td>
      <td><?php echo e(calcular_precio($fila['tipo'], 60, 2)); ?> EUR</td>
      <td><?php echo e($fila['estado']); ?></td>
      <td><?php echo e($fila['observaciones']); ?></td>
    </tr>
    <?php } ?>
  </table>
  <h3>Cambiar estado</h3>
  <form method="post" action="panel.php">
    <input type="hidden" name="action" value="update_status">
    Cita nº: <input type="number" name="cita_id" min="1">
    Estado: <select name="estado"><option value="pendiente">pendiente</option><option value="en_taller">en_taller</option><option value="listo">listo</option><option value="entregado">entregado</option></select>
    <button type="submit">Actualizar</button>
  </form>
  <h3>Añadir nota</h3>
  <form method="post" action="panel.php">
    <input type="hidden" name="action" value="add_note">
    Cita nº: <input type="number" name="nota_id" min="1">
    Nota: <input name="nota" maxlength="500">
    <button type="submit">Añadir nota</button>
  </form>
</body>
</html>
