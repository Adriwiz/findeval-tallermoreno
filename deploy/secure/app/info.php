<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();
require_once __DIR__ . '/db.php';

try {
    $result = $conn->query('SELECT 1');
    $databaseStatus = $result->fetch_row()[0] == 1;
} catch (Throwable $exception) {
    error_log('Comprobación de base de datos fallida: ' . $exception->getMessage());
    $databaseStatus = false;
}

if (!$databaseStatus) {
    http_response_code(503);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Estado del servicio — Taller Moreno</title>
</head>
<body>
    <h1>Estado del servicio</h1>
    <p>Aplicación: operativa</p>
    <p>Base de datos: <?= $databaseStatus ? 'operativa' : 'no disponible' ?></p>
    <p><a href="panel.php">Volver al panel</a></p>
</body>
</html>
