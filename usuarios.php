<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
requireRole(['admin']);

$message = '';
$error = '';
$search = trim($_GET['search'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'consulta';

        if ($fullName === '' || $username === '' || $password === '') {
            $error = 'Completa todos los campos.';
        } elseif (!in_array($role, ['admin', 'farmaceutico', 'consulta'], true)) {
            $error = 'Rol invalido.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('INSERT INTO users (full_name, username, password_hash, role) VALUES (?, ?, ?, ?)');
            if (!$stmt) {
                $error = 'No se pudo preparar la consulta.';
            } else {
                $stmt->bind_param('ssss', $fullName, $username, $hash, $role);
                if ($stmt->execute()) {
                    $message = 'Usuario creado.';
                } else {
                    $error = 'No se pudo crear el usuario. Verifica que el usuario no exista.';
                }
            }
        }
    }
}

if ($search !== '') {
    $stmtUsers = $conn->prepare('SELECT id, full_name, username, role, created_at FROM users WHERE full_name LIKE ? OR username LIKE ? ORDER BY created_at DESC');
    $likeSearch = '%' . $search . '%';
    $stmtUsers->bind_param('ss', $likeSearch, $likeSearch);
    $stmtUsers->execute();
    $users = $stmtUsers->get_result();
} else {
    $users = $conn->query('SELECT id, full_name, username, role, created_at FROM users ORDER BY created_at DESC');
}
$pageTitle = 'Usuarios';
require __DIR__ . '/includes/layout.php';
?>
<section class="grid-2">
    <article class="card">
        <h2>Crear usuario</h2>
        <?php if ($message !== ''): ?><p class="alert alert-ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="create_user">
            <label>Nombre completo</label>
            <input type="text" name="full_name" required>

            <label>Usuario</label>
            <input type="text" name="username" required>

            <label>Contrasena</label>
            <input type="password" name="password" required>

            <label>Rol</label>
            <select name="role" required>
                <option value="admin">admin</option>
                <option value="farmaceutico">farmaceutico</option>
                <option value="consulta">consulta</option>
            </select>

            <button class="btn" type="submit">Crear usuario</button>
        </form>
    </article>

    <article class="card">
        <h2>Usuarios registrados</h2>
        <form method="get" class="inline-form">
            <label>Buscar usuario</label>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Nombre o usuario">
            <button class="btn btn-small" type="submit">Buscar</button>
            <a class="btn btn-small" href="usuarios.php">Limpiar</a>
        </form>
        <table>
            <thead>
            <tr>
                <th>Nombre</th>
                <th>Usuario</th>
                <th>Rol</th>
                <th>Creado</th>
            </tr>
            </thead>
            <tbody>
            <?php while ($u = $users->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($u['full_name']) ?></td>
                    <td><?= htmlspecialchars($u['username']) ?></td>
                    <td><?= htmlspecialchars($u['role']) ?></td>
                    <td><?= htmlspecialchars($u['created_at']) ?></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </article>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
