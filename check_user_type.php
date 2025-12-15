<?php
// check_user_type.php

// Iniciar sesión si es necesario
session_start();

// Establecer el tipo de contenido de la respuesta como JSON desde el inicio
header('Content-Type: application/json');

// Función para enviar una respuesta JSON y salir
function sendResponse($success, $data = [], $message = '') {
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message
    ]);
    exit;
}

// Incluir el archivo functions.php para usar la conexión existente
require_once 'functions.php';

try {
    // Conectar a la base de datos usando la función conectarDB()
    $conexion = conectarDB();
    if (!$conexion) {
        sendResponse(false, [], 'Error al conectar a la base de datos.');
    }

    // Obtener el correo (o prefijo) enviado por AJAX
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';

    // Validar que se haya enviado un correo y que tenga al menos 3 caracteres
    if (empty($email) || strlen($email) < 3) {
        sendResponse(false, [], 'Por favor, ingresa al menos 3 caracteres del correo.');
    }

    // Preparar la consulta para buscar el correo en la tabla registro_usuarios
    $stmt = $conexion->prepare("SELECT tipo_usuario FROM registro_usuarios WHERE email LIKE ? LIMIT 1");
    if (!$stmt) {
        sendResponse(false, [], 'Error al preparar la consulta: ' . $conexion->error);
    }
    $email_like = "$email%"; // Buscar correos que comiencen con el prefijo ingresado
    $stmt->bind_param("s", $email_like);
    $stmt->execute();
    $result = $stmt->get_result();

    // Obtener el resultado
    $user = $result->fetch_assoc();

    if ($user) {
        // Verificar si hay múltiples coincidencias
        $stmt_count = $conexion->prepare("SELECT COUNT(*) as count FROM registro_usuarios WHERE email LIKE ?");
        if (!$stmt_count) {
            sendResponse(false, [], 'Error al preparar la consulta de conteo: ' . $conexion->error);
        }
        $stmt_count->bind_param("s", $email_like);
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        $count = $result_count->fetch_assoc()['count'];
        $stmt_count->close();

        $response = [
            'success' => true,
            'tipo_usuario' => $user['tipo_usuario']
        ];

        if ($count > 1) {
            $response['warning'] = 'Se encontraron múltiples correos que coinciden con este prefijo. Por favor, ingresa el correo completo.';
        }

        echo json_encode($response);
    } else {
        sendResponse(false, [], 'Correo no registrado.');
    }

    // Cerrar la consulta y la conexión
    $stmt->close();
    $conexion->close();

} catch (Exception $e) {
    // En caso de cualquier error
    sendResponse(false, [], 'Error inesperado: ' . $e->getMessage());
}

exit;
?>