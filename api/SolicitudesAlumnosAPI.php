<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
include("../functions.php"); // Ajusta la ruta si es diferente

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Verificar que se proporcionaron los parámetros requeridos
    if (!isset($_GET['vacante_id']) || !isset($_GET['usuario_id'])) {
        throw new Exception("Faltan parámetros requeridos: vacante_id y usuario_id");
    }

    $vacante_id = (int) $_GET['vacante_id'];
    $usuario_id = (int) $_GET['usuario_id'];

    // Verificar que los parámetros sean válidos
    if ($vacante_id <= 0 || $usuario_id <= 0) {
        throw new Exception("Los parámetros deben ser números válidos");
    }

    // Obtener el id de la empresa para el usuario
    $query = "SELECT e.id, e.nombre_empresa FROM empresas e WHERE e.usuario_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de empresa: " . $conexion->error);
    }
    
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta de empresa: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception("No se encontró empresa para el usuario");
    }
    
    $empresa = $result->fetch_assoc();
    $empresa_id = $empresa['id'];
    $nombre_empresa = $empresa['nombre_empresa'];
    $stmt->close();

    // Verificar que la vacante pertenece a la empresa del usuario
    $query = "SELECT id, titulo FROM vacantes WHERE id = ? AND empresa_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de vacante: " . $conexion->error);
    }
    
    $stmt->bind_param("ii", $vacante_id, $empresa_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta de vacante: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception("Vacante no encontrada o no pertenece a la empresa");
    }
    
    $vacante = $result->fetch_assoc();
    $titulo_vacante = $vacante['titulo'];
    $stmt->close();

    // Obtener las postulaciones para la vacante con información del candidato
    $query = "
        SELECT 
            p.perfil_id, 
            pi.nombre, 
            pi.apellido, 
            p.fecha_postulacion, 
            pi.cv, 
            p.estado, 
            p.id as postulacion_id, 
            pi.usuario_id, 
            pi.codigo_pais, 
            pi.telefono,
            DATE_FORMAT(p.fecha_postulacion, '%d %M %Y') as fecha_postulacion_formatted
        FROM postulaciones p
        INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
        WHERE p.vacante_id = ?
        ORDER BY p.fecha_postulacion DESC
    ";
    
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de postulaciones: " . $conexion->error);
    }
    
    $stmt->bind_param("i", $vacante_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta de postulaciones: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    $postulaciones = [];
    
    while ($row = $result->fetch_assoc()) {
        // Formatear el estado para mostrar
        $estado_mostrar = $row['estado'] ?? 'pendiente';
        switch ($estado_mostrar) {
            case 'pendiente':
                $estado_mostrar = 'Pendiente';
                break;
            case 'leida':
                $estado_mostrar = 'Leído';
                break;
            case 'aceptada':
                $estado_mostrar = 'Aceptado';
                break;
            case 'rechazada':
                $estado_mostrar = 'Rechazado';
                break;
            case 'entrevista':
                $estado_mostrar = 'Entrevista';
                break;
            default:
                $estado_mostrar = 'Pendiente';
        }
        
        $row['estado_formatted'] = $estado_mostrar;
        $row['telefono_completo'] = $row['codigo_pais'] . $row['telefono'];
        
        $postulaciones[] = $row;
    }
    
    $stmt->close();

    echo json_encode([
        "success" => true,
        "vacante" => [
            "id" => $vacante_id,
            "titulo" => $titulo_vacante
        ],
        "empresa" => [
            "id" => $empresa_id,
            "nombre" => $nombre_empresa
        ],
        "postulaciones" => $postulaciones,
        "total_postulaciones" => count($postulaciones)
    ]);
    
    $conexion->close();
    
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}
?>