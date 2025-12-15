<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Manejar preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../functions.php"); // Ajusta la ruta si es diferente

try {
    // Verificar que sea método GET
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        throw new Exception("Método no permitido. Solo se acepta GET");
    }

    // Obtener el perfil_id desde los parámetros GET
    // Nota: La app móvil envía el usuario_id, no el perfil_id directamente
    $usuario_id = $_GET['perfil_id'] ?? null;

    if (empty($usuario_id)) {
        throw new Exception('Se requiere el parámetro perfil_id (usuario_id)');
    }

    // Validar que sea numérico
    if (!is_numeric($usuario_id)) {
        throw new Exception('El perfil_id debe ser numérico');
    }

    $usuario_id = (int)$usuario_id;

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Primero obtener el perfil_id usando el usuario_id
    $query = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta de perfil: ' . $conexion->error);
    }
    
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta de perfil: ' . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        // El usuario no tiene perfil, devolver array vacío
        echo json_encode([]);
        $stmt->close();
        $conexion->close();
        exit();
    }
    
    $perfil = $result->fetch_assoc();
    $perfil_id = $perfil['id'];
    $stmt->close();

    // Consultar las postulaciones del alumno con información completa de las vacantes
    $query = "SELECT 
                p.id as postulacion_id,
                p.fecha_postulacion,
                p.estado as estado_postulacion,
                v.id as vacante_id,
                v.titulo,
                v.categoria,
                v.tipo,
                v.carrera,
                v.ciudad,
                v.modalidad,
                v.empresa_id,
                v.estado as estado_vacante,
                v.descripcion,
                v.salario_minimo,
                v.salario_maximo,
                v.salario_fijo,
                v.tipo_pago,
                v.moneda,
                v.tipo_tarifa,
                v.fecha_publicacion,
                v.fecha_expiracion,
                e.nombre_empresa
              FROM postulaciones p 
              INNER JOIN vacantes v ON p.vacante_id = v.id 
              LEFT JOIN empresas e ON v.empresa_id = e.id
              WHERE p.perfil_id = ? 
              ORDER BY p.fecha_postulacion DESC";
    
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta de postulaciones: ' . $conexion->error);
    }
    
    $stmt->bind_param("i", $perfil_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta de postulaciones: ' . $stmt->error);
    }
    
    $result = $stmt->get_result();
    $postulaciones = [];
    
    while ($row = $result->fetch_assoc()) {
        $postulaciones[] = [
            'postulacion_id' => (int)$row['postulacion_id'],
            'fecha_postulacion' => $row['fecha_postulacion'],
            'estado_postulacion' => $row['estado_postulacion'] ?: 'pendiente',
            'vacante_id' => (int)$row['vacante_id'],
            'titulo' => $row['titulo'],
            'categoria' => $row['categoria'],
            'tipo' => $row['tipo'],
            'carrera' => $row['carrera'],
            'ciudad' => $row['ciudad'],
            'modalidad' => $row['modalidad'],
            'empresa_id' => (int)$row['empresa_id'],
            'estado_vacante' => $row['estado_vacante'],
            'descripcion' => $row['descripcion'],
            'salario_minimo' => $row['salario_minimo'] ? (float)$row['salario_minimo'] : null,
            'salario_maximo' => $row['salario_maximo'] ? (float)$row['salario_maximo'] : null,
            'salario_fijo' => $row['salario_fijo'] ? (float)$row['salario_fijo'] : null,
            'tipo_pago' => $row['tipo_pago'],
            'moneda' => $row['moneda'],
            'tipo_tarifa' => $row['tipo_tarifa'],
            'fecha_publicacion' => $row['fecha_publicacion'],
            'fecha_expiracion' => $row['fecha_expiracion'],
            'nombre_empresa' => $row['nombre_empresa']
        ];
    }
    
    $stmt->close();
    $conexion->close();

    // Devolver las postulaciones en formato JSON
    echo json_encode($postulaciones);

} catch (Exception $e) {
    // Log del error para debugging
    error_log("Error en mis_solicitudes.php: " . $e->getMessage());
    
    // Respuesta de error
    http_response_code(500);
    echo json_encode([
        "error" => $e->getMessage()
    ]);
}
?>