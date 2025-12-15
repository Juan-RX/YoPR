<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json'); // Asegurar que siempre devuelva JSON

if (!file_exists('enviar_correo.php')) {
    http_response_code(500);
    echo json_encode(['error' => 'El archivo enviar_correo.php no se encuentra']);
    exit;
}
require_once 'enviar_correo.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos JSON inválidos']);
    exit;
}

$email = $data['email'] ?? '';
$nombre_empresa = $data['nombre_empresa'] ?? '';
$plan = $data['plan'] ?? '';
$payment_method = $data['payment_method'] ?? 'Desconocido';
$amount_paid = floatval($data['amount_paid'] ?? 0);
$payment_date = $data['payment_date'] ?? date('Y-m-d H:i:s');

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

// Preparar el asunto y el mensaje del correo
$asunto = "¡Tu suscripción ha sido registrada exitosamente!";
$mensaje = "
    <h2>¡Felicidades, " . htmlspecialchars($nombre_empresa) . "!</h2>
    <p>Tu suscripción al plan <strong>" . htmlspecialchars($plan) . "</strong> ha sido registrada exitosamente con la siguiente información:</p>
    <ul>
        <li><strong>Correo asociado:</strong> " . htmlspecialchars($email) . "</li>
        <li><strong>Nombre de la empresa:</strong> " . htmlspecialchars($nombre_empresa) . "</li>
        <li><strong>Plan:</strong> " . htmlspecialchars($plan) . "</li>
        <li><strong>Método de pago:</strong> " . htmlspecialchars($payment_method) . "</li>
        <li><strong>Monto pagado:</strong> " . htmlspecialchars(number_format($amount_paid, 2)) . " MXN</li>
        <li><strong>Fecha del pago:</strong> " . htmlspecialchars($payment_date) . "</li>
    </ul>
    <p>Ahora puedes disfrutar de todas las funcionalidades que ofrece tu plan en YoPracticando.</p>
    <p>Si tienes alguna pregunta, no dudes en contactarnos a <a href='mailto:soporte@yopracticando.com'>soporte@yopracticando.com</a>.</p>
    <p>¡Gracias por elegirnos!</p>
    <p>El equipo de YoPracticando</p>
";

try {
    enviarCorreo($email, $asunto, $mensaje);
    error_log("Correo enviado a: $email, plan: $plan");
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    error_log("Error al enviar correo: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al enviar el correo: ' . $e->getMessage()]);
}
exit;