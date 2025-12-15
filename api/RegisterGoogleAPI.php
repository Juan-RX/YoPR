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
require_once '../enviar_correo.php';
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
    $tipo_usuario = isset($input['tipoUsuario']) ? trim($input['tipoUsuario']) : 'alumno';
    $nombre_usuario = isset($input['nombre']) ? trim($input['nombre']) : '';
    $nombre_empresa = isset($input['empresa']) ? trim($input['empresa']) : '';
    $telefono = isset($input['phone']) ? trim($input['phone']) : '';
    $phonePrefix = isset($input['phonePrefix']) ? trim($input['phonePrefix']) : '+52';

    // Validaciones básicas
    if (empty($idToken)) {
        throw new Exception('Token de Google es requerido');
    }

    if (empty($email)) {
        throw new Exception('Email es requerido');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Formato de email inválido');
    }

    if (!in_array($tipo_usuario, ['alumno', 'empresa'])) {
        throw new Exception('Tipo de usuario inválido');
    }

    if ($tipo_usuario === 'empresa' && empty($nombre_empresa)) {
        throw new Exception('Nombre de empresa es requerido para usuarios tipo empresa');
    }

    if ($tipo_usuario === 'alumno' && empty($nombre_usuario)) {
        throw new Exception('Nombre de usuario es requerido para usuarios tipo alumno');
    }

    // Procesar teléfono
    $telefono_completo = $phonePrefix . $telefono;
    if (empty($telefono)) {
        $telefono_completo = '+520000000000'; // Placeholder para Google Auth
    }

    // Inicializar cliente de Google
    $client = new Client();
    $client->setClientId('106665340772-h87srgaer9ghv0fo60i4i21sej1pi3f3.apps.googleusercontent.com');
    
    // Verificar el ID token
    $payload = $client->verifyIdToken($idToken);
    if (!$payload) {
        throw new Exception('Token de Google inválido');
    }

    // Verificar que el email del token coincida
    $tokenEmail = $payload['email'];
    if ($tokenEmail !== $email) {
        throw new Exception('El email del token no coincide con el email proporcionado');
    }

    // Usar el nombre de Google si no se proporciona otro
    if (empty($nombre_usuario) && $tipo_usuario === 'alumno') {
        $nombre_usuario = $payload['name'] ?? 'Usuario Google';
    }
    if (empty($nombre_empresa) && $tipo_usuario === 'empresa') {
        $nombre_empresa = $payload['name'] ?? 'Empresa Google';
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Verificar si el usuario ya existe
    $query_check = "SELECT id, verificado, tipo_usuario FROM registro_usuarios WHERE email = ?";
    $stmt_check = $conexion->prepare($query_check);
    if (!$stmt_check) {
        throw new Exception('Error al verificar usuario existente');
    }

    $stmt_check->bind_param("s", $email);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();

    if ($result_check->num_rows > 0) {
        $usuario_existente = $result_check->fetch_assoc();
        $stmt_check->close();
        
        if ($usuario_existente['verificado'] == 1) {
            // Usuario ya existe y está verificado - hacer login
            $conexion->close();
            echo json_encode([
                'success' => true,
                'message' => 'Usuario ya registrado. Iniciando sesión...',
                'requiere_verificacion' => false,
                'usuario' => [
                    'id' => (string)$usuario_existente['id'],
                    'uid' => (string)$usuario_existente['id'],
                    'email' => $email,
                    'tipo_usuario' => $usuario_existente['tipo_usuario'],
                    'ya_registrado' => true,
                    'verificado' => true
                ]
            ]);
            exit;
        } else {
            // Usuario existe pero no verificado - reenviar verificación
            $conexion->close();
            echo json_encode([
                'success' => false,
                'message' => 'Este usuario ya existe pero no está verificado. Por favor verifica tu cuenta.',
                'error_code' => 'USER_EXISTS_NOT_VERIFIED'
            ]);
            exit;
        }
    }
    $stmt_check->close();

    // Verificar si existe en registro_temporal
    $query_temp_check = "SELECT id FROM registro_temporal WHERE email = ?";
    $stmt_temp_check = $conexion->prepare($query_temp_check);
    if ($stmt_temp_check) {
        $stmt_temp_check->bind_param("s", $email);
        $stmt_temp_check->execute();
        $result_temp_check = $stmt_temp_check->get_result();
        
        if ($result_temp_check->num_rows > 0) {
            // Eliminar registro temporal previo
            $stmt_temp_check->close();
            $query_delete_temp = "DELETE FROM registro_temporal WHERE email = ?";
            $stmt_delete_temp = $conexion->prepare($query_delete_temp);
            if ($stmt_delete_temp) {
                $stmt_delete_temp->bind_param("s", $email);
                $stmt_delete_temp->execute();
                $stmt_delete_temp->close();
            }
        } else {
            $stmt_temp_check->close();
        }
    }

    // Generar contraseña aleatoria para Google Auth
    $password_hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    // Generar código de verificación
    $token_verificacion = generarCodigoVerificacion(6);
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));

    // Determinar el nombre final según el tipo de usuario
    $nombre_final = ($tipo_usuario === 'empresa') ? $nombre_empresa : $nombre_usuario;

    // Insertar en registro_temporal
    $query_insert = "INSERT INTO registro_temporal 
                     (email, password, telefono, nombre, tipo_usuario, nombre_empresa, token_verificacion, fecha_expiracion, auth_method) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'google')";
    
    $stmt_insert = $conexion->prepare($query_insert);
    if (!$stmt_insert) {
        throw new Exception('Error al preparar inserción temporal');
    }

    $stmt_insert->bind_param("ssssssss", 
        $email, 
        $password_hash, 
        $telefono_completo, 
        $nombre_final, 
        $tipo_usuario, 
        ($tipo_usuario === 'empresa') ? $nombre_empresa : '', 
        $token_verificacion, 
        $fecha_expiracion
    );

    if (!$stmt_insert->execute()) {
        throw new Exception('Error al crear registro temporal: ' . $stmt_insert->error);
    }

    $temp_id = $stmt_insert->insert_id;
    $stmt_insert->close();

    // Enviar correo de verificación
    $asunto = "Verifica tu cuenta en YoPracticando - Registro con Google";
    $nombre_mostrar = ($tipo_usuario === 'empresa') ? $nombre_empresa : $nombre_usuario;
    
    $cuerpo = "<h2>¡Hola, $nombre_mostrar!</h2>
        <p>¡Gracias por registrarte en YoPracticando con tu cuenta de Google!</p>
        <p>Para activar tu cuenta, ingresa el siguiente código en la aplicación:</p>
        <div style='background-color: #f0f0f0; padding: 15px; border-radius: 5px; text-align: center; margin: 20px 0;'>
            <h3 style='color: #333; margin: 0;'>Código de verificación:</h3>
            <h2 style='color: #007AFF; margin: 10px 0; letter-spacing: 3px;'>$token_verificacion</h2>
        </div>
        <p><strong>Tipo de cuenta:</strong> " . ucfirst($tipo_usuario) . "</p>
        <p><strong>Email:</strong> $email</p>
        <p>Este código expirará en 5 minutos por seguridad.</p>
        <p><em>Si no solicitaste este registro, puedes ignorar este correo.</em></p>
        <hr>
        <p>Saludos,<br><strong>Equipo de YoPracticando</strong></p>";

    if (!enviarCorreo($email, $asunto, $cuerpo)) {
        // Si falla el envío del correo, eliminar registro temporal
        $query_delete = "DELETE FROM registro_temporal WHERE id = ?";
        $stmt_delete = $conexion->prepare($query_delete);
        if ($stmt_delete) {
            $stmt_delete->bind_param("i", $temp_id);
            $stmt_delete->execute();
            $stmt_delete->close();
        }
        
        $conexion->close();
        throw new Exception('No se pudo enviar el correo de verificación. Intenta más tarde.');
    }

    $conexion->close();

    // Respuesta exitosa
    echo json_encode([
        'success' => true,
        'message' => 'Registro con Google exitoso. Se ha enviado un código de verificación a tu correo.',
        'requiere_verificacion' => true,
        'usuario' => [
            'temp_id' => (string)$temp_id,
            'email' => $email,
            'nombre' => $nombre_final,
            'tipo_usuario' => $tipo_usuario,
            'auth_method' => 'google',
            'verificado' => false
        ]
    ]);

} catch (Exception $e) {
    error_log("Error en RegisterGoogleAPI.php: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'error_code' => 'REGISTER_FAILED'
    ]);
}
?>