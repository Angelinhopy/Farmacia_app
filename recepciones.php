<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireRole(['admin', 'farmaceutico']);

$message = '';
$error = '';
$selectedSourceType = $_POST['source_type'] ?? 'proveedor';
if (!in_array($selectedSourceType, ['proveedor', 'establecimiento'], true)) {
    $selectedSourceType = 'proveedor';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_supplier') {
        $name = trim($_POST['supplier_name'] ?? '');
        $phone = trim($_POST['supplier_phone'] ?? '');
        if ($name === '') {
            $error = 'El nombre del proveedor es obligatorio.';
        } else {
            try {
                $stmt = $conn->prepare('INSERT INTO suppliers (name, phone, status) VALUES (?, ?, "activo")');
                $stmt->bind_param('ss', $name, $phone);
                $stmt->execute();
                $message = 'Proveedor registrado.';
            } catch (Throwable $th) {
                $error = 'No se pudo registrar proveedor (posible nombre duplicado).';
            }
        }
    }

    if ($action === 'receive_product') {
        $medicineId = (int) ($_POST['medicine_id'] ?? 0);
        $depositId = (int) ($_POST['deposit_id'] ?? 0);
        $sourceType = $_POST['source_type'] ?? '';
        $supplierId = (int) ($_POST['supplier_id'] ?? 0);
        $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($medicineId <= 0 || $depositId <= 0 || $quantity <= 0) {
            $error = 'Completa los datos obligatorios de la recepcion.';
        } elseif (!in_array($sourceType, ['proveedor', 'establecimiento'], true)) {
            $error = 'Origen de recepcion invalido.';
        } elseif ($sourceType === 'proveedor' && $supplierId <= 0) {
            $error = 'Selecciona un proveedor.';
        } elseif ($sourceType === 'establecimiento' && $hospitalId <= 0) {
            $error = 'Selecciona un establecimiento de origen.';
        } else {
            $conn->begin_transaction();
            try {
                $mStmt = $conn->prepare('SELECT id, name, stock FROM medicines WHERE id = ? FOR UPDATE');
                $mStmt->bind_param('i', $medicineId);
                $mStmt->execute();
                $medicine = $mStmt->get_result()->fetch_assoc();
                if (!$medicine) {
                    throw new RuntimeException('Producto no encontrado.');
                }

                $dStmt = $conn->prepare("SELECT id, name FROM deposits WHERE id = ? AND status = 'activo'");
                $dStmt->bind_param('i', $depositId);
                $dStmt->execute();
                $deposit = $dStmt->get_result()->fetch_assoc();
                if (!$deposit) {
                    throw new RuntimeException('Deposito no disponible.');
                }

                $sourceName = '';
                if ($sourceType === 'proveedor') {
                    $sStmt = $conn->prepare("SELECT id, name FROM suppliers WHERE id = ? AND status = 'activo'");
                    $sStmt->bind_param('i', $supplierId);
                    $sStmt->execute();
                    $source = $sStmt->get_result()->fetch_assoc();
                    if (!$source) {
                        throw new RuntimeException('Proveedor no disponible.');
                    }
                    $sourceName = $source['name'];
                    $hospitalId = 0;
                } else {
                    $hStmt = $conn->prepare("SELECT id, name FROM hospitals WHERE id = ? AND status = 'activo'");
                    $hStmt->bind_param('i', $hospitalId);
                    $hStmt->execute();
                    $source = $hStmt->get_result()->fetch_assoc();
                    if (!$source) {
                        throw new RuntimeException('Establecimiento no disponible.');
                    }
                    $sourceName = $source['name'];
                    $supplierId = 0;
                }

                $bStmt = $conn->prepare('SELECT stock FROM medicine_deposit_stock WHERE medicine_id = ? AND deposit_id = ? FOR UPDATE');
                $bStmt->bind_param('ii', $medicineId, $depositId);
                $bStmt->execute();
                $balanceRow = $bStmt->get_result()->fetch_assoc();

                $previousStock = (int) $medicine['stock'];
                $currentStock = $previousStock + $quantity;
                $previousBalance = (int) ($balanceRow['stock'] ?? 0);
                $currentBalance = $previousBalance + $quantity;

                $uMed = $conn->prepare('UPDATE medicines SET stock = ? WHERE id = ?');
                $uMed->bind_param('ii', $currentStock, $medicineId);
                $uMed->execute();

                $uBal = $conn->prepare('INSERT INTO medicine_deposit_stock (medicine_id, deposit_id, stock) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE stock = VALUES(stock)');
                $uBal->bind_param('iii', $medicineId, $depositId, $currentBalance);
                $uBal->execute();

                $receivedBy = (int) $_SESSION['user_id'];
                if ($sourceType === 'proveedor') {
                    $rStmt = $conn->prepare('INSERT INTO product_receptions (medicine_id, deposit_id, source_type, supplier_id, hospital_id, quantity, notes, received_by) VALUES (?, ?, ?, ?, NULL, ?, ?, ?)');
                    $rStmt->bind_param('iisissi', $medicineId, $depositId, $sourceType, $supplierId, $quantity, $notes, $receivedBy);
                    $rStmt->execute();
                } else {
                    $rStmt = $conn->prepare('INSERT INTO product_receptions (medicine_id, deposit_id, source_type, supplier_id, hospital_id, quantity, notes, received_by) VALUES (?, ?, ?, NULL, ?, ?, ?, ?)');
                    $rStmt->bind_param('iisissi', $medicineId, $depositId, $sourceType, $hospitalId, $quantity, $notes, $receivedBy);
                    $rStmt->execute();
                }
                $receptionId = (int) $conn->insert_id;

                $detail = 'Recepcion #' . $receptionId . ' desde ' . $sourceType . ': ' . $sourceName . '. ' . $notes;
                $kStmt = $conn->prepare('INSERT INTO kardex (medicine_id, deposit_id, movement_type, quantity, previous_stock, previous_balance, current_stock, current_balance, detail, created_by) VALUES (?, ?, "entrada", ?, ?, ?, ?, ?, ?, ?)');
                $kStmt->bind_param('iiiiiiisi', $medicineId, $depositId, $quantity, $previousStock, $previousBalance, $currentStock, $currentBalance, $detail, $receivedBy);
                $kStmt->execute();

                $conn->commit();
                $message = 'Recepcion registrada y stock actualizado.';
            } catch (Throwable $th) {
                $conn->rollback();
                $error = $th->getMessage();
            }
        }
    }
}

$medicines = $conn->query('SELECT id, name, product_type FROM medicines ORDER BY name ASC');
$deposits = $conn->query("SELECT id, name FROM deposits WHERE status = 'activo' ORDER BY name ASC");
$suppliers = $conn->query("SELECT id, name FROM suppliers WHERE status = 'activo' ORDER BY name ASC");
$hospitals = $conn->query("SELECT id, name, type FROM hospitals WHERE status = 'activo' ORDER BY name ASC");
$history = $conn->query(
    "SELECT pr.id, pr.created_at, pr.source_type, pr.quantity, pr.notes, m.name AS product_name, m.product_type,
            d.name AS deposit_name, u.full_name,
            s.name AS supplier_name, h.name AS hospital_name
     FROM product_receptions pr
     INNER JOIN medicines m ON m.id = pr.medicine_id
     INNER JOIN deposits d ON d.id = pr.deposit_id
     INNER JOIN users u ON u.id = pr.received_by
     LEFT JOIN suppliers s ON s.id = pr.supplier_id
     LEFT JOIN hospitals h ON h.id = pr.hospital_id
     ORDER BY pr.created_at DESC
     LIMIT 200"
);

$pageTitle = 'Recepcion de productos';
require __DIR__ . '/includes/layout.php';
?>
<section class="grid-2">
    <article class="card">
        <h2>Registrar recepcion</h2>
        <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="receive_product">
            <label>Producto</label>
            <select name="medicine_id" required>
                <option value="">Selecciona</option>
                <?php while ($m = $medicines->fetch_assoc()): ?>
                    <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['name']) ?> [<?= htmlspecialchars($m['product_type']) ?>]</option>
                <?php endwhile; ?>
            </select>

            <label>Deposito de ingreso</label>
            <select name="deposit_id" required>
                <option value="">Selecciona</option>
                <?php while ($d = $deposits->fetch_assoc()): ?>
                    <option value="<?= (int) $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                <?php endwhile; ?>
            </select>

            <label>Origen</label>
            <select name="source_type" id="source_type" required>
                <option value="proveedor" <?= $selectedSourceType === 'proveedor' ? 'selected' : '' ?>>proveedor</option>
                <option value="establecimiento" <?= $selectedSourceType === 'establecimiento' ? 'selected' : '' ?>>establecimiento</option>
            </select>

            <div id="supplier_block">
                <label>Proveedor</label>
                <select name="supplier_id" id="supplier_id">
                    <option value="0">Selecciona</option>
                    <?php while ($s = $suppliers->fetch_assoc()): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div id="hospital_block">
                <label>Establecimiento</label>
                <select name="hospital_id" id="hospital_id">
                    <option value="0">Selecciona</option>
                    <?php while ($h = $hospitals->fetch_assoc()): ?>
                        <option value="<?= (int) $h['id'] ?>"><?= htmlspecialchars($h['name']) ?> (<?= htmlspecialchars($h['type']) ?>)</option>
                    <?php endwhile; ?>
                </select>
            </div>

            <label>Cantidad recibida</label>
            <input type="number" name="quantity" min="1" required>

            <label>Observaciones</label>
            <textarea name="notes" rows="3" placeholder="Guia, lote, observaciones"></textarea>

            <button class="btn" type="submit">Registrar recepcion</button>
        </form>
    </article>

    <article class="card">
        <h2>Alta rapida de proveedor</h2>
        <form method="post">
            <input type="hidden" name="action" value="save_supplier">
            <label>Nombre proveedor</label>
            <input type="text" name="supplier_name" required>

            <label>Telefono</label>
            <input type="text" name="supplier_phone">

            <button class="btn" type="submit">Guardar proveedor</button>
        </form>
    </article>
</section>

<section class="card">
    <h2>Historial de recepciones</h2>
    <table>
        <thead>
        <tr>
            <th>ID</th>
            <th>Fecha</th>
            <th>Producto</th>
            <th>Tipo</th>
            <th>Deposito</th>
            <th>Origen</th>
            <th>Cantidad</th>
            <th>Notas</th>
            <th>Usuario</th>
        </tr>
        </thead>
        <tbody>
        <?php while ($r = $history->fetch_assoc()): ?>
            <tr>
                <td>#<?= (int) $r['id'] ?></td>
                <td><?= htmlspecialchars($r['created_at']) ?></td>
                <td><?= htmlspecialchars($r['product_name']) ?></td>
                <td><?= htmlspecialchars($r['product_type']) ?></td>
                <td><?= htmlspecialchars($r['deposit_name']) ?></td>
                <td>
                    <?= htmlspecialchars($r['source_type']) ?>:
                    <?= htmlspecialchars($r['source_type'] === 'proveedor' ? ($r['supplier_name'] ?: '-') : ($r['hospital_name'] ?: '-')) ?>
                </td>
                <td><?= (int) $r['quantity'] ?></td>
                <td><?= htmlspecialchars($r['notes'] ?: '-') ?></td>
                <td><?= htmlspecialchars($r['full_name']) ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>
<script>
    (function () {
        const sourceType = document.getElementById('source_type');
        const supplierBlock = document.getElementById('supplier_block');
        const hospitalBlock = document.getElementById('hospital_block');
        const supplierSelect = document.getElementById('supplier_id');
        const hospitalSelect = document.getElementById('hospital_id');

        function syncSourceUI() {
            const isSupplier = sourceType.value === 'proveedor';
            supplierBlock.style.display = isSupplier ? 'block' : 'none';
            hospitalBlock.style.display = isSupplier ? 'none' : 'block';
            supplierSelect.required = isSupplier;
            hospitalSelect.required = !isSupplier;
            if (isSupplier) {
                hospitalSelect.value = '0';
            } else {
                supplierSelect.value = '0';
            }
        }

        sourceType.addEventListener('change', syncSourceUI);
        syncSourceUI();
    })();
</script>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
