<?php
// Configurar encabezados CORS
$allowedOrigins = [
    'http://localhost:8081', // Desarrollo con Metro Bundler
    'https://exp.host',      // Túnel de Expo (si usas expo start --tunnel)
    // Agrega aquí tu dominio de producción, ej: 'https://yopracticando.com'
];
$origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
if (in_array($origin, $allowedOrigins)) {
    header("Access-Control-Allow-Origin: $origin");
} else {
    header("Access-Control-Allow-Origin: http://localhost:8081"); // Origen por defecto
}
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Max-Age: 86400");

// Establecer Content-Type como JSON
header('Content-Type: application/json');

// Manejar solicitudes preflight (OPTIONS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

// Incluir la biblioteca de Google
require_once 'vendor/autoload.php';
use Google_Client;

// Configurar logging para depuración (opcional, desactiva en producción)
ini_set('log_errors', 1);
ini_set('error_log', '/var/log/php_errors.log'); // Ajusta la ruta según tu servidor

// Configurar conexión a la base de datos (MySQL)
$host = 'localhost';
$usuario = 'u881824383_skopp';
$clave = 'Slpc2901#$';
$bd = 'u881824383_yopracticandoo';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$bd;charset=utf8mb4", $usuario, $clave);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]);
    error_log('Database connection failed: ' . $e->getMessage());
    exit();
}

// Configurar el cliente de Google
$client = new Google_Client();
$client->setClientId('TU_WEB_CLIENT_ID.apps.googleusercontent.com'); // Reemplaza con tu Client ID

// Leer el token del cuerpo de la solicitud
$input = json_decode(file_get_contents('php://input'), true);
$token = isset($input['token']) ? trim($input['token']) : null;

// Validar que se proporcionó un token
if (empty($token)) {
    http_response_code(400);
    echo json_encode(['error' => 'Token is required']);
    error_log('No token provided in request');
    exit();
}

try {
    // Verificar el token de Google
    $payload = $client->verifyIdToken($token);
    if (!$payload) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        error_log('Invalid Google token');
        exit();
    }

    // Extraer datos del usuario del token
    $googleId = $payload['sub'];
    $email = $payload['email'];
    $name = $payload['name'] ?? 'Unknown';
    $givenName = $payload['given_name'] ?? '';
    $familyName = $payload['family_name'] ?? '';

    // Verificar si el usuario existe en la base de datos
    $stmt = $pdo->prepare('SELECT * FROM registro_usuarios WHERE google_id = ? OR email = ?');
    $stmt->execute([$googleId, $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        // Usuario encontrado
        echo json_encode([
            'exists' => true,
            'message' => 'Usuario de Google encontrado.',
            'userData' => [
                'id' => $user['id'],
                'email' => $user['email'],
                'name' => $user['nombre_usuario'],
                'tipo_usuario' => $user['tipo_usuario'] ?? 'alumno',
                'google_id' => $user['google_id'],
                'verificado' => (bool)$user['verificado']
            ]
        ]);
    } else {
        // Registrar nuevo usuario
        $stmt = $pdo->prepare('INSERT INTO registro_usuarios (email, password, codigo_pais, telefono, nombre_usuario, tipo_usuario, nombre_empresa, fecha_registro, verificado, google_id, habilidades) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 0, ?, ?)');
        $stmt->execute([
            $email,
            NULL, // password no proporcionado por Google, se deja NULL
            NULL, // codigo_pais no disponible, se deja NULL
            NULL, // telefono no disponible, se deja NULL
            $name,
            'alumno', // tipo_usuario por defecto
            NULL, // nombre_empresa no disponible, se deja NULL
            $googleId,
            NULL // habilidades no disponibles, se deja NULL
        ]);
        
        // Obtener el ID del usuario recién creado
        $newUserId = $pdo->lastInsertId();
        echo json_encode([
            'exists' => false,
            'message' => 'Usuario de Google registrado exitosamente.',
            'userData' => [
                'id' => $newUserId,
                'email' => $email,
                'name' => $name,
                'tipo_usuario' => 'alumno',
                'google_id' => $googleId,
                'verificado' => false
            ]
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()]);
    error_log('Server error: ' . $e->getMessage());
}
?>