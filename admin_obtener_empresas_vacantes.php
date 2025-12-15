<?php
session_start();
header('Content-Type: application/json');

require_once 'functions.php';

// Verificar si es admin
if (!isset($_SESSION['tipo_usuario']) || $_SESSION['tipo_usuario'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error de conexión']);
    exit;
}

// Obtener todas las empresas activas con sus vacantes activas
$query = "SELECT 
            e.id,
            e.nombre_empresa,
            e.categorias
          FROM empresas e
          WHERE e.activo = 1
          ORDER BY e.nombre_empresa ASC";

$stmt = $conexion->prepare($query);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Error al preparar consulta']);
    exit;
}

$stmt->execute();
$result = $stmt->get_result();

$empresas = [];

while ($empresa = $result->fetch_assoc()) {
    $empresa_id = $empresa['id'];
    
    // Obtener vacantes activas de la empresa
    $query_vacantes = "SELECT 
                        v.id,
                        v.titulo,
                        v.ciudad,
                        v.modalidad,
                        v.categoria
                       FROM vacantes v
                       WHERE v.empresa_id = ? 
                       AND v.estado = 'activa'
                       AND v.fecha_expiracion >= CURDATE()
                       ORDER BY v.fecha_publicacion DESC";
    
    $stmt_vacantes = $conexion->prepare($query_vacantes);
    $stmt_vacantes->bind_param("i", $empresa_id);
    $stmt_vacantes->execute();
    $result_vacantes = $stmt_vacantes->get_result();
    
    $vacantes = [];
    while ($vacante = $result_vacantes->fetch_assoc()) {
        $vacantes[] = $vacante;
    }
    
    $stmt_vacantes->close();
    
    // Solo agregar empresas que tengan vacantes activas
    if (count($vacantes) > 0) {
        $empresas[] = [
            'id' => $empresa['id'],
            'nombre_empresa' => $empresa['nombre_empresa'],
            'categorias' => $empresa['categorias'],
            'vacantes' => $vacantes
        ];
    }
}

$stmt->close();
$conexion->close();

echo json_encode([
    'success' => true,
    'empresas' => $empresas
]);
?>