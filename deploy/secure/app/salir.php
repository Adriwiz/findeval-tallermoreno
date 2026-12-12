<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();
require_csrf();

$_SESSION = [];

$params = session_get_cookie_params();

setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => $params['secure'],
    'httponly' => $params['httponly'],
    'samesite' => $params['samesite'] ?? 'Strict'
]);

session_destroy();

header('Location: login.php');
exit;
