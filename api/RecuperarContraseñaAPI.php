<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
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

try {
    // Obtener datos según el método
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            throw new Exception('Datos JSON inválidos');
        }
        
        $accion = isset($input['accion']) ? trim($input['accion']) : '';
        
        switch ($accion) {
            case 'enviar_codigo':
                enviarCodigoRecuperacion($input);
                break;
            case 'verificar_codigo':
                verificarCodigoRecuperacion($input);
                break;
            case 'cambiar_contrasena':
                cambiarContrasena($input);
                break;
            default:
                throw new Exception('Acción no válida');
        }
    } else {
        throw new Exception('Método no permitido');
    }

} catch (Exception $e) {
    error_log("Error en RecuperarContraseñaAPI.php: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'error_code' => 'RECOVERY_FAILED'
    ]);
}

// Función para enviar código de recuperación
function enviarCodigoRecuperacion($input) {
    $email = isset($input['email']) ? trim($input['email']) : '';
    
    // Validar email
    if (empty($email)) {
        throw new Exception('El correo electrónico es requerido');
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('El formato del correo no es válido');
    }
    
    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }
    
    // Verificar si el email existe en registro_usuarios
    $query_user = "SELECT id, nombre_usuario FROM registro_usuarios WHERE email = ? AND verificado = 1";
    $stmt_user = $conexion->prepare($query_user);
    if (!$stmt_user) {
        throw new Exception('Error al preparar consulta de usuario');
    }
    
    $stmt_user->bind_param("s", $email);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    
    if ($result_user->num_rows === 0) {
        $stmt_user->close();
        $conexion->close();
        throw new Exception('No se encontró una cuenta con este correo electrónico');
    }
    
    $usuario = $result_user->fetch_assoc();
    $usuario_id = $usuario['id'];
    $nombre_usuario = $usuario['nombre_usuario'];
    $stmt_user->close();
    
    // Limpiar códigos anteriores no utilizados del mismo usuario
    $query_clean = "DELETE FROM recuperacion_contrasena WHERE usuario_id = ? AND usado = 0";
    $stmt_clean = $conexion->prepare($query_clean);
    if ($stmt_clean) {
        $stmt_clean->bind_param("i", $usuario_id);
        $stmt_clean->execute();
        $stmt_clean->close();
    }
    
    // Generar código de 6 dígitos
    $codigo_app = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 6));
    
    // Generar token único para seguridad adicional
    $token = bin2hex(random_bytes(32));
    
    // Fecha de expiración (15 minutos)
    $fecha_expiracion = date('Y-m-d H:i:s', time() + 900);
    
    // Insertar nuevo registro de recuperación
    $query_insert = "INSERT INTO recuperacion_contrasena (usuario_id, token, codigo_app, fecha_expiracion, usado, fecha_creacion) 
                     VALUES (?, ?, ?, ?, 0, NOW())";
    $stmt_insert = $conexion->prepare($query_insert);
    if (!$stmt_insert) {
        throw new Exception('Error al preparar inserción de código');
    }
    
    $stmt_insert->bind_param("isss", $usuario_id, $token, $codigo_app, $fecha_expiracion);
    
    if (!$stmt_insert->execute()) {
        throw new Exception('Error al generar código de recuperación');
    }
    $stmt_insert->close();
    
    // Enviar código por correo
    $asunto = "Código de Recuperación - YoPracticando";
    $cuerpo = "
    <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background-color: #f8f9fa; padding: 20px;'>
        <div style='background-color: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);'>
            <h2 style='color: #2563eb; text-align: center; margin-bottom: 20px;'>Recuperar Contraseña</h2>
            <p style='color: #333; font-size: 16px;'>Hola <strong>$nombre_usuario</strong>,</p>
            <p style='color: #333; font-size: 16px;'>Recibimos una solicitud para restablecer tu contraseña en YoPracticando.</p>
            
            <div style='background-color: #f8f9fa; padding: 20px; border-radius: 8px; text-align: center; margin: 20px 0;'>
                <p style='color: #666; font-size: 14px; margin-bottom: 10px;'>Tu código de verificación es:</p>
                <h1 style='color: #2563eb; font-size: 32px; letter-spacing: 8px; margin: 0;'>$codigo_app</h1>
                <p style='color: #666; font-size: 12px; margin-top: 10px;'>Este código expira en 15 minutos</p>
            </div>
            
            <p style='color: #333; font-size: 14px;'>Ingresa este código en la aplicación para continuar con el proceso de recuperación.</p>
            <p style='color: #666; font-size: 12px; margin-top: 20px;'>Si no solicitaste este cambio, puedes ignorar este correo.</p>
            
            <div style='text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;'>
                <p style='color: #666; font-size: 12px;'>Saludos,<br>Equipo de YoPracticando</p>
            </div>
        </div>
    </div>";
    
    if (!enviarCorreo($email, $asunto, $cuerpo)) {
        error_log("No se pudo enviar el correo de recuperación a $email");
        throw new Exception('Error al enviar el código. Inténtalo de nuevo');
    }
    
    $conexion->close();
    
    echo json_encode([
        'success' => true,
        'message' => 'Código de recuperación enviado exitosamente',
        'data' => [
            'email' => $email,
            'expira_en' => 15 // minutos
        ]
    ]);
}

// Función para verificar código de recuperación
function verificarCodigoRecuperacion($input) {
    $email = isset($input['email']) ? trim($input['email']) : '';
    $codigo = isset($input['codigo']) ? trim(strtoupper($input['codigo'])) : '';
    
    // Validar campos requeridos
    if (empty($email) || empty($codigo)) {
        throw new Exception('Email y código son requeridos');
    }
    
    // Validar formato del código
    if (!preg_match('/^[A-Z0-9]{6}$/', $codigo)) {
        throw new Exception('El código debe ser de 6 caracteres');
    }
    
    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }
    
    // Limpiar códigos expirados
    $query_cleanup = "DELETE FROM recuperacion_contrasena WHERE fecha_expiracion < NOW()";
    $conexion->query($query_cleanup);
    
    // Verificar límite de intentos (5 intentos en 5 minutos)
    $query_intentos = "SELECT COUNT(*) as intentos 
                       FROM recuperacion_contrasena r
                       JOIN registro_usuarios u ON r.usuario_id = u.id
                       WHERE u.email = ? AND r.fecha_creacion >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)";
    $stmt_intentos = $conexion->prepare($query_intentos);
    if ($stmt_intentos) {
        $stmt_intentos->bind_param("s", $email);
        $stmt_intentos->execute();
        $result_intentos = $stmt_intentos->get_result();
        $row_intentos = $result_intentos->fetch_assoc();
        $stmt_intentos->close();
        
        if ($row_intentos['intentos'] > 5) {
            $conexion->close();
            throw new Exception('Demasiados intentos. Espera 5 minutos antes de intentar nuevamente');
        }
    }
    
    // Buscar el código
    $query_codigo = "SELECT r.id, r.token, r.usuario_id, r.fecha_expiracion, u.email, u.nombre_usuario
                     FROM recuperacion_contrasena r
                     JOIN registro_usuarios u ON r.usuario_id = u.id
                     WHERE u.email = ? AND r.codigo_app = ? AND r.usado = 0 AND r.fecha_expiracion > NOW()";
    $stmt_codigo = $conexion->prepare($query_codigo);
    if (!$stmt_codigo) {
        throw new Exception('Error al preparar consulta de código');
    }
    
    $stmt_codigo->bind_param("ss", $email, $codigo);
    $stmt_codigo->execute();
    $result_codigo = $stmt_codigo->get_result();
    
    if ($result_codigo->num_rows === 0) {
        $stmt_codigo->close();
        $conexion->close();
        throw new Exception('Código incorrecto o expirado');
    }
    
    $datos_codigo = $result_codigo->fetch_assoc();
    $stmt_codigo->close();
    $conexion->close();
    
    echo json_encode([
        'success' => true,
        'message' => 'Código verificado exitosamente',
        'data' => [
            'token' => $datos_codigo['token'],
            'email' => $datos_codigo['email'],
            'usuario_id' => $datos_codigo['usuario_id']
        ]
    ]);
}

// Función para cambiar contraseña
function cambiarContrasena($input) {
    $email = isset($input['email']) ? trim($input['email']) : '';
    $token = isset($input['token']) ? trim($input['token']) : '';
    $nueva_contrasena = isset($input['nueva_contrasena']) ? trim($input['nueva_contrasena']) : '';
    
    // Validar campos requeridos
    if (empty($email) || empty($token) || empty($nueva_contrasena)) {
        throw new Exception('Email, token y nueva contraseña son requeridos');
    }
    
    // Validar longitud de contraseña
    if (strlen($nueva_contrasena) < 3) {
        throw new Exception('La contraseña debe tener al menos 3 caracteres');
    }
    
    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }
    
    // Verificar token válido
    $query_token = "SELECT r.id, r.usuario_id, u.email, u.nombre_usuario
                    FROM recuperacion_contrasena r
                    JOIN registro_usuarios u ON r.usuario_id = u.id
                    WHERE u.email = ? AND r.token = ? AND r.usado = 0 AND r.fecha_expiracion > NOW()";
    $stmt_token = $conexion->prepare($query_token);
    if (!$stmt_token) {
        throw new Exception('Error al verificar token');
    }
    
    $stmt_token->bind_param("ss", $email, $token);
    $stmt_token->execute();
    $result_token = $stmt_token->get_result();
    
    if ($result_token->num_rows === 0) {
        $stmt_token->close();
        $conexion->close();
        throw new Exception('Token inválido o expirado');
    }
    
    $datos_token = $result_token->fetch_assoc();
    $recuperacion_id = $datos_token['id'];
    $usuario_id = $datos_token['usuario_id'];
    $nombre_usuario = $datos_token['nombre_usuario'];
    $stmt_token->close();
    
    // Usar transacción para garantizar consistencia
    $conexion->autocommit(FALSE);
    
    try {
        // Actualizar contraseña
        $hashed_password = password_hash($nueva_contrasena, PASSWORD_DEFAULT);
        $query_update = "UPDATE registro_usuarios SET password = ? WHERE id = ?";
        $stmt_update = $conexion->prepare($query_update);
        if (!$stmt_update) {
            throw new Exception('Error al preparar actualización de contraseña');
        }
        
        $stmt_update->bind_param("si", $hashed_password, $usuario_id);
        if (!$stmt_update->execute()) {
            throw new Exception('Error al actualizar contraseña');
        }
        $stmt_update->close();
        
        // Marcar token como usado
        $query_marcar = "UPDATE recuperacion_contrasena SET usado = 1 WHERE id = ?";
        $stmt_marcar = $conexion->prepare($query_marcar);
        if (!$stmt_marcar) {
            throw new Exception('Error al marcar token como usado');
        }
        
        $stmt_marcar->bind_param("i", $recuperacion_id);
        if (!$stmt_marcar->execute()) {
            throw new Exception('Error al actualizar token');
        }
        $stmt_marcar->close();
        
        // Confirmar transacción
        $conexion->commit();
        $conexion->autocommit(TRUE);
        
        // Enviar correo de confirmación
        $asunto = "Contraseña Actualizada - YoPracticando";
        $cuerpo = "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background-color: #f8f9fa; padding: 20px;'>
            <div style='background-color: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);'>
                <h2 style='color: #22c55e; text-align: center; margin-bottom: 20px;'>Contraseña Actualizada</h2>
                <p style='color: #333; font-size: 16px;'>Hola <strong>$nombre_usuario</strong>,</p>
                <p style='color: #333; font-size: 16px;'>Tu contraseña en YoPracticando ha sido actualizada exitosamente.</p>
                
                <div style='background-color: #f0f9ff; padding: 20px; border-radius: 8px; border-left: 4px solid #22c55e; margin: 20px 0;'>
                    <p style='color: #333; font-size: 14px; margin: 0;'>✅ Tu cuenta ahora está protegida con la nueva contraseña.</p>
                </div>
                
                <p style='color: #333; font-size: 14px;'>Ya puedes iniciar sesión con tu nueva contraseña.</p>
                <p style='color: #666; font-size: 12px; margin-top: 20px;'>Si no realizaste este cambio, contacta inmediatamente a nuestro equipo de soporte.</p>
                
                <div style='text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;'>
                    <p style='color: #666; font-size: 12px;'>Saludos,<br>Equipo de YoPracticando</p>
                </div>
            </div>
        </div>";
        
        if (!enviarCorreo($email, $asunto, $cuerpo)) {
            error_log("No se pudo enviar el correo de confirmación a $email");
        }
        
        $conexion->close();
        
        echo json_encode([
            'success' => true,
            'message' => 'Contraseña actualizada exitosamente',
            'data' => [
                'email' => $email,
                'usuario_id' => $usuario_id
            ]
        ]);
        
    } catch (Exception $e) {
        // Revertir transacción en caso de error
        $conexion->rollback();
        $conexion->autocommit(TRUE);
        $conexion->close();
        throw $e;
    }
}
?>