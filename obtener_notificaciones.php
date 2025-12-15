<?php
session_start();
require_once 'functions.php';

header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No has iniciado sesión']);
    exit;
}

$usuario_id = (int)$_SESSION['usuario_id'];
$conexion = conectarDB();

$query = "SELECT * FROM notificaciones WHERE usuario_id = ? ORDER BY fecha_creacion DESC LIMIT 10";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$result = $stmt->get_result();

$notificaciones = [];
while ($row = $result->fetch_assoc()) {
    $notificaciones[] = $row;
}

$query_count = "SELECT COUNT(*) as total FROM notificaciones WHERE usuario_id = ? AND leida = 0";
$stmt_count = $conexion->prepare($query_count);
$stmt_count->bind_param("i", $usuario_id);
$stmt_count->execute();
$result_count = $stmt_count->get_result();
$count = $result_count->fetch_assoc()['total'];

echo json_encode([
    'success' => true,
    'notificaciones' => $notificaciones,
    'no_leidas' => $count
]);

$conexion->close();
?>