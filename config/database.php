<?php
declare(strict_types=1);

$host = 'localhost';
$database = 'farmacia_app';
$username = 'root';
$password = '';

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die('Error de conexion: ' . $conn->connect_error);
}

$conn->set_charset('utf8mb4');

// Ajustes de esquema para inventario por depositos y kardex extendido.
$checkProductType = $conn->query("SHOW COLUMNS FROM medicines LIKE 'product_type'");
if ($checkProductType && $checkProductType->num_rows === 0) {
    $conn->query("ALTER TABLE medicines ADD COLUMN product_type ENUM('medicamento', 'insumo') NOT NULL DEFAULT 'medicamento' AFTER id");
}

$conn->query(
    "CREATE TABLE IF NOT EXISTS product_presentations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL UNIQUE,
        status ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )"
);

$defaultPresentations = [
    'tableta',
    'capsula',
    'jarabe',
    'inyectable',
    'ampolla',
    'frasco',
    'crema',
    'unguento',
    'solucion',
    'sobre',
    'caja',
    'par',
    'unidad',
];
foreach ($defaultPresentations as $presentationName) {
    $stmtPresentation = $conn->prepare('INSERT IGNORE INTO product_presentations (name, status) VALUES (?, "activo")');
    if ($stmtPresentation) {
        $stmtPresentation->bind_param('s', $presentationName);
        $stmtPresentation->execute();
    }
}

$conn->query(
    "CREATE TABLE IF NOT EXISTS deposits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL UNIQUE,
        status ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )"
);

$conn->query(
    "CREATE TABLE IF NOT EXISTS medicine_deposit_stock (
        medicine_id INT NOT NULL,
        deposit_id INT NOT NULL,
        stock INT NOT NULL DEFAULT 0,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (medicine_id, deposit_id),
        FOREIGN KEY (medicine_id) REFERENCES medicines(id),
        FOREIGN KEY (deposit_id) REFERENCES deposits(id)
    )"
);

$conn->query(
    "CREATE TABLE IF NOT EXISTS suppliers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL UNIQUE,
        phone VARCHAR(30) NULL,
        status ENUM('activo', 'inactivo') NOT NULL DEFAULT 'activo',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )"
);

$conn->query(
    "CREATE TABLE IF NOT EXISTS product_receptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        medicine_id INT NOT NULL,
        deposit_id INT NOT NULL,
        source_type ENUM('proveedor', 'establecimiento') NOT NULL,
        supplier_id INT NULL,
        hospital_id INT NULL,
        quantity INT NOT NULL,
        notes VARCHAR(255) NULL,
        received_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (medicine_id) REFERENCES medicines(id),
        FOREIGN KEY (deposit_id) REFERENCES deposits(id),
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
        FOREIGN KEY (hospital_id) REFERENCES hospitals(id),
        FOREIGN KEY (received_by) REFERENCES users(id)
    )"
);

$checkDepositId = $conn->query("SHOW COLUMNS FROM kardex LIKE 'deposit_id'");
if ($checkDepositId && $checkDepositId->num_rows === 0) {
    $conn->query("ALTER TABLE kardex ADD COLUMN deposit_id INT NULL AFTER medicine_id");
    $conn->query("ALTER TABLE kardex ADD CONSTRAINT fk_kardex_deposit FOREIGN KEY (deposit_id) REFERENCES deposits(id)");
}

$checkPrevBalance = $conn->query("SHOW COLUMNS FROM kardex LIKE 'previous_balance'");
if ($checkPrevBalance && $checkPrevBalance->num_rows === 0) {
    $conn->query("ALTER TABLE kardex ADD COLUMN previous_balance INT NOT NULL DEFAULT 0 AFTER previous_stock");
}

$checkCurrBalance = $conn->query("SHOW COLUMNS FROM kardex LIKE 'current_balance'");
if ($checkCurrBalance && $checkCurrBalance->num_rows === 0) {
    $conn->query("ALTER TABLE kardex ADD COLUMN current_balance INT NOT NULL DEFAULT 0 AFTER current_stock");
}

$checkOrderDeposit = $conn->query("SHOW COLUMNS FROM medicine_orders LIKE 'deposit_id'");
if ($checkOrderDeposit && $checkOrderDeposit->num_rows === 0) {
    $conn->query("ALTER TABLE medicine_orders ADD COLUMN deposit_id INT NULL AFTER hospital_id");
    $conn->query("ALTER TABLE medicine_orders ADD CONSTRAINT fk_orders_deposit FOREIGN KEY (deposit_id) REFERENCES deposits(id)");
}

$principalDeposit = 'DEPOSITO PRINCIPAL';
$stmtDefaultDeposit = $conn->prepare('INSERT IGNORE INTO deposits (name, status) VALUES (?, "activo")');
if ($stmtDefaultDeposit) {
    $stmtDefaultDeposit->bind_param('s', $principalDeposit);
    $stmtDefaultDeposit->execute();
}

$mainDepositIdResult = $conn->query("SELECT id FROM deposits WHERE name = 'DEPOSITO PRINCIPAL' LIMIT 1");
$mainDepositId = (int) ($mainDepositIdResult ? ($mainDepositIdResult->fetch_assoc()['id'] ?? 0) : 0);
if ($mainDepositId > 0) {
    $seedSql = "INSERT INTO medicine_deposit_stock (medicine_id, deposit_id, stock)
                SELECT m.id, ?, m.stock
                FROM medicines m
                LEFT JOIN medicine_deposit_stock mds ON mds.medicine_id = m.id AND mds.deposit_id = ?
                WHERE mds.medicine_id IS NULL";
    $seedStmt = $conn->prepare($seedSql);
    if ($seedStmt) {
        $seedStmt->bind_param('ii', $mainDepositId, $mainDepositId);
        $seedStmt->execute();
    }
}
?>
