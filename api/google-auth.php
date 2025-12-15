<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../functions.php");

$logFile = __DIR__ . '/google-auth.log';
file_put_contents($logFile, "--- [" . date('Y-m-d H:i:s') . "] Nueva Petición ---\n", FILE_APPEND);
$rawInput = file_get_contents("php://input");
file_put_contents($logFile, "Payload Recibido: " . $rawInput . "\n", FILE_APPEND);

$data = json_decode($rawInput, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    file_put_contents($logFile, "Error de JSON: " . json_last_error_msg() . "\n", FILE_APPEND);
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Error en el formato JSON."]);
    exit;
}

$email = $data['email'] ?? null;
$fullName = $data['fullName'] ?? null;
$googleId = $data['googleId'] ?? null;

file_put_contents($logFile, "Datos Procesados: Email=$email, FullName=$fullName, GoogleId=$googleId\n", FILE_APPEND);

if (!$email || !$googleId) {
    echo json_encode(["success" => false, "message" => "Faltan el email o el ID de Google."]);
    exit;
}

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos.");
    }

    // 1. Buscar si el usuario ya existe SOLO por email, asegurando que sea
    //    una búsqueda insensible a mayúsculas y minúsculas (LOWER()).
    // *** MODIFICACIÓN CLAVE AQUÍ ***
    $query = "SELECT * FROM registro_usuarios WHERE LOWER(email) = LOWER(?)"; 
    $stmt = $conexion->prepare($query);
    if (!$stmt) { throw new Exception("Error al preparar la consulta de búsqueda."); }
    
    // Solo se enlaza el email ("s" de string)
    // Se usa $email (el valor original) y la función LOWER() de SQL se encarga de la comparación
    $stmt->bind_param("s", $email); 
    $stmt->execute();
    $resultado = $stmt->get_result();
    $usuario = $resultado->fetch_assoc();
    $stmt->close();

    if ($usuario) {
        // --- Usuario ya existe ---
        $userId = $usuario['id'];
        
        // Si el usuario existe, se actualiza para asegurar que tenga el google_id
        // y esté verificado, vinculando la cuenta de Google al email existente.
        if (empty($usuario['google_id']) || $usuario['verificado'] != 1) {
            $updateQuery = "UPDATE registro_usuarios SET google_id = ?, verificado = 1 WHERE id = ?";
            $updateStmt = $conexion->prepare($updateQuery);
            if (!$updateStmt) { throw new Exception("Error al preparar la consulta de actualización."); }
            $updateStmt->bind_param("si", $googleId, $userId);
            $updateStmt->execute();
            $updateStmt->close();
        }

        $response = [
            "success" => true,
            "message" => "Usuario autenticado y/o vinculado correctamente.",
            "usuario" => [
                "id" => $userId,
                "email" => $usuario['email'],
                "fullName" => $usuario['nombre'] ?: $usuario['nombre'],
                "tipo_usuario" => $usuario['tipo_usuario']
            ]
        ];
        echo json_encode($response);

    } else {
        // --- Usuario no existe, hay que crearlo ---
        $tipoUsuario = 'alumno'; // Por defecto para registros con Google
        $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT); // Contraseña aleatoria segura
        $defaultPhone = '000000000'; // Valor predeterminado
        $defaultCountryCode = 'NA'; // Valor predeterminado

        $insertQuery = "INSERT INTO registro_usuarios (nombre, email, password, tipo_usuario, verificado, google_id, fecha_registro, telefono, codigo_pais) VALUES (?, ?, ?, ?, 1, ?, NOW(), ?, ?)";
        $insertStmt = $conexion->prepare($insertQuery);
        if (!$insertStmt) { throw new Exception("Error al preparar la consulta de inserción: " . $conexion->error); }
        $insertStmt->bind_param("sssssss", $fullName, $email, $passwordHash, $tipoUsuario, $googleId, $defaultPhone, $defaultCountryCode);
        
        if ($insertStmt->execute()) {
            $newUserId = $insertStmt->insert_id;
            $response = [
                "success" => true,
                "message" => "Usuario registrado y verificado con Google exitosamente.",
                "usuario" => [
                    "id" => $newUserId,
                    "email" => $email,
                    "fullName" => $fullName,
                    "tipo_usuario" => $tipoUsuario
                ]
            ];
            echo json_encode($response);
        } else {
            throw new Exception("No se pudo crear el nuevo usuario: " . $insertStmt->error);
        }
        $insertStmt->close();
    }

    $conexion->close();

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Error en el servidor: " . $e->getMessage()
    ]);
}
?>