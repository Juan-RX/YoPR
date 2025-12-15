<?php
session_start();
require_once 'functions.php';

header('Content-Type: application/json');

// Verificar sesión
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No has iniciado sesión']);
    exit;
}

// Verificar método POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$usuario_id = (int)$_SESSION['usuario_id'];
$conexion = conectarDB();

// Eliminar todas las notificaciones del usuario
$query = "DELETE FROM notificaciones WHERE usuario_id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $usuario_id);

if ($stmt->execute()) {
    $notificaciones_eliminadas = $stmt->affected_rows;
    echo json_encode([
        'success' => true, 
        'message' => 'Todas las notificaciones han sido eliminadas correctamente',
        'count' => $notificaciones_eliminadas
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Error al eliminar las notificaciones']);
}

$stmt->close();
$conexion->close();
?>