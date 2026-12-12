<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (Throwable $exception) {
    error_log('Error de conexión con la base de datos: ' . $exception->getMessage());
    http_response_code(500);
    exit('Servicio temporalmente no disponible.');
}
