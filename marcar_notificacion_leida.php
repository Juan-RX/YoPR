<?php
session_start();
require_once 'functions.php';

header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No has iniciado sesión']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

if (!isset($_POST['notificacion_id']) && !isset($_POST['todas'])) {
    echo json_encode(['success' => false, 'message' => 'Parámetros incorrectos']);
    exit;
}

$usuario_id = (int)$_SESSION['usuario_id'];
$conexion = conectarDB();

if (isset($_POST['todas']) && $_POST['todas'] == 1) {
    // Marcar todas como leídas
    $query = "UPDATE notificaciones SET leida = 1 WHERE usuario_id = ? AND leida = 0";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
} else {
    // Marcar una sola como leída
    $notificacion_id = (int)$_POST['notificacion_id'];
    $query = "UPDATE notificaciones SET leida = 1 WHERE id = ? AND usuario_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("ii", $notificacion_id, $usuario_id);
}

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Error al actualizar la notificación']);
}

$conexion->close();
?>