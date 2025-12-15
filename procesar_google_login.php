<?php
session_start();
require_once 'functions.php';
require_once 'vendor/autoload.php'; // Asegúrate de que google/apiclient esté instalado

use Google\Client;

// Habilitar la visualización de errores (para desarrollo)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

try {
    // Leer el cuerpo de la solicitud como JSON
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($data['idToken'])) {
        echo json_encode(['success' => false, 'message' => 'Solicitud inválida.']);
        exit;
    }

    $idToken = $data['idToken'];
    $tipo_usuario = $data['tipo_usuario'] ?? 'alumno'; // Se mantendrá por compatibilidad, pero no se usará en la consulta

    // Depuración: Mostrar valores recibidos
    error_log("Recibido: idToken=$idToken, tipo_usuario=$tipo_usuario");

    // Initialize Google Client
    $client = new Client();
    $client->setClientId('106665340772-h87srgaer9ghv0fo60i4i21sej1pi3f3.apps.googleusercontent.com');
    if (!$client) {
        throw new Exception('No se pudo inicializar el cliente de Google.');
    }

    // Verify the ID token
    $payload = $client->verifyIdToken($idToken);
    if (!$payload) {
        echo json_encode(['success' => false, 'message' => 'Token de Google inválido.', 'error_code' => 'token_invalid']);
        exit;
    }

    $email = $payload['email'];
    // $nombre = $payload['name'] ?? 'Usuario Google';

    // Depuración: Mostrar email del payload
    // error_log("Payload email: $email, nombre: $nombre");

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error al conectar a la base de datos');
    }

    // Buscar usuario solo por email
    $stmt = $conexion->prepare("SELECT id, tipo_usuario, nombre FROM registro_usuarios WHERE email = ?");
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta: ' . $conexion->error);
    }
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $usuario = $resultado->fetch_assoc();

    // Depuración: Mostrar resultados de la consulta
    error_log("Consulta SQL: SELECT id, tipo_usuario, nombre, apellido FROM registro_usuarios WHERE email = '$email'");
    error_log("Resultado: " . ($usuario ? json_encode($usuario) : 'null'));

    if (!$usuario) {
        $stmt->close();
        $conexion->close();
        echo json_encode(['success' => false, 'message' => 'Usuario no encontrado.', 'error_code' => 'user_not_found']);
        exit;
    }

    // Iniciar sesión
    $_SESSION['usuario_id'] = $usuario['id'];
    $_SESSION['email'] = $email;
    $_SESSION['tipo_usuario'] = $usuario['tipo_usuario'];
    $_SESSION['nombre'] = $usuario['nombre'];

    // Si es empresa, cargar nombre_empresa
    if ($usuario['tipo_usuario'] == 'empresa') {
        $stmt = $conexion->prepare("SELECT nombre_empresa FROM empresas WHERE usuario_id = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la consulta de empresa: ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario['id']);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if ($resultado->num_rows > 0) {
            $_SESSION['nombre_empresa'] = $resultado->fetch_assoc()['nombre_empresa'];
        } else {
            $_SESSION['nombre_empresa'] = $usuario['nombre'];
        }
        $stmt->close();
    }

    $redirect_url = ($usuario['tipo_usuario'] === 'empresa') ? 'mi-empresa.php' : 'perfil.php';
    $conexion->close();

    echo json_encode([
        'success' => true,
        'redirect_url' => $redirect_url
    ]);
    exit;

} catch (Exception $e) {
    error_log("Error en procesar_google_login.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error al procesar el login con Google: ' . $e->getMessage()]);
    exit;
}
?>