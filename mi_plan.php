<?php
// save-plan.php

// Habilitar la visualización de errores (para desarrollo)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Iniciar sesión
session_start();

// Verificar la existencia de functions.php
if (!file_exists('functions.php')) {
    die('Error: El archivo functions.php no se encuentra.');
}

// Incluir functions.php
require_once 'functions.php';

// Verificar si es una solicitud POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

// Leer el cuerpo de la solicitud
$input = file_get_contents('php://input');
$data = json_decode($input, true);

$email = $data['email'] ?? '';
$nombre_empresa = $data['nombre_empresa'] ?? '';
$plan = $data['plan'] ?? '';

if (empty($email) || empty($nombre_empresa) || empty($plan)) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos incompletos']);
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    http_response_code(500);
    echo json_encode(['error' => 'Error de conexión a la base de datos']);
    exit;
}

// Crear la tabla dashboard si no existe
$sqlCreateTable = "
    CREATE TABLE IF NOT EXISTS dashboard (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) NOT NULL,
        nombre_empresa VARCHAR(255) NOT NULL,
        plan VARCHAR(50) NOT NULL,
        fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
";
if (!$conexion->query($sqlCreateTable)) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al crear la tabla: ' . $conexion->error]);
    exit;
}

// Insertar los datos en la tabla dashboard
$stmt = $conexion->prepare("INSERT INTO dashboard (email, nombre_empresa, plan) VALUES (?, ?, ?)");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al preparar la consulta: ' . $conexion->error]);
    exit;
}
$stmt->bind_param("sss", $email, $nombre_empresa, $plan);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al guardar los datos: ' . $stmt->error]);
    exit;
}
$stmt->close();
$conexion->close();

echo json_encode(['success' => true]);
exit;
?>