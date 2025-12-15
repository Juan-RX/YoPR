<?php
error_log("DEBUG VerificarCodigoAPI RAW_BODY: " . file_get_contents('php://input'));
error_log("DEBUG VerificarCodigoAPI _POST: " . print_r($_POST, true));
error_log("DEBUG VerificarCodigoAPI _GET: " . print_r($_GET, true));

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *'); // ajustar en producción
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

require_once 'db_functions.php';

function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim((string)$input)));
}

function validarCodigoNumerico($codigo) {
    return preg_match('/^\d{6}$/', $codigo) === 1;
}

try {
    // Logs iniciales para depuración
    $rawBody = file_get_contents('php://input');
    error_log("DEBUG RAW_BODY: " . $rawBody);
    error_log("DEBUG _POST: " . print_r($_POST, true));
    error_log("DEBUG _GET: " . print_r($_GET, true));
    error_log("DEBUG HEADERS: " . print_r(function_exists('getallheaders') ? getallheaders() : [], true));

    // Preflight CORS
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit();
    }

    // Aceptar solo POST o GET
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
        sendJsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    // Parseo tolerante de la entrada
    $input = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? ''));

        if (strpos($contentType, 'application/json') !== false) {
            $decoded = json_decode($rawBody, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $input = $decoded;
            } else {
                // intento fallback a form-urlencoded desde raw
                parse_str($rawBody, $parsed);
                if (!empty($parsed)) {
                    $input = $parsed;
                } elseif (!empty($_POST)) {
                    $input = $_POST;
                } else {
                    // dejar input vacío y manejaremos más abajo
                    $input = [];
                }
            }
        } elseif (strpos($contentType, 'application/x-www-form-urlencoded') !== false || strpos($contentType, 'multipart/form-data') !== false) {
            // form-data o urlencoded
            $input = !empty($_POST) ? $_POST : (function() use ($rawBody) { parse_str($rawBody, $p); return $p; })();
        } else {
            // fallback general: intentar JSON -> parse_str -> $_POST -> $_GET
            $decoded = json_decode($rawBody, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $input = $decoded;
            } else {
                parse_str($rawBody, $parsed);
                if (!empty($parsed)) {
                    $input = $parsed;
                } elseif (!empty($_POST)) {
                    $input = $_POST;
                } else {
                    $input = $_GET;
                }
            }
        }
    } else {
        // GET
        $input = $_GET;
    }

    error_log("DEBUG parsed input: " . json_encode($input, JSON_UNESCAPED_UNICODE));

    // Aceptar varios nombres para email (compatibilidad)
    $emailCandidates = [
        $input['email'] ?? null,
        $input['user_email'] ?? null,
        $input['emailAddress'] ?? null,
        $input['correo'] ?? null,
    ];
    $email = '';
    foreach ($emailCandidates as $e) {
        if (isset($e) && $e !== '') { $email = (string)$e; break; }
    }
    $email = sanitizeInput($email);

    // Aceptar varios nombres para el token/código
    $codigoCandidates = [
        $input['codigo'] ?? null,
        $input['token'] ?? null,
        $input['code'] ?? null,
        $input['token_verificacion'] ?? null,
        $input['codigo_verificacion'] ?? null,
    ];
    $codigo_raw = '';
    foreach ($codigoCandidates as $c) {
        if (isset($c) && $c !== '') { $codigo_raw = (string)$c; break; }
    }
    $codigo = sanitizeInput($codigo_raw);

    error_log("DEBUG email after sanitize: [$email], codigo after sanitize: [$codigo]");

    // Validaciones básicas
    if (empty($email) || empty($codigo)) {
        sendJsonResponse(['success' => false, 'message' => 'Email y código son obligatorios'], 400);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['success' => false, 'message' => 'Formato de email inválido'], 400);
    }

    if (!validarCodigoNumerico($codigo)) {
        sendJsonResponse(['success' => false, 'message' => 'El código debe ser de 6 dígitos numéricos'], 400);
    }

    // Conectar DB
    $conexion = conectarDB();
    if (!$conexion) {
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    // Buscar en registro_temporal
    $query = "SELECT id, nombre_usuario, tipo_usuario, nombre_empresa, password, telefono, codigo_pais, google_id 
              FROM registro_temporal 
              WHERE email = ? AND token_verificacion = ? AND fecha_expiracion > NOW()";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando consulta registro_temporal: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt->bind_param("ss", $email, $codigo);
    $stmt->execute();
    $result = $stmt->get_result();
    $temp_user = $result->fetch_assoc();
    $stmt->close();

    if (!$temp_user) {
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Código de verificación inválido o expirado'], 400);
    }

    error_log("Código recibido para verificación: $codigo (válido: sí)");

    // Verificar si el usuario ya existe en registro_usuarios
    $query = "SELECT id FROM registro_usuarios WHERE email = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando consulta registro_usuarios: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuario = $result->fetch_assoc();
    $stmt->close();

    $usuario_final_id = null;
    if ($usuario) {
        $usuario_final_id = $usuario['id'];
        // Actualizar datos en registro_usuarios
        $query = "UPDATE registro_usuarios 
                  SET password = ?, codigo_pais = ?, telefono = ?, nombre_usuario = ?, tipo_usuario = ?, nombre_empresa = ?, verificado = 1, fecha_verificacion = NOW(), google_id = ?
                  WHERE id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            error_log("Error preparando actualización registro_usuarios: " . $conexion->error);
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }

        $stmt->bind_param("sssssssi", 
            $temp_user['password'], 
            $temp_user['codigo_pais'], 
            $temp_user['telefono'], 
            $temp_user['nombre_usuario'], 
            $temp_user['tipo_usuario'], 
            $temp_user['nombre_empresa'], 
            $temp_user['google_id'], 
            $usuario_final_id
        );
    } else {
        // Insertar en registro_usuarios
        $query = "INSERT INTO registro_usuarios 
                  (email, password, codigo_pais, telefono, nombre_usuario, tipo_usuario, nombre_empresa, verificado, google_id, fecha_verificacion) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            error_log("Error preparando inserción registro_usuarios: " . $conexion->error);
            sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
        }

        $stmt->bind_param("ssssssss", 
            $email, 
            $temp_user['password'], 
            $temp_user['codigo_pais'], 
            $temp_user['telefono'], 
            $temp_user['nombre_usuario'], 
            $temp_user['tipo_usuario'], 
            $temp_user['nombre_empresa'], 
            $temp_user['google_id']
        );
    }

    if (!$stmt->execute()) {
        error_log("Error ejecutando operación registro_usuarios: " . $stmt->error);
        $stmt->close();
        $conexion->close();
        sendJsonResponse(['success' => false, 'message' => 'Error al actualizar usuario: ' . $stmt->error], 500);
    }

    if (!$usuario_final_id) {
        $usuario_final_id = $conexion->insert_id;
    }
    $stmt->close();

    // Marcar token como usado
    $query = "UPDATE verificacion_cuenta SET usado = 1 WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando actualización verificacion_cuenta: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt->bind_param("i", $temp_user['id']);
    $stmt->execute();
    $stmt->close();

    // Eliminar registro temporal
    $query = "DELETE FROM registro_temporal WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error preparando eliminación registro_temporal: " . $conexion->error);
        sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
    }

    $stmt->bind_param("i", $temp_user['id']);
    $stmt->execute();
    $stmt->close();

    $conexion->close();

    sendJsonResponse([
        'success' => true,
        'message' => 'Usuario verificado exitosamente',
        'usuario' => [
            'id' => $usuario_final_id,
            'email' => $email,
            'nombre_usuario' => $temp_user['nombre_usuario'],
            'tipo_usuario' => $temp_user['tipo_usuario'],
            'nombre_empresa' => $temp_user['nombre_empresa'],
            'fecha_verificacion' => date('Y-m-d H:i:s'),
            'status' => 'verificado'
        ]
    ]);

} catch (Exception $e) {
    error_log("Error en VerificarCodigoAPI.php: " . $e->getMessage() . " en línea " . $e->getLine());
    sendJsonResponse([
        'success' => false,
        'message' => 'Error interno del servidor'
    ], 500);
}
?>
