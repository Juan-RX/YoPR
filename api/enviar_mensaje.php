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
        !isset($input['tipo_usuario']) || !isset($input['mensaje'])) {
        throw new Exception("Faltan parámetros: conversacion_id, usuario_id, tipo_usuario, mensaje");
    }

    $conversacion_id = intval($input['conversacion_id']);
    $usuario_id = intval($input['usuario_id']);
    $tipo_usuario = $input['tipo_usuario'];
    $mensaje = trim($input['mensaje']);

    if (!in_array($tipo_usuario, ['empresa', 'alumno'])) {
        throw new Exception("tipo_usuario debe ser 'empresa' o 'alumno'");
    }

    if (empty($mensaje)) {
        throw new Exception("El mensaje no puede estar vacío");
    }

    if (strlen($mensaje) > 2000) {
        throw new Exception("El mensaje es demasiado largo (máximo 2000 caracteres)");
    }

    $id_entidad = obtenerIdEntidad($conexion, $usuario_id, $tipo_usuario);
    if ($id_entidad === 0) {
        throw new Exception("Usuario no encontrado");
    }

    // Verificar acceso a la conversación
    $campo_verificacion = ($tipo_usuario === 'empresa') ? 'empresa_id' : 'perfil_id';
    $query_verificacion = "SELECT id FROM conversaciones 
                           WHERE id = ? AND $campo_verificacion = ? AND eliminado = 0";

    $stmt = $conexion->prepare($query_verificacion);
    $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception("No tienes acceso a esta conversación");
    }
    $stmt->close();

    // Iniciar transacción
    $conexion->begin_transaction();

    // Insertar mensaje
    $query_mensaje = "INSERT INTO mensajes (conversacion_id, remitente_tipo, remitente_id, mensaje) 
                      VALUES (?, ?, ?, ?)";
    $stmt_mensaje = $conexion->prepare($query_mensaje);
    $stmt_mensaje->bind_param("isis", $conversacion_id, $tipo_usuario, $id_entidad, $mensaje);
    
    if (!$stmt_mensaje->execute()) {
        throw new Exception('Error al insertar mensaje');
    }
    
    $mensaje_id = $conexion->insert_id;
    $stmt_mensaje->close();
    
    // Actualizar conversación
    $query_update = "UPDATE conversaciones 
                     SET ultimo_mensaje = CURRENT_TIMESTAMP 
                     WHERE id = ?";
    $stmt_update = $conexion->prepare($query_update);
    $stmt_update->bind_param("i", $conversacion_id);
    
    if (!$stmt_update->execute()) {
        throw new Exception('Error al actualizar conversación');
    }
    $stmt_update->close();
    
    // Obtener información del mensaje
    $query_info = "SELECT fecha_envio FROM mensajes WHERE id = ?";
    $stmt_info = $conexion->prepare($query_info);
    $stmt_info->bind_param("i", $mensaje_id);
    $stmt_info->execute();
    $result_info = $stmt_info->get_result();
    $mensaje_info = $result_info->fetch_assoc();
    $stmt_info->close();
    
    $conexion->commit();
    
    echo json_encode([
        "success" => true,
        "mensaje" => [
            'id' => $mensaje_id,
            'texto' => $mensaje,
            'fecha_envio' => $mensaje_info['fecha_envio'],
            'fecha_formateada' => formatearFechaMensaje($mensaje_info['fecha_envio']),
            'es_enviado' => true,
            'leido' => false
        ],
        "timestamp" => date('Y-m-d H:i:s')
    ]);

    $conexion->close();
} catch (Exception $e) {
    if (isset($conexion)) {
        $conexion->rollback();
    }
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

function formatearFechaMensaje($fecha) {
    $timestamp = strtotime($fecha);
    $hoy = date('Y-m-d');
    $fecha_mensaje = date('Y-m-d', $timestamp);
    
    if ($fecha_mensaje === $hoy) {
        return date('H:i', $timestamp);
    } else if (date('Y-m-d', strtotime('-1 day')) === $fecha_mensaje) {
        return 'Ayer ' . date('H:i', $timestamp);
    } else {
        $diff = (new DateTime())->diff(new DateTime($fecha));
        if ($diff->days < 7) {
            $dias = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
            return $dias[date('w', $timestamp)] . ' ' . date('H:i', $timestamp);
        } else {
            return date('d/m/Y H:i', $timestamp);
        }
    }
}
?>