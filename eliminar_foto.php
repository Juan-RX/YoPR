<?php
session_start();
require_once 'functions.php';

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$conexion = conectarDB();
$usuario_id = $_SESSION['usuario_id'];

// Obtener la foto actual
$sql = "SELECT foto FROM perfil_infob WHERE usuario_id = ?";
$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$result = $stmt->get_result();
$perfil = $result->fetch_assoc();

if ($perfil && !empty($perfil['foto'])) {
    $ruta_foto = $perfil['foto'];
    if (file_exists($ruta_foto)) {
        unlink($ruta_foto);
    }
    // Actualizar la base de datos
    $sql = "UPDATE perfil_infob SET foto = NULL WHERE usuario_id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    // Limpiar la sesión
    unset($_SESSION['foto_perfil']);
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['error' => 'No hay foto para eliminar']);
}

$stmt->close();
$conexion->close();
?>