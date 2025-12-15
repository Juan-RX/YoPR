<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';
header('Content-Type: application/json; charset=UTF-8');

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

try {
    $email = isset($_GET['email']) ? filter_var($_GET['email'], FILTER_SANITIZE_EMAIL) : '';
    if (empty($email)) {
        error_log("Error: Email vacío");
        echo json_encode(['success' => false, 'message' => 'Falta el correo electrónico para reenviar el código.', 'emailSent' => false]);
        exit;
    }
    error_log("Email recibido: " . $email);

    $conexion = conectarDB();
    if (!$conexion) {
        error_log("Error de conexión a la base de datos: " . mysqli_connect_error());
        throw new Exception('Error de conexión a la base de datos');
    }
    error_log("Conexión exitosa a la base de datos");

    // Verificar si el usuario ya existe en registro_usuarios
    $query = "SELECT id, nombre_usuario, tipo_usuario FROM registro_usuarios WHERE email = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        error_log("Error al preparar consulta registro_usuarios: " . $conexion->error);
        throw new Exception('Error al preparar la consulta (registro_usuarios): ' . $conexion->error);
    }
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $usuario = $result->fetch_assoc();
        error_log("Usuario encontrado en registro_usuarios: " . json_encode($usuario));
        $usuario_id = $usuario['id'];
        $nombre_usuario = $usuario['nombre_usuario'];
        $tipo_usuario = $usuario['tipo_usuario'];
        $stmt->close();

        $stmt_delete = $conexion->prepare("DELETE FROM registro_temporal WHERE email = ?");
        if (!$stmt_delete) {
            error_log("Error al preparar eliminación registro_temporal: " . $conexion->error);
            throw new Exception('Error al preparar la eliminación (registro_temporal)');
        }
        $stmt_delete->bind_param("s", $email);
        $stmt_delete->execute();
        $stmt_delete->close();
        error_log("Registro temporal eliminado para email: " . $email);
    } else {
        $query_temp = "SELECT id, nombre_usuario, tipo_usuario, email, password, telefono FROM registro_temporal WHERE email = ?";
        $stmt_temp = $conexion->prepare($query_temp);
        if (!$stmt_temp) {
            error_log("Error al preparar consulta registro_temporal: " . $conexion->error);
            throw new Exception('Error al preparar la consulta (registro_temporal)');
        }
        $stmt_temp->bind_param("s", $email);
        $stmt_temp->execute();
        $result_temp = $stmt_temp->get_result();

        if ($result_temp->num_rows === 0) {
            error_log("No se encontró registro en registro_temporal para: " . $email);
            $stmt_temp->close();
            $conexion->close();
            echo json_encode(['success' => false, 'message' => 'No se encontró un registro pendiente para este correo electrónico.', 'emailSent' => false]);
            exit;
        }

        $usuario_temp = $result_temp->fetch_assoc();
        error_log("Usuario encontrado en registro_temporal: " . json_encode($usuario_temp));
        $usuario_id_temp = $usuario_temp['id'];
        $nombre_usuario = $usuario_temp['nombre_usuario'];
        $tipo_usuario = $usuario_temp['tipo_usuario'];
        $email = $usuario_temp['email'];
        $password = $usuario_temp['password'];
        $telefono = $usuario_temp['telefono'];
        $stmt_temp->close();

        $verificado = 0;
        $query = "INSERT INTO registro_usuarios (email, password, telefono, nombre_usuario, tipo_usuario, verificado, fecha_registro) 
                  VALUES (?, ?, ?, ?, ?, ?, NOW())";
        $stmt_insert = $conexion->prepare($query);
        if (!$stmt_insert) {
            error_log("Error al preparar inserción registro_usuarios: " . $conexion->error);
            throw new Exception('Error al preparar la inserción en registro_usuarios');
        }
        $stmt_insert->bind_param("sssssi", $email, $password, $telefono, $nombre_usuario, $tipo_usuario, $verificado);
        if (!$stmt_insert->execute()) {
            error_log("Error al ejecutar inserción registro_usuarios: " . $stmt_insert->error);
            throw new Exception('Error al insertar en registro_usuarios');
        }
        $usuario_id = $stmt_insert->insert_id;
        $stmt_insert->close();

        $stmt_delete = $conexion->prepare("DELETE FROM registro_temporal WHERE id = ?");
        if (!$stmt_delete) {
            error_log("Error al preparar eliminación registro_temporal: " . $conexion->error);
            throw new Exception('Error al preparar la eliminación (registro_temporal)');
        }
        $stmt_delete->bind_param("i", $usuario_id_temp);
        $stmt_delete->execute();
        $stmt_delete->close();
        error_log("Registro movido de registro_temporal a registro_usuarios, ID: " . $usuario_id);
    }

    $token_verificacion = generarCodigoVerificacion(6);
    $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));

    if (!insertarTokenVerificacionCuenta($usuario_id, $token_verificacion, $fecha_expiracion)) {
        error_log("Error al insertar token de verificación: " . $conexion->error);
        throw new Exception('Error al insertar el token de verificación en la base de datos.');
    }
    error_log("Token generado y guardado: " . $token_verificacion);

    $asunto = "Verifica tu cuenta en YoPracticando (nuevo código)";
    $cuerpo = "<h2>Hola, " . ($tipo_usuario === 'empresa' ? $nombre_usuario : $nombre_usuario) . "</h2>
        <p>Recibimos una solicitud para reenviar tu código de verificación.</p>
        <p><strong>Código de verificación:</strong> $token_verificacion</p>
        <p><a href='https://yopracticando.com/verificar_cuenta.php?token=$token_verificacion'>Verificar cuenta</a></p>
        <p>Este código expirará en 5 minutos.</p>";
    $emailSent = enviarCorreo($email, $asunto, $cuerpo);
    if (!$emailSent) {
        error_log("Error al enviar correo para email: " . $email);
        throw new Exception('No se pudo enviar el correo de verificación.');
    }
    error_log("Correo enviado exitosamente a: " . $email);

    $conexion->close();
    echo json_encode(['success' => true, 'message' => 'Código reenviado correctamente.', 'emailSent' => true]);
    exit;

} catch (Exception $e) {
    error_log("Error en procesar_reenvio_codigo.php: " . $e->getMessage());
    $conexion->close(); // Asegúrate de cerrar la conexión incluso en caso de error
    echo json_encode(['success' => false, 'message' => 'Error al reenviar el código: ' . $e->getMessage(), 'emailSent' => false]);
    exit;
}
?>