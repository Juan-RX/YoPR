<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// Manejar solicitudes OPTIONS (preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../functions.php"); // Ajusta la ruta si es diferente

try {
    // Solo aceptar método POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido. Solo se acepta POST.");
    }

    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Obtener datos JSON del cuerpo de la petición
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("JSON inválido en la petición");
    }

    // Verificar que se proporcionaron los parámetros requeridos
    if (!isset($data['usuario_id']) || !isset($data['current_password']) || !isset($data['new_password'])) {
        throw new Exception("Faltan parámetros requeridos: usuario_id, current_password, new_password");
    }

    $usuario_id = (int) $data['usuario_id'];
    $current_password = trim($data['current_password']);
    $new_password = trim($data['new_password']);

    // Validaciones básicas
    if ($usuario_id <= 0) {
        throw new Exception("El ID de usuario debe ser un número válido");
    }

    if (empty($current_password)) {
        throw new Exception("La contraseña actual es requerida");
    }

    if (empty($new_password)) {
        throw new Exception("La nueva contraseña es requerida");
    }

    if (strlen($new_password) < 6) {
        throw new Exception("La nueva contraseña debe tener al menos 6 caracteres");
    }

    // ✅ CORREGIDO: Usar 'password' en lugar de 'contraseña'
    // Verificar que el usuario existe y obtener su contraseña actual
    $query = "SELECT id, nombre_usuario, email, password, tipo_usuario FROM registro_usuarios WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de usuario: " . $conexion->error);
    }
    
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta de usuario: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception("Usuario no encontrado");
    }
    
    $usuario = $result->fetch_assoc();
    $stmt->close();

    // Verificar la contraseña actual
    if (!password_verify($current_password, $usuario['password'])) {
        throw new Exception("La contraseña actual es incorrecta");
    }

    // Hashear la nueva contraseña
    $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
    if (!$new_password_hash) {
        throw new Exception("Error al procesar la nueva contraseña");
    }

    // ✅ CORREGIDO: Usar 'password' y quitar 'fecha_actualizacion' que no existe en la tabla
    // Actualizar la contraseña en la base de datos
    $query = "UPDATE registro_usuarios SET password = ? WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de actualización: " . $conexion->error);
    }
    
    $stmt->bind_param("si", $new_password_hash, $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al actualizar la contraseña: " . $stmt->error);
    }
    
    if ($stmt->affected_rows === 0) {
        $stmt->close();
        throw new Exception("No se pudo actualizar la contraseña. La contraseña puede ser la misma que la actual.");
    }
    
    $stmt->close();

    // Intentar crear notificación (si la función existe)
    try {
        if (function_exists('crearNotificacion')) {
            crearNotificacion(
                $usuario_id,
                'cambio_contraseña',
                'Contraseña actualizada',
                'Tu contraseña ha sido cambiada exitosamente.',
                'configuracion'
            );
        }
    } catch (Exception $notif_error) {
        // No hacer nada si falla la notificación, el cambio de contraseña ya se realizó
        error_log("Error al crear notificación: " . $notif_error->getMessage());
    }

    // Respuesta exitosa
    echo json_encode([
        "success" => true,
        "message" => "Contraseña actualizada correctamente",
        "usuario" => [
            "id" => $usuario['id'],
            "nombre_usuario" => $usuario['nombre_usuario'],
            "email" => $usuario['email'],
            "tipo_usuario" => $usuario['tipo_usuario']
        ],
        "timestamp" => date('Y-m-d H:i:s')
    ]);
    
    $conexion->close();
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "error_code" => "CHANGE_PASSWORD_ERROR",
        "timestamp" => date('Y-m-d H:i:s')
    ]);
}
?>