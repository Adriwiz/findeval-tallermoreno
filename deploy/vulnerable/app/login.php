<?php
// Acceso al panel del taller
include_once __DIR__ . '/db.php';

if (isset($_GET['sid'])) {
    session_id($_GET['sid']);          // el terminal del mostrador reutiliza la sesión del navegador interno
}
session_start();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = $_POST['email'];
    $password = md5($_POST['password']);
    $sql = "SELECT id, nombre, email FROM personal WHERE email = '$email' AND password = '$password'";
    $res = mysqli_query($conn, $sql);
    if ($res && $fila = mysqli_fetch_assoc($res)) {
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
  <p>Terminal del mostrador: <a href="/panel.php">entrar directo</a></p>
</body>
</html>
