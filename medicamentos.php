<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireLogin();

$message = '';
$error = '';
$role = $_SESSION['role'] ?? '';
$canEdit = in_array($role, ['admin', 'farmaceutico'], true);
$search = trim($_GET['search'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_medicine') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $presentation = trim($_POST['presentation'] ?? '');
        $unit = trim($_POST['unit'] ?? '');
        $minStock = (int) ($_POST['min_stock'] ?? 0);

        if ($name === '' || $presentation === '' || $unit === '') {
            $error = 'Completa todos los campos del medicamento.';
        } elseif ($id > 0) {
            $stmt = $conn->prepare('UPDATE medicines SET name=?, presentation=?, unit=?, min_stock=? WHERE id=?');
            $stmt->bind_param('sssii', $name, $presentation, $unit, $minStock, $id);
            $stmt->execute();
            $message = 'Medicamento actualizado.';
        } else {
            $stmt = $conn->prepare('INSERT INTO medicines (name, presentation, unit, min_stock, stock) VALUES (?, ?, ?, ?, 0)');
            $stmt->bind_param('sssi', $name, $presentation, $unit, $minStock);
            $stmt->execute();
            $message = 'Medicamento registrado.';
        }
    }

    if ($action === 'stock_move') {
        $medicineId = (int) ($_POST['medicine_id'] ?? 0);
        $type = $_POST['type'] ?? '';
        $quantity = (int) ($_POST['quantity'] ?? 0);
        $detail = trim($_POST['detail'] ?? '');

        if (!in_array($type, ['entrada', 'salida'], true) || $quantity <= 0 || $medicineId <= 0) {
            $error = 'Datos invalidos para movimiento.';
        } else {
            $conn->begin_transaction();
            try {
                $lockStmt = $conn->prepare('SELECT stock FROM medicines WHERE id = ? FOR UPDATE');
                $lockStmt->bind_param('i', $medicineId);
                $lockStmt->execute();
                $currentStockResult = $lockStmt->get_result()->fetch_assoc();
                if (!$currentStockResult) {
                    throw new RuntimeException('Medicamento no encontrado.');
                }

                $currentStock = (int) $currentStockResult['stock'];
                $newStock = $type === 'entrada' ? $currentStock + $quantity : $currentStock - $quantity;
                if ($newStock < 0) {
                    throw new RuntimeException('No hay stock suficiente para la salida.');
                }

                $updateStmt = $conn->prepare('UPDATE medicines SET stock = ? WHERE id = ?');
                $updateStmt->bind_param('ii', $newStock, $medicineId);
                $updateStmt->execute();

                $userId = (int) $_SESSION['user_id'];
                $insertMove = $conn->prepare('INSERT INTO kardex (medicine_id, movement_type, quantity, previous_stock, current_stock, detail, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $insertMove->bind_param('isiiisi', $medicineId, $type, $quantity, $currentStock, $newStock, $detail, $userId);
                $insertMove->execute();

                $conn->commit();
                $message = 'Movimiento registrado correctamente.';
            } catch (Throwable $th) {
                $conn->rollback();
                $error = $th->getMessage();
            }
        }
    }
}

$editMedicine = null;
if (isset($_GET['edit']) && $canEdit) {
    $editId = (int) $_GET['edit'];
    $stmt = $conn->prepare('SELECT * FROM medicines WHERE id = ?');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editMedicine = $stmt->get_result()->fetch_assoc();
}

if ($search !== '') {
    $stmt = $conn->prepare('SELECT id, name, presentation, unit, stock, min_stock FROM medicines WHERE name LIKE ? ORDER BY name ASC');
    $like = '%' . $search . '%';
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $medicines = $stmt->get_result();
} else {
    $medicines = $conn->query('SELECT id, name, presentation, unit, stock, min_stock FROM medicines ORDER BY name ASC');
}
$pageTitle = 'Medicamentos';
require __DIR__ . '/includes/layout.php';
?>
<section class="card">
    <h2>Listado de medicamentos</h2>
    <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="get" class="inline-form">
        <label>Buscar medicamento</label>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Ej. paracetamol">
        <button class="btn btn-small" type="submit">Buscar</button>
        <a class="btn btn-small" href="medicamentos.php">Limpiar</a>
    </form>

    <table>
        <thead>
            <tr>
                <th>Nombre</th>
                <th>Presentacion</th>
                <th>Unidad</th>
                <th>Stock</th>
                <th>Stock minimo</th>
                <?php if ($canEdit): ?><th>Accion</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php while ($row = $medicines->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($row['name']) ?></td>
                <td><?= htmlspecialchars($row['presentation']) ?></td>
                <td><?= htmlspecialchars($row['unit']) ?></td>
                <td class="<?= (int) $row['stock'] <= (int) $row['min_stock'] ? 'stock-low' : '' ?>"><?= (int) $row['stock'] ?></td>
                <td><?= (int) $row['min_stock'] ?></td>
                <?php if ($canEdit): ?>
                <td><a class="btn btn-small" href="medicamentos.php?edit=<?= (int) $row['id'] ?>">Editar</a></td>
                <?php endif; ?>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>

<?php if ($canEdit): ?>
<section class="grid-2">
    <article class="card">
        <h2><?= $editMedicine ? 'Editar medicamento' : 'Nuevo medicamento' ?></h2>
        <form method="post">
            <input type="hidden" name="action" value="save_medicine">
            <input type="hidden" name="id" value="<?= (int) ($editMedicine['id'] ?? 0) ?>">
            <label>Nombre</label>
            <input type="text" name="name" required value="<?= htmlspecialchars($editMedicine['name'] ?? '') ?>">

            <label>Presentacion</label>
            <input type="text" name="presentation" required value="<?= htmlspecialchars($editMedicine['presentation'] ?? '') ?>">

            <label>Unidad (ej. caja, frasco)</label>
            <input type="text" name="unit" required value="<?= htmlspecialchars($editMedicine['unit'] ?? '') ?>">

            <label>Stock minimo</label>
            <input type="number" name="min_stock" min="0" required value="<?= htmlspecialchars((string) ($editMedicine['min_stock'] ?? 0)) ?>">

            <button class="btn" type="submit">Guardar</button>
        </form>
    </article>

    <article class="card">
        <h2>Movimiento de stock</h2>
        <form method="post">
            <input type="hidden" name="action" value="stock_move">
            <label>Medicamento</label>
            <select name="medicine_id" required>
                <option value="">Selecciona</option>
                <?php
                $opts = $conn->query('SELECT id, name FROM medicines ORDER BY name ASC');
                while ($m = $opts->fetch_assoc()):
                ?>
                    <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['name']) ?></option>
                <?php endwhile; ?>
            </select>

            <label>Tipo de movimiento</label>
            <select name="type" required>
                <option value="entrada">Entrada</option>
                <option value="salida">Salida</option>
            </select>

            <label>Cantidad</label>
            <input type="number" name="quantity" min="1" required>

            <label>Detalle</label>
            <textarea name="detail" rows="3" placeholder="Compra, entrega a paciente, ajuste, etc."></textarea>

            <button class="btn" type="submit">Registrar movimiento</button>
        </form>
    </article>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
