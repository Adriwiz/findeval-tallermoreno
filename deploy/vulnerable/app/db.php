<?php
include_once __DIR__ . '/config.php';

$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if (!$conn) {
    die('Error de conexión con la base de datos');
}
mysqli_set_charset($conn, 'utf8mb4');

// Muestra los errores en pantalla para depurar rápido durante el soporte
ini_set('display_errors', 1);
error_reporting(E_ALL);
