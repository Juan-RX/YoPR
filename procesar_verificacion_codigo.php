<?php
session_start();
require_once 'functions.php';
header('Content-Type: application/json; charset=UTF-8');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $codigo = $input['codigo'] ?? '';
    $email = $input['email'] ?? '';

    if (empty($codigo) || empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Falta el código o el email.']);
        exit;
    }

    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Buscar el código en la tabla verificacion_cuenta
    $query = "SELECT vc.*, ru.id AS usuario_id, ru.verificado 
              FROM verificacion_cuenta vc 
              LEFT JOIN registro_usuarios ru ON vc.usuario_id = ru.id 
              WHERE ru.email = ? AND vc.token = ? AND vc.fecha_expiracion > NOW() AND vc.usado = 0";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar token): ' . $conexion->error);
    }
    $stmt->bind_param("ss", $email, $codigo);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        // Si no se encuentra en verificacion_cuenta, buscar en registro_temporal
        $query_temp = "SELECT * FROM registro_temporal WHERE email = ? AND token_verificacion = ? AND fecha_expiracion > NOW()";
        $stmt_temp = $conexion->prepare($query_temp);
        $stmt_temp->bind_param("ss", $email, $codigo);
        $stmt_temp->execute();
        $result_temp = $stmt_temp->get_result();

        if ($result_temp->num_rows === 0) {
            $stmt->close();
            $stmt_temp->close();
            $conexion->close();
            echo json_encode(['success' => false, 'message' => 'Código incorrecto o expirado (expira en 5 minutos).']);
            exit;
        }

        $usuario_temp = $result_temp->fetch_assoc();
        $usuario_id = $usuario_temp['id'];
        $stmt_temp->close();

        // Mover datos de registro_temporal a registro_usuarios con los nuevos campos
        $query = "INSERT INTO registro_usuarios (id, email, password, telefono, tipo_usuario, nombre, apellido, nombre_empresa, verificado) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)";
        $stmt_insert = $conexion->prepare($query);
        if (!$stmt_insert) {
            throw new Exception('Error al preparar la inserción (registro_usuarios): ' . $conexion->error);
        }
        $stmt_insert->bind_param("isssssss", 
            $usuario_id, 
            $usuario_temp['email'], 
            $usuario_temp['password'], 
            $usuario_temp['telefono'], 
            $usuario_temp['tipo_usuario'],
            $usuario_temp['nombre'],
            $usuario_temp['apellido'],
            $usuario_temp['nombre_empresa']
        );
        if (!$stmt_insert->execute()) {
            throw new Exception('Error al insertar en registro_usuarios: ' . $stmt_insert->error);
        }
        $stmt_insert->close();

        // Eliminar de registro_temporal
        $stmt_delete = $conexion->prepare("DELETE FROM registro_temporal WHERE email = ?");
        $stmt_delete->bind_param("s", $email);
        $stmt_delete->execute();
        $stmt_delete->close();
    } else {
        // Código encontrado en verificacion_cuenta
        $token_data = $result->fetch_assoc();
        $usuario_id = $token_data['usuario_id'];

        if ($token_data['verificado'] == 1) {
            $stmt->close();
            $conexion->close();
            echo json_encode(['success' => false, 'message' => 'Esta cuenta ya está verificada.']);
            exit;
        }

        // Actualizar el estado de verificado en registro_usuarios
        $query_update = "UPDATE registro_usuarios SET verificado = 1 WHERE id = ?";
        $stmt_update = $conexion->prepare($query_update);
        $stmt_update->bind_param("i", $usuario_id);
        $stmt_update->execute();
        $stmt_update->close();
    }

    // Marcar el código como usado
    $query = "UPDATE verificacion_cuenta SET usado = 1 WHERE usuario_id = ? AND token = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("is", $usuario_id, $codigo);
    $stmt->execute();
    $stmt->close();

    // Obtener datos del usuario para la sesión con los nuevos campos
    $query_user = "SELECT email, nombre, apellido, tipo_usuario, nombre_empresa 
                   FROM registro_usuarios WHERE id = ?";
    $stmt_user = $conexion->prepare($query_user);
    $stmt_user->bind_param("i", $usuario_id);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    $usuario_data = $result_user->fetch_assoc();
    $stmt_user->close();

    // Iniciar sesión
    $_SESSION['usuario_id'] = $usuario_id;
    $_SESSION['email'] = $usuario_data['email'];
    $_SESSION['tipo_usuario'] = $usuario_data['tipo_usuario'];
    
    // Guardar nombre completo o nombre de empresa según el tipo
    if ($usuario_data['tipo_usuario'] === 'empresa') {
        $_SESSION['nombre_usuario'] = $usuario_data['nombre_empresa'];
        $_SESSION['nombre_empresa'] = $usuario_data['nombre_empresa'];
    } else {
        $_SESSION['nombre'] = $usuario_data['nombre'];
        $_SESSION['apellido'] = $usuario_data['apellido'];
        $_SESSION['nombre_usuario'] = $usuario_data['nombre'] . ' ' . $usuario_data['apellido'];
    }

    $conexion->close();

    // Redirigir según el tipo de usuario
    $redirect = ($usuario_data['tipo_usuario'] === 'empresa') ? 'mi-empresa.php?success=cuenta_verificada' : 'perfil.php?success=cuenta_verificada';
    echo json_encode(['success' => true, 'redirect' => $redirect]);
    exit;

} catch (Exception $e) {
    error_log("Error en procesar_verificacion_codigo.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error al verificar el código: ' . $e->getMessage()]);
    exit;
}
?>