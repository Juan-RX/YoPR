<?php
// apple_signup.php - Maneja el registro con Apple Sign-In
// Versión mejorada con mejor validación de tokens Apple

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

// Función para validar token de Apple (básica)
function validarAppleToken($identityToken, $appleId) {
    if (empty($identityToken) || empty($appleId)) {
        return false;
    }
    
    // Validación básica del formato JWT
    $parts = explode('.', $identityToken);
    if (count($parts) !== 3) {
        error_log("Token de Apple no tiene formato JWT válido");
        return false;
    }
    
    try {
        // Decodificar el payload (parte 2 del JWT)
        $payload = json_decode(base64_decode(str_pad(strtr($parts[1], '-_', '+/'), strlen($parts[1]) % 4, '=', STR_PAD_RIGHT)), true);
        
        if (!$payload) {
            error_log("No se pudo decodificar el payload del token de Apple");
            return false;
        }
        
        error_log("Payload del token Apple: " . print_r($payload, true));
        
        // Verificaciones básicas
        if (!isset($payload['sub']) || $payload['sub'] !== $appleId) {
            error_log("Apple ID no coincide. Esperado: $appleId, Recibido: " . ($payload['sub'] ?? 'null'));
            return false;
        }
        
        // Verificar que no haya expirado
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            error_log("Token de Apple ha expirado");
            return false;
        }
        
        // Verificar issuer
        if (!isset($payload['iss']) || $payload['iss'] !== 'https://appleid.apple.com') {
            error_log("Issuer del token no es válido: " . ($payload['iss'] ?? 'null'));
            return false;
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Error validando token de Apple: " . $e->getMessage());
        return false;
    }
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
        error_log("Error JSON en apple_signup: " . json_last_error_msg() . " - Input: " . $rawInput);
        sendJsonResponse(['success' => false, 'message' => 'Datos JSON inválidos'], 400);
    }

    error_log("apple_signup.php - Datos recibidos: " . print_r($input, true));

    $email = filter_var(trim($input['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $appleId = sanitizeInput($input['appleId'] ?? '');
    $identityToken = trim($input['identityToken'] ?? ''); // No sanitizar tokens
    $authorizationCode = trim($input['authorizationCode'] ?? ''); // No sanitizar códigos
    $tipoUsuario = sanitizeInput($input['tipoUsuario'] ?? 'alumno');
    $username = sanitizeInput($input['username'] ?? '');
    $empresa = sanitizeInput($input['empresa'] ?? '');
    $telefono = sanitizeInput($input['telefono'] ?? '');
    $codigoPais = sanitizeInput($input['phonePrefix'] ?? '');

    // Validaciones mejoradas
    if (empty($appleId)) {
        sendJsonResponse(['success' => false, 'message' => 'Apple ID es obligatorio'], 400);
    }
    
    if (empty($identityToken)) {
        sendJsonResponse(['success' => false, 'message' => 'Identity Token es obligatorio'], 400);
    }
    
    if (empty($username)) {
        sendJsonResponse(['success' => false, 'message' => 'Nombre de usuario es obligatorio'], 400);
    }

    // Validar token de Apple
    if (!validarAppleToken($identityToken, $appleId)) {
        error_log("Token de Apple inválido para usuario: $appleId");
        sendJsonResponse(['success' => false, 'message' => 'Token de Apple inválido o expirado'], 400);
    }

    // Si no hay email, usar Apple ID como identificador (casos donde Apple no proporciona email)
    if (empty($email)) {
        $email = $appleId . '@privaterelay.appleid.com'; // Email temporal
        error_log("No se proporcionó email, usando: $email");
    } else if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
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

    // Validar y establecer valores por defecto para teléfono
    if (empty($telefono)) {
        $telefono = '0000000000';
    } elseif (!preg_match('/^\d{10}$/', $telefono)) {
        sendJsonResponse(['success' => false, 'message' => 'El número de teléfono debe tener 10 dígitos'], 400);
    }

    if (empty($codigoPais)) {
        $codigoPais = '+52';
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

    // Buscar usuario existente por email O por Apple ID (guardado en google_id)
    $query_check = "SELECT id, verificado, tipo_usuario, nombre_usuario, nombre_empresa, google_id
                    FROM registro_usuarios 
                    WHERE email = ? OR google_id = ?
                    LIMIT 1";
    $stmt_check = $conexion->prepare($query_check);
    if (!$stmt_check) {
        error_log("Error preparando query_check: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }
    $stmt_check->bind_param("ss", $email, $appleId);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();

    if ($result_check->num_rows > 0) {
        $usuario_existente = $result_check->fetch_assoc();
        
        if ($usuario_existente['verificado'] == 1) {
            $fullName = $usuario_existente['tipo_usuario'] === 'empresa' ? 
                       ($usuario_existente['nombre_empresa'] ?? '') : 
                       ($usuario_existente['nombre_usuario'] ?? '');
            
            $stmt_check->close();
            $conexion->close();
            
            error_log("Usuario Apple ya existe y verificado: " . $usuario_existente['id']);
            
            sendJsonResponse([
                'success' => true,
                'message' => 'Usuario ya registrado y verificado',
                'requiere_verificacion' => false,
                'usuario' => [
                    'id' => (int)$usuario_existente['id'],
                    'email' => $email,
                    'tipo_usuario' => $usuario_existente['tipo_usuario'],
                    'fullName' => $fullName,
                    'ya_registrado' => true,
                    'verificado' => true
                ]
            ]);
        } else {
            error_log("Usuario Apple existe pero no verificado: " . $usuario_existente['id']);
        }
    }
    $stmt_check->close();

    // Verificar/actualizar en registro_temporal
    $query_temp_check = "SELECT id FROM registro_temporal WHERE email = ? OR google_id = ?";
    $stmt_temp_check = $conexion->prepare($query_temp_check);
    if (!$stmt_temp_check) {
        error_log("Error preparando query_temp_check: " . $conexion->error);
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }
    $stmt_temp_check->bind_param("ss", $email, $appleId);
    $stmt_temp_check->execute();
    $result_temp_check = $stmt_temp_check->get_result();
    $temp_id = null;

    if ($result_temp_check->num_rows > 0) {
        $temp_user = $result_temp_check->fetch_assoc();
        $temp_id = $temp_user['id'];
        error_log("Registro temporal existente encontrado: $temp_id");
    }
    $stmt_temp_check->close();

    // Generar códigos de verificación
    $codigo_verificacion = generarCodigoVerificacion(6);
    $token_largo = bin2hex(random_bytes(32));
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+15 minutes')); // Más tiempo para Apple
    
    // Contraseña temporal para usuarios de Apple
    $password_temp = bin2hex(random_bytes(12)); // Contraseña más larga
    $password_hash = password_hash($password_temp, PASSWORD_DEFAULT);

    if ($temp_id) {
        // Actualizar registro temporal existente
        $query_temp = "UPDATE registro_temporal 
                       SET password = ?, nombre_usuario = ?, tipo_usuario = ?, nombre_empresa = ?, 
                           google_id = ?, token_verificacion = ?, fecha_expiracion = ?, telefono = ?, 
                           codigo_pais = ?
                       WHERE id = ?";
        $stmt_temp = $conexion->prepare($query_temp);
        if (!$stmt_temp) {
            error_log("Error preparando query_temp (UPDATE): " . $conexion->error);
            $conexion->close();
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }
        
        $nombre_empresa_temp = ($tipoUsuario === 'empresa') ? $empresa : null;
        $stmt_temp->bind_param("sssssssssi", 
            $password_hash, 
            $username, 
            $tipoUsuario, 
            $nombre_empresa_temp,
            $appleId,
            $codigo_verificacion, 
            $fecha_expiracion, 
            $telefono,
            $codigoPais,
            $temp_id
        );
    } else {
        // Crear nuevo registro temporal
        $query_temp = "INSERT INTO registro_temporal 
                       (email, password, nombre_usuario, tipo_usuario, nombre_empresa, google_id, 
                        token_verificacion, fecha_expiracion, fecha_registro, telefono, codigo_pais) 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)";
        $stmt_temp = $conexion->prepare($query_temp);
        if (!$stmt_temp) {
            error_log("Error preparando query_temp (INSERT): " . $conexion->error);
            $conexion->close();
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }
        
        $nombre_empresa_temp = ($tipoUsuario === 'empresa') ? $empresa : null;
        $stmt_temp->bind_param("ssssssssss", 
            $email, 
            $password_hash, 
            $username, 
            $tipoUsuario, 
            $nombre_empresa_temp,
            $appleId,
            $codigo_verificacion, 
            $fecha_expiracion,
            $telefono,
            $codigoPais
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

    error_log("Registro temporal creado/actualizado con ID: $temp_id");

    // Limpiar tokens de verificación previos
    $conexion->query("DELETE FROM verificacion_cuenta WHERE usuario_id = $temp_id");

    // Insertar nuevo token de verificación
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

    // Enviar correo solo si el email no es el de Apple ID temporal
    $email_sent = false;
    if (!strpos($email, '@privaterelay.appleid.com')) {
        $nombre_mostrar = ($tipoUsuario === 'empresa') ? $empresa : $username;
        $asunto = "Verifica tu cuenta en YoPracticando - Apple Sign-In";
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
                .apple-badge { background: #000; color: white; padding: 8px 16px; border-radius: 20px; font-size: 14px; display: inline-block; margin-bottom: 20px; }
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
                        <div class='apple-badge'>🍎 Registro vía Apple</div>
                        <p>Hola <strong>$nombre_mostrar</strong>, casi terminamos tu registro</p>
                    </div>
                    
                    <div class='code-box'>
                        <p style='color: #374151; font-size: 16px; margin-bottom: 15px;'>Para completar tu registro con Apple, ingresa este código:</p>
                        <div class='code'>$codigo_verificacion</div>
                        <p style='color: #6b7280; font-size: 14px; margin-top: 15px;'>Este código expira en <strong>15 minutos</strong></p>
                    </div>
                    
                    <div class='link-section'>
                        <p style='color: #374151; margin-bottom: 15px;'>O haz clic aquí para verificar automáticamente:</p>
                        <a href='https://yopracticando.com/api/verificar_codigo.php?email=" . urlencode($email) . "&token=" . urlencode($token_largo) . "' class='verify-btn'>
                            Verificar Mi Cuenta
                        </a>
                    </div>
                    
                    <div style='background: #f3f4f6; padding: 15px; border-radius: 8px; margin: 20px 0;'>
                        <p style='color: #374151; font-size: 14px; margin: 0;'>
                            <strong>Nota:</strong> Tu cuenta se creó usando Apple Sign-In. Una vez verificada, podrás acceder usando tu cuenta de Apple.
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
        $email_sent = $emailResult['success'];
        
        if (!$email_sent) {
            error_log("Error enviando email a $email: " . $emailResult['message']);
        }
    } else {
        error_log("Email temporal de Apple, no se envía correo de verificación");
    }

    $conexion->close();

    error_log("Registro Apple completado exitosamente para usuario: $appleId");

    sendJsonResponse([
        'success' => true,
        'message' => 'Registro con Apple iniciado correctamente.',
        'email_sent' => $email_sent,
        'usuario' => [
            'temp_id' => $temp_id,
            'email' => $email,
            'tipo_usuario' => $tipoUsuario,
            'status' => 'temporal',
            'apple_auth' => true,
            'apple_id' => $appleId
        ],
        'requiere_verificacion' => true,
        'debug' => [
            'token_validado' => true,
            'email_original' => $input['email'] ?? 'No proporcionado',
            'email_usado' => $email
        ]
    ]);

} catch (Exception $e) {
    error_log("Error en apple-auth.php: " . $e->getMessage() . " en línea " . $e->getLine());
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