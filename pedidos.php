<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireRole(['admin', 'farmaceutico']);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create_order') {
        $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
        $depositId = (int) ($_POST['deposit_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $medicineIds = $_POST['medicine_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];

        $items = [];
        if (is_array($medicineIds) && is_array($quantities)) {
            $count = min(count($medicineIds), count($quantities));
            for ($i = 0; $i < $count; $i++) {
                $medicineId = (int) $medicineIds[$i];
                $quantity = (int) $quantities[$i];
                if ($medicineId > 0 && $quantity > 0) {
                    if (!isset($items[$medicineId])) {
                        $items[$medicineId] = 0;
                    }
                    $items[$medicineId] += $quantity;
                }
            }
        }

        if ($hospitalId <= 0 || $depositId <= 0 || count($items) === 0) {
            $error = 'Completa los datos del pedido.';
        } else {
            $conn->begin_transaction();
            try {
                $hStmt = $conn->prepare("SELECT id, name FROM hospitals WHERE id = ? AND status = 'activo'");
                $hStmt->bind_param('i', $hospitalId);
                $hStmt->execute();
                $hospital = $hStmt->get_result()->fetch_assoc();
                if (!$hospital) {
                    throw new RuntimeException('Hospital/centro no disponible.');
                }

                $depStmt = $conn->prepare("SELECT id, name FROM deposits WHERE id = ? AND status = 'activo'");
                $depStmt->bind_param('i', $depositId);
                $depStmt->execute();
                $deposit = $depStmt->get_result()->fetch_assoc();
                if (!$deposit) {
                    throw new RuntimeException('Deposito no disponible.');
                }

                $requester = (int) $_SESSION['user_id'];
                $itemCount = count($items);
                $totalQuantity = array_sum($items);
                $oStmt = $conn->prepare('INSERT INTO medicine_orders (hospital_id, deposit_id, notes, status, total_items, total_quantity, requested_by) VALUES (?, ?, ?, "entregado", ?, ?, ?)');
                $oStmt->bind_param('iisiii', $hospitalId, $depositId, $notes, $itemCount, $totalQuantity, $requester);
                $oStmt->execute();
                $orderId = (int) $conn->insert_id;

                foreach ($items as $medicineId => $quantity) {
                    $mStmt = $conn->prepare('SELECT id, name, stock FROM medicines WHERE id = ? FOR UPDATE');
                    $mStmt->bind_param('i', $medicineId);
                    $mStmt->execute();
                    $medicine = $mStmt->get_result()->fetch_assoc();
                    if (!$medicine) {
                        throw new RuntimeException('Medicamento no encontrado en una linea del pedido.');
                    }

                    $currentStock = (int) $medicine['stock'];
                    $newStock = $currentStock - $quantity;
                    if ($newStock < 0) {
                        throw new RuntimeException('Stock insuficiente para: ' . $medicine['name']);
                    }

                    $sStmt = $conn->prepare('SELECT stock FROM medicine_deposit_stock WHERE medicine_id = ? AND deposit_id = ? FOR UPDATE');
                    $sStmt->bind_param('ii', $medicineId, $depositId);
                    $sStmt->execute();
                    $sRow = $sStmt->get_result()->fetch_assoc();
                    $previousBalance = (int) ($sRow['stock'] ?? 0);
                    $currentBalance = $previousBalance - $quantity;
                    if ($currentBalance < 0) {
                        throw new RuntimeException('Saldo insuficiente en deposito para: ' . $medicine['name']);
                    }

                    $itemStmt = $conn->prepare('INSERT INTO medicine_order_items (order_id, medicine_id, quantity) VALUES (?, ?, ?)');
                    $itemStmt->bind_param('iii', $orderId, $medicineId, $quantity);
                    $itemStmt->execute();

                    $uStmt = $conn->prepare('UPDATE medicines SET stock = ? WHERE id = ?');
                    $uStmt->bind_param('ii', $newStock, $medicineId);
                    $uStmt->execute();

                    $updDep = $conn->prepare('INSERT INTO medicine_deposit_stock (medicine_id, deposit_id, stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
                    $updDep->bind_param('iii', $medicineId, $depositId, $currentBalance);
                    $updDep->execute();

                    $detail = 'Pedido #' . $orderId . ' para ' . $hospital['name'] . ' desde ' . $deposit['name'] . '. ' . $notes;
                    $kStmt = $conn->prepare('INSERT INTO kardex (medicine_id, deposit_id, movement_type, quantity, previous_stock, previous_balance, current_stock, current_balance, detail, created_by) VALUES (?, ?, "salida", ?, ?, ?, ?, ?, ?, ?)');
                    $kStmt->bind_param('iiiiiiisi', $medicineId, $depositId, $quantity, $currentStock, $previousBalance, $newStock, $currentBalance, $detail, $requester);
                    $kStmt->execute();
                }

                $conn->commit();
                $message = 'Pedido registrado y stock descontado.';
            } catch (Throwable $th) {
                $conn->rollback();
                $error = $th->getMessage();
            }
        }
    }

    if ($action === 'cancel_order') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        if ($orderId <= 0) {
            $error = 'Pedido invalido.';
        } else {
            $conn->begin_transaction();
            try {
                $oStmt = $conn->prepare('SELECT o.id, o.status, o.hospital_id, o.deposit_id, h.name AS hospital_name, d.name AS deposit_name FROM medicine_orders o INNER JOIN hospitals h ON h.id = o.hospital_id LEFT JOIN deposits d ON d.id = o.deposit_id WHERE o.id = ? FOR UPDATE');
                $oStmt->bind_param('i', $orderId);
                $oStmt->execute();
                $order = $oStmt->get_result()->fetch_assoc();

                if (!$order) {
                    throw new RuntimeException('Pedido no encontrado.');
                }
                if ($order['status'] === 'anulado') {
                    throw new RuntimeException('El pedido ya estaba anulado.');
                }

                $itemsStmt = $conn->prepare('SELECT oi.medicine_id, oi.quantity, m.name FROM medicine_order_items oi INNER JOIN medicines m ON m.id = oi.medicine_id WHERE oi.order_id = ?');
                $itemsStmt->bind_param('i', $orderId);
                $itemsStmt->execute();
                $itemsResult = $itemsStmt->get_result();
                if ($itemsResult->num_rows === 0) {
                    throw new RuntimeException('El pedido no tiene items para revertir.');
                }

                $requester = (int) $_SESSION['user_id'];
                $orderDepositId = (int) ($order['deposit_id'] ?? 0);
                while ($item = $itemsResult->fetch_assoc()) {
                    $medicineId = (int) $item['medicine_id'];
                    $quantity = (int) $item['quantity'];

                    $mStmt = $conn->prepare('SELECT stock FROM medicines WHERE id = ? FOR UPDATE');
                    $mStmt->bind_param('i', $medicineId);
                    $mStmt->execute();
                    $stockRow = $mStmt->get_result()->fetch_assoc();
                    if (!$stockRow) {
                        throw new RuntimeException('No se encontro un medicamento para reversa.');
                    }

                    $currentStock = (int) $stockRow['stock'];
                    $newStock = $currentStock + $quantity;

                    $depCurrent = 0;
                    if ($orderDepositId > 0) {
                        $depLock = $conn->prepare('SELECT stock FROM medicine_deposit_stock WHERE medicine_id = ? AND deposit_id = ? FOR UPDATE');
                        $depLock->bind_param('ii', $medicineId, $orderDepositId);
                        $depLock->execute();
                        $depRow = $depLock->get_result()->fetch_assoc();
                        $depCurrent = (int) ($depRow['stock'] ?? 0);
                    }
                    $depNew = $depCurrent + $quantity;

                    $uStmt = $conn->prepare('UPDATE medicines SET stock = ? WHERE id = ?');
                    $uStmt->bind_param('ii', $newStock, $medicineId);
                    $uStmt->execute();

                    if ($orderDepositId > 0) {
                        $updDep = $conn->prepare('INSERT INTO medicine_deposit_stock (medicine_id, deposit_id, stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
                        $updDep->bind_param('iii', $medicineId, $orderDepositId, $depNew);
                        $updDep->execute();
                    }

                    $detail = 'Reversa por anulacion del pedido #' . $orderId . ' para ' . $order['hospital_name'] . ' al deposito ' . ($order['deposit_name'] ?? 'N/A');
                    $kStmt = $conn->prepare('INSERT INTO kardex (medicine_id, deposit_id, movement_type, quantity, previous_stock, previous_balance, current_stock, current_balance, detail, created_by) VALUES (?, ?, "entrada", ?, ?, ?, ?, ?, ?, ?)');
                    $kStmt->bind_param('iiiiiiisi', $medicineId, $orderDepositId, $quantity, $currentStock, $depCurrent, $newStock, $depNew, $detail, $requester);
                    $kStmt->execute();
                }

                $updOrder = $conn->prepare('UPDATE medicine_orders SET status = "anulado" WHERE id = ?');
                $updOrder->bind_param('i', $orderId);
                $updOrder->execute();

                $conn->commit();
                $message = 'Pedido anulado y stock revertido correctamente.';
            } catch (Throwable $th) {
                $conn->rollback();
                $error = $th->getMessage();
            }
        }
    }
}

$searchHospital = trim($_GET['hospital'] ?? '');

if ($searchHospital !== '') {
    $stmtOrders = $conn->prepare(
        'SELECT o.id, o.total_items, o.total_quantity, o.notes, o.status, o.created_at, h.name AS hospital_name, h.type AS hospital_type, d.name AS deposit_name, u.full_name
         FROM medicine_orders o
         INNER JOIN hospitals h ON h.id = o.hospital_id
         LEFT JOIN deposits d ON d.id = o.deposit_id
         INNER JOIN users u ON u.id = o.requested_by
         WHERE h.name LIKE ?
         ORDER BY o.created_at DESC'
    );
    $likeHospital = '%' . $searchHospital . '%';
    $stmtOrders->bind_param('s', $likeHospital);
    $stmtOrders->execute();
    $orders = $stmtOrders->get_result();
} else {
    $orders = $conn->query(
        'SELECT o.id, o.total_items, o.total_quantity, o.notes, o.status, o.created_at, h.name AS hospital_name, h.type AS hospital_type, d.name AS deposit_name, u.full_name
         FROM medicine_orders o
         INNER JOIN hospitals h ON h.id = o.hospital_id
         LEFT JOIN deposits d ON d.id = o.deposit_id
         INNER JOIN users u ON u.id = o.requested_by
         ORDER BY o.created_at DESC
         LIMIT 200'
    );
}

$hospitals = $conn->query("SELECT id, name, type FROM hospitals WHERE status = 'activo' ORDER BY name ASC");
$medicines = $conn->query('SELECT id, name, stock FROM medicines ORDER BY name ASC');
$deposits = $conn->query("SELECT id, name FROM deposits WHERE status = 'activo' ORDER BY name ASC");

$pageTitle = 'Pedidos a hospitales/centros';
require __DIR__ . '/includes/layout.php';
?>
<section class="grid-2">
    <article class="card">
        <h2>Nuevo pedido</h2>
        <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="create_order">
            <label>Hospital/Centro</label>
            <select name="hospital_id" required>
                <option value="">Selecciona</option>
                <?php while ($h = $hospitals->fetch_assoc()): ?>
                    <option value="<?= (int) $h['id'] ?>"><?= htmlspecialchars($h['name']) ?> (<?= htmlspecialchars($h['type']) ?>)</option>
                <?php endwhile; ?>
            </select>

            <label>Deposito origen</label>
            <select name="deposit_id" required>
                <option value="">Selecciona</option>
                <?php while ($d = $deposits->fetch_assoc()): ?>
                    <option value="<?= (int) $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                <?php endwhile; ?>
            </select>

            <label>Medicamento</label>
            <div class="order-items">
                <?php
                $medicineList = [];
                while ($m = $medicines->fetch_assoc()) {
                    $medicineList[] = $m;
                }
                for ($i = 0; $i < 3; $i++):
                ?>
                <div class="order-item-row">
                    <select name="medicine_id[]">
                        <option value="">Selecciona</option>
                        <?php foreach ($medicineList as $m): ?>
                            <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['name']) ?> | stock: <?= (int) $m['stock'] ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="quantity[]" min="1" placeholder="Cantidad">
                </div>
                <?php endfor; ?>
            </div>

            <label>Observaciones</label>
            <textarea name="notes" rows="3" placeholder="Responsable, lote, observaciones de entrega"></textarea>

            <button class="btn" type="submit">Registrar pedido</button>
        </form>
    </article>

    <article class="card">
        <h2>Historial de pedidos</h2>
        <form method="get" class="inline-form">
            <label>Buscar hospital/centro</label>
            <input type="text" name="hospital" value="<?= htmlspecialchars($searchHospital) ?>">
            <button class="btn btn-small" type="submit">Buscar</button>
            <a class="btn btn-small" href="pedidos.php">Limpiar</a>
        </form>
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Fecha</th>
                <th>Destino</th>
                <th>Deposito</th>
                <th>Items</th>
                <th>Total unidades</th>
                <th>Estado</th>
                <th>Registrado por</th>
                <th>Notas</th>
                <th>Accion</th>
            </tr>
            </thead>
            <tbody>
            <?php while ($o = $orders->fetch_assoc()): ?>
                <tr>
                    <td>#<?= (int) $o['id'] ?></td>
                    <td><?= htmlspecialchars($o['created_at']) ?></td>
                    <td><?= htmlspecialchars($o['hospital_name']) ?> (<?= htmlspecialchars($o['hospital_type']) ?>)</td>
                    <td><?= htmlspecialchars($o['deposit_name'] ?: '-') ?></td>
                    <td><?= (int) $o['total_items'] ?></td>
                    <td><?= (int) $o['total_quantity'] ?></td>
                    <td><?= htmlspecialchars($o['status']) ?></td>
                    <td><?= htmlspecialchars($o['full_name']) ?></td>
                    <td><?= htmlspecialchars($o['notes'] ?: '-') ?></td>
                    <td>
                        <?php if ($o['status'] !== 'anulado'): ?>
                            <form method="post" onsubmit="return confirm('¿Anular pedido y revertir stock?');">
                                <input type="hidden" name="action" value="cancel_order">
                                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                <button class="btn btn-small btn-danger" type="submit">Anular</button>
                            </form>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </article>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
