<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/tarifas.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'update_status') {
            $id = filter_var($_POST['cita_id'] ?? null, FILTER_VALIDATE_INT);
            $estado = (string)($_POST['estado'] ?? '');

            $allowedStates = ['pendiente', 'en_taller', 'listo', 'entregado'];

            if (!$id || $id < 1 || !in_array($estado, $allowedStates, true)) {
                throw new InvalidArgumentException('Datos no válidos.');
            }

            $stmt = $conn->prepare('UPDATE citas SET estado = ? WHERE id = ?');
            $stmt->bind_param('si', $estado, $id);
            $stmt->execute();

            $_SESSION['flash'] = 'Estado actualizado correctamente.';

        } elseif ($action === 'add_note') {
            $id = filter_var($_POST['nota_id'] ?? null, FILTER_VALIDATE_INT);
            $nota = trim((string)($_POST['nota'] ?? ''));

            if (!$id || $id < 1 || $nota === '' || strlen($nota) > 500) {
                throw new InvalidArgumentException('La nota no es válida.');
            }

            $nota = ' ' . $nota;
            $stmt = $conn->prepare(
                "UPDATE citas SET observaciones = CONCAT(COALESCE(observaciones, ''), ?) WHERE id = ?"
            );
            $stmt->bind_param('si', $nota, $id);
            $stmt->execute();

            $_SESSION['flash'] = 'Nota añadida correctamente.';

        } else {
            throw new InvalidArgumentException('Operación no válida.');
        }
    } catch (Throwable $exception) {
        if (!($exception instanceof InvalidArgumentException)) {
            error_log('Error al actualizar una cita: ' . $exception->getMessage());
        }
        $_SESSION['flash'] = 'No se pudo completar la operación.';
    }

    header('Location: panel.php');
    exit;
}

$result = $conn->query(
    'SELECT c.id, c.fecha, c.matricula, c.tipo, c.estado,
            c.observaciones, cl.nombre AS cliente
     FROM citas c
     JOIN clientes cl ON cl.id = c.cliente_id
     ORDER BY c.fecha'
);

$citas = $result->fetch_all(MYSQLI_ASSOC);
$flash = (string)($_SESSION['flash'] ?? '');
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel seguro — Taller Moreno</title>
</head>
<body>
    <h1>Taller Moreno — Panel de citas</h1>

    <p>Bienvenido, <?= e($_SESSION['usuario']) ?></p>

    <?php if ($flash !== ''): ?>
        <p role="status"><?= e($flash) ?></p>
    <?php endif; ?>

    <h2>Citas del taller</h2>

    <table border="1" cellpadding="6">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Cliente</th>
                <th>Matrícula</th>
                <th>Tipo</th>
                <th>Precio</th>
                <th>Estado</th>
                <th>Observaciones</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($citas as $fila): ?>
            <tr>
                <td><?= e($fila['fecha']) ?></td>
                <td><?= e($fila['cliente']) ?></td>
                <td><?= e($fila['matricula']) ?></td>
                <td><?= e($fila['tipo']) ?></td>
                <td><?= e(calcular_precio($fila['tipo'], 60, 2)) ?> EUR</td>
                <td><?= e($fila['estado']) ?></td>
                <td><?= e($fila['observaciones']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h2>Cambiar estado de una cita</h2>
    <form method="post" action="panel.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="update_status">

        <label>
            Número de cita:
            <input type="number" name="cita_id" min="1" required>
        </label>

        <label>
            Estado:
            <select name="estado">
                <option value="pendiente">Pendiente</option>
                <option value="en_taller">En taller</option>
                <option value="listo">Listo</option>
                <option value="entregado">Entregado</option>
            </select>
        </label>

        <button type="submit">Actualizar</button>
    </form>

    <h2>Añadir nota a una cita</h2>
    <form method="post" action="panel.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_note">

        <label>
            Número de cita:
            <input type="number" name="nota_id" min="1" required>
        </label>

        <label>
            Nota:
            <input type="text" name="nota" maxlength="500" required>
        </label>

        <button type="submit">Añadir nota</button>
    </form>

    <p>
        <a href="subir.php">Subir fotografía</a> ·
        <a href="presupuesto.php">Consultar presupuesto</a> ·
        <a href="info.php">Estado del servicio</a>
    </p>

    <form method="post" action="salir.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button type="submit">Cerrar sesión</button>
    </form>
</body>
</html>
