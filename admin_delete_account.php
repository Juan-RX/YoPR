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

if (!$usuario_id) {
    echo json_encode(['success' => false, 'message' => 'ID de usuario inválido']);
    exit;
}

$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error de conexión']);
    exit;
}

// Iniciar transacción
$conexion->begin_transaction();

try {
    // Obtener empresa_id
    $query = "SELECT id, logo FROM empresas WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $empresa = $result->fetch_assoc();
        $empresa_id = $empresa['id'];
        
        // Eliminar logo físico si existe
        if (!empty($empresa['logo']) && file_exists($empresa['logo'])) {
            unlink($empresa['logo']);
        }
        
        // Eliminar vacantes asociadas
        $query = "DELETE FROM vacantes WHERE empresa_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $empresa_id);
        $stmt->execute();
        
        // Eliminar empresa
        $query = "DELETE FROM empresas WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $empresa_id);
        $stmt->execute();
    }
    
    // Eliminar usuario
    $query = "DELETE FROM registro_usuarios WHERE id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    
    $conexion->commit();
    echo json_encode(['success' => true, 'message' => 'Cuenta eliminada correctamente']);
    
} catch (Exception $e) {
    $conexion->rollback();
    echo json_encode(['success' => false, 'message' => 'Error al eliminar cuenta: ' . $e->getMessage()]);
}

$conexion->close();
?>