<?php
session_start();
require_once 'functions.php';

// Verificar si el usuario está autenticado
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Usuario no autenticado']);
    exit;
}

// Verificar si se recibieron los parámetros necesarios
if (!isset($_POST['item_id']) || !isset($_POST['tipo']) || !isset($_POST['accion'])) {
    echo json_encode(['success' => false, 'mensaje' => 'Parámetros incompletos']);
    exit;
}

$usuario_id = $_SESSION['usuario_id'];
$item_id = $_POST['item_id'];
$tipo = $_POST['tipo']; // 'empresa' o 'vacante'
$accion = $_POST['accion']; // 'agregar' o 'eliminar'

$conexion = conectarDB();

if ($accion == 'agregar') {
    // Verificar si ya existe en favoritos
    $query_verificar = "SELECT id FROM favoritos WHERE usuario_id = ? AND tipo = ? AND item_id = ?";
    $stmt_verificar = $conexion->prepare($query_verificar);
    $stmt_verificar->bind_param("isi", $usuario_id, $tipo, $item_id);
    $stmt_verificar->execute();
    $resultado = $stmt_verificar->get_result();
    
    if ($resultado->num_rows > 0) {
        echo json_encode(['success' => true, 'mensaje' => 'Ya está en favoritos']);
        exit;
    }
    
    // Agregar a favoritos
    $query = "INSERT INTO favoritos (usuario_id, tipo, item_id) VALUES (?, ?, ?)";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("isi", $usuario_id, $tipo, $item_id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'mensaje' => 'Agregado a favoritos']);
    } else {
        echo json_encode(['success' => false, 'mensaje' => 'Error al agregar a favoritos']);
    }
} elseif ($accion == 'eliminar') {
    // Eliminar de favoritos
    $query = "DELETE FROM favoritos WHERE usuario_id = ? AND tipo = ? AND item_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("isi", $usuario_id, $tipo, $item_id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'mensaje' => 'Eliminado de favoritos']);
    } else {
        echo json_encode(['success' => false, 'mensaje' => 'Error al eliminar de favoritos']);
    }
} else {
    echo json_encode(['success' => false, 'mensaje' => 'Acción no válida']);
}

$conexion->close();
?>