<?php
session_start();

// Cargar dependencias
require_once __DIR__ . '/secrets.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/vendor/autoload.php';

use Stripe\Stripe;
use Stripe\Subscription;

// Headers
header('Content-Type: application/json');

// 1. Configurar Stripe
try {
    if (empty($stripeSecretKey)) {
        throw new Exception('Clave de Stripe no configurada');
    }
    Stripe::setApiKey($stripeSecretKey);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de configuración del servidor.']);
    exit;
}

// 2. Validar método y datos de entrada
$input = json_decode(file_get_contents('php://input'), true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Solicitud inválida.']);
    exit;
}

// 3. Validar CSRF Token
$csrf_token = $input['csrf_token'] ?? '';
if (empty($csrf_token) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token de seguridad inválido. Recarga la página.']);
    exit;
}

// 4. Validar Sesión de Usuario
if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No has iniciado sesión.']);
    exit;
}

$user_id = $_SESSION['usuario_id'];
$sub_id = $input['sub_id'] ?? null;

if (empty($sub_id) || !preg_match('/^sub_/', $sub_id)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ID de suscripción no válido.']);
    exit;
}

// 5. Conectar a la Base de Datos y verificar propiedad
$conn = conectarDB();
if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de conexión a la base de datos.']);
    exit;
}

try {
    // Verificación de seguridad: ¿Este usuario es dueño de esta suscripción?
    $stmt = $conn->prepare("SELECT user_id FROM membresias WHERE sub_id = ? AND status = 'active'");
    $stmt->bind_param("s", $sub_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception('Suscripción no encontrada o no activa.', 404);
    }
    
    $membresia = $result->fetch_assoc();
    if ($membresia['user_id'] != $user_id) {
        $stmt->close();
        // No reveles que la suscripción existe, solo que no tienen permiso.
        throw new Exception('No tienes permiso para modificar esta suscripción.', 403);
    }
    $stmt->close();

    // 6. Actualizar la suscripción en Stripe
    // Esto no la cancela ahora, solo le dice a Stripe que no la renueve.
    $subscription = Subscription::update($sub_id, [
        'cancel_at_period_end' => true,
    ]);
    
    // Obtener la fecha exacta en la que finalizará (devuelta por Stripe)
    $cancel_at_timestamp = $subscription->cancel_at;
    $cancel_at_date = date('Y-m-d H:i:s', $cancel_at_timestamp);
    $cancel_at_date_friendly = date('d/m/Y', $cancel_at_timestamp);

    // 7. Actualizar nuestra base de datos
    // Aquí se usa la nueva columna `cancel_at`.
    $stmt_update = $conn->prepare("UPDATE membresias SET cancel_at = ? WHERE sub_id = ? AND user_id = ?");
    $stmt_update->bind_param("ssi", $cancel_at_date, $sub_id, $user_id);
    $stmt_update->execute();
    $stmt_update->close();
    
    $conn->close();

    // 8. Enviar respuesta exitosa
    echo json_encode([
        'success' => true, 
        'message' => 'Tu renovación ha sido cancelada.',
        'cancel_at_date' => $cancel_at_date_friendly // Enviar la fecha formateada al frontend
    ]);

} catch (Exception $e) {
    $conn->close();
    $code = $e->getCode() >= 400 ? $e->getCode() : 500;
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
}
?>