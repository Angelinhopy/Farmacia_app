<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireLogin();

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$hospitalId = (int) ($_GET['hospital_id'] ?? 0);
$medicineId = (int) ($_GET['medicine_id'] ?? 0);

$stockReport = $conn->query('SELECT id, name, presentation, stock, min_stock FROM medicines ORDER BY name ASC');
$lowStockReport = $conn->query('SELECT id, name, stock, min_stock FROM medicines WHERE stock <= min_stock ORDER BY stock ASC');

$hospitals = $conn->query("SELECT id, name FROM hospitals WHERE status = 'activo' ORDER BY name ASC");
$medicines = $conn->query('SELECT id, name FROM medicines ORDER BY name ASC');

$ordersSql = 'SELECT o.id, o.created_at, o.total_items, o.total_quantity, o.status, o.notes, h.name AS hospital_name, u.full_name
              FROM medicine_orders o
              INNER JOIN hospitals h ON h.id = o.hospital_id
              INNER JOIN users u ON u.id = o.requested_by
              WHERE DATE(o.created_at) BETWEEN ? AND ?';
if ($hospitalId > 0) {
    $ordersSql .= ' AND o.hospital_id = ?';
}
$ordersSql .= ' ORDER BY o.created_at DESC';

$ordersStmt = $conn->prepare($ordersSql);
if ($hospitalId > 0) {
    $ordersStmt->bind_param('ssi', $from, $to, $hospitalId);
} else {
    $ordersStmt->bind_param('ss', $from, $to);
}
$ordersStmt->execute();
$ordersReport = $ordersStmt->get_result();

$kardexSql = 'SELECT k.created_at, m.name AS medicine_name, d.name AS deposit_name, k.movement_type, k.quantity, k.previous_stock, k.previous_balance, k.current_stock, k.current_balance, k.detail, u.full_name
              FROM kardex k
              INNER JOIN medicines m ON m.id = k.medicine_id
              LEFT JOIN deposits d ON d.id = k.deposit_id
              INNER JOIN users u ON u.id = k.created_by
              WHERE DATE(k.created_at) BETWEEN ? AND ?';
if ($medicineId > 0) {
    $kardexSql .= ' AND k.medicine_id = ?';
}
$kardexSql .= ' ORDER BY k.created_at DESC LIMIT 500';

$kardexStmt = $conn->prepare($kardexSql);
if ($medicineId > 0) {
    $kardexStmt->bind_param('ssi', $from, $to, $medicineId);
} else {
    $kardexStmt->bind_param('ss', $from, $to);
}
$kardexStmt->execute();
$kardexReport = $kardexStmt->get_result();

$summaryOrders = $conn->prepare('SELECT COUNT(*) total_orders, COALESCE(SUM(total_quantity),0) total_units FROM medicine_orders WHERE DATE(created_at) BETWEEN ? AND ?');
$summaryOrders->bind_param('ss', $from, $to);
$summaryOrders->execute();
$summary = $summaryOrders->get_result()->fetch_assoc();

$pageTitle = 'Reportes';
require __DIR__ . '/includes/layout.php';
?>
<section class="card">
    <h2>Filtros de reportes</h2>
    <form method="get" class="inline-form">
        <div>
            <label>Desde</label>
            <input type="date" name="from" value="<?= htmlspecialchars($from) ?>">
        </div>
        <div>
            <label>Hasta</label>
            <input type="date" name="to" value="<?= htmlspecialchars($to) ?>">
        </div>
        <div>
            <label>Hospital (pedidos)</label>
            <select name="hospital_id">
                <option value="0">Todos</option>
                <?php while ($h = $hospitals->fetch_assoc()): ?>
                    <option value="<?= (int) $h['id'] ?>" <?= $hospitalId === (int) $h['id'] ? 'selected' : '' ?>><?= htmlspecialchars($h['name']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label>Medicamento (kardex)</label>
            <select name="medicine_id">
                <option value="0">Todos</option>
                <?php while ($m = $medicines->fetch_assoc()): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $medicineId === (int) $m['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['name']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <button class="btn btn-small" type="submit">Aplicar filtros</button>
    </form>
</section>

<section class="grid-3">
    <article class="card stat">
        <h2>Pedidos (rango)</h2>
        <p><?= (int) ($summary['total_orders'] ?? 0) ?></p>
    </article>
    <article class="card stat">
        <h2>Unidades entregadas</h2>
        <p><?= (int) ($summary['total_units'] ?? 0) ?></p>
    </article>
    <article class="card stat warning">
        <h2>Medicamentos en stock bajo</h2>
        <p><?= $lowStockReport->num_rows ?></p>
    </article>
</section>

<section class="card">
    <h2>Reporte de stock actual</h2>
    <table>
        <thead>
        <tr>
            <th>Medicamento</th>
            <th>Presentacion</th>
            <th>Stock</th>
            <th>Minimo</th>
            <th>Estado</th>
        </tr>
        </thead>
        <tbody>
        <?php while ($s = $stockReport->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($s['name']) ?></td>
                <td><?= htmlspecialchars($s['presentation']) ?></td>
                <td><?= (int) $s['stock'] ?></td>
                <td><?= (int) $s['min_stock'] ?></td>
                <td><?= (int) $s['stock'] <= (int) $s['min_stock'] ? 'Bajo' : 'Normal' ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2>Reporte de pedidos</h2>
    <table>
        <thead>
        <tr>
            <th>ID</th>
            <th>Fecha</th>
            <th>Hospital/Centro</th>
            <th>Items</th>
            <th>Total unidades</th>
            <th>Estado</th>
            <th>Usuario</th>
            <th>Notas</th>
        </tr>
        </thead>
        <tbody>
        <?php while ($o = $ordersReport->fetch_assoc()): ?>
            <tr>
                <td>#<?= (int) $o['id'] ?></td>
                <td><?= htmlspecialchars($o['created_at']) ?></td>
                <td><?= htmlspecialchars($o['hospital_name']) ?></td>
                <td><?= (int) $o['total_items'] ?></td>
                <td><?= (int) $o['total_quantity'] ?></td>
                <td><?= htmlspecialchars($o['status']) ?></td>
                <td><?= htmlspecialchars($o['full_name']) ?></td>
                <td><?= htmlspecialchars($o['notes'] ?: '-') ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2>Reporte Kardex</h2>
    <table>
        <thead>
        <tr>
            <th>Fecha</th>
            <th>Medicamento</th>
            <th>Tipo</th>
            <th>Cantidad</th>
            <th>Previo</th>
            <th>Saldo dep. previo</th>
            <th>Actual</th>
            <th>Saldo dep. actual</th>
            <th>Deposito</th>
            <th>Detalle</th>
            <th>Usuario</th>
        </tr>
        </thead>
        <tbody>
        <?php while ($k = $kardexReport->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($k['created_at']) ?></td>
                <td><?= htmlspecialchars($k['medicine_name']) ?></td>
                <td><?= htmlspecialchars($k['movement_type']) ?></td>
                <td><?= (int) $k['quantity'] ?></td>
                <td><?= (int) $k['previous_stock'] ?></td>
                <td><?= (int) $k['previous_balance'] ?></td>
                <td><?= (int) $k['current_stock'] ?></td>
                <td><?= (int) $k['current_balance'] ?></td>
                <td><?= htmlspecialchars($k['deposit_name'] ?: '-') ?></td>
                <td><?= htmlspecialchars($k['detail'] ?: '-') ?></td>
                <td><?= htmlspecialchars($k['full_name']) ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
