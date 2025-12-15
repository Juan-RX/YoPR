<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'Acción no válida'];

// Habilitar depuración
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Verificar si el usuario es admin
if (!isset($_SESSION['admin_id']) && !isset($_SESSION['tipo_usuario'])) {
    $response['message'] = 'No tienes permisos de administrador.';
    error_log("Error: No hay sesión de admin iniciada.");
    echo json_encode($response);
    exit;
}

// Verificar el método de la solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Método no permitido.';
    error_log("Error: Método no permitido. Método recibido: " . $_SERVER['REQUEST_METHOD']);
    echo json_encode($response);
    exit;
}

// Obtener datos de la solicitud
$vacante_id = isset($_POST['vacante_id']) ? (int)$_POST['vacante_id'] : 0;
$accion = isset($_POST['accion']) ? trim($_POST['accion']) : '';
$empresa_usuario_id = isset($_POST['empresa_usuario_id']) ? (int)$_POST['empresa_usuario_id'] : 0;

error_log("Admin procesando acción: $accion para vacante_id: $vacante_id, empresa_usuario_id: $empresa_usuario_id");

if ($vacante_id <= 0 || empty($accion) || $empresa_usuario_id <= 0) {
    $response['message'] = 'Datos inválidos.';
    error_log("Error: Datos inválidos. vacante_id: $vacante_id, accion: $accion, empresa_usuario_id: $empresa_usuario_id");
    echo json_encode($response);
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $response['message'] = 'Error al conectar a la base de datos.';
    error_log("Error: No se pudo conectar a la base de datos.");
    echo json_encode($response);
    exit;
}

// Obtener información de la vacante y la empresa para el correo
$query = "SELECT v.titulo, v.estado, v.fecha_publicacion, v.fecha_expiracion, e.email, e.nombre_empresa 
          FROM vacantes v 
          JOIN empresas e ON v.empresa_id = e.id 
          WHERE v.id = ? AND e.usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    $response['message'] = 'Error al preparar la consulta: ' . $conexion->error;
    error_log("Error al preparar la consulta: " . $conexion->error);
    echo json_encode($response);
    $conexion->close();
    exit;
}

$stmt->bind_param("ii", $vacante_id, $empresa_usuario_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $response['message'] = 'Vacante no encontrada o no tienes permiso.';
    error_log("Error: Vacante no encontrada o sin permisos. vacante_id: $vacante_id, empresa_usuario_id: $empresa_usuario_id");
    echo json_encode($response);
    $stmt->close();
    $conexion->close();
    exit;
}

$vacante = $resultado->fetch_assoc();
$estado_actual = $vacante['estado'];
$titulo_vacante = $vacante['titulo'];
$email_empresa = $vacante['email'];
$nombre_empresa = $vacante['nombre_empresa'];
$fecha_publicacion = $vacante['fecha_publicacion'];
$fecha_expiracion = $vacante['fecha_expiracion'];
$stmt->close();

error_log("Estado actual de la vacante $vacante_id: $estado_actual");

// Procesar la acción (misma lógica que procesar_accion_vacante.php pero usando empresa_usuario_id)
switch ($accion) {
    case 'pausar':
        if (strtolower($estado_actual) !== 'activa') {
            $response['message'] = 'Solo puedes pausar vacantes activas.';
            error_log("Error: Intento de pausar una vacante no activa. Estado actual: $estado_actual");
            break;
        }
        $query = "UPDATE vacantes SET estado = 'pausada' WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante pausada con éxito.';
            error_log("Vacante $vacante_id pausada con éxito por admin.");

            // Notificación para la empresa
            crearNotificacion(
                $empresa_usuario_id,
                'vacante_pausada',
                'Vacante pausada por administrador',
                "El administrador ha pausado tu vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al pausar la vacante: ' . $stmt->error;
            error_log("Error al pausar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    case 'reanudar':
        if (strtolower($estado_actual) !== 'pausada') {
            $response['message'] = 'Solo puedes reanudar vacantes pausadas.';
            error_log("Error: Intento de reanudar una vacante no pausada. Estado actual: $estado_actual");
            break;
        }
        $query = "UPDATE vacantes SET estado = 'activa' WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante reanudada con éxito.';
            error_log("Vacante $vacante_id reanudada con éxito por admin.");

            crearNotificacion(
                $empresa_usuario_id,
                'vacante_reanudada',
                'Vacante reanudada por administrador',
                "El administrador ha reanudado tu vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al reanudar la vacante: ' . $stmt->error;
            error_log("Error al reanudar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    case 'renovar':
        $nueva_fecha_expiracion = date('Y-m-d', strtotime('+30 days'));
        
        $query = "UPDATE vacantes SET estado = 'activa', fecha_expiracion = ? WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("si", $nueva_fecha_expiracion, $vacante_id);
        
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante renovada con éxito por 30 días.';
            error_log("Vacante $vacante_id renovada con éxito por admin. Nueva fecha de expiración: $nueva_fecha_expiracion");

            crearNotificacion(
                $empresa_usuario_id,
                'vacante_renovada',
                'Vacante renovada por administrador',
                "El administrador ha renovado tu vacante \"$titulo_vacante\" por 30 días más.",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al renovar la vacante: ' . $stmt->error;
            error_log("Error al renovar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    case 'desactivar':
        if (strtolower($estado_actual) === 'desactivada') {
            $response['message'] = 'La vacante ya está desactivada.';
            error_log("Error: Intento de desactivar una vacante ya desactivada. Estado actual: $estado_actual");
            break;
        }
        $query = "UPDATE vacantes SET estado = 'desactivada' WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante desactivada con éxito.';
            error_log("Vacante $vacante_id desactivada con éxito por admin.");

            crearNotificacion(
                $empresa_usuario_id,
                'vacante_desactivada',
                'Vacante desactivada por administrador',
                "El administrador ha desactivado tu vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al desactivar la vacante: ' . $stmt->error;
            error_log("Error al desactivar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    case 'activar':
        if (strtolower($estado_actual) !== 'desactivada') {
            $response['message'] = 'Solo puedes activar vacantes desactivadas.';
            error_log("Error: Intento de activar una vacante no desactivada. Estado actual: $estado_actual");
            break;
        }
        $query = "UPDATE vacantes SET estado = 'activa' WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante activada con éxito.';
            error_log("Vacante $vacante_id activada con éxito por admin.");

            crearNotificacion(
                $empresa_usuario_id,
                'vacante_activada',
                'Vacante activada por administrador',
                "El administrador ha activado tu vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al activar la vacante: ' . $stmt->error;
            error_log("Error al activar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    case 'eliminar':
        $query = "DELETE FROM vacantes WHERE id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante eliminada con éxito.';
            error_log("Vacante $vacante_id eliminada con éxito por admin.");

            crearNotificacion(
                $empresa_usuario_id,
                'vacante_eliminada',
                'Vacante eliminada por administrador',
                "El administrador ha eliminado tu vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al eliminar la vacante: ' . $stmt->error;
            error_log("Error al eliminar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    default:
        $response['message'] = 'Acción no reconocida.';
        error_log("Error: Acción no reconocida: $accion");
        break;
}

$stmt->close();
$conexion->close();

error_log("Respuesta enviada: " . json_encode($response));
echo json_encode($response);
?>