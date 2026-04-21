<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireLogin();

$medicineId = (int) ($_GET['medicine_id'] ?? 0);

$medicines = $conn->query('SELECT id, name FROM medicines ORDER BY name ASC');

if ($medicineId > 0) {
    $stmt = $conn->prepare(
        'SELECT k.created_at, m.name AS medicine_name, d.name AS deposit_name, k.movement_type, k.quantity, k.previous_stock, k.previous_balance, k.current_stock, k.current_balance, k.detail, u.full_name
         FROM kardex k
         INNER JOIN medicines m ON m.id = k.medicine_id
         LEFT JOIN deposits d ON d.id = k.deposit_id
         INNER JOIN users u ON u.id = k.created_by
         WHERE k.medicine_id = ?
         ORDER BY k.created_at DESC'
    );
    $stmt->bind_param('i', $medicineId);
    $stmt->execute();
    $movements = $stmt->get_result();
} else {
    $movements = $conn->query(
        'SELECT k.created_at, m.name AS medicine_name, d.name AS deposit_name, k.movement_type, k.quantity, k.previous_stock, k.previous_balance, k.current_stock, k.current_balance, k.detail, u.full_name
         FROM kardex k
         INNER JOIN medicines m ON m.id = k.medicine_id
         LEFT JOIN deposits d ON d.id = k.deposit_id
         INNER JOIN users u ON u.id = k.created_by
         ORDER BY k.created_at DESC
         LIMIT 200'
    );
}

$pageTitle = 'Kardex';
require __DIR__ . '/includes/layout.php';
?>
<section class="card">
    <h2>Ficha Kardex</h2>
    <form method="get" class="inline-form">
        <label>Filtrar por medicamento</label>
        <select name="medicine_id">
            <option value="0">Todos</option>
            <?php while ($med = $medicines->fetch_assoc()): ?>
                <option value="<?= (int) $med['id'] ?>" <?= $medicineId === (int) $med['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($med['name']) ?>
                </option>
            <?php endwhile; ?>
        </select>
        <button class="btn btn-small" type="submit">Filtrar</button>
    </form>

    <table>
        <thead>
        <tr>
            <th>Fecha</th>
            <th>Medicamento</th>
            <th>Tipo</th>
            <th>Cantidad</th>
            <th>Stock previo</th>
            <th>Saldo dep. previo</th>
            <th>Stock actual</th>
            <th>Saldo dep. actual</th>
            <th>Deposito</th>
            <th>Detalle</th>
            <th>Usuario</th>
        </tr>
        </thead>
        <tbody>
        <?php while ($row = $movements->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($row['created_at']) ?></td>
                <td><?= htmlspecialchars($row['medicine_name']) ?></td>
                <td><span class="tag <?= $row['movement_type'] === 'entrada' ? 'in' : 'out' ?>"><?= htmlspecialchars($row['movement_type']) ?></span></td>
                <td><?= (int) $row['quantity'] ?></td>
                <td><?= (int) $row['previous_stock'] ?></td>
                <td><?= (int) $row['previous_balance'] ?></td>
                <td><?= (int) $row['current_stock'] ?></td>
                <td><?= (int) $row['current_balance'] ?></td>
                <td><?= htmlspecialchars($row['deposit_name'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['detail'] ?: '-') ?></td>
                <td><?= htmlspecialchars($row['full_name']) ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
