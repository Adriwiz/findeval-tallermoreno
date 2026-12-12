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
    $password = md5($_POST['password']);

    $stmt = $conn->prepare('SELECT id, nombre, email FROM personal WHERE email = ? AND password = ?');
    $stmt->bind_param('ss', $email, $password);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($fila = $res->fetch_assoc()) {
        $_SESSION['usuario'] = $fila['nombre'];
        $_SESSION['usuario_id'] = $fila['id'];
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
