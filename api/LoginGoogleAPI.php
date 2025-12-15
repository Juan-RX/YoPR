<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

// Desactivar visualización de errores para evitar que rompan el JSON
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

// Manejar solicitudes OPTIONS (preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../functions.php';
require_once '../vendor/autoload.php';

use Google\Client;

try {
    // Solo permitir POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método no permitido');
    }

    // Obtener datos JSON
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        throw new Exception('Datos JSON inválidos');
    }

    // Validar campos requeridos
    $idToken = isset($input['token']) ? trim($input['token']) : '';
    $email = isset($input['email']) ? trim($input['email']) : '';

    if (empty($idToken)) {
        throw new Exception('Token de Google es requerido');
    }

    if (empty($email)) {
        throw new Exception('Email es requerido');
    }

    // Validar formato del email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Formato de email inválido');
    }

    // Inicializar cliente de Google
    $client = new Client();
    $client->setClientId('106665340772-h87srgaer9ghv0fo60i4i21sej1pi3f3.apps.googleusercontent.com');
    
    // Verificar el ID token
    $payload = $client->verifyIdToken($idToken);
    if (!$payload) {
        throw new Exception('Token de Google inválido');
    }

    // Verificar que el email del token coincida con el enviado
    $tokenEmail = $payload['email'];
    if ($tokenEmail !== $email) {
        throw new Exception('El email del token no coincide con el email proporcionado');
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Buscar usuario por email y que esté verificado
    $query = "SELECT id, email, nombre, tipo_usuario, verificado FROM registro_usuarios WHERE email = ? AND verificado = 1";
    $stmt = $conexion->prepare($query);
    
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta');
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $stmt->close();
        $conexion->close();
        
        // Usuario no encontrado o no verificado
        echo json_encode([
            'success' => false,
            'message' => 'Usuario no encontrado con Google ID. Por favor regístrate primero.',
            'error_code' => 'USER_NOT_FOUND'
        ]);
        exit;
    }

    // Usuario encontrado y verificado
    $usuario = $result->fetch_assoc();
    $stmt->close();

    // Si es empresa, obtener el nombre de la empresa
    $nombre_empresa = null;
    if ($usuario['tipo_usuario'] === 'empresa') {
        $query_empresa = "SELECT nombre_empresa FROM empresas WHERE usuario_id = ?";
        $stmt_empresa = $conexion->prepare($query_empresa);
        if ($stmt_empresa) {
            $stmt_empresa->bind_param("i", $usuario['id']);
            $stmt_empresa->execute();
            $result_empresa = $stmt_empresa->get_result();
            if ($result_empresa->num_rows > 0) {
                $empresa_data = $result_empresa->fetch_assoc();
                $nombre_empresa = $empresa_data['nombre_empresa'];
            }
            $stmt_empresa->close();
        }
    }

    $conexion->close();

    // Respuesta exitosa
    echo json_encode([
        'success' => true,
        'message' => 'Login con Google exitoso',
        'usuario' => [
            'id' => (string)$usuario['id'],
            'uid' => (string)$usuario['id'], // Para compatibilidad con el código React
            'email' => $usuario['email'],
            'nombre' => $usuario['nombre'],
            'tipo_usuario' => $usuario['tipo_usuario'],
            'nombre_empresa' => $nombre_empresa,
            'verificado' => true,
            'auth_method' => 'google'
        ]
    ]);

} catch (Exception $e) {
    error_log("Error en LoginGoogleAPI.php: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'error_code' => 'LOGIN_FAILED'
    ]);
}
?>