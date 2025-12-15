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

if (!isset($_POST['notificacion_id'])) {
    echo json_encode(['success' => false, 'message' => 'Parámetros incorrectos']);
    exit;
}

$usuario_id = (int)$_SESSION['usuario_id'];
$notificacion_id = (int)$_POST['notificacion_id'];
$conexion = conectarDB();

// Verificar que la notificación pertenece al usuario antes de eliminarla
$query = "DELETE FROM notificaciones WHERE id = ? AND usuario_id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("ii", $notificacion_id, $usuario_id);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        echo json_encode(['success' => true, 'message' => 'Notificación eliminada correctamente']);
    } else {
        echo json_encode(['success' => false, 'message' => 'No se encontró la notificación']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Error al eliminar la notificación']);
}

$stmt->close();
$conexion->close();
?>