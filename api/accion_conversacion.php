<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Manejo de preflight OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include("../functions.php");

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido");
    }

    // Obtener datos del POST
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }

    // Validar parámetros requeridos
    if (!isset($input['conversacion_id']) || !isset($input['usuario_id']) || 
        !isset($input['tipo_usuario']) || !isset($input['accion'])) {
        throw new Exception("Faltan parámetros: conversacion_id, usuario_id, tipo_usuario, accion");
    }

    $conversacion_id = intval($input['conversacion_id']);
    $usuario_id = intval($input['usuario_id']);
    $tipo_usuario = $input['tipo_usuario'];
    $accion = $input['accion'];

    if (!in_array($tipo_usuario, ['empresa', 'alumno'])) {
        throw new Exception("tipo_usuario debe ser 'empresa' o 'alumno'");
    }

    if (!in_array($accion, ['favorito', 'archivar', 'eliminar', 'marcar_leido'])) {
        throw new Exception("accion debe ser: favorito, archivar, eliminar, marcar_leido");
    }

    $id_entidad = obtenerIdEntidad($conexion, $usuario_id, $tipo_usuario);
    if ($id_entidad === 0) {
        throw new Exception("Usuario no encontrado");
    }

    // Verificar acceso y obtener estado actual
    $campo_verificacion = ($tipo_usuario === 'empresa') ? 'empresa_id' : 'perfil_id';
    $query_verificacion = "SELECT favorito, archivado, eliminado FROM conversaciones 
                           WHERE id = ? AND $campo_verificacion = ?";

    $stmt = $conexion->prepare($query_verificacion);
    $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception("No tienes acceso a esta conversación");
    }

    $conversacion_actual = $result->fetch_assoc();
    $stmt->close();

    $response = ['success' => false];

    switch ($accion) {
        case 'favorito':
            $nuevo_favorito = !$conversacion_actual['favorito'];
            $query = "UPDATE conversaciones SET favorito = ? WHERE id = ?";
            $stmt = $conexion->prepare($query);
            $stmt->bind_param("ii", $nuevo_favorito, $conversacion_id);
            
            if ($stmt->execute()) {
                $response = [
                    'success' => true,
                    'favorito' => (bool)$nuevo_favorito,
                    'message' => $nuevo_favorito ? 'Conversación agregada a favoritos' : 'Conversación removida de favoritos'
                ];
            }
            $stmt->close();
            break;
            
        case 'archivar':
            $nuevo_archivado = !$conversacion_actual['archivado'];
            $query = "UPDATE conversaciones SET archivado = ? WHERE id = ?";
            $stmt = $conexion->prepare($query);
            $stmt->bind_param("ii", $nuevo_archivado, $conversacion_id);
            
            if ($stmt->execute()) {
                $response = [
                    'success' => true,
                    'archivado' => (bool)$nuevo_archivado,
                    'message' => $nuevo_archivado ? 'Conversación archivada' : 'Conversación desarchivada'
                ];
            }
            $stmt->close();
            break;
            
        case 'eliminar':
            $query = "UPDATE conversaciones SET eliminado = 1, fecha_eliminacion = CURRENT_TIMESTAMP WHERE id = ?";
            $stmt = $conexion->prepare($query);
            $stmt->bind_param("i", $conversacion_id);
            
            if ($stmt->execute()) {
                $response = [
                    'success' => true,
                    'eliminado' => true,
                    'message' => 'Conversación eliminada'
                ];
            }
            $stmt->close();
            break;
            
        case 'marcar_leido':
            $remitente_tipo = ($tipo_usuario === 'empresa') ? 'alumno' : 'empresa';
            $query = "UPDATE mensajes SET leido = 1 
                      WHERE conversacion_id = ? AND remitente_tipo = ? AND leido = 0";
            $stmt = $conexion->prepare($query);
            $stmt->bind_param("is", $conversacion_id, $remitente_tipo);
            
            if ($stmt->execute()) {
                $mensajes_actualizados = $stmt->affected_rows;
                $response = [
                    'success' => true,
                    'mensajes_marcados' => $mensajes_actualizados,
                    'message' => 'Mensajes marcados como leídos'
                ];
            }
            $stmt->close();
            break;
    }

    if ($response['success']) {
        echo json_encode($response);
    } else {
        throw new Exception('Error al ejecutar la acción');
    }

    $conexion->close();
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}

function obtenerIdEntidad($conn, $usuario_id, $tipo_usuario) {
    $id_entidad = 0;
    if ($tipo_usuario === 'empresa') {
        $query = "SELECT id FROM empresas WHERE usuario_id = ?";
    } else {
        $query = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
    }
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $id_entidad = $result->fetch_assoc()['id'];
    }
    $stmt->close();
    
    return $id_entidad;
}
?>