<?php
session_start();
require_once 'functions.php';

// Configurar el encabezado JSON
header('Content-Type: application/json');

// Habilitar el registro de errores, pero no mostrarlos en pantalla
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

// Función para enviar correo de notificación de nuevo mensaje
function enviarCorreoNuevoMensaje($destinatario_email, $nombre_destinatario, $nombre_remitente, $mensaje_preview, $titulo_vacante, $conversacion_id, $dominio_sitio = 'https://tupagina.com') {
    $asunto = "Nuevo mensaje de $nombre_remitente - YoPracticando";
    
    // Crear el enlace directo a la conversación
    $enlace_chat = $dominio_sitio . "/chat.php?conversacion_id=" . $conversacion_id;
    
    // Plantilla HTML del correo
    $mensaje_html = '
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Nuevo Mensaje</title>
    </head>
    <body style="margin: 0; padding: 0; font-family: Arial, sans-serif; background-color: #f0f5ff;">
        <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #f0f5ff; padding: 20px;">
            <tr>
                <td align="center">
                    <table width="600" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);">
                        <!-- Header -->
                        <tr>
                            <td style="background: linear-gradient(135deg, #2563eb, #1d4ed8); padding: 30px 40px; text-align: center;">
                                <h1 style="color: #ffffff; margin: 0; font-size: 28px; font-weight: 600;">
                                    <span style="font-size: 32px;">💬</span> Nuevo Mensaje
                                </h1>
                            </td>
                        </tr>
                        
                        <!-- Content -->
                        <tr>
                            <td style="padding: 40px;">
                                <p style="color: #1f2937; font-size: 16px; line-height: 1.6; margin: 0 0 20px 0;">
                                    Hola <strong>' . htmlspecialchars($nombre_destinatario) . '</strong>,
                                </p>
                                
                                <p style="color: #1f2937; font-size: 16px; line-height: 1.6; margin: 0 0 25px 0;">
                                    Has recibido un nuevo mensaje de <strong style="color: #2563eb;">' . htmlspecialchars($nombre_remitente) . '</strong> relacionado con la vacante:
                                </p>
                                
                                <div style="background-color: #f8fafc; border-left: 4px solid #2563eb; padding: 15px 20px; margin: 0 0 25px 0; border-radius: 6px;">
                                    <p style="color: #2563eb; font-weight: 600; margin: 0 0 10px 0; font-size: 14px;">
                                        📋 VACANTE
                                    </p>
                                    <p style="color: #1f2937; font-size: 16px; margin: 0; font-weight: 500;">
                                        ' . htmlspecialchars($titulo_vacante) . '
                                    </p>
                                </div>
                                
                                <div style="background-color: #e0e7ff; padding: 15px 20px; margin: 0 0 30px 0; border-radius: 8px;">
                                    <p style="color: #4b5563; font-size: 14px; margin: 0 0 5px 0; font-weight: 500;">
                                        Vista previa del mensaje:
                                    </p>
                                    <p style="color: #1f2937; font-size: 15px; margin: 0; font-style: italic;">
                                        "' . htmlspecialchars($mensaje_preview) . '"
                                    </p>
                                </div>
                                
                                <div style="text-align: center; margin: 0 0 25px 0;">
                                    <a href="' . $enlace_chat . '" style="display: inline-block; background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #ffffff; text-decoration: none; padding: 14px 35px; border-radius: 8px; font-weight: 600; font-size: 16px; box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);">
                                        Ver Conversación Completa
                                    </a>
                                </div>
                                
                                <p style="color: #6b7280; font-size: 14px; line-height: 1.5; margin: 0;">
                                    💡 <strong>Tip:</strong> Responder rápido a los mensajes puede aumentar tus posibilidades de éxito.
                                </p>
                            </td>
                        </tr>
                        
                        <!-- Footer -->
                        <tr>
                            <td style="background-color: #f8fafc; padding: 25px 40px; border-top: 1px solid #e5e7eb;">
                                <p style="color: #6b7280; font-size: 13px; line-height: 1.5; margin: 0 0 10px 0; text-align: center;">
                                    Este correo es una notificación automática de YoPracticando.
                                </p>
                                <p style="color: #9ca3af; font-size: 12px; margin: 0; text-align: center;">
                                    Si no deseas recibir notificaciones por correo, puedes ajustar tus preferencias en la configuración de tu cuenta.
                                </p>
                            </td>
                        </tr>
                    </table>
                    
                    <!-- Footer text -->
                    <table width="600" cellpadding="0" cellspacing="0" style="margin-top: 20px;">
                        <tr>
                            <td style="text-align: center; padding: 0 20px;">
                                <p style="color: #9ca3af; font-size: 12px; margin: 0;">
                                    © ' . date('Y') . ' YoPracticando. Todos los derechos reservados.
                                </p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>
    ';
    
    // Versión de texto plano del correo
    $mensaje_texto = "Hola $nombre_destinatario,\n\n";
    $mensaje_texto .= "Has recibido un nuevo mensaje de $nombre_remitente relacionado con la vacante:\n";
    $mensaje_texto .= "$titulo_vacante\n\n";
    $mensaje_texto .= "Vista previa del mensaje:\n";
    $mensaje_texto .= "\"$mensaje_preview\"\n\n";
    $mensaje_texto .= "Para ver la conversación completa y responder, visita:\n";
    $mensaje_texto .= "$enlace_chat\n\n";
    $mensaje_texto .= "Tip: Responder rápido a los mensajes puede aumentar tus posibilidades de éxito.\n\n";
    $mensaje_texto .= "---\n";
    $mensaje_texto .= "Este correo es una notificación automática de YoPracticando.\n";
    $mensaje_texto .= "© " . date('Y') . " YoPracticando. Todos los derechos reservados.";
    
    // Headers del correo
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: multipart/alternative; boundary=\"boundary-" . md5(time()) . "\"\r\n";
    $headers .= "From: YoPracticando <noreply@yopracticando.com>\r\n";
    $headers .= "Reply-To: noreply@yopracticando.com\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
    
    $boundary = "boundary-" . md5(time());
    
    // Construir el mensaje completo
    $mensaje_completo = "--$boundary\r\n";
    $mensaje_completo .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $mensaje_completo .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
    $mensaje_completo .= $mensaje_texto . "\r\n\r\n";
    $mensaje_completo .= "--$boundary\r\n";
    $mensaje_completo .= "Content-Type: text/html; charset=UTF-8\r\n";
    $mensaje_completo .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
    $mensaje_completo .= $mensaje_html . "\r\n\r\n";
    $mensaje_completo .= "--$boundary--";
    
    // Enviar el correo
    $resultado = mail($destinatario_email, $asunto, $mensaje_completo, $headers);
    
    // Registrar si hubo error
    if (!$resultado) {
        error_log("Error al enviar correo a $destinatario_email sobre nuevo mensaje");
    }
    
    return $resultado;
}

try {
    // Verificar que la solicitud sea POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método no permitido');
    }

    // Verificar si el usuario ha iniciado sesión
    if (!isset($_SESSION['usuario_id'])) {
        throw new Exception('No has iniciado sesión');
    }

    // Obtener los datos POST
    if (!isset($_POST['conversacion_id']) || !isset($_POST['mensaje']) || empty(trim($_POST['mensaje']))) {
        throw new Exception('Datos incompletos: Faltan conversacion_id o mensaje');
    }

    $conversacion_id = (int) $_POST['conversacion_id'];
    $mensaje = trim($_POST['mensaje']);
    $usuario_id = (int) $_SESSION['usuario_id'];
    $tipo_usuario = $_SESSION['tipo_usuario'] ?? '';

    if (!in_array($tipo_usuario, ['empresa', 'alumno'])) {
        throw new Exception('Tipo de usuario no válido');
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Verificar que la conversación existe y el usuario tiene acceso a ella
    $id_entidad = 0;
    
    if ($tipo_usuario === 'empresa') {
        // Obtener ID de empresa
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
        $id_entidad = $result->fetch_assoc()['id'];
        $stmt->close();
        
        // Verificar acceso a la conversación
        $query = "SELECT id FROM conversaciones WHERE id = ? AND empresa_id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception('Error al preparar la consulta (verificar conversación): ' . $conexion->error);
        }
        $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    } else {
        // Obtener ID de perfil
        $query = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception('Error al preparar la consulta (obtener perfil): ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario_id);
        if (!$stmt->execute()) {
            throw new Exception('Error al ejecutar la consulta (obtener perfil): ' . $stmt->error);
        }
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
        if (!$stmt) {
            throw new Exception('Error al preparar la consulta (verificar conversación): ' . $conexion->error);
        }
        $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    }
    
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar conversación): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception('No tienes acceso a esta conversación');
    }
    $stmt->close();

    // Insertar el mensaje
    $query = "INSERT INTO mensajes (conversacion_id, remitente_tipo, remitente_id, mensaje) VALUES (?, ?, ?, ?)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (insertar mensaje): ' . $conexion->error);
    }
    $stmt->bind_param("isis", $conversacion_id, $tipo_usuario, $id_entidad, $mensaje);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (insertar mensaje): ' . $stmt->error);
    }
    $mensaje_id = $stmt->insert_id;
    $stmt->close();

    // Actualizar la fecha del último mensaje en la conversación
    $query = "UPDATE conversaciones SET ultimo_mensaje = NOW() WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (actualizar conversación): ' . $conexion->error);
    }
    $stmt->bind_param("i", $conversacion_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (actualizar conversación): ' . $stmt->error);
    }
    $stmt->close();

    // Obtener información para la notificación y correo
    $query = "SELECT c.empresa_id, c.perfil_id, p.usuario_id as alumno_usuario_id, e.usuario_id as empresa_usuario_id, 
              e.nombre_empresa, CONCAT(p.nombre, ' ', p.apellido) as nombre_alumno, v.titulo,
              u_alumno.email as alumno_email, u_empresa.email as empresa_email
              FROM conversaciones c 
              INNER JOIN empresas e ON c.empresa_id = e.id 
              INNER JOIN perfil_infob p ON c.perfil_id = p.id 
              INNER JOIN postulaciones po ON c.postulacion_id = po.id 
              INNER JOIN vacantes v ON po.vacante_id = v.id 
              INNER JOIN registro_usuarios u_alumno ON p.usuario_id = u_alumno.id
              INNER JOIN registro_usuarios u_empresa ON e.usuario_id = u_empresa.id
              WHERE c.id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (obtener info): ' . $conexion->error);
    }
    $stmt->bind_param("i", $conversacion_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (obtener info): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $info = $result->fetch_assoc();
        
        // Determinar destinatario de la notificación y correo
        $destinatario_usuario_id = 0;
        $destinatario_email = '';
        $destinatario_nombre = '';
        $nombre_remitente = '';
        
        if ($tipo_usuario === 'empresa') {
            // La empresa envió el mensaje, notificar al alumno
            $destinatario_usuario_id = $info['alumno_usuario_id'];
            $destinatario_email = $info['alumno_email'];
            $destinatario_nombre = $info['nombre_alumno'];
            $nombre_remitente = $info['nombre_empresa'];
        } else {
            // El alumno envió el mensaje, notificar a la empresa
            $destinatario_usuario_id = $info['empresa_usuario_id'];
            $destinatario_email = $info['empresa_email'];
            $destinatario_nombre = $info['nombre_empresa'];
            $nombre_remitente = $info['nombre_alumno'];
        }
        
        // Crear preview del mensaje (primeros 50 caracteres)
        $mensaje_preview = substr($mensaje, 0, 50) . (strlen($mensaje) > 50 ? '...' : '');
        
        // Crear notificación en la base de datos
        $tipo = 'nuevo_mensaje';
        $titulo = 'Nuevo mensaje';
        $mensaje_notif = "Has recibido un nuevo mensaje de $nombre_remitente";
        $enlace = "chat.php?conversacion_id=$conversacion_id";
        $datos_adicionales = json_encode([
            'conversacion_id' => $conversacion_id,
            'remitente' => $nombre_remitente,
            'mensaje_preview' => $mensaje_preview,
            'vacante_titulo' => $info['titulo']
        ]);
        
        $query_notif = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, datos_adicionales) 
                        VALUES (?, ?, ?, ?, ?, ?)";
        $stmt_notif = $conexion->prepare($query_notif);
        if ($stmt_notif) {
            $stmt_notif->bind_param("isssss", $destinatario_usuario_id, $tipo, $titulo, $mensaje_notif, $enlace, $datos_adicionales);
            $stmt_notif->execute();
            $stmt_notif->close();
        }
        
        // CORRECCIÓN: Enviar correo electrónico al destinatario (tanto a empresas como a alumnos)
        if (!empty($destinatario_email)) {
            // Obtener el dominio del sitio
            $dominio_sitio = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . 
                           "://" . $_SERVER['HTTP_HOST'];
            
            // Enviar el correo
            try {
                enviarCorreoNuevoMensaje(
                    $destinatario_email,
                    $destinatario_nombre,
                    $nombre_remitente,
                    $mensaje_preview,
                    $info['titulo'],
                    $conversacion_id,
                    $dominio_sitio
                );
            } catch (Exception $e) {
                // Log del error pero no fallar la petición
                error_log("Error al enviar correo de notificación: " . $e->getMessage());
            }
        }
    }
    $stmt->close();

    echo json_encode(['success' => true, 'mensaje_id' => $mensaje_id]);

    $conexion->close();
} catch (Exception $e) {
    error_log("Error en enviar_mensaje.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>