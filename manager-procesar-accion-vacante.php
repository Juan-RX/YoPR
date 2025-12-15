<?php
session_start();
require_once 'functions.php';

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

// Verificar que sea una petición POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

// Obtener datos del POST
$vacante_id = isset($_POST['vacante_id']) ? (int)$_POST['vacante_id'] : 0;
$accion = isset($_POST['accion']) ? trim($_POST['accion']) : '';

if ($vacante_id <= 0 || empty($accion)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Error de conexión a la base de datos']);
    exit;
}

// Verificar que la vacante existe
$query = "SELECT * FROM vacantes WHERE id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $vacante_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Vacante no encontrada']);
    exit;
}

$vacante = $resultado->fetch_assoc();
$stmt->close();

// Procesar según la acción
switch ($accion) {
    case 'eliminar':
        // Eliminar la vacante
        $query = "DELETE FROM vacantes WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        
        if ($stmt->execute()) {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Vacante eliminada correctamente']);
        } else {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error al eliminar la vacante']);
        }
        break;

    case 'renovar':
        // CORRECCIÓN: Renovación fija de 30 días desde HOY
        $dias_renovacion = 30;

        // Establecer zona horaria
        date_default_timezone_set('America/Mexico_City');
        
        // Fecha de publicación = HOY
        $fecha_publicacion = date('Y-m-d');
        
        // Fecha de expiración = HOY + 30 días
        $fecha_expiracion_timestamp = strtotime($fecha_publicacion . ' +' . $dias_renovacion . ' days');
        $fecha_expiracion = date('Y-m-d', $fecha_expiracion_timestamp);

        // Log para debugging (opcional, puedes eliminarlo después)
        error_log("Renovación vacante ID $vacante_id:");
        error_log("- Fecha publicación: $fecha_publicacion");
        error_log("- Días renovación: $dias_renovacion");
        error_log("- Fecha expiración: $fecha_expiracion");

        // Actualizar la vacante con los nuevos valores
        $query = "UPDATE vacantes 
                  SET fecha_publicacion = ?, 
                      fecha_expiracion = ?, 
                      dias_cierre = ?,
                      estado = 'activa' 
                  WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ssii", $fecha_publicacion, $fecha_expiracion, $dias_renovacion, $vacante_id);
        
        if ($stmt->execute()) {
            $stmt->close();
            $conexion->close();
            
            // Formatear fecha para mostrar al usuario
            $fecha_expiracion_formateada = date('d/m/Y', strtotime($fecha_expiracion));
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true, 
                'message' => "Vacante renovada correctamente por $dias_renovacion días. Nueva fecha de expiración: $fecha_expiracion_formateada"
            ]);
        } else {
            error_log("Error al ejecutar UPDATE de renovación: " . $stmt->error);
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error al renovar la vacante']);
        }
        break;

    case 'pausar':
        // Pausar la vacante
        $query = "UPDATE vacantes SET estado = 'pausada' WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        
        if ($stmt->execute()) {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Vacante pausada correctamente']);
        } else {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error al pausar la vacante']);
        }
        break;

    case 'activar':
        // Activar la vacante
        $query = "UPDATE vacantes SET estado = 'activa' WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        
        if ($stmt->execute()) {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Vacante activada correctamente']);
        } else {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error al activar la vacante']);
        }
        break;

    case 'desactivar':
        // Desactivar la vacante
        $query = "UPDATE vacantes SET estado = 'desactivada' WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        
        if ($stmt->execute()) {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Vacante desactivada correctamente']);
        } else {
            $stmt->close();
            $conexion->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error al desactivar la vacante']);
        }
        break;

    default:
        $conexion->close();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Acción no reconocida']);
        break;
}
?>