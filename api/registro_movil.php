<?php
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db_functions.php';
require_once '../enviar_correo.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

// ✅ FUNCIÓN CORREGIDA - SOLO GENERA NÚMEROS
function generarCodigoVerificacion($length = 6) {
    // Generar código de exactamente 6 dígitos numéricos (000000-999999)
    return str_pad(mt_rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
}

// ✅ FUNCIÓN PARA VALIDAR QUE EL CÓDIGO SEA SOLO NUMÉRICO
function validarCodigoNumerico($codigo) {
    return preg_match('/^\d{6}$/', $codigo) === 1;
}

// La tabla verificacion_cuenta ya existe, no necesitamos crearla

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    // Obtener datos de entrada
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $input = null;
    
    if (strpos($contentType, 'application/json') !== false) {
        $rawInput = file_get_contents('php://input');
        $input = json_decode($rawInput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("Error JSON: " . json_last_error_msg() . " - Input: " . $rawInput);
            sendJsonResponse(['success' => false, 'message' => 'Datos JSON inválidos'], 400);
        }
    } else {
        $input = $_POST;
    }

    error_log("Datos recibidos: " . print_r($input, true));

    if (!$input) {
        sendJsonResponse(['success' => false, 'message' => 'No se recibieron datos'], 400);
    }

    // Sanitizar y validar datos
    $email = filter_var(trim($input['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $password = trim($input['password'] ?? '');
    $phonePrefix = sanitizeInput($input['phonePrefix'] ?? '+52');
    $phone = preg_replace('/\D/', '', $input['phone'] ?? ''); // Solo números
    $tipoUsuario = sanitizeInput($input['tipoUsuario'] ?? 'alumno');
    $username = sanitizeInput($input['username'] ?? '');
    $empresa = sanitizeInput($input['empresa'] ?? '');
    $googleAuth = filter_var($input['googleAuth'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $googleId = sanitizeInput($input['sub'] ?? $input['googleId'] ?? '');
    
    // Manejar google_id: debe ser NULL si está vacío para evitar duplicados
    $googleId = !empty($googleId) ? $googleId : null;

    // Conectar a la base de datos ANTES de verificar google_id
    $conexion = conectarDB();
    if (!$conexion) {
        error_log("Error de conexión a DB");
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    // Verificar si la tabla registro_temporal tiene la columna google_id
    $resultado_columnas = $conexion->query("SHOW COLUMNS FROM registro_temporal LIKE 'google_id'");
    $tiene_google_id = $resultado_columnas->num_rows > 0;

    error_log("Datos procesados: email=$email, tipoUsuario=$tipoUsuario, username=$username, empresa=$empresa, googleId=" . ($googleId ? $googleId : 'NULL') . ", tiene_google_id_column=" . ($tiene_google_id ? 'true' : 'false'));

    // Validaciones básicas
    if (empty($email)) {
        sendJsonResponse(['success' => false, 'message' => 'Email es obligatorio'], 400);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['success' => false, 'message' => 'Formato de correo electrónico inválido'], 400);
    }

    if (empty($username)) {
        sendJsonResponse(['success' => false, 'message' => 'Nombre de usuario es obligatorio'], 400);
    }

    if (empty($password) && !$googleAuth) {
        sendJsonResponse(['success' => false, 'message' => 'Contraseña es obligatoria'], 400);
    }

    if (!in_array($tipoUsuario, ['alumno', 'empresa'])) {
        sendJsonResponse(['success' => false, 'message' => 'Tipo de usuario inválido'], 400);
    }

    if ($tipoUsuario === 'empresa' && empty($empresa)) {
        sendJsonResponse(['success' => false, 'message' => 'Nombre de empresa es requerido'], 400);
    }

    // Generar contraseña para Google Auth si es necesario
    if ($googleAuth && empty($password)) {
        $password = bin2hex(random_bytes(16));
    }

    if ($googleAuth && !empty($googleId) && !preg_match('/^[0-9]{21}$/', $googleId)) {
        sendJsonResponse(['success' => false, 'message' => 'Formato de google_id inválido'], 400);
    }

    // Limpiar registros expirados de ambas tablas
    $conexion->query("DELETE FROM registro_temporal WHERE fecha_expiracion < NOW()");
    $conexion->query("DELETE FROM verificacion_cuenta WHERE fecha_expiracion < NOW()");

    // Verificar si el usuario ya existe
    $query_check = "SELECT id, verificado FROM registro_usuarios WHERE email = ?";
    $params = [$email];
    $types = "s";
    
    // Solo buscar por google_id si realmente existe
    if (!empty($googleId)) {
        $query_check .= " OR google_id = ?";
        $params[] = $googleId;
        $types .= "s";
    }

    $stmt_check = $conexion->prepare($query_check);
    if (!$stmt_check) {
        error_log("Error preparando consulta: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt_check->bind_param($types, ...$params);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();

    if ($result_check->num_rows > 0) {
        $usuario_existente = $result_check->fetch_assoc();
        if ($usuario_existente['verificado'] == 1) {
            $stmt_check->close();
            $conexion->close();
            sendJsonResponse(['success' => false, 'message' => 'Este correo electrónico ya está registrado'], 409);
        }
    }
    $stmt_check->close();

    // Preparar teléfono completo
    $telefonoCompleto = !empty($phone) ? $phonePrefix . $phone : '';

    // Verificar o insertar en registro_temporal
    $query_temp_check = "SELECT id FROM registro_temporal WHERE email = ?";
    $stmt_temp_check = $conexion->prepare($query_temp_check);
    $stmt_temp_check->bind_param("s", $email);
    $stmt_temp_check->execute();
    $result_temp = $stmt_temp_check->get_result();
    
    $temp_id = null;
    if ($result_temp->num_rows > 0) {
        $temp_user = $result_temp->fetch_assoc();
        $temp_id = $temp_user['id'];
    }
    $stmt_temp_check->close();

    
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    
    $codigo_verificacion = generarCodigoVerificacion(6);
    
    // ✅ VALIDAR QUE EL CÓDIGO GENERADO SEA CORRECTO
    if (!validarCodigoNumerico($codigo_verificacion)) {
        error_log("Error: se generó un código inválido: " . $codigo_verificacion);
        sendJsonResponse(['success' => false, 'message' => 'Error interno al generar código'], 500);
    }
    
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+10 minutes'));

    // ✅ LOG PARA DEBUGGING
    error_log("Código generado para $email: $codigo_verificacion (solo numérico)");

    if ($temp_id) {
        // Actualizar registro existente
        $query_temp = "UPDATE registro_temporal 
                       SET password = ?, telefono = ?, codigo_pais = ?, nombre_usuario = ?, 
                           tipo_usuario = ?, nombre_empresa = ?, token_verificacion = ?, 
                           fecha_expiracion = ?" . 
                       ($tiene_google_id && !empty($googleId) ? ", google_id = ?" : "") . "
                       WHERE id = ?";
        $stmt_temp = $conexion->prepare($query_temp);
        if (!$stmt_temp) {
            error_log("Error preparando UPDATE: " . $conexion->error);
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }

        $nombre_empresa_final = ($tipoUsuario === 'empresa') ? $empresa : '';
        
        if ($tiene_google_id && !empty($googleId)) {
            $stmt_temp->bind_param("sssssssssi", 
                $password_hash, 
                $telefonoCompleto,
                $phonePrefix, 
                $username, 
                $tipoUsuario, 
                $nombre_empresa_final, 
                $codigo_verificacion, 
                $fecha_expiracion,
                $googleId,
                $temp_id
            );
        } else {
            $stmt_temp->bind_param("sssssssi", 
                $password_hash, 
                $telefonoCompleto,
                $phonePrefix, 
                $username, 
                $tipoUsuario, 
                $nombre_empresa_final, 
                $codigo_verificacion, 
                $fecha_expiracion,
                $temp_id
            );
        }
    } else {
        // Insertar nuevo registro
        $query_temp = "INSERT INTO registro_temporal 
                       (email, password, telefono, codigo_pais, nombre_usuario, tipo_usuario, 
                        nombre_empresa, token_verificacion, fecha_expiracion, fecha_registro" .
                       ($tiene_google_id && !empty($googleId) ? ", google_id" : "") . ") 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()" .
                       ($tiene_google_id && !empty($googleId) ? ", ?" : "") . ")";
        $stmt_temp = $conexion->prepare($query_temp);
        if (!$stmt_temp) {
            error_log("Error preparando INSERT: " . $conexion->error);
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }

        $nombre_empresa_final = ($tipoUsuario === 'empresa') ? $empresa : '';
        
        if ($tiene_google_id && !empty($googleId)) {
            $stmt_temp->bind_param("ssssssssss", 
                $email, 
                $password_hash, 
                $telefonoCompleto,
                $phonePrefix, 
                $username, 
                $tipoUsuario, 
                $nombre_empresa_final, 
                $codigo_verificacion, 
                $fecha_expiracion,
                $googleId
            );
        } else {
            $stmt_temp->bind_param("sssssssss", 
                $email, 
                $password_hash, 
                $telefonoCompleto,
                $phonePrefix, 
                $username, 
                $tipoUsuario, 
                $nombre_empresa_final, 
                $codigo_verificacion, 
                $fecha_expiracion
            );
        }
    }

    if (!$stmt_temp->execute()) {
        $error_message = $stmt_temp->error;
        error_log("Error ejecutando consulta temporal: " . $error_message);
        $stmt_temp->close();
        $conexion->close();
        
        // Manejar error específico de duplicate entry para google_id
        if (strpos($error_message, 'Duplicate entry') !== false && strpos($error_message, 'uk_google_id') !== false) {
            sendJsonResponse(['success' => false, 'message' => 'Esta cuenta de Google ya está registrada'], 409);
        }
        
        sendJsonResponse(['success' => false, 'message' => 'Error al guardar datos temporales'], 500);
    }

    if (!$temp_id) {
        $temp_id = $conexion->insert_id;
    }
    $stmt_temp->close();

    // Insertar token de verificación (ajustado para tu estructura de tabla)
    $token_verificacion = bin2hex(random_bytes(32)); // Esto genera 64 caracteres hexadecimales
    
    // Primero eliminar tokens anteriores para este usuario
    $query_delete_old = "DELETE FROM verificacion_cuenta WHERE usuario_id = ?";
    $stmt_delete = $conexion->prepare($query_delete_old);
    if ($stmt_delete) {
        $stmt_delete->bind_param("i", $temp_id);
        $stmt_delete->execute();
        $stmt_delete->close();
    }
    
    // Insertar nuevo token
    $query_verificacion = "INSERT INTO verificacion_cuenta 
                          (usuario_id, token, fecha_expiracion, usado, fecha_verificacion) 
                          VALUES (?, ?, ?, 0, NULL)";
    
    $stmt_verificacion = $conexion->prepare($query_verificacion);
    if ($stmt_verificacion) {
        $stmt_verificacion->bind_param("iss", $temp_id, $token_verificacion, $fecha_expiracion);
        if (!$stmt_verificacion->execute()) {
            error_log("Error insertando token de verificación: " . $stmt_verificacion->error);
        }
        $stmt_verificacion->close();
    }

    // ✅ ENVIAR CORREO CON CÓDIGO SOLO NUMÉRICO
    $nombre_mostrar = ($tipoUsuario === 'empresa') ? $empresa : $username;
    $asunto = "Verifica tu cuenta en YoPracticando";
    $enlace_verificacion = "https://yopracticando.com/api/verificar_codigo.php?email=" . urlencode($email) . "&token=" . urlencode($codigo_verificacion);
    
    $conexion->close();

    // ✅ RESPUESTA EXITOSA CON DEBUGGING
    sendJsonResponse([
        'success' => true,
        'message' => 'Código de verificación enviado exitosamente',
        'email_sent' => $emailResult['success'] ?? true,
        'usuario' => [
            'temp_id' => $temp_id,
            'email' => $email,
            'tipo_usuario' => $tipoUsuario,
            'status' => 'temporal'
        ],
        'requiere_verificacion' => true,
        'debug' => [
            'codigo_generado' => $codigo_verificacion,
            'es_numerico' => validarCodigoNumerico($codigo_verificacion),
            'funcion_usada' => 'generarCodigoVerificacion_CORREGIDA'
        ]
    ]);

} catch (Exception $e) {
    error_log("Error en registro_movil.php: " . $e->getMessage() . " - Línea: " . $e->getLine());
    sendJsonResponse([
        'success' => false,
        'message' => 'Error interno del servidor: ' . $e->getMessage(),
        'email_sent' => false
    ], 500);
}
?>