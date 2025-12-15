<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';
define('BASE_URL', 'https://yopracticando.com/');

try {
    if (!isset($_GET['token']) || empty(trim($_GET['token']))) {
        header('Location: ' . BASE_URL . 'login_y_registro.php?error=token_invalido&tab=login');
        exit;
    }
    $token = trim($_GET['token']);
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Buscar el token válido en verificacion_cuenta
    $query = "SELECT usuario_id, fecha_expiracion, usado FROM verificacion_cuenta WHERE token = ? AND usado = 0";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar token): ' . $conexion->error);
    }
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        $conexion->close();
        header('Location: ' . BASE_URL . 'login_y_registro.php?error=token_invalido&tab=login');
        exit;
    }
    $token_data = $result->fetch_assoc();
    $usuario_id = $token_data['usuario_id'];
    $fecha_expiracion = strtotime($token_data['fecha_expiracion']);
    $stmt->close();

    if (time() > $fecha_expiracion) {
        $conexion->close();
        header('Location: ' . BASE_URL . 'login_y_registro.php?error=token_expirado&tab=login');
        exit;
    }

    // Buscar el usuario en registro_temporal
    $query = "SELECT email, password, telefono, nombre_usuario, tipo_usuario, nombre_empresa FROM registro_temporal WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (buscar usuario): ' . $conexion->error);
    }
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        $conexion->close();
        header('Location: ' . BASE_URL . 'login_y_registro.php?error=usuario_no_encontrado&tab=login');
        exit;
    }
    $usuario_temp = $result->fetch_assoc();
    $stmt->close();

    // Mover los datos a registro_usuarios
    $query = "INSERT INTO registro_usuarios (id, email, password, telefono, nombre_usuario, tipo_usuario, verificado) VALUES (?, ?, ?, ?, ?, ?, 1)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la inserción (registro_usuarios): ' . $conexion->error);
    }
    $stmt->bind_param("isssss", $usuario_id, $usuario_temp['email'], $usuario_temp['password'], $usuario_temp['telefono'], $usuario_temp['nombre_usuario'], $usuario_temp['tipo_usuario']);
    if (!$stmt->execute()) {
        throw new Exception('Error al insertar en registro_usuarios: ' . $stmt->error);
    }
    $stmt->close();

    // Si es empresa, guardar el nombre_empresa en la tabla empresas
    if ($usuario_temp['tipo_usuario'] === 'empresa') {
        $stmt = $conexion->prepare("INSERT INTO empresas (usuario_id, nombre_empresa) VALUES (?, ?)");
        if (!$stmt) {
            throw new Exception('Error al preparar la inserción (empresas): ' . $conexion->error);
        }
        $stmt->bind_param("is", $usuario_id, $usuario_temp['nombre_empresa']);
        if (!$stmt->execute()) {
            throw new Exception('Error al insertar en empresas: ' . $stmt->error);
        }
        $stmt->close();
    }

    // Marcar el token como usado
    $query = "UPDATE verificacion_cuenta SET usado = 1 WHERE token = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $stmt->close();

    // Eliminar el registro temporal
    $stmt = $conexion->prepare("DELETE FROM registro_temporal WHERE id = ?");
    if (!$stmt) {
        throw new Exception('Error al preparar la eliminación (registro_temporal): ' . $conexion->error);
    }
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $stmt->close();

    $conexion->close();

    // Redirigir según el tipo de usuario
    if ($usuario_temp['tipo_usuario'] === 'empresa') {
        header('Location: ' . BASE_URL . 'mi-empresa.php?success=cuenta_verificada');
    } else {
        header('Location: ' . BASE_URL . 'perfil.php?success=cuenta_verificada');
    }
    exit;

} catch (Exception $e) {
    error_log("Error en verificar_cuenta.php: " . $e->getMessage());
    header('Location: ' . BASE_URL . 'login_y_registro.php?error=error_general&tab=login');
    exit;
}
?>