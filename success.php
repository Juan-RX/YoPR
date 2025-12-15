<?php
// success.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if (!file_exists(__DIR__ . '/vendor/autoload.php') || !file_exists(__DIR__ . '/secrets.php')) {
    die("Error: Faltan archivos de configuración esenciales.");
}
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/secrets.php';

if (empty($stripeSecretKey)) {
    die("Error: Clave secreta de Stripe no definida.");
}

$sessionId = $_GET['session_id'] ?? '';
if (empty($sessionId)) {
    die("Error: No se proporcionó un ID de sesión.");
}

\Stripe\Stripe::setApiKey($stripeSecretKey);

$planName = 'tu plan'; // Valor por defecto

try {
    $checkoutSession = \Stripe\Checkout\Session::retrieve($sessionId);
    if (isset($checkoutSession->metadata['plan_name'])) {
        $planName = $checkoutSession->metadata['plan_name'];
    }
} catch (\Stripe\Exception\ApiErrorException $e) {
    error_log("Error al recuperar sesión en success.php (no crítico): " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pago Exitoso - YoPracticando</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .success-container { text-align: center; background: white; padding: 40px; border-radius: 10px; box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1); }
        .checkmark { width: 50px; height: 50px; border-radius: 50%; display: inline-block; border: 5px solid #4CAF50; position: relative; margin-bottom: 20px; }
        .checkmark::after { content: ''; position: absolute; width: 10px; height: 20px; border: solid #4CAF50; border-width: 0 5px 5px 0; transform: rotate(45deg); top: 5px; left: 18px; }
        h1 { color: #333; font-size: 2em; margin-bottom: 10px; }
        p { color: #666; font-size: 1em; }
    </style>
</head>
<body>
    <div class="success-container">
        <div class="checkmark"></div>
        <h1>¡Pago Exitoso!</h1>
        <p>Hemos recibido tu pago para el plan <?php echo htmlspecialchars($planName); ?>.</p>
        <p>Tu suscripción se está activando.</p>
        <p>Serás redirigido en unos segundos...</p>
    </div>
    <script>
        setTimeout(() => {
            window.location.href = 'checkout.php';
        }, 5000);
    </script>
</body>
</html>