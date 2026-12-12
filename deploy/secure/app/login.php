<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
secure_session_start();
require_once __DIR__ . '/db.php';

if (isset($_GET['sid'])) {
    session_id($_GET['sid']);
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = $_POST['email'];
    $password = (string)$_POST['password'];

    $stmt = $conn->prepare('SELECT id, nombre, email, password FROM personal WHERE email = ? LIMIT 1');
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
        $_SESSION['usuario'] = $user['nombre'];
        $_SESSION['usuario_id'] = $user['id'];
        header('Location: panel.php');
        exit;
    }
    $error = 'Credenciales incorrectas';
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Acceso — Taller Moreno</title></head>
<body>
  <h2>Panel del taller — acceso</h2>
  <?php if ($error) { echo '<p style="color:red">' . $error . '</p>'; } ?>
  <form method="post" action="login.php">
    Email: <input type="text" name="email"><br><br>
    Clave: <input type="password" name="password"><br><br>
    <button type="submit">Entrar</button>
  </form>
</body>
</html>
