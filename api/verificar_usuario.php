<?php
// verificar_usuario.php - Verifica si un usuario existe en registro_usuarios

set_error_handler(function ($severity, $message, $file, $line) {
    logError("Error en $file:$line: $message (severity: $severity)");
    sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
});

set_exception_handler(function ($exception) {
    logError("Excepción no capturada: {$exception->getMessage()}");
    sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
});

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

ini_set('display_errors', 1);
error_reporting(E_ALL);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once 'db_functions.php';

function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendJsonResponse(['success' => false, 'message' => 'JSON inválido'], 400);
    }

    $email = trim(strtolower($data['email'] ?? ''));
    $googleId = trim($data['googleId'] ?? '');

    if (empty($email)) {
        sendJsonResponse(['success' => false, 'message' => 'Email requerido'], 400);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['success' => false, 'message' => 'Email inválido'], 400);
    }

    $conexion = conectarDB();
    if (!$conexion) {
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    // Buscar usuario por email
    $query = "SELECT id, email, tipo_usuario, nombre, apellido, nombre_empresa, google_id, verificado 
              FROM registro_usuarios 
              WHERE email = ? LIMIT 1";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuario = $result->fetch_assoc();
    $stmt->close();

    if ($usuario) {
        // Si tiene Google ID vacío, lo vinculamos
        if (empty($usuario['google_id']) && !empty($googleId)) {
            $update = $conexion->prepare("UPDATE registro_usuarios SET google_id = ? WHERE id = ?");
            $update->bind_param("si", $googleId, $usuario['id']);
            $update->execute();
            $update->close();
            $usuario['google_id'] = $googleId;
        }

        $nombreCompleto = $usuario['tipo_usuario'] === 'empresa'
            ? ($usuario['nombre_empresa'] ?? '')
            : trim(($usuario['nombre'] ?? '') . ' ' . ($usuario['apellido'] ?? ''));

        sendJsonResponse([
            'success' => true,
            'exists' => true,
            'message' => 'Usuario encontrado',
            'usuario' => [
                'id' => (int)$usuario['id'],
                'email' => $usuario['email'],
                'tipo_usuario' => $usuario['tipo_usuario'],
                'nombreCompleto' => $nombreCompleto,
                'verified' => (bool)$usuario['verificado'],
                'google_id' => $usuario['google_id'],
                'tabla' => 'registro_usuarios'
            ]
        ]);
    }

    sendJsonResponse(['success' => true, 'exists' => false, 'message' => 'Usuario no encontrado']);
} catch (Exception $e) {
    logError("Error en verificar_usuario: " . $e->getMessage());
    sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor'], 500);
}
?>
