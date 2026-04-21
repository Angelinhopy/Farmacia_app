<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireRole(['admin', 'farmaceutico']);

$message = '';
$error = '';
$search = trim($_GET['search'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_deposit') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $status = $_POST['status'] ?? 'activo';

        if ($name === '') {
            $error = 'El nombre del deposito es obligatorio.';
        } elseif (!in_array($status, ['activo', 'inactivo'], true)) {
            $error = 'Estado invalido.';
        } else {
            try {
                if ($id > 0) {
                    $stmt = $conn->prepare('UPDATE deposits SET name = ?, status = ? WHERE id = ?');
                    $stmt->bind_param('ssi', $name, $status, $id);
                    $stmt->execute();
                    $message = 'Deposito actualizado.';
                } else {
                    $stmt = $conn->prepare('INSERT INTO deposits (name, status) VALUES (?, ?)');
                    $stmt->bind_param('ss', $name, $status);
                    $stmt->execute();
                    $message = 'Deposito creado.';
                }
            } catch (Throwable $th) {
                $error = 'No se pudo guardar el deposito. Verifica que el nombre no este duplicado.';
            }
        }
    }
}

$editDeposit = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $conn->prepare('SELECT * FROM deposits WHERE id = ?');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editDeposit = $stmt->get_result()->fetch_assoc();
}

if ($search !== '') {
    $stmt = $conn->prepare('SELECT d.*, COALESCE(SUM(mds.stock), 0) AS total_stock FROM deposits d LEFT JOIN medicine_deposit_stock mds ON mds.deposit_id = d.id WHERE d.name LIKE ? GROUP BY d.id ORDER BY d.name ASC');
    $like = '%' . $search . '%';
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $deposits = $stmt->get_result();
} else {
    $deposits = $conn->query('SELECT d.*, COALESCE(SUM(mds.stock), 0) AS total_stock FROM deposits d LEFT JOIN medicine_deposit_stock mds ON mds.deposit_id = d.id GROUP BY d.id ORDER BY d.name ASC');
}

$pageTitle = 'Depositos';
require __DIR__ . '/includes/layout.php';
?>
<section class="card">
    <h2>Gestion de depositos</h2>
    <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <form method="get" class="inline-form">
        <label>Buscar</label>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Nombre del deposito">
        <button class="btn btn-small" type="submit">Buscar</button>
        <a class="btn btn-small" href="depositos.php">Limpiar</a>
    </form>

    <table>
        <thead>
            <tr>
                <th>Deposito</th>
                <th>Estado</th>
                <th>Saldo total</th>
                <th>Accion</th>
            </tr>
        </thead>
        <tbody>
        <?php while ($d = $deposits->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($d['name']) ?></td>
                <td><?= htmlspecialchars($d['status']) ?></td>
                <td><?= (int) $d['total_stock'] ?></td>
                <td><a class="btn btn-small" href="depositos.php?edit=<?= (int) $d['id'] ?>">Editar</a></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2><?= $editDeposit ? 'Editar deposito' : 'Nuevo deposito' ?></h2>
    <form method="post">
        <input type="hidden" name="action" value="save_deposit">
        <input type="hidden" name="id" value="<?= (int) ($editDeposit['id'] ?? 0) ?>">

        <label>Nombre</label>
        <input type="text" name="name" required value="<?= htmlspecialchars($editDeposit['name'] ?? '') ?>">

        <label>Estado</label>
        <select name="status" required>
            <option value="activo" <?= (($editDeposit['status'] ?? 'activo') === 'activo') ? 'selected' : '' ?>>activo</option>
            <option value="inactivo" <?= (($editDeposit['status'] ?? '') === 'inactivo') ? 'selected' : '' ?>>inactivo</option>
        </select>

        <button class="btn" type="submit">Guardar</button>
    </form>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
