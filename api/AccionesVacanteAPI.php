<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

// Manejar solicitudes OPTIONS (preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

include("../functions.php");

// Configurar el manejo de errores
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

try {
    // Verificar que la solicitud sea POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método no permitido');
    }

    // Leer datos JSON desde el cuerpo de la solicitud
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['vacante_id']) || !isset($input['accion']) || !isset($input['usuario_id'])) {
        throw new Exception('Datos incompletos: Faltan vacante_id, accion o usuario_id');
    }

    $vacante_id = (int) $input['vacante_id'];
    $accion = trim($input['accion']);
    $usuario_id = (int) $input['usuario_id'];

    // Validar acciones permitidas
    $acciones_validas = ['pausar', 'reanudar', 'activar', 'desactivar', 'eliminar'];
    if (!in_array($accion, $acciones_validas)) {
        throw new Exception('Acción no válida: ' . $accion);
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Obtener el id de la empresa para el usuario
    $query = "SELECT id FROM empresas WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (obtener empresa): ' . $conexion->error);
    }
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (obtener empresa): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception('Empresa no encontrada para el usuario');
    }
    $empresa_id = $result->fetch_assoc()['id'];
    $stmt->close();

    // Verificar que la vacante pertenece a la empresa del usuario
    $query = "SELECT id, titulo, estado FROM vacantes WHERE id = ? AND empresa_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar vacante): ' . $conexion->error);
    }
    $stmt->bind_param("ii", $vacante_id, $empresa_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar vacante): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception('Vacante no encontrada o no pertenece a la empresa');
    }
    
    $vacante_data = $result->fetch_assoc();
    $titulo = $vacante_data['titulo'];
    $estado_actual = $vacante_data['estado'];
    $stmt->close();

    $mensaje_respuesta = '';
    $nuevo_estado = '';

    if ($accion === 'eliminar') {
        // Eliminar la vacante y todas sus postulaciones
        $conexion->begin_transaction();
        
        try {
            // Eliminar postulaciones primero (por integridad referencial)
            $query = "DELETE FROM postulaciones WHERE vacante_id = ?";
            $stmt = $conexion->prepare($query);
            if (!$stmt) {
                throw new Exception('Error al preparar eliminación de postulaciones: ' . $conexion->error);
            }
            $stmt->bind_param("i", $vacante_id);
            if (!$stmt->execute()) {
                throw new Exception('Error al eliminar postulaciones: ' . $stmt->error);
            }
            $stmt->close();

            // Eliminar la vacante
            $query = "DELETE FROM vacantes WHERE id = ?";
            $stmt = $conexion->prepare($query);
            if (!$stmt) {
                throw new Exception('Error al preparar eliminación de vacante: ' . $conexion->error);
            }
            $stmt->bind_param("i", $vacante_id);
            if (!$stmt->execute()) {
                throw new Exception('Error al eliminar vacante: ' . $stmt->error);
            }
            $stmt->close();

            $conexion->commit();
            $mensaje_respuesta = 'Vacante eliminada exitosamente';
            
        } catch (Exception $e) {
            $conexion->rollback();
            throw $e;
        }
        
    } else {
        // Actualizar estado de la vacante
        switch ($accion) {
            case 'pausar':
                $nuevo_estado = 'pausada';
                $mensaje_respuesta = 'Vacante pausada exitosamente';
                break;
            case 'reanudar':
            case 'activar':
                $nuevo_estado = 'activa';
                $mensaje_respuesta = $accion === 'reanudar' ? 'Vacante reanudada exitosamente' : 'Vacante activada exitosamente';
                break;
            case 'desactivar':
                $nuevo_estado = 'desactivada';
                $mensaje_respuesta = 'Vacante desactivada exitosamente';
                break;
        }

        $query = "UPDATE vacantes SET estado = ? WHERE id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception('Error al preparar la actualización: ' . $conexion->error);
        }
        $stmt->bind_param("si", $nuevo_estado, $vacante_id);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception('Error al actualizar estado: ' . $error);
        }
        $stmt->close();

        // Crear notificación para el usuario
        $tipo = $nuevo_estado === 'activa' ? 'vacante_activada' : 'vacante_pausada';
        $mensaje_notif = $nuevo_estado === 'activa' ? 
            "Has activado la vacante \"$titulo\"." : 
            "Has pausado la vacante \"$titulo\".";
        
        $query_notif = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace) 
                        VALUES (?, ?, ?, ?, ?)";
        $stmt_notif = $conexion->prepare($query_notif);
        if ($stmt_notif) {
            $titulo_notif = $nuevo_estado === 'activa' ? 'Vacante activada' : 'Vacante pausada';
            $enlace = 'mis-vacantes.php';
            $stmt_notif->bind_param("issss", $usuario_id, $tipo, $titulo_notif, $mensaje_notif, $enlace);
            $stmt_notif->execute();
            $stmt_notif->close();
        }
    }

    // Respuesta exitosa
    $response = [
        'success' => true,
        'message' => $mensaje_respuesta,
        'accion' => $accion
    ];

    if ($accion !== 'eliminar') {
        $response['nuevo_estado'] = $nuevo_estado;
        
        // Mapear estado de BD a estado mostrado
        switch ($nuevo_estado) {
            case 'activa':
                $response['estado_mostrar'] = 'Activo';
                break;
            case 'pausada':
                $response['estado_mostrar'] = 'Pausada';
                break;
            case 'desactivada':
                $response['estado_mostrar'] = 'Desactivada';
                break;
        }
    }

    echo json_encode($response);
    $conexion->close();

} catch (Exception $e) {
    error_log("Error en AccionesVacanteAPI.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>