<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();
require_once __DIR__ . '/config.php';

$allowedFiles = [
    'PRES-2026-001.txt' => 'PRES-2026-001.txt'
];

$requested = (string)($_GET['f'] ?? 'PRES-2026-001.txt');

if (!isset($allowedFiles[$requested])) {
    http_response_code(404);
    exit('Presupuesto no encontrado.');
}

$path = realpath(BUDGET_DIR . '/' . $allowedFiles[$requested]);
$base = realpath(BUDGET_DIR);

if ($path === false || $base === false || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) {
    http_response_code(404);
    exit('Presupuesto no encontrado.');
}

header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="' . $requested . '"');
header('Content-Length: ' . filesize($path));

readfile($path);
exit;
