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

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    $response['message'] = 'No has iniciado sesión.';
    error_log("Error: No hay sesión iniciada.");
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
$usuario_id = (int)$_SESSION['usuario_id'];
$evaluacion_id = isset($_POST['evaluacion_id']) ? (int)$_POST['evaluacion_id'] : 0;
$accion = isset($_POST['accion']) ? trim($_POST['accion']) : '';

error_log("Procesando acción: $accion para evaluacion_id: $evaluacion_id, usuario_id: $usuario_id");

if ($evaluacion_id <= 0 || empty($accion)) {
    $response['message'] = 'Datos inválidos.';
    error_log("Error: Datos inválidos. evaluacion_id: $evaluacion_id, accion: $accion");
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

// Obtener el ID de la empresa del usuario
$query_empresa = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
if (!$stmt_empresa) {
    $response['message'] = 'Error al preparar la consulta: ' . $conexion->error;
    error_log("Error al preparar consulta de empresa: " . $conexion->error);
    echo json_encode($response);
    $conexion->close();
    exit;
}

$stmt_empresa->bind_param("i", $usuario_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
$empresa = $result_empresa->fetch_assoc();
$empresa_id = $empresa ? $empresa['id'] : 0;
$stmt_empresa->close();

if ($empresa_id === 0) {
    $response['message'] = 'No se encontró la empresa asociada.';
    error_log("Error: No se encontró empresa para usuario_id: $usuario_id");
    echo json_encode($response);
    $conexion->close();
    exit;
}

// Obtener información de la evaluación y verificar permisos
$query = "SELECT e.titulo, e.estado, e.tipo_evaluacion, e.fecha_creacion, emp.email, emp.nombre_empresa 
          FROM evaluaciones e 
          JOIN empresas emp ON e.empresa_id = emp.id 
          WHERE e.id = ? AND e.empresa_id = ? AND e.usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    $response['message'] = 'Error al preparar la consulta: ' . $conexion->error;
    error_log("Error al preparar la consulta: " . $conexion->error);
    echo json_encode($response);
    $conexion->close();
    exit;
}

$stmt->bind_param("iii", $evaluacion_id, $empresa_id, $usuario_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $response['message'] = 'Evaluación no encontrada o no tienes permiso para modificarla.';
    error_log("Error: Evaluación no encontrada o sin permisos. evaluacion_id: $evaluacion_id, empresa_id: $empresa_id, usuario_id: $usuario_id");
    echo json_encode($response);
    $stmt->close();
    $conexion->close();
    exit;
}

$evaluacion = $resultado->fetch_assoc();
$titulo_evaluacion = $evaluacion['titulo'];
$estado_actual = $evaluacion['estado'];
$tipo_evaluacion = $evaluacion['tipo_evaluacion'];
$email_empresa = $evaluacion['email'];
$nombre_empresa = $evaluacion['nombre_empresa'];
$fecha_creacion = $evaluacion['fecha_creacion'];
$stmt->close();

error_log("Estado actual de la evaluación $evaluacion_id: $estado_actual");

// Procesar la acción
switch ($accion) {
    case 'eliminar':
        // Verificar si la evaluación tiene resultados antes de eliminar
        $query_resultados = "SELECT COUNT(*) as total FROM resultados_evaluaciones WHERE evaluacion_id = ?";
        $stmt_resultados = $conexion->prepare($query_resultados);
        $stmt_resultados->bind_param("i", $evaluacion_id);
        $stmt_resultados->execute();
        $result_resultados = $stmt_resultados->get_result();
        $row_resultados = $result_resultados->fetch_assoc();
        $total_resultados = $row_resultados['total'];
        $stmt_resultados->close();

        if ($total_resultados > 0) {
            $response['message'] = "Esta evaluación tiene $total_resultados resultado(s) completado(s). No se puede eliminar.";
            error_log("Error: Intento de eliminar evaluación con resultados. evaluacion_id: $evaluacion_id, resultados: $total_resultados");
            break;
        }

        // Gracias a ON DELETE CASCADE, las preguntas, opciones y respuestas se eliminan automáticamente
        $query_delete = "DELETE FROM evaluaciones WHERE id = ? AND empresa_id = ? AND usuario_id = ?";
        $stmt_delete = $conexion->prepare($query_delete);
        $stmt_delete->bind_param("iii", $evaluacion_id, $empresa_id, $usuario_id);
        
        if ($stmt_delete->execute()) {
            $response['success'] = true;
            $response['message'] = 'Evaluación eliminada con éxito.';
            error_log("Evaluación $evaluacion_id eliminada con éxito.");

            // Enviar correo de confirmación
            $asunto = "Evaluación eliminada: $titulo_evaluacion";
            $cuerpo = "
                <h2>Hola, $nombre_empresa</h2>
                <p>La evaluación <strong>$titulo_evaluacion</strong> ha sido eliminada de tu cuenta.</p>
                <p>Detalles:</p>
                <ul>
                    <li><strong>Título:</strong> $titulo_evaluacion</li>
                    <li><strong>Tipo:</strong> " . ucfirst($tipo_evaluacion) . "</li>
                    <li><strong>Fecha de creación:</strong> $fecha_creacion</li>
                </ul>
                <p>Si no realizaste esta acción, por favor contáctanos de inmediato.</p>
                <p>¡Gracias por utilizar YoPracticando!</p>
            ";
            if (enviarCorreo($email_empresa, $asunto, $cuerpo)) {
                error_log("Correo enviado exitosamente a: $email_empresa para la acción: eliminar");
            } else {
                error_log("Error al enviar correo a: $email_empresa para la acción: eliminar");
            }

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'evaluacion_eliminada',
                'Evaluación eliminada',
                "Has eliminado la evaluación \"$titulo_evaluacion\".",
                'mis_evaluaciones.php'
            );

        } else {
            $response['message'] = 'Error al eliminar la evaluación: ' . $stmt_delete->error;
            error_log("Error al eliminar la evaluación $evaluacion_id: " . $stmt_delete->error);
        }
        $stmt_delete->close();
        break;

    case 'pausar':
        if (strtolower($estado_actual) !== 'activa') {
            $response['message'] = 'Solo puedes pausar evaluaciones activas.';
            error_log("Error: Intento de pausar una evaluación no activa. Estado actual: $estado_actual");
            break;
        }
        $query_update = "UPDATE evaluaciones SET estado = 'borrador' WHERE id = ? AND empresa_id = ? AND usuario_id = ?";
        $stmt_update = $conexion->prepare($query_update);
        $stmt_update->bind_param("iii", $evaluacion_id, $empresa_id, $usuario_id);
        if ($stmt_update->execute()) {
            $response['success'] = true;
            $response['message'] = 'Evaluación pausada con éxito.';
            error_log("Evaluación $evaluacion_id pausada con éxito.");

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'evaluacion_pausada',
                'Evaluación pausada',
                "Has pausado la evaluación \"$titulo_evaluacion\".",
                'mis_evaluaciones.php'
            );
        } else {
            $response['message'] = 'Error al pausar la evaluación: ' . $stmt_update->error;
            error_log("Error al pausar la evaluación $evaluacion_id: " . $stmt_update->error);
        }
        $stmt_update->close();
        break;

    case 'activar':
        if (strtolower($estado_actual) === 'activa') {
            $response['message'] = 'La evaluación ya está activa.';
            error_log("Error: Intento de activar una evaluación ya activa. Estado actual: $estado_actual");
            break;
        }
        $query_update = "UPDATE evaluaciones SET estado = 'activa' WHERE id = ? AND empresa_id = ? AND usuario_id = ?";
        $stmt_update = $conexion->prepare($query_update);
        $stmt_update->bind_param("iii", $evaluacion_id, $empresa_id, $usuario_id);
        if ($stmt_update->execute()) {
            $response['success'] = true;
            $response['message'] = 'Evaluación activada con éxito.';
            error_log("Evaluación $evaluacion_id activada con éxito.");

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'evaluacion_activada',
                'Evaluación activada',
                "Has activado la evaluación \"$titulo_evaluacion\".",
                'mis_evaluaciones.php'
            );
        } else {
            $response['message'] = 'Error al activar la evaluación: ' . $stmt_update->error;
            error_log("Error al activar la evaluación $evaluacion_id: " . $stmt_update->error);
        }
        $stmt_update->close();
        break;

    default:
        $response['message'] = 'Acción no reconocida.';
        error_log("Error: Acción no reconocida: $accion");
        break;
}

$conexion->close();

error_log("Respuesta enviada: " . json_encode($response));
echo json_encode($response);
?>