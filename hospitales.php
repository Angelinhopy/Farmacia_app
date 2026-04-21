<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireRole(['admin', 'farmaceutico']);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_hospital') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'hospital';
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $status = $_POST['status'] ?? 'activo';

        if ($name === '') {
            $error = 'El nombre es obligatorio.';
        } elseif (!in_array($type, ['hospital', 'centro'], true) || !in_array($status, ['activo', 'inactivo'], true)) {
            $error = 'Datos invalidos.';
        } elseif ($id > 0) {
            $stmt = $conn->prepare('UPDATE hospitals SET name=?, type=?, address=?, phone=?, status=? WHERE id=?');
            $stmt->bind_param('sssssi', $name, $type, $address, $phone, $status, $id);
            $stmt->execute();
            $message = 'Hospital/centro actualizado.';
        } else {
            $stmt = $conn->prepare('INSERT INTO hospitals (name, type, address, phone, status) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('sssss', $name, $type, $address, $phone, $status);
            $stmt->execute();
            $message = 'Hospital/centro registrado.';
        }
    }
}

$search = trim($_GET['search'] ?? '');
$editHospital = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $conn->prepare('SELECT * FROM hospitals WHERE id = ?');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editHospital = $stmt->get_result()->fetch_assoc();
}

if ($search !== '') {
    $stmt = $conn->prepare('SELECT * FROM hospitals WHERE name LIKE ? ORDER BY created_at DESC');
    $like = '%' . $search . '%';
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $hospitals = $stmt->get_result();
} else {
    $hospitals = $conn->query('SELECT * FROM hospitals ORDER BY created_at DESC');
}

$pageTitle = 'Hospitales y centros';
require __DIR__ . '/includes/layout.php';
?>
<section class="card">
    <h2>Hospitales y centros</h2>
    <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <form method="get" class="inline-form">
        <label>Buscar</label>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Nombre de hospital o centro">
        <button class="btn btn-small" type="submit">Buscar</button>
        <a class="btn btn-small" href="hospitales.php">Limpiar</a>
    </form>

    <table>
        <thead>
        <tr>
            <th>Nombre</th>
            <th>Tipo</th>
            <th>Direccion</th>
            <th>Telefono</th>
            <th>Estado</th>
            <th>Accion</th>
        </tr>
        </thead>
        <tbody>
        <?php while ($h = $hospitals->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($h['name']) ?></td>
                <td><?= htmlspecialchars($h['type']) ?></td>
                <td><?= htmlspecialchars($h['address'] ?: '-') ?></td>
                <td><?= htmlspecialchars($h['phone'] ?: '-') ?></td>
                <td><?= htmlspecialchars($h['status']) ?></td>
                <td><a class="btn btn-small" href="hospitales.php?edit=<?= (int) $h['id'] ?>">Editar</a></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <h2><?= $editHospital ? 'Editar hospital/centro' : 'Nuevo hospital/centro' ?></h2>
    <form method="post">
        <input type="hidden" name="action" value="save_hospital">
        <input type="hidden" name="id" value="<?= (int) ($editHospital['id'] ?? 0) ?>">

        <label>Nombre</label>
        <input type="text" name="name" required value="<?= htmlspecialchars($editHospital['name'] ?? '') ?>">

        <label>Tipo</label>
        <select name="type" required>
            <option value="hospital" <?= (($editHospital['type'] ?? '') === 'hospital') ? 'selected' : '' ?>>hospital</option>
            <option value="centro" <?= (($editHospital['type'] ?? '') === 'centro') ? 'selected' : '' ?>>centro</option>
        </select>

        <label>Direccion</label>
        <input type="text" name="address" value="<?= htmlspecialchars($editHospital['address'] ?? '') ?>">

        <label>Telefono</label>
        <input type="text" name="phone" value="<?= htmlspecialchars($editHospital['phone'] ?? '') ?>">

        <label>Estado</label>
        <select name="status" required>
            <option value="activo" <?= (($editHospital['status'] ?? 'activo') === 'activo') ? 'selected' : '' ?>>activo</option>
            <option value="inactivo" <?= (($editHospital['status'] ?? '') === 'inactivo') ? 'selected' : '' ?>>inactivo</option>
        </select>

        <button class="btn" type="submit">Guardar</button>
    </form>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
