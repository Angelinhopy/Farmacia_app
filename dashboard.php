<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireLogin();

$totalMeds = (int) ($conn->query('SELECT COUNT(*) as total FROM medicines')->fetch_assoc()['total'] ?? 0);
$totalStock = (int) ($conn->query('SELECT COALESCE(SUM(stock),0) as total FROM medicines')->fetch_assoc()['total'] ?? 0);
$lowStock = (int) ($conn->query('SELECT COUNT(*) as total FROM medicines WHERE stock <= min_stock')->fetch_assoc()['total'] ?? 0);
$totalHospitals = (int) ($conn->query("SELECT COUNT(*) as total FROM hospitals WHERE status = 'activo'")->fetch_assoc()['total'] ?? 0);
$totalOrders = (int) ($conn->query("SELECT COUNT(*) as total FROM medicine_orders WHERE status = 'entregado'")->fetch_assoc()['total'] ?? 0);
$totalDeposits = (int) ($conn->query("SELECT COUNT(*) as total FROM deposits WHERE status = 'activo'")->fetch_assoc()['total'] ?? 0);

$pageTitle = 'Panel principal';
require __DIR__ . '/includes/layout.php';
?>
<section class="grid-3">
    <article class="card stat">
        <h2>Productos</h2>
        <p><?= $totalMeds ?></p>
    </article>
    <article class="card stat">
        <h2>Stock total</h2>
        <p><?= $totalStock ?></p>
    </article>
    <article class="card stat warning">
        <h2>Stock bajo</h2>
        <p><?= $lowStock ?></p>
    </article>
    <article class="card stat">
        <h2>Hospitales/Centros activos</h2>
        <p><?= $totalHospitals ?></p>
    </article>
    <article class="card stat">
        <h2>Pedidos entregados</h2>
        <p><?= $totalOrders ?></p>
    </article>
    <article class="card stat">
        <h2>Depositos activos</h2>
        <p><?= $totalDeposits ?></p>
    </article>
</section>

<section class="card">
    <h2>Accesos rapidos</h2>
    <div class="actions">
        <a class="btn" href="medicamentos.php">Gestionar productos</a>
        <a class="btn" href="recepciones.php">Registrar recepciones</a>
        <a class="btn" href="inventario.php">Gestionar inventario</a>
        <a class="btn" href="depositos.php">Gestionar depositos</a>
        <a class="btn" href="hospitales.php">Gestionar hospitales</a>
        <a class="btn" href="pedidos.php">Registrar pedidos</a>
        <a class="btn" href="kardex.php">Ver Kardex</a>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
            <a class="btn" href="usuarios.php">Gestionar usuarios</a>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
