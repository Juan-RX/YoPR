<?php
// reenviar_codigo.php - Reenvía el código de verificación para Google Sign-In

// Configurar manejador de errores global para capturar errores fatales
set_error_handler(function ($severity, $message, $file, $line) {
    error_log("Error en $file:$line: $message (severity: $severity)");
    sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor: ' . $message], 500);
});

// Configurar manejador de excepciones no capturadas
set_exception_handler(function ($exception) {
    error_log("Excepción no capturada en {$exception->getFile()}:{$exception->getLine()}: {$exception->getMessage()}");
    sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor: ' . $exception->getMessage()], 500);
});

// Configurar cabeceras para respuestas JSON y CORS
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Habilitar errores para depuración (cambiar a 0 en producción)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Manejar solicitud OPTIONS (para CORS preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Función para enviar respuestas JSON
function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Función para conectar a la base de datos
function conectarDB() {
    $host = "localhost";
    $usuario = "u881824383_skopp";
    $clave = "Slpc2901#$";
    $bd = "u881824383_yopracticandoo";

    $conexion = new mysqli($host, $usuario, $clave, $bd);
    $conexion->set_charset("utf8mb4");
    $conexion->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

    if ($conexion->connect_error) {
        error_log("Error de conexión MySQL: " . $conexion->connect_error);
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    return $conexion;
}

// Función para sanitizar entradas
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

// Función para generar código de verificación (igual a google_signup.php)
function generarCodigoVerificacion($length = 6) {
    return str_pad(mt_rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
}

// Incluir función para enviar correo (asumiendo que está en ../enviar_correo.php)
require_once '../enviar_correo.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        sendJsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    $email = sanitizeInput($_GET['email'] ?? '');
    
    if (empty($email)) {
        sendJsonResponse(['success' => false, 'message' => 'Email es requerido'], 400);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['success' => false, 'message' => 'Formato de email inválido'], 400);
    }

    $conexion = conectarDB();
    if (!$conexion) {
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    // Verificar si el email existe en registro_temporal
    $query = "SELECT id, nombre_usuario, tipo_usuario, nombre_empresa FROM registro_temporal WHERE email = ? AND fecha_expiracion > NOW() LIMIT 1";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando consulta: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $registro = $result->fetch_assoc();
    $stmt->close();

    if (!$registro) {
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'No se encontró un registro pendiente para este email'], 400);
    }

    $temp_id = $registro['id'];
    $nombre_mostrar = ($registro['tipo_usuario'] === 'empresa' && !empty($registro['nombre_empresa'])) ? $registro['nombre_empresa'] : $registro['nombre_usuario'];

    // Generar nuevo código de verificación
    $nuevo_codigo = generarCodigoVerificacion(6);
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));

    // Actualizar registro_temporal
    $query_update = "UPDATE registro_temporal SET token_verificacion = ?, fecha_expiracion = ? WHERE id = ?";
    $stmt_update = $conexion->prepare($query_update);
    if (!$stmt_update) {
        error_log("Error preparando actualización: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt_update->bind_param("ssi", $nuevo_codigo, $fecha_expiracion, $temp_id);
    if (!$stmt_update->execute()) {
        error_log("Error ejecutando actualización: " . $stmt_update->error);
        $stmt_update->close();
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error al actualizar el código de verificación'], 500);
    }
    $stmt_update->close();

    // Obtener token largo de verificacion_cuenta
    $query_token = "SELECT token FROM verificacion_cuenta WHERE usuario_id = ? AND usado = 0 AND fecha_expiracion > NOW()";
    $stmt_token = $conexion->prepare($query_token);
    if (!$stmt_token) {
        error_log("Error preparando consulta de token: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt_token->bind_param("i", $temp_id);
    $stmt_token->execute();
    $result_token = $stmt_token->get_result();
    $token_data = $result_token->fetch_assoc();
    $stmt_token->close();

    if (!$token_data) {
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'No se encontró un token válido para este registro'], 400);
    }

    $token_largo = $token_data['token'];

    // Enviar correo con el nuevo código (estilo google_signup.php)
    $asunto = "Nuevo código de verificación - YoPracticando";
    $cuerpo = "
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; }
            .container { max-width: 600px; margin: 0 auto; background: #f9fafb; padding: 20px; }
            .content { background: white; border-radius: 12px; padding: 30px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); }
            .header { text-align: center; margin-bottom: 30px; }
            .header h1 { color: #2563eb; font-size: 28px; margin: 0; }
            .header p { color: #6b7280; font-size: 16px; margin: 10px 0; }
            .code-box { background: #f0f9ff; border: 2px solid #2563eb; border-radius: 8px; padding: 20px; text-align: center; margin: 20px 0; }
            .code { background: #2563eb; color: white; padding: 15px 25px; border-radius: 8px; font-size: 24px; font-weight: bold; letter-spacing: 3px; display: inline-block; }
            .link-section { text-align: center; margin: 25px 0; }
            .verify-btn { background: #2563eb; color: white; padding: 12px 25px; text-decoration: none; border-radius: 8px; font-weight: 600; display: inline-block; }
            .footer { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e7eb; color: #6b7280; font-size: 14px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='content'>
                <div class='header'>
                    <h1>¡Nuevo código de verificación!</h1>
                    <p>Hola <strong>$nombre_mostrar</strong>, hemos reenviado tu código</p>
                </div>
                
                <div class='code-box'>
                    <p style='color: #374151; font-size: 16px; margin-bottom: 15px;'>Tu nuevo código de verificación es:</p>
                    <div class='code'>$nuevo_codigo</div>
                    <p style='color: #6b7280; font-size: 14px; margin-top: 15px;'>Este código expira en <strong>5 minutos</strong></p>
                </div>
                
                <div class='link-section'>
                    <p style='color: #374151; margin-bottom: 15px;'>O haz clic aquí para verificar automáticamente:</p>
                    <a href='https://yopracticando.com/api/verificar_codigo.php?email=" . urlencode($email) . "&token=" . urlencode($token_largo) . "' class='verify-btn'>
                        Verificar Mi Cuenta
                    </a>
                </div>
                
                <div style='background: #f3f4f6; padding: 15px; border-radius: 8px; margin: 20px 0;'>
                    <p style='color: #374151; font-size: 14px; margin: 0;'>
                        <strong>Nota:</strong> Tu código anterior ha sido invalidado por seguridad.
                    </p>
                </div>
                
                <div class='footer'>
                    <p style='margin: 0;'>
                        Saludos,<br>
                        <strong style='color: #2563eb;'>Equipo de YoPracticando</strong>
                    </p>
                </div>
            </div>
        </div>
    </body>
    </html>";

    $emailResult = enviarCorreo($email, $asunto, $cuerpo, true);
    if (!$emailResult['success']) {
        error_log("Error enviando email a $email: " . $emailResult['message']);
        sendJsonResponse([
            'success' => true,
            'message' => 'Código generado. Reintenta el envío si no recibes el correo',
            'email_sent' => false,
            'email' => $email
        ]);
    }

    $conexion->close();
    sendJsonResponse([
        'success' => true,
        'message' => 'Nuevo código de verificación enviado',
        'email_sent' => true,
        'email' => $email
    ]);

} catch (Exception $e) {
    error_log("Error en reenviar_codigo.php: " . $e->getMessage() . " en línea " . $e->getLine());
    sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor: ' . $e->getMessage()], 500);
}

// Restaurar manejadores por defecto
restore_error_handler();
restore_exception_handler();
?>