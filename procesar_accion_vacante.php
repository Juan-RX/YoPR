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
$vacante_id = isset($_POST['vacante_id']) ? (int)$_POST['vacante_id'] : 0;
$accion = isset($_POST['accion']) ? trim($_POST['accion']) : '';

error_log("Procesando acción: $accion para vacante_id: $vacante_id, usuario_id: $usuario_id");

if ($vacante_id <= 0 || empty($accion)) {
    $response['message'] = 'Datos inválidos.';
    error_log("Error: Datos inválidos. vacante_id: $vacante_id, accion: $accion");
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
          WHERE v.id = ? AND v.usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    $response['message'] = 'Error al preparar la consulta: ' . $conexion->error;
    error_log("Error al preparar la consulta: " . $conexion->error);
    echo json_encode($response);
    $conexion->close();
    exit;
}

$stmt->bind_param("ii", $vacante_id, $usuario_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $response['message'] = 'Vacante no encontrada o no tienes permiso.';
    error_log("Error: Vacante no encontrada o sin permisos. vacante_id: $vacante_id, usuario_id: $usuario_id");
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

// Procesar la acción
switch ($accion) {
    case 'pausar':
        if (strtolower($estado_actual) !== 'activa') {
            $response['message'] = 'Solo puedes pausar vacantes activas.';
            error_log("Error: Intento de pausar una vacante no activa. Estado actual: $estado_actual");
            break;
        }
        $query = "UPDATE vacantes SET estado = 'pausada' WHERE id = ? AND usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $vacante_id, $usuario_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante pausada con éxito.';
            error_log("Vacante $vacante_id pausada con éxito.");

            // Enviar correo de confirmación
            $asunto = "Vacante pausada: $titulo_vacante";
            $cuerpo = "
                <h2>Hola, $nombre_empresa</h2>
                <p>La vacante <strong>$titulo_vacante</strong> ha sido pausada.</p>
                <p>Detalles:</p>
                <ul>
                    <li><strong>Título:</strong> $titulo_vacante</li>
                    <li><strong>Fecha de publicación:</strong> $fecha_publicacion</li>
                    <li><strong>Fecha de expiración:</strong> $fecha_expiracion</li>
                </ul>
                <p>Puedes reanudarla en cualquier momento desde tu panel de control.</p>
                <p>¡Gracias por utilizar YoPracticando!</p>
            ";
            if (enviarCorreo($email_empresa, $asunto, $cuerpo)) {
                error_log("Correo enviado exitosamente a: $email_empresa para la acción: pausar");
            } else {
                error_log("Error al enviar correo a: $email_empresa para la acción: pausar");
            }

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'vacante_pausada',
                'Vacante pausada',
                "Has pausado la vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );

            // Notificar a los alumnos postulados
            $query_alumnos = "SELECT pi.usuario_id, pi.nombre, pi.email FROM postulaciones p INNER JOIN perfil_infob pi ON p.perfil_id = pi.id WHERE p.vacante_id = ? AND p.estado IN ('pendiente', 'leida', 'aceptada')";
            $stmt_alumnos = $conexion->prepare($query_alumnos);
            $stmt_alumnos->bind_param("i", $vacante_id);
            $stmt_alumnos->execute();
            $result_alumnos = $stmt_alumnos->get_result();
            while ($alumno = $result_alumnos->fetch_assoc()) {
                crearNotificacion(
                    $alumno['usuario_id'],
                    'vacante_pausada',
                    'Vacante pausada',
                    "La vacante '$titulo_vacante' a la que te postulaste ha sido pausada por la empresa.",
                    'mis_solicitudes.php',
                    json_encode(['vacante_id' => $vacante_id, 'vacante_titulo' => $titulo_vacante])
                );
            }
            $stmt_alumnos->close();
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
        $query = "UPDATE vacantes SET estado = 'activa' WHERE id = ? AND usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $vacante_id, $usuario_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante reanudada con éxito.';
            error_log("Vacante $vacante_id reanudada con éxito.");

            // Enviar correo de confirmación
            $asunto = "Vacante reanudada: $titulo_vacante";
            $cuerpo = "
                <h2>Hola, $nombre_empresa</h2>
                <p>La vacante <strong>$titulo_vacante</strong> ha sido reanudada y ahora está activa.</p>
                <p>Detalles:</p>
                <ul>
                    <li><strong>Título:</strong> $titulo_vacante</li>
                    <li><strong>Fecha de publicación:</strong> $fecha_publicacion</li>
                    <li><strong>Fecha de expiración:</strong> $fecha_expiracion</li>
                </ul>
                <p>Puedes gestionarla desde tu panel de control.</p>
                <p>¡Gracias por utilizar YoPracticando!</p>
            ";
            if (enviarCorreo($email_empresa, $asunto, $cuerpo)) {
                error_log("Correo enviado exitosamente a: $email_empresa para la acción: reanudar");
            } else {
                error_log("Error al enviar correo a: $email_empresa para la acción: reanudar");
            }

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'vacante_reanudada',
                'Vacante reanudada',
                "Has reanudado la vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al reanudar la vacante: ' . $stmt->error;
            error_log("Error al reanudar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    case 'renovar':
        // Calcular nueva fecha de expiración (30 días desde hoy)
        $nueva_fecha_expiracion = date('Y-m-d', strtotime('+30 days'));
        
        $query = "UPDATE vacantes SET estado = 'activa', fecha_expiracion = ? WHERE id = ? AND usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("sii", $nueva_fecha_expiracion, $vacante_id, $usuario_id);
        
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante renovada con éxito por 30 días.';
            error_log("Vacante $vacante_id renovada con éxito. Nueva fecha de expiración: $nueva_fecha_expiracion");

            // Enviar correo de confirmación
            $asunto = "Vacante renovada: $titulo_vacante";
            $cuerpo = "
                <h2>Hola, $nombre_empresa</h2>
                <p>La vacante <strong>$titulo_vacante</strong> ha sido renovada exitosamente.</p>
                <p>Detalles:</p>
                <ul>
                    <li><strong>Título:</strong> $titulo_vacante</li>
                    <li><strong>Estado:</strong> Activa</li>
                    <li><strong>Nueva fecha de expiración:</strong> $nueva_fecha_expiracion</li>
                </ul>
                <p>La vacante estará activa por 30 días adicionales.</p>
                <p>¡Gracias por utilizar YoPracticando!</p>
            ";
            if (enviarCorreo($email_empresa, $asunto, $cuerpo)) {
                error_log("Correo enviado exitosamente a: $email_empresa para la acción: renovar");
            } else {
                error_log("Error al enviar correo a: $email_empresa para la acción: renovar");
            }

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'vacante_renovada',
                'Vacante renovada',
                "Has renovado la vacante \"$titulo_vacante\" por 30 días más.",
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
        $query = "UPDATE vacantes SET estado = 'desactivada' WHERE id = ? AND usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $vacante_id, $usuario_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante desactivada con éxito.';
            error_log("Vacante $vacante_id desactivada con éxito.");

            // Enviar correo de confirmación
            $asunto = "Vacante desactivada: $titulo_vacante";
            $cuerpo = "
                <h2>Hola, $nombre_empresa</h2>
                <p>La vacante <strong>$titulo_vacante</strong> ha sido desactivada.</p>
                <p>Detalles:</p>
                <ul>
                    <li><strong>Título:</strong> $titulo_vacante</li>
                    <li><strong>Fecha de publicación:</strong> $fecha_publicacion</li>
                    <li><strong>Fecha de expiración:</strong> $fecha_expiracion</li>
                </ul>
                <p>Puedes activarla nuevamente desde tu panel de control si lo deseas.</p>
                <p>¡Gracias por utilizar YoPracticando!</p>
            ";
            if (enviarCorreo($email_empresa, $asunto, $cuerpo)) {
                error_log("Correo enviado exitosamente a: $email_empresa para la acción: desactivar");
            } else {
                error_log("Error al enviar correo a: $email_empresa para la acción: desactivar");
            }

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'vacante_desactivada',
                'Vacante desactivada',
                "Has desactivado la vacante \"$titulo_vacante\".",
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
        $query = "UPDATE vacantes SET estado = 'activa' WHERE id = ? AND usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $vacante_id, $usuario_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante activada con éxito.';
            error_log("Vacante $vacante_id activada con éxito.");

            // Enviar correo de confirmación
            $asunto = "Vacante activada: $titulo_vacante";
            $cuerpo = "
                <h2>Hola, $nombre_empresa</h2>
                <p>La vacante <strong>$titulo_vacante</strong> ha sido activada y ahora está disponible.</p>
                <p>Detalles:</p>
                <ul>
                    <li><strong>Título:</strong> $titulo_vacante</li>
                    <li><strong>Fecha de publicación:</strong> $fecha_publicacion</li>
                    <li><strong>Fecha de expiración:</strong> $fecha_expiracion</li>
                </ul>
                <p>Puedes gestionarla desde tu panel de control.</p>
                <p>¡Gracias por utilizar YoPracticando!</p>
            ";
            if (enviarCorreo($email_empresa, $asunto, $cuerpo)) {
                error_log("Correo enviado exitosamente a: $email_empresa para la acción: activar");
            } else {
                error_log("Error al enviar correo a: $email_empresa para la acción: activar");
            }

            // Notificación para la empresa
            crearNotificacion(
                $usuario_id,
                'vacante_activada',
                'Vacante activada',
                "Has activado la vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );
        } else {
            $response['message'] = 'Error al activar la vacante: ' . $stmt->error;
            error_log("Error al activar la vacante $vacante_id: " . $stmt->error);
        }
        break;

    case 'eliminar':
        // Gracias a ON DELETE CASCADE, las postulaciones se eliminan automáticamente
        $query = "DELETE FROM vacantes WHERE id = ? AND usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $vacante_id, $usuario_id);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Vacante eliminada con éxito.';
            error_log("Vacante $vacante_id eliminada con éxito.");

            // Enviar correo de confirmación
            $asunto = "Vacante eliminada: $titulo_vacante";
            $cuerpo = "
                <h2>Hola, $nombre_empresa</h2>
                <p>La vacante <strong>$titulo_vacante</strong> ha sido eliminada de tu cuenta.</p>
                <p>Detalles:</p>
                <ul>
                    <li><strong>Título:</strong> $titulo_vacante</li>
                    <li><strong>Fecha de publicación:</strong> $fecha_publicacion</li>
                    <li><strong>Fecha de expiración:</strong> $fecha_expiracion</li>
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
                'vacante_eliminada',
                'Vacante eliminada',
                "Has eliminado la vacante \"$titulo_vacante\".",
                'mis-vacantes.php'
            );

            // Notificar a los alumnos postulados
            $query_alumnos = "SELECT pi.usuario_id, pi.nombre, pi.email FROM postulaciones p INNER JOIN perfil_infob pi ON p.perfil_id = pi.id WHERE p.vacante_id = ? AND p.estado IN ('pendiente', 'leida', 'aceptada')";
            $stmt_alumnos = $conexion->prepare($query_alumnos);
            $stmt_alumnos->bind_param("i", $vacante_id);
            $stmt_alumnos->execute();
            $result_alumnos = $stmt_alumnos->get_result();
            while ($alumno = $result_alumnos->fetch_assoc()) {
                crearNotificacion(
                    $alumno['usuario_id'],
                    'vacante_eliminada',
                    'Vacante eliminada',
                    "La vacante '$titulo_vacante' a la que te postulaste ha sido eliminada por la empresa.",
                    'mis_solicitudes.php',
                    json_encode(['vacante_id' => $vacante_id, 'vacante_titulo' => $titulo_vacante])
                );
            }
            $stmt_alumnos->close();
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