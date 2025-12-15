<?php
session_start();
require_once 'functions.php'; // Asegúrate de que contenga conectarDB()
require_once 'enviar_correo.php'; // Asegúrate de que contenga enviarCorreo()

// URL base del dominio
define('BASE_URL', 'https://yopracticando.com/');

// Configurar el encabezado para evitar problemas de caché
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');

// Habilitar el registro de errores
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

try {
    // Verificar que la solicitud sea POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método no permitido');
    }

    // Verificar si se envió el correo electrónico
    if (!isset($_POST['email']) || empty(trim($_POST['email']))) {
        header('Location: ' . BASE_URL . 'recuperar_contrasena.php?error=campos_vacios&email=' . urlencode(trim($_POST['email'] ?? '')));
        exit;
    }

    $email = trim($_POST['email']);

    // Validar el formato del correo electrónico
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header('Location: ' . BASE_URL . 'recuperar_contrasena.php?error=email_invalido&email=' . urlencode($email));
        exit;
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Verificar si el correo existe y obtener el nombre_usuario
    $query = "SELECT id, nombre FROM registro_usuarios WHERE email = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar email): ' . $conexion->error);
    }
    $stmt->bind_param("s", $email);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar email): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        $result->free();
        $conexion->close();
        header('Location: ' . BASE_URL . 'recuperar_contrasena.php?error=email_no_encontrado&email=' . urlencode($email));
        exit;
    }

    $usuario = $result->fetch_assoc();
    $usuario_id = $usuario['id'];
    $nombre_usuario = $usuario['nombre'] ?: 'Usuario'; // Fallback si nombre_usuario es NULL
    $stmt->close();
    $result->free();

    // Marcar tokens de recuperación anteriores como usados
    $updateQuery = "UPDATE recuperacion_contrasena SET usado = 1 WHERE usuario_id = ? AND usado = 0";
    $updateStmt = $conexion->prepare($updateQuery);
    if (!$updateStmt) {
        throw new Exception('Error al preparar la actualización de tokens anteriores: ' . $conexion->error);
    }
    $updateStmt->bind_param("i", $usuario_id);
    if (!$updateStmt->execute()) {
        throw new Exception('Error al ejecutar la actualización de tokens anteriores: ' . $updateStmt->error);
    }
    $updateStmt->close();

    // Generar un token único
    $token = bin2hex(random_bytes(32));
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+15 minutes'));

    // Guardar el token en la tabla recuperacion_contrasena
    $query = "INSERT INTO recuperacion_contrasena (usuario_id, token, fecha_expiracion, usado) VALUES (?, ?, ?, 0)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (insertar token): ' . $conexion->error);
    }
    $stmt->bind_param("iss", $usuario_id, $token, $fecha_expiracion);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (insertar token): ' . $stmt->error);
    }
    $stmt->close();

    // Generar el enlace de recuperación
    $enlace_recuperacion = BASE_URL . "resetear_contrasena.php?token=" . urlencode($token);
    error_log("Enlace de recuperación generado: " . $enlace_recuperacion);

    // Preparar el correo con nombre_usuario
    $asunto = "Recuperación de Contraseña - YoPracticando";
    $cuerpo = "<h2>Hola $nombre_usuario,</h2>
               <p>Hemos recibido una solicitud para restablecer tu contraseña en YoPracticando.</p>
               <p>Por favor, haz clic en el siguiente enlace para restablecer tu contraseña:</p>
               <p><a href='$enlace_recuperacion'>Restablecer Contraseña</a></p>
               <p>Este enlace es válido por 15 minutos. Si no solicitaste este cambio, ignora este correo.</p>
               <p>Saludos,<br>Equipo de YoPracticando</p>";

    // Enviar el correo
    if (!enviarCorreo($email, $asunto, $cuerpo)) {
        error_log("No se pudo enviar el correo de recuperación a $email");
        header('Location: ' . BASE_URL . 'recuperar_contrasena.php?error=error_envio&email=' . urlencode($email));
        exit;
    }

    // Cerrar la conexión
    $conexion->close();

    // Redirigir con mensaje de éxito
    header('Location: ' . BASE_URL . 'recuperar_contrasena.php?success=correo_enviado');
    exit;

} catch (Exception $e) {
    error_log("Error en procesar_recuperacion.php: " . $e->getMessage());
    header('Location: ' . BASE_URL . 'recuperar_contrasena.php?error=error_envio&email=' . urlencode($email ?? ''));
    exit;
}