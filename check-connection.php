<?php
session_start();
require_once 'functions.php';

// Configurar el encabezado JSON
header('Content-Type: application/json');

try {
    // Verificar si el usuario ha iniciado sesión
    if (!isset($_SESSION['usuario_id'])) {
        throw new Exception('No has iniciado sesión');
    }

    // Intentar conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Realizar una consulta simple para verificar la conexión
    $query = "SELECT 1";
    $result = $conexion->query($query);
    
    if (!$result) {
        throw new Exception('Error al ejecutar consulta de verificación');
    }

    $conexion->close();
    
    echo json_encode([
        'success' => true,
        'status' => 'connected',
        'timestamp' => time()
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'status' => 'disconnected',
        'message' => $e->getMessage(),
        'timestamp' => time()
    ]);
}
?>