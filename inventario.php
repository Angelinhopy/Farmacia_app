<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireRole(['admin', 'farmaceutico']);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'stock_move') {
        $medicineId = (int) ($_POST['medicine_id'] ?? 0);
        $depositId = (int) ($_POST['deposit_id'] ?? 0);
        $type = $_POST['type'] ?? '';
        $quantity = (int) ($_POST['quantity'] ?? 0);
        $detail = trim($_POST['detail'] ?? '');

        if ($medicineId <= 0 || $depositId <= 0 || !in_array($type, ['entrada', 'salida'], true) || $quantity <= 0) {
            $error = 'Datos invalidos para movimiento de inventario.';
        } else {
            $conn->begin_transaction();
            try {
                $mStmt = $conn->prepare('SELECT stock FROM medicines WHERE id = ? FOR UPDATE');
                $mStmt->bind_param('i', $medicineId);
                $mStmt->execute();
                $med = $mStmt->get_result()->fetch_assoc();
                if (!$med) {
                    throw new RuntimeException('Medicamento no encontrado.');
                }

                $dStmt = $conn->prepare("SELECT id, name FROM deposits WHERE id = ? AND status = 'activo'");
                $dStmt->bind_param('i', $depositId);
                $dStmt->execute();
                $dep = $dStmt->get_result()->fetch_assoc();
                if (!$dep) {
                    throw new RuntimeException('Deposito no disponible.');
                }

                $sStmt = $conn->prepare('SELECT stock FROM medicine_deposit_stock WHERE medicine_id = ? AND deposit_id = ? FOR UPDATE');
                $sStmt->bind_param('ii', $medicineId, $depositId);
                $sStmt->execute();
                $sRow = $sStmt->get_result()->fetch_assoc();
                $previousBalance = (int) ($sRow['stock'] ?? 0);
                $previousStock = (int) $med['stock'];

                $currentBalance = $type === 'entrada' ? $previousBalance + $quantity : $previousBalance - $quantity;
                if ($currentBalance < 0) {
                    throw new RuntimeException('Saldo insuficiente en el deposito seleccionado.');
                }

                $currentStock = $type === 'entrada' ? $previousStock + $quantity : $previousStock - $quantity;
                if ($currentStock < 0) {
                    throw new RuntimeException('Stock global insuficiente para salida.');
                }

                $upDeposit = $conn->prepare('INSERT INTO medicine_deposit_stock (medicine_id, deposit_id, stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
                $upDeposit->bind_param('iii', $medicineId, $depositId, $currentBalance);
                $upDeposit->execute();

                $upMedicine = $conn->prepare('UPDATE medicines SET stock = ? WHERE id = ?');
                $upMedicine->bind_param('ii', $currentStock, $medicineId);
                $upMedicine->execute();

                $userId = (int) $_SESSION['user_id'];
                $fullDetail = $detail !== '' ? $detail : ('Movimiento en deposito ' . $dep['name']);
                $kStmt = $conn->prepare('INSERT INTO kardex (medicine_id, deposit_id, movement_type, quantity, previous_stock, previous_balance, current_stock, current_balance, detail, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $kStmt->bind_param('iisiiiiisi', $medicineId, $depositId, $type, $quantity, $previousStock, $previousBalance, $currentStock, $currentBalance, $fullDetail, $userId);
                $kStmt->execute();

                $conn->commit();
                $message = 'Movimiento de inventario registrado.';
            } catch (Throwable $th) {
                $conn->rollback();
                $error = $th->getMessage();
            }
        }
    }

    if ($action === 'transfer_stock') {
        $medicineId = (int) ($_POST['medicine_id'] ?? 0);
        $fromDepositId = (int) ($_POST['from_deposit_id'] ?? 0);
        $toDepositId = (int) ($_POST['to_deposit_id'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 0);
        $detail = trim($_POST['detail'] ?? '');

        if ($medicineId <= 0 || $fromDepositId <= 0 || $toDepositId <= 0 || $quantity <= 0) {
            $error = 'Datos invalidos para transferencia.';
        } elseif ($fromDepositId === $toDepositId) {
            $error = 'Selecciona depositos distintos para la transferencia.';
        } else {
            $conn->begin_transaction();
            try {
                $mStmt = $conn->prepare('SELECT stock, name FROM medicines WHERE id = ? FOR UPDATE');
                $mStmt->bind_param('i', $medicineId);
                $mStmt->execute();
                $med = $mStmt->get_result()->fetch_assoc();
                if (!$med) {
                    throw new RuntimeException('Medicamento no encontrado.');
                }
                $globalStock = (int) $med['stock'];

                $dStmt = $conn->prepare("SELECT id, name FROM deposits WHERE id IN (?, ?) AND status = 'activo' ORDER BY id ASC");
                $dStmt->bind_param('ii', $fromDepositId, $toDepositId);
                $dStmt->execute();
                $depsResult = $dStmt->get_result();
                $deps = [];
                while ($depRow = $depsResult->fetch_assoc()) {
                    $deps[(int) $depRow['id']] = $depRow['name'];
                }
                if (!isset($deps[$fromDepositId], $deps[$toDepositId])) {
                    throw new RuntimeException('Uno o ambos depositos no estan disponibles.');
                }

                $fromLock = $conn->prepare('SELECT stock FROM medicine_deposit_stock WHERE medicine_id = ? AND deposit_id = ? FOR UPDATE');
                $fromLock->bind_param('ii', $medicineId, $fromDepositId);
                $fromLock->execute();
                $fromRow = $fromLock->get_result()->fetch_assoc();
                $fromPreviousBalance = (int) ($fromRow['stock'] ?? 0);
                $fromCurrentBalance = $fromPreviousBalance - $quantity;
                if ($fromCurrentBalance < 0) {
                    throw new RuntimeException('Saldo insuficiente en el deposito origen.');
                }

                $toLock = $conn->prepare('SELECT stock FROM medicine_deposit_stock WHERE medicine_id = ? AND deposit_id = ? FOR UPDATE');
                $toLock->bind_param('ii', $medicineId, $toDepositId);
                $toLock->execute();
                $toRow = $toLock->get_result()->fetch_assoc();
                $toPreviousBalance = (int) ($toRow['stock'] ?? 0);
                $toCurrentBalance = $toPreviousBalance + $quantity;

                $upFrom = $conn->prepare('INSERT INTO medicine_deposit_stock (medicine_id, deposit_id, stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
                $upFrom->bind_param('iii', $medicineId, $fromDepositId, $fromCurrentBalance);
                $upFrom->execute();

                $upTo = $conn->prepare('INSERT INTO medicine_deposit_stock (medicine_id, deposit_id, stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
                $upTo->bind_param('iii', $medicineId, $toDepositId, $toCurrentBalance);
                $upTo->execute();

                $userId = (int) $_SESSION['user_id'];
                $transferDetail = $detail !== '' ? $detail : 'Transferencia entre depositos';

                $kOutDetail = 'Transferencia a ' . $deps[$toDepositId] . '. ' . $transferDetail;
                $kOut = $conn->prepare('INSERT INTO kardex (medicine_id, deposit_id, movement_type, quantity, previous_stock, previous_balance, current_stock, current_balance, detail, created_by) VALUES (?, ?, "salida", ?, ?, ?, ?, ?, ?, ?)');
                $kOut->bind_param('iiiiiiisi', $medicineId, $fromDepositId, $quantity, $globalStock, $fromPreviousBalance, $globalStock, $fromCurrentBalance, $kOutDetail, $userId);
                $kOut->execute();

                $kInDetail = 'Transferencia desde ' . $deps[$fromDepositId] . '. ' . $transferDetail;
                $kIn = $conn->prepare('INSERT INTO kardex (medicine_id, deposit_id, movement_type, quantity, previous_stock, previous_balance, current_stock, current_balance, detail, created_by) VALUES (?, ?, "entrada", ?, ?, ?, ?, ?, ?, ?)');
                $kIn->bind_param('iiiiiiisi', $medicineId, $toDepositId, $quantity, $globalStock, $toPreviousBalance, $globalStock, $toCurrentBalance, $kInDetail, $userId);
                $kIn->execute();

                $conn->commit();
                $message = 'Transferencia registrada correctamente.';
            } catch (Throwable $th) {
                $conn->rollback();
                $error = $th->getMessage();
            }
        }
    }
}

$balances = $conn->query(
    "SELECT d.name AS deposit_name, m.name AS medicine_name, m.presentation, m.unit, mds.stock, m.min_stock
     FROM medicine_deposit_stock mds
     INNER JOIN deposits d ON d.id = mds.deposit_id
     INNER JOIN medicines m ON m.id = mds.medicine_id
     ORDER BY d.name ASC, m.name ASC"
);
$medicinesRes = $conn->query('SELECT id, name FROM medicines ORDER BY name ASC');
$depositsRes = $conn->query("SELECT id, name FROM deposits WHERE status = 'activo' ORDER BY name ASC");
$medicineOptions = [];
while ($m = $medicinesRes->fetch_assoc()) {
    $medicineOptions[] = $m;
}
$depositOptions = [];
while ($d = $depositsRes->fetch_assoc()) {
    $depositOptions[] = $d;
}

$pageTitle = 'Inventario por deposito';
require __DIR__ . '/includes/layout.php';
?>
<section class="grid-2">
    <article class="card">
        <h2>Movimiento de inventario</h2>
        <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="stock_move">
            <label>Medicamento</label>
            <select name="medicine_id" required>
                <option value="">Selecciona</option>
                <?php foreach ($medicineOptions as $m): ?>
                    <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Deposito</label>
            <select name="deposit_id" required>
                <option value="">Selecciona</option>
                <?php foreach ($depositOptions as $d): ?>
                    <option value="<?= (int) $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Tipo de movimiento</label>
            <select name="type" required>
                <option value="entrada">entrada</option>
                <option value="salida">salida</option>
            </select>

            <label>Cantidad</label>
            <input type="number" name="quantity" min="1" required>

            <label>Detalle</label>
            <textarea name="detail" rows="3" placeholder="Compra, ajuste, distribucion, etc."></textarea>

            <button class="btn" type="submit">Registrar movimiento</button>
        </form>
    </article>
</section>

<section class="card">
    <h2>Transferencia entre depositos</h2>
    <form method="post" class="grid-2">
        <input type="hidden" name="action" value="transfer_stock">

        <div>
            <label>Medicamento</label>
            <select name="medicine_id" required>
                <option value="">Selecciona</option>
                <?php foreach ($medicineOptions as $m): ?>
                    <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label>Cantidad</label>
            <input type="number" name="quantity" min="1" required>
        </div>

        <div>
            <label>Deposito origen</label>
            <select name="from_deposit_id" required>
                <option value="">Selecciona</option>
                <?php foreach ($depositOptions as $d): ?>
                    <option value="<?= (int) $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label>Deposito destino</label>
            <select name="to_deposit_id" required>
                <option value="">Selecciona</option>
                <?php foreach ($depositOptions as $d): ?>
                    <option value="<?= (int) $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label>Detalle</label>
            <textarea name="detail" rows="3" placeholder="Motivo de la transferencia"></textarea>
        </div>

        <div style="display:flex;align-items:end;">
            <button class="btn" type="submit">Transferir</button>
        </div>
    </form>
</section>

<section class="card">
    <h2>Saldos por deposito</h2>
    <table>
        <thead>
            <tr>
                <th>Deposito</th>
                <th>Medicamento</th>
                <th>Presentacion</th>
                <th>Unidad</th>
                <th>Saldo deposito</th>
                <th>Minimo ref.</th>
            </tr>
        </thead>
        <tbody>
        <?php while ($row = $balances->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($row['deposit_name']) ?></td>
                <td><?= htmlspecialchars($row['medicine_name']) ?></td>
                <td><?= htmlspecialchars($row['presentation']) ?></td>
                <td><?= htmlspecialchars($row['unit']) ?></td>
                <td class="<?= (int) $row['stock'] <= 0 ? 'stock-low' : '' ?>"><?= (int) $row['stock'] ?></td>
                <td><?= (int) $row['min_stock'] ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
