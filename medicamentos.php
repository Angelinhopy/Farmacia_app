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
$productTypeFilter = $_GET['product_type'] ?? '';
if (!in_array($productTypeFilter, ['', 'medicamento', 'insumo'], true)) {
    $productTypeFilter = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_medicine') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $productType = $_POST['product_type'] ?? 'medicamento';
        $presentation = trim($_POST['presentation'] ?? '');
        $unit = trim($_POST['unit'] ?? '');
        $minStock = (int) ($_POST['min_stock'] ?? 0);

        if ($name === '' || $presentation === '' || $unit === '') {
            $error = 'Completa todos los campos del producto.';
        } elseif (!in_array($productType, ['medicamento', 'insumo'], true)) {
            $error = 'Tipo de producto invalido.';
        } elseif ($id > 0) {
            $stmt = $conn->prepare('UPDATE medicines SET product_type=?, name=?, presentation=?, unit=?, min_stock=? WHERE id=?');
            $stmt->bind_param('ssssii', $productType, $name, $presentation, $unit, $minStock, $id);
            $stmt->execute();
            $message = 'Producto actualizado.';
        } else {
            $stmt = $conn->prepare('INSERT INTO medicines (product_type, name, presentation, unit, min_stock, stock) VALUES (?, ?, ?, ?, ?, 0)');
            $stmt->bind_param('ssssi', $productType, $name, $presentation, $unit, $minStock);
            $stmt->execute();
            $message = 'Producto registrado.';
        }
    }

    if ($action === 'save_presentation') {
        $presentationName = trim($_POST['presentation_name'] ?? '');
        if ($presentationName === '') {
            $error = 'Ingresa un nombre de presentacion.';
        } else {
            try {
                $stmt = $conn->prepare('INSERT INTO product_presentations (name, status) VALUES (?, "activo")');
                $stmt->bind_param('s', $presentationName);
                $stmt->execute();
                $message = 'Presentacion registrada.';
            } catch (Throwable $th) {
                $error = 'No se pudo guardar la presentacion (posible duplicado).';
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

$presentationResult = $conn->query("SELECT id, name FROM product_presentations WHERE status = 'activo' ORDER BY name ASC");
$presentationOptions = [];
while ($p = $presentationResult->fetch_assoc()) {
    $presentationOptions[] = $p['name'];
}

if ($search !== '') {
    $sql = 'SELECT id, product_type, name, presentation, unit, stock, min_stock FROM medicines WHERE name LIKE ?';
    if ($productTypeFilter !== '') {
        $sql .= ' AND product_type = ?';
    }
    $sql .= ' ORDER BY name ASC';
    $stmt = $conn->prepare($sql);
    $like = '%' . $search . '%';
    if ($productTypeFilter !== '') {
        $stmt->bind_param('ss', $like, $productTypeFilter);
    } else {
        $stmt->bind_param('s', $like);
    }
    $stmt->execute();
    $medicines = $stmt->get_result();
} else {
    if ($productTypeFilter !== '') {
        $stmt = $conn->prepare('SELECT id, product_type, name, presentation, unit, stock, min_stock FROM medicines WHERE product_type = ? ORDER BY name ASC');
        $stmt->bind_param('s', $productTypeFilter);
        $stmt->execute();
        $medicines = $stmt->get_result();
    } else {
        $medicines = $conn->query('SELECT id, product_type, name, presentation, unit, stock, min_stock FROM medicines ORDER BY name ASC');
    }
}
$pageTitle = 'Productos';
require __DIR__ . '/includes/layout.php';
?>
<section class="card">
    <h2>Listado de productos (medicamentos e insumos)</h2>
    <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="get" class="inline-form">
        <label>Buscar producto</label>
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Ej. paracetamol">
        <label>Tipo</label>
        <select name="product_type">
            <option value="" <?= $productTypeFilter === '' ? 'selected' : '' ?>>Todos</option>
            <option value="medicamento" <?= $productTypeFilter === 'medicamento' ? 'selected' : '' ?>>medicamento</option>
            <option value="insumo" <?= $productTypeFilter === 'insumo' ? 'selected' : '' ?>>insumo</option>
        </select>
        <button class="btn btn-small" type="submit">Buscar</button>
        <a class="btn btn-small" href="medicamentos.php">Limpiar</a>
    </form>

    <table>
        <thead>
            <tr>
                <th>Nombre</th>
                <th>Tipo</th>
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
                <td><?= htmlspecialchars($row['product_type']) ?></td>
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
        <h2><?= $editMedicine ? 'Editar producto' : 'Nuevo producto' ?></h2>
        <p>Solo se gestiona alta/edicion del producto. Las cantidades se reciben en el modulo Recepciones.</p>
        <form method="post">
            <input type="hidden" name="action" value="save_medicine">
            <input type="hidden" name="id" value="<?= (int) ($editMedicine['id'] ?? 0) ?>">
            <label>Tipo de producto</label>
            <select name="product_type" required>
                <option value="medicamento" <?= (($editMedicine['product_type'] ?? 'medicamento') === 'medicamento') ? 'selected' : '' ?>>medicamento</option>
                <option value="insumo" <?= (($editMedicine['product_type'] ?? '') === 'insumo') ? 'selected' : '' ?>>insumo</option>
            </select>

            <label>Nombre del producto</label>
            <input type="text" name="name" required value="<?= htmlspecialchars($editMedicine['name'] ?? '') ?>">

            <label>Presentacion</label>
            <select name="presentation" required>
                <option value="">Selecciona</option>
                <?php foreach ($presentationOptions as $presentation): ?>
                    <option value="<?= htmlspecialchars($presentation) ?>" <?= (($editMedicine['presentation'] ?? '') === $presentation) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($presentation) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Unidad (ej. caja, frasco)</label>
            <input type="text" name="unit" required value="<?= htmlspecialchars($editMedicine['unit'] ?? '') ?>">

            <label>Stock minimo</label>
            <input type="number" name="min_stock" min="0" required value="<?= htmlspecialchars((string) ($editMedicine['min_stock'] ?? 0)) ?>">

            <button class="btn" type="submit">Guardar</button>
        </form>
    </article>

    <article class="card">
        <h2>Catalogo de presentaciones</h2>
        <form method="post">
            <input type="hidden" name="action" value="save_presentation">
            <label>Nueva presentacion</label>
            <input type="text" name="presentation_name" required placeholder="Ej. blister, sachet, frasco gotero">
            <button class="btn" type="submit">Agregar presentacion</button>
        </form>
        <hr>
        <p>Presentaciones activas:</p>
        <ul>
            <?php foreach ($presentationOptions as $p): ?>
                <li><?= htmlspecialchars($p) ?></li>
            <?php endforeach; ?>
        </ul>
    </article>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
