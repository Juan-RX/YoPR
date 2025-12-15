<?php
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *'); // Cambiar a dominios específicos en producción
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

require_once 'db_functions.php';
require_once '../enviar_correo.php';

function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// FUNCIÓN CORREGIDA - SOLO GENERA NÚMEROS
function generarCodigoVerificacion($length = 6) {
    // Generar código de exactamente 6 dígitos numéricos (000000-999999)
    return str_pad(mt_rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
}

// FUNCIÓN ADICIONAL PARA VALIDAR QUE EL CÓDIGO SEA SOLO NUMÉRICO
function validarCodigoNumerico($codigo) {
    return preg_match('/^\d{6}$/', $codigo) === 1;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("Error JSON: " . json_last_error_msg() . " - Input: " . $rawInput);
        sendJsonResponse(['success' => false, 'message' => 'Datos JSON inválidos'], 400);
    }

    $email = sanitizeInput($input['email'] ?? '');
    $temp_id = (int)($input['temp_id'] ?? 0);

    if (empty($email) || empty($temp_id)) {
        sendJsonResponse(['success' => false, 'message' => 'Email y temp_id son obligatorios'], 400);
    }

    if (!validateEmail($email)) {
        sendJsonResponse(['success' => false, 'message' => 'El formato del email no es válido'], 400);
    }

    $conexion = conectarDB();
    if (!$conexion) {
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    // Verificar que el registro temporal existe
    $query = "SELECT nombre_usuario, tipo_usuario, nombre_empresa FROM registro_temporal WHERE id = ? AND email = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando consulta registro_temporal: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt->bind_param("is", $temp_id, $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $temp_user = $result->fetch_assoc();
    $stmt->close();

    if (!$temp_user) {
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Registro temporal no encontrado'], 404);
    }

    // Generar código SOLO NUMÉRICO de 6 dígitos
    $codigo_verificacion = generarCodigoVerificacion(6);
    
    // VALIDAR que el código generado sea correcto
    if (!validarCodigoNumerico($codigo_verificacion)) {
        error_log("Error: se generó un código inválido: " . $codigo_verificacion);
        sendJsonResponse(['success' => false, 'message' => 'Error interno al generar código'], 500);
    }
    
    $token_largo = bin2hex(random_bytes(32));
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));

    // Log para debugging
    error_log("Código generado para $email: $codigo_verificacion (solo numérico)");

    // Actualizar token_verificacion en registro_temporal
    $query = "UPDATE registro_temporal SET token_verificacion = ?, fecha_expiracion = ? WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando actualización registro_temporal: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt->bind_param("ssi", $codigo_verificacion, $fecha_expiracion, $temp_id);
    $stmt->execute();
    $stmt->close();

    // Insertar en verificacion_cuenta
    $query = "INSERT INTO verificacion_cuenta (usuario_id, token, fecha_expiracion, usado) VALUES (?, ?, ?, 0)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando inserción verificacion_cuenta: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }
    
    $stmt->bind_param("iss", $temp_id, $token_largo, $fecha_expiracion);
    if (!$stmt->execute()) {
        error_log("Error ejecutando inserción verificacion_cuenta: " . $stmt->error);
        sendJsonResponse(['success' => false, 'message' => 'Error al crear token de verificación'], 500);
    }
    $stmt->close();

    // Preparar correo
    $nombre_mostrar = ($temp_user['tipo_usuario'] === 'empresa' && !empty($temp_user['nombre_empresa'])) ? $temp_user['nombre_empresa'] : $temp_user['nombre_usuario'];
    $asunto = "Verifica tu cuenta en YoPracticando";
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
            .code { background: #2563eb; color: white; padding: 15px 25px; border-radius: 8px; font-size: 24px; font-weight: bold; letter-spacing: 3px; display: inline-block; font-family: 'Courier New', monospace; }
            .link-section { text-align: center; margin: 25px 0; }
            .verify-btn { background: #2563eb; color: white; padding: 12px 25px; text-decoration: none; border-radius: 8px; font-weight: 600; display: inline-block; }
            .footer { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e7eb; color: #6b7280; font-size: 14px; }
            .notice { background: #fef3c7; border-left: 4px solid #f59e0b; padding: 15px; margin: 20px 0; }
            .notice p { margin: 0; color: #92400e; font-size: 14px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='content'>
                <div class='header'>
                    <h1>¡Bienvenido a YoPracticando!</h1>
                    <p>Hola <strong>$nombre_mostrar</strong>, verifica tu cuenta</p>
                </div>
                
                <div class='code-box'>
                    <p style='color: #374151; font-size: 16px; margin-bottom: 15px;'>Tu código de verificación es:</p>
                    <div class='code'>$codigo_verificacion</div>
                    <p style='color: #6b7280; font-size: 14px; margin-top: 15px;'>Este código expira en <strong>5 minutos</strong></p>
                </div>
                
                <div class='notice'>
                    <p><strong>Importante:</strong> Ingresa exactamente estos 6 números en la aplicación.</p>
                </div>
                
                <div class='link-section'>
                    <p style='color: #374151; margin-bottom: 15px;'>O haz clic aquí para verificar automáticamente:</p>
                    <a href='https://yopracticando.com/api/verificar_codigo.php?email=" . urlencode($email) . "&token=" . urlencode($codigo_verificacion) . "' class='verify-btn'>
                        Verificar Mi Cuenta
                    </a>
                </div>
                
                <div style='background: #f3f4f6; padding: 15px; border-radius: 8px; margin: 20px 0;'>
                    <p style='color: #374151; font-size: 14px; margin: 0;'>
                        <strong>Nota de seguridad:</strong> Solo ingresa números del 0-9. Si recibes un código con letras, por favor solicita uno nuevo.
                    </p>
                </div>
                
                <div class='footer'>
                    <p style='margin: 0;'>
                        Saludos,<br>
                        <strong style='color: #2563eb;'>Equipo de YoPracticando</strong>
                    </p>
                    <p style='margin: 10px 0 0 0; font-size: 12px;'>
                        © " . date('Y') . " YoPracticando. Todos los derechos reservados.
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
            'success' => false,
            'message' => 'Error al enviar correo de verificación',
            'email_sent' => false
        ], 500);
    }

    $conexion->close();

    sendJsonResponse([
        'success' => true,
        'message' => 'Código de verificación enviado exitosamente',
        'email_sent' => true,
        'usuario' => [
            'temp_id' => $temp_id,
            'email' => $email,
            'tipo_usuario' => $temp_user['tipo_usuario']
        ],
        'debug' => [
            'codigo_generado' => $codigo_verificacion,
            'es_numerico' => validarCodigoNumerico($codigo_verificacion)
        ]
    ]);

} catch (Exception $e) {
    error_log("Error en enviar_verificacion.php: " . $e->getMessage() . " en línea " . $e->getLine());
    sendJsonResponse([
        'success' => false,
        'message' => 'Error interno del servidor',
        'email_sent' => false
    ], 500);
}
?>