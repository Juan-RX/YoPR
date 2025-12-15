<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';
require_once 'vendor/autoload.php';

use Google\Client;

// Desactivar visualización de errores en el HTML
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

header('Content-Type: application/json; charset=UTF-8');

try {
    // Leer el cuerpo de la solicitud como JSON
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($data['idToken'])) {
        throw new Exception('Solicitud inválida: método no permitido o falta idToken.');
    }

    $idToken = $data['idToken'];
    $tipo_usuario = $data['tipo_usuario'] ?? 'alumno';
    $nombre_empresa = ($tipo_usuario === 'empresa' && isset($data['nombre_empresa'])) 
        ? htmlspecialchars($data['nombre_empresa'], ENT_QUOTES, 'UTF-8') 
        : '';

    // Inicializar el cliente de Google
    $client = new Client();
    $client->setClientId('106665340772-h87srgaer9ghv0fo60i4i21sej1pi3f3.apps.googleusercontent.com');
    if (!$client) {
        throw new Exception('No se pudo inicializar el cliente de Google.');
    }

    // Verificar el ID token
    try {
        $payload = $client->verifyIdToken($idToken);
        if (!$payload) {
            throw new Exception('Token de Google inválido: no se pudo verificar el ID token.');
        }
    } catch (Exception $e) {
        throw new Exception('Error al verificar el token de Google: ' . $e->getMessage());
    }

    // Extraer información del usuario
    $email = $payload['email'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Correo electrónico inválido.');
    }
    $nombre = $payload['name'] ?? 'Usuario Google';
    if ($tipo_usuario === 'empresa' && !empty($nombre_empresa)) {
        $nombre = $nombre_empresa;
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error al conectar a la base de datos: ' . mysqli_connect_error());
    }

    // Verificar si el correo ya existe en registro_usuarios o registro_temporal
    $stmt = $conexion->prepare("SELECT id FROM registro_usuarios WHERE email = ? UNION SELECT id FROM registro_temporal WHERE email = ?");
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar email): ' . $conexion->error);
    }
    $stmt->bind_param("ss", $email, $email);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar email): ' . $stmt->error);
    }
    $resultado = $stmt->get_result();

    if ($resultado->num_rows > 0) {
        $stmt->close();
        $conexion->close();
        echo json_encode(['success' => false, 'message' => 'El correo electrónico ya está registrado.', 'error_code' => 'user_exists']);
        exit;
    }
    $stmt->close();

    // Generar un teléfono ficticio
    $telefono = '+520000000000'; // Placeholder

    // Generar una contraseña aleatoria
    $password_hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    // Generar token de verificación
    $token_verificacion = generarCodigoVerificacion(6);
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));

    // Insertar en la tabla temporal
    $stmt = $conexion->prepare("INSERT INTO registro_temporal (email, password, telefono, nombre, tipo_usuario, nombre_empresa, token_verificacion, fecha_expiracion) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        throw new Exception('Error al preparar la inserción (registro_temporal): ' . $conexion->error);
    }
    $stmt->bind_param("ssssssss", $email, $password_hash, $telefono, $nombre, $tipo_usuario, $nombre_empresa, $token_verificacion, $fecha_expiracion);
    if (!$stmt->execute()) {
        throw new Exception('Error al insertar en registro_temporal: ' . $stmt->error);
    }

    $temp_id = $conexion->insert_id;
    $stmt->close();

    // Enviar correo de verificación
    $asunto = "Verifica tu cuenta en YoPracticando";
    $cuerpo = "<h2>Hola, " . ($tipo_usuario === 'empresa' ? $nombre_empresa : $nombre) . "</h2>
        <p>¡Gracias por registrarte en YoPracticando!</p>
        <p>Para activar tu cuenta, ingresa el siguiente código en la página de verificación:</p>
        <p><strong>Código de verificación:</strong> $token_verificacion</p>
        <p>O haz clic en el siguiente enlace:</p>
        <p><a href='https://yopracticando.com/verificar_codigo.php?email=" . urlencode($email) . "&token=$token_verificacion'>Verificar cuenta</a></p>
        <p>Este código expirará en 5 minutos.</p>
        <p>Saludos,<br>Equipo de YoPracticando</p>";
    if (!enviarCorreo($email, $asunto, $cuerpo)) {
        error_log("No se pudo enviar el correo de verificación al usuario $email (Temp ID: $temp_id) - Detalle: " . (function_exists('error_get_last') ? print_r(error_get_last(), true) : 'Sin detalles adicionales'));
        $stmt = $conexion->prepare("DELETE FROM registro_temporal WHERE id = ?");
        $stmt->bind_param("i", $temp_id);
        $stmt->execute();
        $stmt->close();
        throw new Exception('No se pudo enviar el correo de verificación. Verifica la configuración SMTP.');
    }

    $conexion->close();

    echo json_encode([
        'success' => true,
        'redirect_url' => 'verificar_codigo.php?email=' . urlencode($email)
    ]);
    exit;

} catch (Exception $e) {
    error_log("Error en procesar_google_register.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error al procesar el registro con Google: ' . $e->getMessage()]);
    exit;
}
?>