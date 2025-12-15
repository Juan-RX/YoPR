<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
require_once 'db_functions.php';

$method = $_SERVER['REQUEST_METHOD'];
$id_usuario = $_GET['id'] ?? null;

// Manejo de solicitud GET para obtener datos del usuario
if ($method === 'GET' && $id_usuario) {
    if (!$id_usuario) {
        echo json_encode(["success" => false, "message" => "Falta el id de usuario"]);
        exit;
    }

    try {
        $conexion = conectarDB();
        if (!$conexion) {
            throw new Exception("Error de conexión a la base de datos");
        }

        $query = "SELECT ru.id, ru.email, ru.codigo_pais, ru.telefono, ru.nombre_usuario, ru.tipo_usuario, ru.nombre_empresa, ru.fecha_registro, ru.verificado, ru.habilidades, pi.nombre, pi.apellido 
                  FROM registro_usuarios ru 
                  LEFT JOIN perfil_infob pi ON ru.id = pi.usuario_id 
                  WHERE ru.id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $id_usuario);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            echo json_encode(["success" => false, "message" => "Usuario no encontrado en registro_usuarios"]);
            exit;
        }

        $usuario = $result->fetch_assoc();
        $stmt->close();
        $conexion->close();

        echo json_encode(["success" => true, "usuario" => $usuario]);

    } catch (Exception $e) {
        echo json_encode(["success" => false, "message" => "Error en el servidor: " . $e->getMessage()]);
    }
    exit;
}

// Manejo de solicitud POST para autenticar/vincular usuario
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!isset($data['email']) || !isset($data['fullName']) || !isset($data['googleId'])) {
        echo json_encode(["success" => false, "message" => "Faltan datos requeridos"]);
        exit;
    }

    $email = $data['email'];
    $fullName = $data['fullName'];
    $googleId = $data['googleId'];
    $photoURL = $data['photoURL'] ?? null;

    try {
        $conexion = conectarDB();
        if (!$conexion) {
            throw new Exception("Error de conexión a la base de datos");
        }

        $conexion->begin_transaction();

        // Verificar si el usuario existe
        $queryCheck = "SELECT id FROM registro_usuarios WHERE email = ? OR google_id = ?";
        $stmtCheck = $conexion->prepare($queryCheck);
        $stmtCheck->bind_param("ss", $email, $googleId);
        $stmtCheck->execute();
        $resultCheck = $stmtCheck->get_result();

        if ($resultCheck->num_rows > 0) {
            $user = $resultCheck->fetch_assoc();
            $userId = $user['id'];

            // Actualizar registro_usuarios
            $queryUpdate = "UPDATE registro_usuarios SET google_id = ?, nombre_usuario = ? WHERE id = ?";
            $stmtUpdate = $conexion->prepare($queryUpdate);
            $stmtUpdate->bind_param("ssi", $googleId, $fullName, $userId);
            $stmtUpdate->execute();
            $stmtUpdate->close();

            // Actualizar o insertar en perfil_infob
            $queryProfile = "INSERT INTO perfil_infob (usuario_id, nombre, foto) 
                            VALUES (?, ?, ?) 
                            ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), foto = VALUES(foto)";
            $stmtProfile = $conexion->prepare($queryProfile);
            $stmtProfile->bind_param("iss", $userId, $fullName, $photoURL);
            $stmtProfile->execute();
            $stmtProfile->close();
        } else {
            // Insertar nuevo usuario
            $queryInsert = "INSERT INTO registro_usuarios (email, nombre_usuario, google_id, tipo_usuario) 
                           VALUES (?, ?, ?, 'alumno')";
            $stmtInsert = $conexion->prepare($queryInsert);
            $stmtInsert->bind_param("sss", $email, $fullName, $googleId);
            $stmtInsert->execute();
            $userId = $conexion->insert_id;
            $stmtInsert->close();

            // Insertar en perfil_infob
            $queryProfile = "INSERT INTO perfil_infob (usuario_id, nombre, foto) VALUES (?, ?, ?)";
            $stmtProfile = $conexion->prepare($queryProfile);
            $stmtProfile->bind_param("iss", $userId, $fullName, $photoURL);
            $stmtProfile->execute();
            $stmtProfile->close();
        }

        $conexion->commit();
        $stmtCheck->close();
        $conexion->close();

        echo json_encode([
            "success" => true,
            "message" => "Usuario autenticado y/o vinculado correctamente.",
            "usuario" => ["id" => $userId, "email" => $email, "fullName" => $fullName, "tipo_usuario" => "alumno"]
        ]);

    } catch (Exception $e) {
        $conexion->rollback();
        echo json_encode(["success" => false, "message" => "Error en el servidor: " . $e->getMessage()]);
    }
    exit;
}

// Si no es GET ni POST válido
echo json_encode(["success" => false, "message" => "Método no permitido"]);
?>