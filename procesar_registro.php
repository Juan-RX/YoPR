<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';

// URL base del dominio
define('BASE_URL', 'https://yopracticando.com/');

// Verificar que la solicitud sea POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: " . BASE_URL . "registro.php");
    exit();
}

try {
    // Check if Google Sign-In token is present
    if (isset($_POST['idToken'])) {
        require_once 'procesar_google_register.php';
        exit;
    }

    // Obtener y sanitizar los datos del formulario
    $email = filter_var($_POST['reg-email'] ?? '', FILTER_SANITIZE_EMAIL);
    $password = $_POST['reg-password'] ?? '';
    $country_code = $_POST['country_code'] ?? '';
    $phone = htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8');
    $telefono = $country_code . $phone;
    $tipo_usuario = $_POST['tipo_usuario'] ?? '';
    
    // Obtener nombre y apellido o nombre de empresa según el tipo de usuario
    $nombre = '';
    $apellido = '';
    $nombre_empresa = '';
    
    if ($tipo_usuario === 'empresa') {
        $nombre_empresa = htmlspecialchars($_POST['nombre_empresa'] ?? '', ENT_QUOTES, 'UTF-8');
        $nombre = $nombre_empresa; // Usar nombre de empresa como nombre para compatibilidad
    } else {
        $nombre = htmlspecialchars($_POST['nombre'] ?? '', ENT_QUOTES, 'UTF-8');
        $apellido = htmlspecialchars($_POST['apellido'] ?? '', ENT_QUOTES, 'UTF-8');
    }

    // Validar que los campos no estén vacíos
    if (empty($email) || empty($password) || empty($telefono) || empty($tipo_usuario)) {
        header("Location: " . BASE_URL . "registro.php?error=campos_vacios");
        exit;
    }

    // Validar campos específicos según tipo de usuario
    if ($tipo_usuario === 'alumno' && (empty($nombre) || empty($apellido))) {
        header("Location: " . BASE_URL . "registro.php?error=campos_vacios");
        exit;
    }

    if ($tipo_usuario === 'empresa' && empty($nombre_empresa)) {
        header("Location: " . BASE_URL . "registro.php?error=campos_vacios");
        exit;
    }

    // Validar el formato del correo
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header("Location: " . BASE_URL . "registro.php?error=email_invalido");
        exit;
    }

    // Validar que el correo no termine en .ru
    if (preg_match('/\.ru$/i', $email)) {
        header("Location: " . BASE_URL . "registro.php?error=email_restringido");
        exit;
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Verificar si el correo ya existe en registro_usuarios o registro_temporal
    $stmt = $conexion->prepare("SELECT id FROM registro_usuarios WHERE email = ? UNION SELECT id FROM registro_temporal WHERE email = ?");
    $stmt->bind_param("ss", $email, $email);
    $stmt->execute();
    $resultado = $stmt->get_result();

    if ($resultado->num_rows > 0) {
        $stmt->close();
        $conexion->close();
        header("Location: " . BASE_URL . "registro.php?error=email_existente");
        exit;
    }
    $stmt->close();

    // Encriptar la contraseña
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Generar token de verificación (expira en 5 minutos)
    $token_verificacion = generarCodigoVerificacion(6);
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));

    // Insertar en la tabla temporal con los nuevos campos
    $stmt = $conexion->prepare("INSERT INTO registro_temporal (email, password, telefono, tipo_usuario, nombre, apellido, nombre_empresa, token_verificacion, fecha_expiracion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssssss", $email, $password_hash, $telefono, $tipo_usuario, $nombre, $apellido, $nombre_empresa, $token_verificacion, $fecha_expiracion);
    
    if (!$stmt->execute()) {
        throw new Exception('Error al insertar en registro_temporal: ' . $stmt->error);
    }

    $temp_id = $conexion->insert_id;
    $stmt->close();

    // Crear el mensaje personalizado según el tipo de usuario
    if ($tipo_usuario === 'empresa') {
        $mensaje_bienvenida = "¡Bienvenida empresa " . $nombre_empresa . "!";
        $nombre_destinatario = $nombre_empresa;
    } else {
        $mensaje_bienvenida = "¡Bienvenido/a " . $nombre . " " . $apellido . "!";
        $nombre_destinatario = $nombre . " " . $apellido;
    }

    // Enviar correo de verificación
    $asunto = "Verifica tu cuenta en YoPracticando";
    $cuerpo = "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #f9fafb; padding: 20px;'>
        <div style='background: white; border-radius: 12px; padding: 30px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);'>
            <div style='text-align: center; margin-bottom: 30px;'>
                <h1 style='color: #2563eb; font-size: 28px; margin: 0;'>$mensaje_bienvenida</h1>
                <p style='color: #6b7280; font-size: 16px; margin: 10px 0;'>Gracias por registrarte en YoPracticando</p>
            </div>
            
            <div style='background: #f0f9ff; border: 2px solid #2563eb; border-radius: 8px; padding: 20px; text-align: center; margin: 20px 0;'>
                <p style='color: #374151; font-size: 16px; margin-bottom: 15px;'>Para activar tu cuenta, ingresa el siguiente código:</p>
                <div style='background: #2563eb; color: white; padding: 15px 25px; border-radius: 8px; font-size: 24px; font-weight: bold; letter-spacing: 3px; display: inline-block;'>$token_verificacion</div>
                <p style='color: #6b7280; font-size: 14px; margin-top: 15px;'>Este código expira en 5 minutos</p>
            </div>
            
            <div style='text-align: center; margin: 25px 0;'>
                <p style='color: #374151; margin-bottom: 15px;'>O haz clic en el siguiente enlace:</p>
                <a href='" . BASE_URL . "verificar_codigo.php?email=" . urlencode($email) . "&token=$token_verificacion' 
                   style='background: #2563eb; color: white; padding: 12px 25px; text-decoration: none; border-radius: 8px; font-weight: 600; display: inline-block;'>
                   Verificar Mi Cuenta
                </a>
            </div>
            
            <div style='text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e7eb;'>
                <p style='color: #6b7280; font-size: 14px; margin: 0;'>
                    Saludos,<br>
                    <strong style='color: #2563eb;'>Equipo de YoPracticando</strong>
                </p>
            </div>
        </div>
    </div>";
    
    if (!enviarCorreo($email, $asunto, $cuerpo)) {
        error_log("No se pudo enviar el correo de verificación al usuario $email (Temp ID: $temp_id)");
        // Eliminar el registro temporal si el correo falla
        $stmt = $conexion->prepare("DELETE FROM registro_temporal WHERE id = ?");
        $stmt->bind_param("i", $temp_id);
        $stmt->execute();
        $stmt->close();
        throw new Exception('No se pudo enviar el correo de verificación.');
    }

    $conexion->close();

    // Redirigir a la página de verificación de código
    header('Location: ' . BASE_URL . 'verificar_codigo.php?email=' . urlencode($email) . '&tipo=' . $tipo_usuario);
    exit;

} catch (Exception $e) {
    error_log("Error en procesar_registro.php: " . $e->getMessage());
    header("Location: " . BASE_URL . "registro.php?error=registro_fallido");
    exit;
}
?>