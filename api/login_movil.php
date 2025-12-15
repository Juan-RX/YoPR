<?php
// Mostrar errores (solo para desarrollo)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Incluir funciones (como conectarDB)
include("../functions.php");

// Encabezados CORS
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Manejo de preflight request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$email || !$password) {
        echo json_encode([
            "success" => false,
            "message" => "Correo y contraseña son obligatorios"
        ]);
        exit;
    }

    // Validar formato de email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            "success" => false,
            "message" => "El formato del correo no es válido"
        ]);
        exit;
    }

    try {
        $conexion = conectarDB();
        if (!$conexion) {
            throw new Exception("Error de conexión a la base de datos");
        }

        // Buscar usuario por email
        $query = "SELECT id, email, password, nombre, tipo_usuario, verificado FROM registro_usuarios WHERE email = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if ($resultado->num_rows === 0) {
            echo json_encode([
                "success" => false,
                "message" => "No se encontró una cuenta con ese correo"
            ]);
            $stmt->close();
            $conexion->close();
            exit;
        }

        $usuario = $resultado->fetch_assoc();

        // Verificar contraseña
        if (!password_verify($password, $usuario['password'])) {
            echo json_encode([
                "success" => false,
                "message" => "Contraseña incorrecta"
            ]);
            $stmt->close();
            $conexion->close();
            exit;
        }

        // Respuesta de éxito
        echo json_encode([
            "success" => true,
            "message" => "Inicio de sesión exitoso",
            "usuario" => [
                "id" => $usuario['id'],
                "email" => $usuario['email'],
                "nombre" => $usuario['nombre'],
                "tipo_usuario" => $usuario['tipo_usuario'],
                "verificado" => $usuario['verificado']
            ]
        ]);

        $stmt->close();
        $conexion->close();

    } catch (Exception $e) {
        echo json_encode([
            "success" => false,
            "message" => "Error del servidor: " . $e->getMessage()
        ]);
    }

} else {
    echo json_encode([
        "success" => false,
        "message" => "Método no permitido"
    ]);
}
?>