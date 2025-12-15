<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json'); // Asegurar que siempre devuelva JSON

if (!file_exists('functions.php')) {
    http_response_code(500);
    echo json_encode(['error' => 'functions.php no encontrado']);
    exit;
}
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$email = $input['email'] ?? '';
$nombre_empresa = $input['nombre_empresa'] ?? '';
$plan = $input['plan'] ?? '';
$payment_method = $input['payment_method'] ?? 'Desconocido';
$amount_paid = floatval($input['amount_paid'] ?? 0);
$payment_date = $input['payment_date'] ?? date('Y-m-d H:i:s');

if (empty($email) || empty($nombre_empresa) || empty($plan)) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos incompletos']);
    exit;
}

if ($amount_paid < 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Monto inválido']);
    exit;
}

$conexion = conectarDB();
if (!$conexion) {
    http_response_code(500);
    echo json_encode(['error' => 'Error de conexión a la base de datos']);
    exit;
}

try {
    $stmt = $conexion->prepare("INSERT INTO dashboard (email, nombre_empresa, plan, payment_method, amount_paid, payment_date, fecha_registro) 
                               VALUES (?, ?, ?, ?, ?, ?, NOW()) 
                               ON DUPLICATE KEY UPDATE 
                               plan = ?, payment_method = ?, amount_paid = ?, payment_date = ?, fecha_registro = NOW()");
    if ($stmt === false) {
        throw new Exception("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("ssssdssssd", $email, $nombre_empresa, $plan, $payment_method, $amount_paid, $payment_date, $plan, $payment_method, $amount_paid, $payment_date);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta: " . $stmt->error);
    }
    error_log("Datos guardados: email=$email, plan=$plan, amount_paid=$amount_paid");
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    error_log("Error al guardar: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
} finally {
    if ($stmt) $stmt->close();
    if ($conexion) $conexion->close();
}
exit;