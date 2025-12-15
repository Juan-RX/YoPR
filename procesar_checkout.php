<?php
// procesar_checkout.php

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');

header('Content-Type: application/json');

function sendResponse($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Incluir dependencias
require_once __DIR__ . '/secrets.php';
require_once __DIR__ . '/vendor/autoload.php';

if (empty($stripeSecretKey)) {
    sendResponse(['error' => 'Clave secreta de Stripe no configurada.'], 500);
}

\Stripe\Stripe::setApiKey($stripeSecretKey);

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Solicitud JSON inválida.');
    }

    $priceId = $input['priceId'] ?? '';
    $planName = $input['planName'] ?? '';

    if (empty($priceId) || !preg_match('/^price_/', $priceId)) {
        throw new Exception('ID de precio inválido o vacío.');
    }
    if (empty($planName)) {
        throw new Exception('Nombre del plan no proporcionado.');
    }

    $session = \Stripe\Checkout\Session::create([
        'payment_method_types' => ['card'],
        'line_items' => [['price' => $priceId, 'quantity' => 1]],
        'mode' => 'subscription', // Cambia a 'payment' si es un pago único
        'success_url' => 'https://yopracticando.com/success.php?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => 'https://yopracticando.com/cancel.php',
        'metadata' => ['plan_name' => $planName]
    ]);

    sendResponse(['url' => $session->url]);

} catch (\Stripe\Exception\ApiErrorException $e) {
    error_log("Error de Stripe: " . $e->getError()->message);
    sendResponse(['error' => "Error de Stripe: " . $e->getError()->message], 400);
} catch (Exception $e) {
    error_log('Error: ' . $e->getMessage());
    sendResponse(['error' => $e->getMessage()], 500);
}
?>