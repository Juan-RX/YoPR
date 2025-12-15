<?php
session_start();
require_once 'functions.php';

// Verificar que sea admin
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado']);
    exit;
}

// Verificar método POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$usuario_id = filter_var($_POST['usuario_id'] ?? 0, FILTER_VALIDATE_INT);
$nueva_password = $_POST['nueva_password'] ?? '';

if (!$usuario_id || empty($nueva_password)) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit;
}

$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error de conexión']);
    exit;
}

// Hash de la nueva contraseña
$password_hash = password_hash($nueva_password, PASSWORD_DEFAULT);

// Actualizar contraseña
$query = "UPDATE registro_usuarios SET password = ? WHERE id = ?";
$stmt = $conexion->prepare($query);

if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Error al preparar consulta']);
    $conexion->close();
    exit;
}

$stmt->bind_param("si", $password_hash, $usuario_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Contraseña actualizada correctamente']);
} else {
    echo json_encode(['success' => false, 'message' => 'Error al actualizar contraseña']);
}

$stmt->close();
$conexion->close();
?>