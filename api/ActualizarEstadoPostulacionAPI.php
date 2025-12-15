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
require_once '../enviar_correo.php';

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
    
    if (!isset($input['postulacion_id']) || !isset($input['estado']) || !isset($input['usuario_id'])) {
        throw new Exception('Datos incompletos: Faltan postulacion_id, estado o usuario_id');
    }

    $postulacion_id = (int) $input['postulacion_id'];
    $nuevo_estado = trim($input['estado']);
    $usuario_id = (int) $input['usuario_id'];

    // Validar el estado y mapearlo a los valores del ENUM
    $estados_validos = ['Leído', 'Aceptado', 'Rechazado', 'Entrevista'];
    if (!in_array($nuevo_estado, $estados_validos)) {
        throw new Exception('Estado no válido: ' . $nuevo_estado);
    }

    // Mapear los valores de $nuevo_estado a los valores del ENUM
    $estado_para_db = '';
    switch ($nuevo_estado) {
        case 'Leído':
            $estado_para_db = 'leida';
            break;
        case 'Aceptado':
            $estado_para_db = 'aceptada';
            break;
        case 'Rechazado':
            $estado_para_db = 'rechazada';
            break;
        case 'Entrevista':
            $estado_para_db = 'entrevista';
            break;
        default:
            throw new Exception('Estado no mapeado: ' . $nuevo_estado);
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

    // Verificar que la postulación existe y pertenece a una vacante de la empresa del usuario
    $query = "SELECT p.perfil_id, p.vacante_id, p.estado, v.titulo, v.usuario_id, e.nombre_empresa, pi.email, pi.nombre
    FROM postulaciones p
    INNER JOIN vacantes v ON p.vacante_id = v.id
    INNER JOIN empresas e ON v.empresa_id = e.id
    INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
    WHERE p.id = ? AND v.empresa_id = ?";

    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar postulación): ' . $conexion->error);
    }
    $stmt->bind_param("ii", $postulacion_id, $empresa_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar postulación): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception('La postulación no existe o no tienes permiso para modificarla');
    }

    $postulacion = $result->fetch_assoc();
    $alumno_email = $postulacion['email'];
    $alumno_nombre = $postulacion['nombre'];
    $vacante_titulo = $postulacion['titulo'];
    $nombre_empresa = $postulacion['nombre_empresa'];
    $estado_actual = $postulacion['estado'];
    $perfil_id = $postulacion['perfil_id'];
    $vacante_id = $postulacion['vacante_id'];
    $stmt->close();

    // Actualizar el estado de la postulación
    $query = "UPDATE postulaciones SET estado = ? WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la actualización: ' . $conexion->error);
    }
    $stmt->bind_param("si", $estado_para_db, $postulacion_id);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new Exception('Error al ejecutar la actualización: ' . $error);
    }

    $affected_rows = $stmt->affected_rows;
    $stmt->close();

    // Crear notificación para el alumno
    $query_notif = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, datos_adicionales) 
                    VALUES (?, ?, ?, ?, ?, ?)";
    $stmt_notif = $conexion->prepare($query_notif);
    
    if ($stmt_notif) {
        // Obtener el ID de usuario del alumno desde perfil_infob
        $query_alumno = "SELECT usuario_id FROM perfil_infob WHERE id = ?";
        $stmt_alumno = $conexion->prepare($query_alumno);
        if ($stmt_alumno) {
            $stmt_alumno->bind_param("i", $perfil_id);
            $stmt_alumno->execute();
            $result_alumno = $stmt_alumno->get_result();
            if ($result_alumno->num_rows > 0) {
                $usuario_alumno = $result_alumno->fetch_assoc()['usuario_id'];
                $stmt_alumno->close();
                
                $tipo = 'estado_postulacion';
                $titulo = '';
                $mensaje = '';
                $enlace = 'mis_solicitudes.php';
                $datos_adicionales = json_encode([
                    'vacante_id' => $vacante_id,
                    'estado' => $nuevo_estado,
                    'vacante_titulo' => $vacante_titulo,
                    'nombre_empresa' => $nombre_empresa
                ]);
                
                // Definir título y mensaje según el estado
                switch ($nuevo_estado) {
                    case 'Leído':
                        $titulo = 'Postulación vista';
                        $mensaje = "Tu postulación para '$vacante_titulo' en $nombre_empresa ha sido vista.";
                        break;
                    case 'Aceptado':
                        $titulo = '¡Felicidades! Postulación aceptada';
                        $mensaje = "Tu postulación para '$vacante_titulo' en $nombre_empresa ha sido aceptada.";
                        break;
                    case 'Rechazado':
                        $titulo = 'Postulación no seleccionada';
                        $mensaje = "Tu postulación para '$vacante_titulo' en $nombre_empresa no ha sido seleccionada.";
                        break;
                    case 'Entrevista':
                        $titulo = 'Invitación a Entrevista';
                        $mensaje = "Has sido invitado a una entrevista para '$vacante_titulo' en $nombre_empresa.";
                        break;
                }
                
                $stmt_notif->bind_param("isssss", $usuario_alumno, $tipo, $titulo, $mensaje, $enlace, $datos_adicionales);
                $stmt_notif->execute();
                $stmt_notif->close();
            }
        }
    }

    // Enviar correo al estudiante según el estado
    $asunto = '';
    $cuerpo = '';
    switch ($nuevo_estado) {
        case 'Leído':
            $asunto = "Tu postulación para $vacante_titulo ha sido vista";
            $cuerpo = "<h2>Hola, $alumno_nombre</h2>
                       <p>Queremos informarte que tu postulación para la vacante <strong>$vacante_titulo</strong> en <strong>$nombre_empresa</strong> ha sido vista por la empresa.</p>
                       <p>Te notificaremos pronto sobre el estado de tu solicitud.</p>
                       <p>¡Gracias por usar YoPracticando!</p>
                       <p>Saludos,<br>Equipo de YoPracticando</p>";
            break;

        case 'Aceptado':
            $asunto = "¡Felicidades! Has sido aceptado para $vacante_titulo";
            $cuerpo = "<h2>Hola, $alumno_nombre</h2>
                       <p>¡Felicidades! Nos complace informarte que has sido <strong>aceptado</strong> para la vacante <strong>$vacante_titulo</strong> en <strong>$nombre_empresa</strong>.</p>
                       <p>Por favor, ponte en contacto con la empresa para los siguientes pasos.</p>
                       <p>¡Gracias por usar YoPracticando!</p>
                       <p>Saludos,<br>Equipo de YoPracticando</p>";
            break;

        case 'Rechazado':
            $asunto = "Actualización sobre tu postulación para $vacante_titulo";
            $cuerpo = "<h2>Hola, $alumno_nombre</h2>
                       <p>Lamentamos informarte que no has sido seleccionado para la vacante <strong>$vacante_titulo</strong> en <strong>$nombre_empresa</strong>.</p>
                       <p>Te animamos a seguir explorando otras oportunidades en nuestra plataforma.</p>
                       <p>¡Gracias por usar YoPracticando!</p>
                       <p>Saludos,<br>Equipo de YoPracticando</p>";
            break;
            
        case 'Entrevista':
            $asunto = "Invitación a Entrevista para $vacante_titulo";
            $cuerpo = "<h2>Hola, $alumno_nombre</h2>
                       <p>Nos complace informarte que has sido seleccionado para una <strong>entrevista</strong> para la vacante <strong>$vacante_titulo</strong> en <strong>$nombre_empresa</strong>.</p>
                       <p>La empresa se pondrá en contacto contigo para coordinar los detalles de la entrevista.</p>
                       <p>¡Gracias por usar YoPracticando!</p>
                       <p>Saludos,<br>Equipo de YoPracticando</p>";
            break;
    }

    // Enviar el correo al estudiante
    if (!enviarCorreo($alumno_email, $asunto, $cuerpo)) {
        error_log("No se pudo enviar el correo al estudiante $alumno_email para la postulación $postulacion_id (Estado: $nuevo_estado)");
    } else {
        error_log("Correo enviado exitosamente a $alumno_email para la postulación $postulacion_id (Estado: $nuevo_estado)");
    }

    // Respuesta exitosa
    $response = [
        'success' => true, 
        'message' => 'Estado actualizado correctamente',
        'nuevo_estado' => $nuevo_estado
    ];

    // Si es entrevista, incluir datos para navegación
    if ($nuevo_estado === 'Entrevista') {
        $response['redirect_to_chat'] = true;
        $response['perfil_id'] = $perfil_id;
        $response['postulacion_id'] = $postulacion_id;
    }

    echo json_encode($response);

    $conexion->close();
} catch (Exception $e) {
    error_log("Error en ActualizarEstadoPostulacionAPI.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>