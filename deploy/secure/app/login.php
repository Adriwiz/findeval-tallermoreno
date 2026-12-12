<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_once __DIR__ . '/db.php';

if (!empty($_SESSION['usuario_id'])) {
    header('Location: panel.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (strlen($email) > 120 || strlen($password) > 1024) {
        $error = 'Credenciales incorrectas';
    } else {
        $stmt = $conn->prepare(
            'SELECT id, nombre, email, password FROM personal WHERE email = ? LIMIT 1'
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();

        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $update = $conn->prepare('UPDATE personal SET password = ? WHERE id = ?');
                $update->bind_param('si', $newHash, $user['id']);
                $update->execute();
            }

            session_regenerate_id(true);

            $_SESSION = [];
            $_SESSION['usuario_id'] = (int)$user['id'];
            $_SESSION['usuario'] = $user['nombre'];
            $_SESSION['email'] = $user['email'];
            csrf_token();

            header('Location: panel.php');
            exit;
        }

        $error = 'Credenciales incorrectas';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso seguro — Taller Moreno</title>
</head>
<body>
    <h1>Taller Moreno</h1>
    <h2>Acceso al panel</h2>

    <?php if ($error !== ''): ?>
        <p role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="post" action="login.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <label>
            Correo electrónico:
            <input type="email" name="email" maxlength="120" required>
        </label>
        <br><br>

        <label>
            Contraseña:
            <input type="password" name="password" required>
        </label>
        <br><br>

        <button type="submit">Entrar</button>
    </form>
</body>
</html>
