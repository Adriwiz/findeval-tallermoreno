<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_login();

$_SESSION = [];
session_destroy();

header('Location: login.php');
exit;
