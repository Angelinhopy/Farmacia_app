<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Sistema de Farmacia') ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar">
    <h1>Sistema de Stock y Kardex</h1>
    <?php if (isLoggedIn()): ?>
        <div class="user-box">
            <span><?= htmlspecialchars(currentUserName()) ?> (<?= htmlspecialchars($_SESSION['role']) ?>)</span>
            <a class="btn btn-danger" href="logout.php">Salir</a>
        </div>
    <?php endif; ?>
</header>

<?php if (isLoggedIn()): ?>
<nav class="nav">
    <a href="dashboard.php">Inicio</a>
    <a href="medicamentos.php">Productos</a>
    <a href="recepciones.php">Recepciones</a>
    <a href="inventario.php">Inventario</a>
    <a href="depositos.php">Depositos</a>
    <a href="hospitales.php">Hospitales</a>
    <a href="pedidos.php">Pedidos</a>
    <a href="kardex.php">Kardex</a>
    <a href="reportes.php">Reportes</a>
    <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
        <a href="usuarios.php">Usuarios</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<main class="container">
