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
?>
