<?php
// google_signup.php - Maneja el registro con Google Sign-In

// Configurar manejador de errores global para capturar errores fatales
set_error_handler(function ($severity, $message, $file, $line) {
    error_log("Error en $file:$line: $message (severity: $severity)");
    sendJsonResponse([
        'success' => false,
        'message' => 'Error interno del servidor: ' . $message
    ], 500);
});

// Configurar manejador de excepciones no capturadas
set_exception_handler(function ($exception) {
    error_log("Excepción no capturada en {$exception->getFile()}:{$exception->getLine()}: {$exception->getMessage()}");
    sendJsonResponse([
        'success' => false,
        'message' => 'Error interno del servidor: ' . $exception->getMessage()
    ], 500);
});

// Configurar cabeceras para respuestas JSON y CORS
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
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

    try {
        $conexion = new mysqli($host, $usuario, $clave, $bd);
        $conexion->set_charset("utf8mb4");
        $conexion->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

        if ($conexion->connect_error) {
            error_log("Error de conexión MySQL: " . $conexion->connect_error);
            sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
        }

        return $conexion;
    } catch (Exception $e) {
        error_log("Excepción en conexión a BD: " . $e->getMessage());
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }
}

// Función para sanitizar entradas
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

// Función para generar código de verificación
function generarCodigoVerificacion($length = 6) {
    return str_pad(mt_rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
}

// Incluir función para enviar correo
require_once '../enviar_correo.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("Error JSON en google_signup: " . json_last_error_msg() . " - Input: " . $rawInput);
        sendJsonResponse(['success' => false, 'message' => 'Datos JSON inválidos'], 400);
    }

    error_log("google_signup.php - Datos recibidos: " . print_r($input, true));

    $email = filter_var(trim($input['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $googleId = sanitizeInput($input['googleId'] ?? '');
    $googleToken = sanitizeInput($input['googleToken'] ?? '');
    $tipoUsuario = sanitizeInput($input['tipoUsuario'] ?? 'alumno');
    $username = sanitizeInput($input['username'] ?? '');
    $empresa = sanitizeInput($input['empresa'] ?? '');
    $telefono = sanitizeInput($input['telefono'] ?? '');
    $codigoPais = sanitizeInput($input['phonePrefix'] ?? ''); // Nuevo campo para compatibilidad

    // Validaciones
    if (empty($email) || empty($googleId) || empty($username)) {
        sendJsonResponse(['success' => false, 'message' => 'Email, googleId y username son obligatorios'], 400);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['success' => false, 'message' => 'El formato del email no es válido'], 400);
    }

    // Bloquear correos con dominio .ru
    if (preg_match('/\.ru$/i', $email)) {
        sendJsonResponse(['success' => false, 'message' => 'Los correos con dominio .ru no están permitidos'], 400);
    }

    if (!in_array($tipoUsuario, ['alumno', 'empresa'])) {
        sendJsonResponse(['success' => false, 'message' => 'Tipo de usuario inválido'], 400);
    }

    if ($tipoUsuario === 'empresa' && empty($empresa)) {
        sendJsonResponse(['success' => false, 'message' => 'Nombre de empresa es requerido'], 400);
    }

    // Validar teléfono y código de país
    if (empty($telefono)) {
        $telefono = '0000000000'; // Valor predeterminado
    } elseif (!preg_match('/^\d{10}$/', $telefono)) {
        sendJsonResponse(['success' => false, 'message' => 'El número de teléfono debe tener 10 dígitos'], 400);
    }

    if (empty($codigoPais)) {
        $codigoPais = '+52'; // Valor predeterminado (ajústalo según tu caso)
    } elseif (!preg_match('/^\+\d{1,3}$/', $codigoPais)) {
        sendJsonResponse(['success' => false, 'message' => 'El código de país debe ser un prefijo válido (ej. +52)'], 400);
    }

    $conexion = conectarDB();
    if (!$conexion) {
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    // Limpiar registros expirados
    $conexion->query("DELETE FROM registro_temporal WHERE fecha_expiracion < NOW()");
    $conexion->query("DELETE FROM verificacion_cuenta WHERE fecha_expiracion < NOW()");

    // Verificar si ya existe en registro_usuarios
    $query_check = "SELECT id, verificado, tipo_usuario, nombre, nombre_empresa 
                    FROM registro_usuarios 
                    WHERE email = ? OR google_id = ? 
                    LIMIT 1";
    $stmt_check = $conexion->prepare($query_check);
    if (!$stmt_check) {
        error_log("Error preparando query_check: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }
    $stmt_check->bind_param("ss", $email, $googleId);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();

    if ($result_check->num_rows > 0) {
        $usuario_existente = $result_check->fetch_assoc();
        if ($usuario_existente['verificado'] == 1) {
            $fullName = $usuario_existente['tipo_usuario'] === 'empresa' ? 
                       ($usuario_existente['nombre_empresa'] ?? '') : 
                       ($usuario_existente['nombre'] ?? '');
            
            $stmt_check->close();
            $conexion->close();
            
            sendJsonResponse([
                'success' => true,
                'message' => 'Usuario ya registrado',
                'requiere_verificacion' => false,
                'usuario' => [
                    'id' => (int)$usuario_existente['id'],
                    'email' => $email,
                    'tipo_usuario' => $usuario_existente['tipo_usuario'],
                    'fullName' => $fullName,
                    'ya_registrado' => true
                ]
            ]);
        }
    }
    $stmt_check->close();

    // Verificar/actualizar en registro_temporal
    $query_temp_check = "SELECT id FROM registro_temporal WHERE email = ?";
    $stmt_temp_check = $conexion->prepare($query_temp_check);
    if (!$stmt_temp_check) {
        error_log("Error preparando query_temp_check: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }
    $stmt_temp_check->bind_param("s", $email);
    $stmt_temp_check->execute();
    $result_temp_check = $stmt_temp_check->get_result();
    $temp_id = null;

    if ($result_temp_check->num_rows > 0) {
        $temp_user = $result_temp_check->fetch_assoc();
        $temp_id = $temp_user['id'];
    }
    $stmt_temp_check->close();

    // Generar códigos de verificación
    $codigo_verificacion = generarCodigoVerificacion(6);
    $token_largo = bin2hex(random_bytes(32));
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));
    
    // Contraseña temporal para usuarios de Google
    $password_temp = bin2hex(random_bytes(8));
    $password_hash = password_hash($password_temp, PASSWORD_DEFAULT);

    if ($temp_id) {
        $query_temp = "UPDATE registro_temporal 
                       SET password = ?, nombre = ?, tipo_usuario = ?, nombre_empresa = ?, 
                           google_id = ?, token_verificacion = ?, fecha_expiracion = ?, telefono = ?
                       WHERE id = ?";
        $stmt_temp = $conexion->prepare($query_temp);
        if (!$stmt_temp) {
            error_log("Error preparando query_temp (UPDATE): " . $conexion->error);
            $conexion->close();
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }
        
        $nombre_empresa_temp = ($tipoUsuario === 'empresa') ? $empresa : null;
        $stmt_temp->bind_param("sssssssis", 
            $password_hash, 
            $username, 
            $tipoUsuario, 
            $nombre_empresa_temp,
            $googleId,
            $codigo_verificacion, 
            $fecha_expiracion, 
            $telefono,
            $temp_id
        );
    } else {
        $query_temp = "INSERT INTO registro_temporal 
                       (email, password, nombre, tipo_usuario, nombre_empresa, google_id, 
                        token_verificacion, fecha_expiracion, fecha_registro, telefono) 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
        $stmt_temp = $conexion->prepare($query_temp);
        if (!$stmt_temp) {
            error_log("Error preparando query_temp (INSERT): " . $conexion->error);
            $conexion->close();
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }
        
        $nombre_empresa_temp = ($tipoUsuario === 'empresa') ? $empresa : null;
        $stmt_temp->bind_param("sssssssss", 
            $email, 
            $password_hash, 
            $username, 
            $tipoUsuario, 
            $nombre_empresa_temp,
            $googleId,
            $codigo_verificacion, 
            $fecha_expiracion,
            $telefono
        );
    }

    if (!$stmt_temp->execute()) {
        error_log("Error ejecutando operación registro_temporal: " . $stmt_temp->error);
        $stmt_temp->close();
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error al crear registro temporal: ' . $stmt_temp->error], 500);
    }

    if (!$temp_id) {
        $temp_id = $conexion->insert_id;
    }
    $stmt_temp->close();

    // Insertar en verificacion_cuenta
    $query_verificacion = "INSERT INTO verificacion_cuenta 
                          (usuario_id, token, fecha_expiracion, usado) 
                          VALUES (?, ?, ?, 0)";
    $stmt_verificacion = $conexion->prepare($query_verificacion);
    if (!$stmt_verificacion) {
        error_log("Error preparando query_verificacion: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }
    $stmt_verificacion->bind_param("iss", $temp_id, $token_largo, $fecha_expiracion);
    
    if (!$stmt_verificacion->execute()) {
        error_log("Error ejecutando inserción verificacion_cuenta: " . $stmt_verificacion->error);
        $stmt_verificacion->close();
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error al insertar token de verificación: ' . $stmt_verificacion->error], 500);
    }
    $stmt_verificacion->close();

    // Enviar correo
    $nombre_mostrar = ($tipoUsuario === 'empresa') ? $empresa : $username;
    $asunto = "Verifica tu cuenta en YoPracticando - Google Sign-In";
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
            .google-badge { background: #4285f4; color: white; padding: 8px 16px; border-radius: 20px; font-size: 14px; display: inline-block; margin-bottom: 20px; }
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
                    <h1>¡Bienvenido a YoPracticando!</h1>
                    <div class='google-badge'>📧 Registro vía Google</div>
                    <p>Hola <strong>$nombre_mostrar</strong>, casi terminamos tu registro</p>
                </div>
                
                <div class='code-box'>
                    <p style='color: #374151; font-size: 16px; margin-bottom: 15px;'>Para completar tu registro con Google, ingresa este código:</p>
                    <div class='code'>$codigo_verificacion</div>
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
                        <strong>Nota:</strong> Tu cuenta se creó usando Google Sign-In. Una vez verificada, podrás acceder usando tu cuenta de Google.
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
    }

    $conexion->close();

    sendJsonResponse([
        'success' => true,
        'message' => 'Registro con Google iniciado. Código de verificación enviado.',
        'email_sent' => $emailResult['success'],
        'usuario' => [
            'temp_id' => $temp_id,
            'email' => $email,
            'tipo_usuario' => $tipoUsuario,
            'status' => 'temporal',
            'google_auth' => true
        ],
        'requiere_verificacion' => true
    ]);

} catch (Exception $e) {
    error_log("Error en google_signup.php: " . $e->getMessage() . " en línea " . $e->getLine());
    sendJsonResponse([
        'success' => false,
        'message' => 'Error interno del servidor: ' . $e->getMessage(),
        'email_sent' => false
    ], 500);
}

// Restaurar manejadores por defecto
restore_error_handler();
restore_exception_handler();
?>