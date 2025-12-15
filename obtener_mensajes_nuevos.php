<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';

// Configurar el encabezado JSON
header('Content-Type: application/json');

// Habilitar el registro de errores
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

// URL base del dominio
define('BASE_URL', 'https://yopracticando.com/');

// Función para registrar mensajes de depuración
function debug_log($message) {
    error_log(date('[Y-m-d H:i:s] ') . $message . PHP_EOL, 3, 'debug_log.txt');
}

try {
    // Verificar que la solicitud sea GET
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        throw new Exception('Método no permitido');
    }

    // Verificar si el usuario ha iniciado sesión
    if (!isset($_SESSION['usuario_id'])) {
        throw new Exception('No has iniciado sesión');
    }

    // Verificar parámetros
    if (!isset($_GET['conversacion_id'])) {
        throw new Exception('Falta el ID de conversación');
    }

    $conversacion_id = (int) $_GET['conversacion_id'];
    $ultimo_mensaje = isset($_GET['ultimo_mensaje']) ? (int) $_GET['ultimo_mensaje'] : 0;
    $usuario_id = (int) $_SESSION['usuario_id'];
    $tipo_usuario = $_SESSION['tipo_usuario'] ?? '';

    debug_log("Procesando solicitud: conversacion_id=$conversacion_id, ultimo_mensaje=$ultimo_mensaje, usuario_id=$usuario_id, tipo_usuario=$tipo_usuario");

    if (!in_array($tipo_usuario, ['empresa', 'alumno'])) {
        throw new Exception('Tipo de usuario no válido');
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Verificar acceso a la conversación y obtener ID de entidad
    $id_entidad = 0;
    
    if ($tipo_usuario === 'empresa') {
        // Obtener ID de empresa
        $query = "SELECT id FROM empresas WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            throw new Exception('Empresa no encontrada para el usuario');
        }
        $id_entidad = $result->fetch_assoc()['id'];
        $stmt->close();
        
        // Verificar acceso a la conversación
        $query = "SELECT id FROM conversaciones WHERE id = ? AND empresa_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    } else {
        // Obtener ID de perfil
        $query = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            throw new Exception('Perfil no encontrado para el usuario');
        }
        $id_entidad = $result->fetch_assoc()['id'];
        $stmt->close();
        
        // Verificar acceso a la conversación
        $query = "SELECT id FROM conversaciones WHERE id = ? AND perfil_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception('No tienes acceso a esta conversación');
    }
    $stmt->close();

    // Obtener información del remitente y destinatario para el correo
    $query = "SELECT empresa_id, perfil_id FROM conversaciones WHERE id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $conversacion_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception('Conversación no encontrada');
    }
    $conversacion = $result->fetch_assoc();
    $stmt->close();
    debug_log("Conversación encontrada: empresa_id={$conversacion['empresa_id']}, perfil_id={$conversacion['perfil_id']}");

    // Consultar mensajes nuevos
    $query = "SELECT m.*, 
              CASE WHEN (m.remitente_tipo = ? AND m.remitente_id = ?) THEN 1 ELSE 0 END as is_sender 
              FROM mensajes m 
              WHERE m.conversacion_id = ? AND m.id > ? 
              ORDER BY m.fecha_envio ASC";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("siii", $tipo_usuario, $id_entidad, $conversacion_id, $ultimo_mensaje);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $mensajes = [];
    while ($row = $result->fetch_assoc()) {
        // Marcar mensajes como leídos si no son del usuario actual
        if ($row['is_sender'] == 0 && $row['leido'] == 0) {
            $query_update = "UPDATE mensajes SET leido = 1 WHERE id = ?";
            $stmt_update = $conexion->prepare($query_update);
            $stmt_update->bind_param("i", $row['id']);
            $stmt_update->execute();
            $stmt_update->close();
            debug_log("Mensaje marcado como leído: id={$row['id']}, fecha_envio={$row['fecha_envio']}, mensaje={$row['mensaje']}");

            // Enviar correo al destinatario
            $recipient_email = '';
            $recipient_name = '';
            $sender_name = '';

            if ($tipo_usuario === 'empresa') {
                // Empresa es el receptor, alumno es el remitente
                $query = "SELECT u.email, u.nombre_usuario AS nombre FROM registro_usuarios u 
                          JOIN perfil_infob p ON u.id = p.usuario_id 
                          WHERE p.id = ?";
                $stmt_email = $conexion->prepare($query);
                $stmt_email->bind_param("i", $conversacion['perfil_id']);
                $stmt_email->execute();
                $result_email = $stmt_email->get_result();
                if ($result_email->num_rows > 0) {
                    $recipient = $result_email->fetch_assoc();
                    $recipient_email = $recipient['email'];
                    $recipient_name = $recipient['nombre'];
                    debug_log("Destinatario (alumno) encontrado: email=$recipient_email, nombre=$recipient_name");
                } else {
                    debug_log("No se encontró email del alumno para perfil_id={$conversacion['perfil_id']}");
                }
                $stmt_email->close();

                // Obtener nombre de la empresa como remitente
                $query = "SELECT nombre_empresa AS nombre FROM empresas WHERE id = ?";
                $stmt_sender = $conexion->prepare($query);
                $stmt_sender->bind_param("i", $id_entidad);
                $stmt_sender->execute();
                $result_sender = $stmt_sender->get_result();
                if ($result_sender->num_rows > 0) {
                    $sender_name = $result_sender->fetch_assoc()['nombre'];
                    debug_log("Remitente (empresa) encontrado: nombre=$sender_name");
                } else {
                    $sender_name = 'Empresa desconocida';
                    debug_log("No se encontró nombre de empresa para id=$id_entidad");
                }
                $stmt_sender->close();
            } else {
                // Alumno es el receptor, empresa es el remitente
                $query = "SELECT u.email, u.nombre_usuario AS nombre FROM registro_usuarios u 
                          JOIN empresas e ON u.id = e.usuario_id 
                          WHERE e.id = ?";
                $stmt_email = $conexion->prepare($query);
                $stmt_email->bind_param("i", $conversacion['empresa_id']);
                $stmt_email->execute();
                $result_email = $stmt_email->get_result();
                if ($result_email->num_rows > 0) {
                    $recipient = $result_email->fetch_assoc();
                    $recipient_email = $recipient['email'];
                    $recipient_name = $recipient['nombre'];
                    debug_log("Destinatario (empresa) encontrado: email=$recipient_email, nombre=$recipient_name");
                } else {
                    debug_log("No se encontró email de empresa para empresa_id={$conversacion['empresa_id']}");
                }
                $stmt_email->close();

                // Obtener nombre del alumno como remitente
                $query = "SELECT nombre FROM perfil_infob WHERE id = ?";
                $stmt_sender = $conexion->prepare($query);
                $stmt_sender->bind_param("i", $id_entidad);
                $stmt_sender->execute();
                $result_sender = $stmt_sender->get_result();
                if ($result_sender->num_rows > 0) {
                    $sender_name = $result_sender->fetch_assoc()['nombre'];
                    debug_log("Remitente (alumno) encontrado: nombre=$sender_name");
                } else {
                    $sender_name = 'Alumno desconocido';
                    debug_log("No se encontró nombre de alumno para id=$id_entidad");
                }
                $stmt_sender->close();
            }

            // Validar email del destinatario y enviar correo
            if ($recipient_email && filter_var($recipient_email, FILTER_VALIDATE_EMAIL)) {
                // Verificar que el mensaje no esté vacío
                $message_content = !empty($row['mensaje']) ? htmlspecialchars($row['mensaje'], ENT_QUOTES, 'UTF-8') : '(Mensaje vacío)';
                $asunto = "Nuevo mensaje en YoPracticando";
                $cuerpo = "<h2>Hola, $recipient_name</h2>
                    <p>Has recibido un nuevo mensaje de $sender_name en YoPracticando:</p>
                    <p><strong>Mensaje:</strong> $message_content</p>
                    <p>Ingresa a la plataforma para responder:</p>
                    <p><a href='" . BASE_URL . "chat.php?conversacion_id=$conversacion_id'>Ver conversación</a></p>
                    <p>Saludos,<br>Equipo de YoPracticando</p>";
                try {
                    debug_log("Intentando enviar correo a $recipient_email con asunto: $asunto, mensaje: $message_content");
                    if (enviarCorreo($recipient_email, $asunto, $cuerpo, true)) {
                        debug_log("Correo enviado exitosamente a $recipient_email");
                    } else {
                        debug_log("Fallo al enviar correo a $recipient_email: función enviarCorreo retornó false");
                    }
                } catch (Exception $e) {
                    debug_log("Error al enviar correo a $recipient_email: " . $e->getMessage());
                }
            } else {
                debug_log("No se envió correo: email del destinatario no válido o no encontrado ($recipient_email)");
            }
        }
        
        // Formatear la fecha
        $fecha = new DateTime($row['fecha_envio']);
        $ahora = new DateTime();
        $intervalo = $fecha->diff($ahora);
        
        if ($intervalo->d == 0) {
            if ($intervalo->h == 0 && $intervalo->i == 0) {
                $hora_formateada = "Ahora";
            } else if ($intervalo->h == 0) {
                $hora_formateada = "Hace " . $intervalo->i . " min";
            } else {
                $hora_formateada = "Hoy " . $fecha->format('H:i');
            }
        } else if ($intervalo->d == 1) {
            $hora_formateada = "Ayer " . $fecha->format('H:i');
        } else {
            $meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
            $mes = (int)$fecha->format('m') - 1;
            $hora_formateada = $fecha->format('d') . ' ' . $meses[$mes] . ' ' . $fecha->format('H:i');
        }
        
        $mensajes[] = [
            'id' => $row['id'],
            'texto' => $row['mensaje'],
            'is_sender' => $row['is_sender'] == 1,
            'hora' => $hora_formateada,
            'fecha' => $row['fecha_envio']
        ];
    }
    $stmt->close();

    debug_log("Mensajes procesados: " . count($mensajes));
    echo json_encode([
        'success' => true,
        'mensajes' => $mensajes
    ]);

    $conexion->close();
} catch (Exception $e) {
    debug_log("Error en obtener_mensajes_nuevos.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>