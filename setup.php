<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';

$check = $conn->query('SELECT COUNT(*) AS total FROM users');
$totalUsers = (int) ($check->fetch_assoc()['total'] ?? 0);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $totalUsers === 0) {
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($fullName === '' || $username === '' || $password === '') {
        $error = 'Completa todos los campos.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (full_name, username, password_hash, role) VALUES (?, ?, ?, 'admin')");
        $stmt->bind_param('sss', $fullName, $username, $hash);
        if ($stmt->execute()) {
            $message = 'Usuario administrador creado. Ya puedes iniciar sesion.';
            $totalUsers = 1;
        } else {
            $error = 'No se pudo crear el usuario.';
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuracion inicial</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-body">
<div class="card login-card">
    <h1>Configuracion inicial</h1>
    <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <?php if ($totalUsers > 0): ?>
        <p>Ya existe al menos un usuario en el sistema.</p>
        <a class="btn" href="index.php">Ir al login</a>
    <?php else: ?>
        <p>Crea el primer usuario administrador.</p>
        <form method="post">
            <label>Nombre completo</label>
            <input type="text" name="full_name" required>

            <label>Usuario</label>
            <input type="text" name="username" required>

            <label>Contrasena</label>
            <input type="password" name="password" required>

            <button class="btn" type="submit">Crear administrador</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
