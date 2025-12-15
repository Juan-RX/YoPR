<?php
session_start();

// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Environment configuration
if (getenv('APP_ENV') === 'development') {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(E_ALL);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/logs/php_errors.log');
}

function logError($message, $context = []) {
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? ' | Context: ' . json_encode($context) : '';
    error_log("[$timestamp] PASARELA: $message$contextStr");
}

// Force HTTPS
if (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on') {
    if (php_sapi_name() !== 'cli') {
        header("Location: https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
        exit();
    }
}

try {
    if (!file_exists(__DIR__ . '/functions.php')) {
        throw new Exception('El archivo functions.php no existe');
    }
    require_once __DIR__ . '/functions.php';
    
    if (!file_exists(__DIR__ . '/secrets.php')) {
        throw new Exception('El archivo secrets.php no existe');
    }
    require_once __DIR__ . '/secrets.php';
    
    if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
        throw new Exception('Stripe SDK no instalado. Ejecuta: composer require stripe/stripe-php');
    }
    require __DIR__ . '/vendor/autoload.php';
    
} catch (Exception $e) {
    logError('Error cargando dependencias: ' . $e->getMessage());
    header("Location: https://yopracticando.com/planes.php?error=3");
    exit();
}

use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\Subscription;

try {
    if (empty($stripeSecretKey) || empty($stripePublishableKey)) {
        throw new Exception("Claves de Stripe no configuradas en secrets.php");
    }
    
    Stripe::setApiKey($stripeSecretKey);
    logError("Stripe configurado correctamente");
    
} catch (Exception $e) {
    logError("Error configurando Stripe: " . $e->getMessage());
    header("Location: https://yopracticando.com/planes.php?error=3");
    exit();
}

$priceIds = [
    'basico' => [
        'mensual' => 'price_1S6GZtH0kpgdEo6U0tTbmK07',
        'anual' => 'price_1RGekOH0kpgdEo6UTK8saFZ2'
    ],
    'profesional' => [
        'mensual' => 'price_1SH7OmH0kpgdEo6USVLfNV2h',
        'anual' => 'price_1SH7S2H0kpgdEo6Ueab1gOYs'
    ],
    'empresarial' => [
        'mensual' => 'price_1SH7Q0H0kpgdEo6U2dLyIaDt',
        'anual' => 'price_1SH7TKH0kpgdEo6U2sED6rnU'
    ]
];

// Jerarquía de planes
$planHierarchy = [
    'basico' => 1,
    'profesional' => 2,
    'empresarial' => 3
];

// Configuración de cupones
$couponConfig = [
    'enabled' => true,
    'max_attempts' => 3,
    'timeout' => 5000
];

$plan = strtolower(filter_input(INPUT_GET, 'plan', FILTER_SANITIZE_STRING) ?? '');
$period = strtolower(filter_input(INPUT_GET, 'period', FILTER_SANITIZE_STRING) ?? 'mensual');
$currency = strtolower(filter_input(INPUT_GET, 'currency', FILTER_SANITIZE_STRING) ?? 'mxn');

$period = ($period === 'monthly') ? 'mensual' : (($period === 'annual') ? 'anual' : $period);

logError("Parámetros recibidos", [
    'plan' => $plan,
    'period' => $period,
    'currency' => $currency
]);

if (!array_key_exists($plan, $priceIds) || !in_array($period, ['mensual', 'anual']) || $currency !== 'mxn') {
    logError("Parámetros inválidos", [
        'plan' => $plan,
        'period' => $period,
        'currency' => $currency
    ]);
    header("Location: https://yopracticando.com/planes.php?error=1");
    exit();
}

if ($plan === 'basico') {
    $userId = urlencode($_SESSION['usuario_id'] ?? '');
    $email = urlencode($_SESSION['usuario_email'] ?? '');
    logError("Redirigiendo a activación de plan básico", [
        'user_id' => $userId,
        'email' => $email
    ]);
    header("Location: https://yopracticando.com/activate_free_plan.php?plan=$plan&period=$period&user_id=$userId&email=$email");
    exit();
}

// ==========================================
// CALCULAR PRECIO CON DIFERENCIA (UPGRADE)
// ==========================================

$isUpgrade = false;
$isDowngrade = false;
$upgradeDifference = null;
$existingPlan = null;
$currentPlanPrice = 0;

try {
    $user_id = $_SESSION['usuario_id'] ?? null;
    
    if ($user_id) {
        $conn = conectarDB();
        if ($conn) {
            $conn->set_charset("utf8mb4");
            
            // Buscar suscripción activa
            $stmt = $conn->prepare("
                SELECT sub_id, plan, period
                FROM membresias 
                WHERE user_id = ? 
                AND status = 'active' 
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            
            $stmt->bind_param("s", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $existingSubscription = $result->fetch_assoc();
            $stmt->close();
            $conn->close();
            
            if ($existingSubscription) {
                $existingPlan = $existingSubscription['plan'];
                $existingPeriod = $existingSubscription['period'];
                $period_for_db = ($period === 'anual') ? 'anual' : 'mensual';
                
                $currentLevel = $planHierarchy[$existingPlan] ?? 0;
                $newLevel = $planHierarchy[$plan] ?? 0;
                
                // Detectar si es upgrade (plan superior o mismo plan pero período diferente)
                $isPeriodChange = ($existingPeriod !== $period_for_db);
                $isPlanUpgrade = ($newLevel > $currentLevel);
                
                if ($isPlanUpgrade || $isPeriodChange) {
                    $isUpgrade = true;
                    
                    // Normalizar el período existente al formato 'mensual'/'anual'
                    $normalizedExistingPeriod = ($existingPeriod === 'annual' || $existingPeriod === 'anual') ? 'anual' : 'mensual';
                    
                    // Obtener precio REAL del plan actual desde Stripe
                    try {
                        // Usar el período normalizado
                        $currentPriceId = $priceIds[$existingPlan][$normalizedExistingPeriod];
                        $currentPrice = \Stripe\Price::retrieve($currentPriceId);
                        $currentPlanPrice = $currentPrice->unit_amount; // En centavos
                        
                        logError("Current plan price from Stripe", [
                            'plan' => $existingPlan,
                            'period' => $normalizedExistingPeriod,
                            'price_id' => $currentPriceId,
                            'amount' => $currentPlanPrice
                        ]);
                    } catch (Exception $e) {
                        logError("Error getting current plan price from Stripe: " . $e->getMessage());
                    }
                    
                    logError("Detected change", [
                        'from' => $existingPlan,
                        'to' => $plan,
                        'from_period' => $existingPeriod,
                        'to_period' => $period_for_db,
                        'is_period_change' => $isPeriodChange,
                        'is_plan_upgrade' => $isPlanUpgrade,
                        'current_price' => $currentPlanPrice
                    ]);
                } elseif ($newLevel < $currentLevel && $existingPeriod === $period_for_db) {
                    $isDowngrade = true;
                }
            }
        }
    }
} catch (Exception $e) {
    logError("Error checking existing subscription: " . $e->getMessage());
}

// Obtener precio del nuevo plan
try {
    $priceId = $priceIds[$plan][$period];
    logError("Obteniendo precio de Stripe", ['price_id' => $priceId]);
    
    $price = \Stripe\Price::retrieve($priceId);
    $unitAmount = $price->unit_amount; // Precio completo en centavos
    
    if ($unitAmount <= 0) {
        throw new Exception("Monto inválido: $unitAmount");
    }
    
    // Si es upgrade, calcular la diferencia simple
    if ($isUpgrade && $currentPlanPrice > 0) {
        $upgradeDifference = $unitAmount - $currentPlanPrice; // Ambos en centavos
        
        logError("Upgrade difference calculation", [
            'current_amount_stripe' => $currentPlanPrice,
            'new_amount_stripe' => $unitAmount,
            'difference' => $upgradeDifference
        ]);
    }
    
    // CORRECCIÓN CRÍTICA: Definir claramente los montos
    $displayAmount = ($upgradeDifference !== null && $upgradeDifference > 0) ? $upgradeDifference : $unitAmount;
    $displayPrice = '$' . number_format($displayAmount / 100, 2) . ' MXN';
    
    // NUEVO: Monto base para cálculos de cupones
    $baseAmountForCoupons = $displayAmount; // Este es el monto que el usuario realmente paga hoy
    
    $periodText = ($period === 'anual') ? 'anual' : 'mensual';
    $planName = ucfirst(str_replace(
        ['basico', 'profesional', 'empresarial'], 
        ['Básico', 'Profesional', 'Empresarial'], 
        $plan
    ));
    
    logError("Precio obtenido exitosamente", [
        'plan' => $planName,
        'period' => $periodText,
        'full_amount' => $unitAmount,
        'display_amount' => $displayAmount,
        'base_amount_coupons' => $baseAmountForCoupons,
        'display_price' => $displayPrice,
        'is_upgrade' => $isUpgrade,
        'shows_difference' => $upgradeDifference !== null
    ]);
    
} catch (\Exception $e) {
    logError("Error obteniendo precio de Stripe: " . $e->getMessage(), [
        'price_id' => $priceId ?? 'N/A',
        'plan' => $plan,
        'period' => $period
    ]);
    header("Location: https://yopracticando.com/planes.php?error=2");
    exit();
}

$_SESSION['plan'] = $plan;
$_SESSION['period'] = $period;
$_SESSION['price_id'] = $priceId;
$_SESSION['display_price'] = $displayPrice;
$_SESSION['unit_amount'] = $unitAmount;
$_SESSION['display_amount'] = $displayAmount;
$_SESSION['base_amount_coupons'] = $baseAmountForCoupons;
$_SESSION['is_upgrade'] = $isUpgrade;
$_SESSION['existing_plan'] = $existingPlan;
$_SESSION['original_amount'] = $unitAmount;

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>YoPracticando - Pago Seguro</title>
    <script src="https://js.stripe.com/v3/"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    <?php include './userbar.php'; ?>
    <?php include './sidebar.php'; ?>  
    <style>
/* ... [EL CSS COMPLETO SE MANTIENE IGUAL] ... */
:root {
    --sb-lg: 250px;
    --sb-sm: 70px;
    --ub-h-desktop: 72px;
    --ub-h-mobile: 56px;
    --ub-h: var(--ub-h-desktop);
    --primary: #0066ff;
    --primary-dark: #0052cc;
    --success: #10b981;
    --error: #ef4444;
    --warning: #f59e0b;
    --text-dark: #1e293b;
    --text-light: #64748b;
    --bg-light: #f8fafc;
    --shadow-sm: 0 2px 8px rgba(0,0,0,0.08);
    --shadow-md: 0 8px 24px rgba(0,0,0,0.12);
    --shadow-lg: 0 20px 40px rgba(0,0,0,0.15);
}

* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    font-family: 'Inter', sans-serif;
    background: linear-gradient(135deg, #f8fafc 0%, #e8ecff 100%);
    min-height: 100vh;
    color: var(--text-dark);
    line-height: 1.6;
}

.contenedor-principal, .main-with-sidebar {
    position: absolute;
    left: var(--sb-sm);
    right: 0;
    top: 0;
    min-height: 100vh;
    transition: left 0.3s ease;
    padding: 24px;
    padding-top: calc(var(--ub-h) + 20px);
}

.sidebar:hover + .contenedor-principal,
.sidebar:hover ~ .main-with-sidebar { left: var(--sb-lg); }

@media (max-width: 1024px) {
    .contenedor-principal, .main-with-sidebar { left: var(--sb-sm); }
}

@media (max-width: 640px) {
    :root { --ub-h: var(--ub-h-mobile); }
    .contenedor-principal, .main-with-sidebar {
        position: static;
        padding: 16px;
        padding-top: calc(var(--ub-h) + 12px);
    }
}

.payment-container {
    max-width: 1100px;
    margin: 0 auto;
    display: grid;
    grid-template-columns: 1.2fr 0.8fr;
    gap: 32px;
    align-items: start;
}

@media (max-width: 968px) {
    .payment-container { grid-template-columns: 1fr; }
    .payment-summary-card { order: -1; position: static !important; }
}

.card {
    background: #fff;
    border-radius: 20px;
    padding: 40px;
    box-shadow: var(--shadow-md);
    border: 1px solid rgba(0,0,0,0.05);
}

@media (max-width: 640px) {
    .card { padding: 24px; }
}

/* Header con Logo */
.header {
    text-align: center;
    margin-bottom: 40px;
}

.logo-badge {
    width: 80px;
    height: 80px;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
    box-shadow: 0 8px 24px rgba(0,102,255,0.3);
    animation: float 3s ease-in-out infinite;
    overflow: hidden;
    background: white;
    border: 3px solid #f0f5ff;
}

.logo-badge img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    padding: 8px;
}

@keyframes float {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-8px); }
}

.title {
    font-size: 32px;
    font-weight: 800;
    color: var(--text-dark);
    margin-bottom: 8px;
    letter-spacing: -0.5px;
}

.subtitle {
    font-size: 16px;
    color: var(--text-light);
}

@media (max-width: 640px) {
    .logo-badge { width: 64px; height: 64px; }
    .title { font-size: 24px; }
    .subtitle { font-size: 14px; }
}

/* Progress Stepper Mejorado */
.stepper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 48px;
    padding: 0 20px;
    position: relative;
}

.stepper::before {
    content: '';
    position: absolute;
    top: 22px;
    left: 80px;
    right: 80px;
    height: 4px;
    background: #e2e8f0;
    z-index: 0;
    border-radius: 2px;
}

.stepper-progress {
    position: absolute;
    top: 22px;
    left: 80px;
    height: 4px;
    background: linear-gradient(90deg, var(--success), var(--primary));
    transition: width 0.6s cubic-bezier(0.4, 0, 0.2, 1);
    z-index: 1;
    box-shadow: 0 0 16px rgba(0,102,255,0.6);
    border-radius: 2px;
}

.step {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
    position: relative;
    z-index: 2;
}

.step-circle {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #fff;
    border: 3px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 16px;
    color: #94a3b8;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
}

.step.completed .step-circle {
    border-color: var(--success);
    background: var(--success);
    color: #fff;
    transform: scale(1);
    animation: checkmark 0.4s ease;
}

.step.active .step-circle {
    border-color: var(--primary);
    background: linear-gradient(135deg, var(--primary), #00c6ff);
    color: #fff;
    box-shadow: 0 6px 20px rgba(0,102,255,0.4);
    transform: scale(1.15);
    animation: pulse 2s ease-in-out infinite;
}

@keyframes pulse {
    0%, 100% { box-shadow: 0 6px 20px rgba(0,102,255,0.4); }
    50% { box-shadow: 0 6px 30px rgba(0,102,255,0.6); }
}

@keyframes checkmark {
    0% { transform: scale(0.8); }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); }
}

.step-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--text-light);
    transition: color 0.3s ease;
}

.step.active .step-label,
.step.completed .step-label {
    color: var(--text-dark);
    font-weight: 700;
}

@media (max-width: 640px) {
    .stepper { padding: 0 10px; }
    .stepper::before { left: 50px; right: 50px; }
    .stepper-progress { left: 50px; }
    .step-circle { width: 38px; height: 38px; font-size: 14px; }
    .step-label { font-size: 11px; }
}

.form-section {
    margin-bottom: 32px;
}

.section-title {
    font-size: 18px;
    font-weight: 700;
    color: var(--text-dark);
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.section-icon {
    width: 38px;
    height: 38px;
    background: linear-gradient(135deg, var(--primary), #00c6ff);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 16px;
    box-shadow: 0 4px 12px rgba(0,102,255,0.25);
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.form-grid.full { grid-template-columns: 1fr; }

@media (max-width: 640px) {
    .form-grid { grid-template-columns: 1fr; }
}

.input-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
    position: relative;
}

.input-label {
    font-size: 14px;
    font-weight: 600;
    color: var(--text-dark);
    display: flex;
    align-items: center;
    gap: 6px;
}

.input-field {
    padding: 14px 16px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 15px;
    font-family: inherit;
    transition: all 0.2s ease;
    background: #f8fafc;
    outline: none;
}

.input-field:hover {
    border-color: #cbd5e1;
}

.input-field:focus {
    border-color: var(--primary);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(0,102,255,0.1);
    transform: translateY(-1px);
}

.input-field.error {
    border-color: var(--error);
    background: #fef2f2;
    animation: shake 0.4s ease;
}

.input-field.success {
    border-color: var(--success);
    background: #f0fdf4;
}

.input-field.touched:invalid {
    border-color: var(--warning);
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-8px); }
    75% { transform: translateX(8px); }
}

textarea.input-field {
    min-height: 100px;
    resize: vertical;
}

.input-icon {
    position: absolute;
    right: 14px;
    top: 44px;
    font-size: 18px;
    transition: all 0.3s ease;
    pointer-events: none;
}

.input-icon.success {
    color: var(--success);
    animation: checkPop 0.4s ease;
}

.input-icon.error {
    color: var(--error);
}

@keyframes checkPop {
    0% { transform: scale(0); }
    50% { transform: scale(1.3); }
    100% { transform: scale(1); }
}

.error-message {
    font-size: 13px;
    color: var(--error);
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 500;
    opacity: 0;
    max-height: 0;
    overflow: hidden;
    transition: all 0.3s ease;
}

.error-message.active {
    opacity: 1;
    max-height: 30px;
    margin-top: 4px;
}

.country-select-wrapper {
    position: relative;
}

.country-select-trigger {
    width: 100%;
    padding: 14px 16px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 15px;
    background: #f8fafc;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: space-between;
    transition: all 0.2s ease;
}

.country-select-trigger:hover {
    border-color: #cbd5e1;
}

.country-select-trigger.open,
.country-select-trigger:focus {
    border-color: var(--primary);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(0,102,255,0.1);
}

.selected-country {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 15px;
}

.country-flag {
    font-size: 20px;
    display: flex;
    align-items: center;
}

.country-dropdown {
    position: absolute;
    top: calc(100% + 8px);
    left: 0;
    right: 0;
    background: #fff;
    border: 2px solid var(--primary);
    border-radius: 12px;
    max-height: 280px;
    overflow-y: auto;
    z-index: 100;
    opacity: 0;
    transform: translateY(-10px);
    visibility: hidden;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 12px 32px rgba(0,0,0,0.15);
}

.country-dropdown.open {
    opacity: 1;
    transform: translateY(0);
    visibility: visible;
}

.country-option {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    cursor: pointer;
    transition: all 0.2s ease;
    border-bottom: 1px solid #f1f5f9;
}

.country-option:hover {
    background: linear-gradient(90deg, #f0f9ff 0%, #e0f2fe 100%);
    padding-left: 20px;
}

.country-option:last-child {
    border-bottom: none;
}

.country-option .country-flag {
    font-size: 22px;
}

.country-name {
    flex: 1;
    font-size: 15px;
    font-weight: 500;
}

.country-code {
    font-size: 13px;
    color: var(--text-light);
    font-weight: 600;
}

.card-simulator {
    perspective: 1000px;
    margin-bottom: 24px;
}

.credit-card {
    width: 100%;
    height: 220px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 20px;
    padding: 28px;
    color: #fff;
    position: relative;
    overflow: hidden;
    box-shadow: 0 20px 60px rgba(102,126,234,0.4);
    transition: all 0.4s ease;
    cursor: pointer;
}

.credit-card:hover {
    transform: translateY(-8px) rotateX(5deg);
    box-shadow: 0 30px 70px rgba(102,126,234,0.5);
}

.credit-card::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
    pointer-events: none;
}

.credit-card::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    height: 100px;
    background: linear-gradient(to top, rgba(0,0,0,0.2), transparent);
    pointer-events: none;
}

.card-chip {
    width: 55px;
    height: 42px;
    background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);
    border-radius: 8px;
    margin-bottom: 28px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    animation: chipShine 3s ease-in-out infinite;
}

@keyframes chipShine {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.9; }
}

.card-chip::before {
    content: '';
    position: absolute;
    top: 8px;
    left: 8px;
    right: 8px;
    bottom: 8px;
    border: 1px solid rgba(0,0,0,0.15);
    border-radius: 4px;
}

.card-number {
    font-size: 24px;
    font-weight: 600;
    letter-spacing: 4px;
    margin-bottom: 24px;
    font-family: 'Courier New', monospace;
    text-shadow: 0 2px 4px rgba(0,0,0,0.2);
    transition: all 0.3s ease;
}

.card-number.typing {
    animation: cardGlow 0.3s ease;
}

@keyframes cardGlow {
    0%, 100% { text-shadow: 0 2px 4px rgba(0,0,0,0.2); }
    50% { text-shadow: 0 0 20px rgba(255,255,255,0.8); }
}

.card-footer {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
}

.card-holder {
    font-size: 11px;
    text-transform: uppercase;
    opacity: 0.9;
    letter-spacing: 1px;
}

.card-holder-name {
    font-size: 17px;
    font-weight: 700;
    margin-top: 6px;
    text-transform: uppercase;
    text-shadow: 0 2px 4px rgba(0,0,0,0.2);
    letter-spacing: 1.5px;
    transition: all 0.3s ease;
}

.card-holder-name.typing {
    animation: textPulse 0.3s ease;
}

@keyframes textPulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.05); }
}

.card-expiry {
    text-align: right;
    font-size: 11px;
    text-transform: uppercase;
    opacity: 0.9;
    letter-spacing: 1px;
}

.card-expiry-date {
    font-size: 17px;
    font-weight: 700;
    margin-top: 6px;
    text-shadow: 0 2px 4px rgba(0,0,0,0.2);
    letter-spacing: 2px;
    transition: all 0.3s ease;
}

.card-expiry-date.typing {
    animation: textPulse 0.3s ease;
}

.card-brand {
    position: absolute;
    top: 28px;
    right: 28px;
    font-size: 36px;
    opacity: 0.95;
    filter: drop-shadow(0 2px 8px rgba(0,0,0,0.3));
    transition: all 0.3s ease;
}

.card-brand.detected {
    animation: brandBounce 0.5s ease;
}

@keyframes brandBounce {
    0% { transform: scale(0.8); opacity: 0; }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); opacity: 0.95; }
}

@media (max-width: 640px) {
    .credit-card { height: 200px; padding: 24px; }
    .card-number { font-size: 20px; letter-spacing: 3px; }
    .card-holder-name, .card-expiry-date { font-size: 15px; }
}

.stripe-container {
    background: #f8fafc;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    margin-top: 16px;
    transition: all 0.2s ease;
}

.stripe-container:hover {
    border-color: #cbd5e1;
}

.stripe-container.focused {
    border-color: var(--primary);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(0,102,255,0.1);
    transform: translateY(-1px);
}

#card-element {
    min-height: 40px;
}

.card-info-note {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: var(--text-light);
    margin-bottom: 12px;
    padding: 10px;
    background: #f0f9ff;
    border-radius: 8px;
    border-left: 3px solid var(--primary);
}

.payment-summary-card {
    position: sticky;
    top: calc(var(--ub-h) + 24px);
}

.summary-header {
    background: linear-gradient(135deg, var(--primary) 0%, #00c6ff 100%);
    color: #fff;
    padding: 28px;
    border-radius: 16px;
    margin-bottom: 20px;
    box-shadow: 0 12px 32px rgba(0,102,255,0.35);
    position: relative;
    overflow: hidden;
}

.summary-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 60%);
}

.summary-title {
    font-size: 20px;
    font-weight: 700;
    margin-bottom: 20px;
    position: relative;
}

.summary-item {
    display: flex;
    justify-content: space-between;
    margin-bottom: 14px;
    font-size: 15px;
    position: relative;
}

.summary-total {
    border-top: 2px solid rgba(255,255,255,0.3);
    padding-top: 18px;
    margin-top: 18px;
    font-size: 22px;
    font-weight: 800;
    animation: totalPulse 2s ease-in-out infinite;
}

@keyframes totalPulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.02); }
}

.btn-pay {
    width: 100%;
    padding: 18px;
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: #fff;
    border: none;
    border-radius: 12px;
    font-size: 17px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    box-shadow: 0 8px 20px rgba(0,102,255,0.3);
    font-family: inherit;
    position: relative;
    overflow: hidden;
}

.btn-pay::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.5s ease;
}

.btn-pay:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px rgba(0,102,255,0.4);
}

.btn-pay:hover:not(:disabled)::before {
    left: 100%;
}

.btn-pay:active:not(:disabled) {
    transform: translateY(0);
}

.btn-pay:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    background: #94a3b8;
}

.security-badges {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
    justify-content: center;
}

.badge {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    background: #f1f5f9;
    border-radius: 20px;
    font-size: 13px;
    color: var(--text-light);
    font-weight: 500;
    transition: all 0.2s ease;
}

.badge:hover {
    background: #e2e8f0;
    transform: translateY(-2px);
}

.loader {
    position: fixed;
    inset: 0;
    background: rgba(255,255,255,0.95);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 20px;
    z-index: 9999;
    opacity: 0;
    visibility: hidden;
    transition: all 0.3s ease;
}

.loader.active {
    opacity: 1;
    visibility: visible;
}

.spinner {
    width: 60px;
    height: 60px;
    border: 5px solid #e2e8f0;
    border-top-color: var(--primary);
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

.loader-text {
    font-size: 16px;
    font-weight: 600;
    color: var(--text-dark);
    animation: fadeInOut 1.5s ease-in-out infinite;
}

@keyframes fadeInOut {
    0%, 100% { opacity: 0.5; }
    50% { opacity: 1; }
}

.modal {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.6);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 10000;
    opacity: 0;
    visibility: hidden;
    transition: all 0.3s ease;
    backdrop-filter: blur(4px);
}

.modal.active {
    opacity: 1;
    visibility: visible;
}

.modal-content {
    background: #fff;
    border-radius: 20px;
    padding: 36px;
    max-width: 420px;
    width: 90%;
    text-align: center;
    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
    animation: modalPop 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
    position: relative;
}

@keyframes modalPop {
    0% { transform: scale(0.7); opacity: 0; }
    100% { transform: scale(1); opacity: 1; }
}

.modal-icon {
    width: 72px;
    height: 72px;
    background: linear-gradient(135deg, #fef2f2, #fee2e2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 24px;
    color: var(--error);
    font-size: 32px;
    animation: iconBounce 0.6s ease;
}

@keyframes iconBounce {
    0% { transform: scale(0); }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); }
}

.modal-title {
    font-size: 24px;
    font-weight: 700;
    margin-bottom: 12px;
    color: var(--text-dark);
}

.modal-message {
    font-size: 15px;
    color: var(--text-light);
    margin-bottom: 28px;
    line-height: 1.6;
}

.modal-close {
    position: absolute;
    top: 16px;
    right: 16px;
    background: none;
    border: none;
    font-size: 24px;
    color: #94a3b8;
    cursor: pointer;
    transition: all 0.2s ease;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
}

.modal-close:hover {
    color: var(--error);
    background: #fef2f2;
    transform: rotate(90deg);
}

.btn-modal {
    padding: 14px 32px;
    background: var(--primary);
    color: #fff;
    border: none;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    font-family: inherit;
}

.btn-modal:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 8px 16px rgba(0,102,255,0.3);
}

/* NUEVOS ESTILOS PARA CUPONES */
.coupon-section {
    margin-bottom: 24px;
    padding: 20px;
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border-radius: 12px;
    border: 2px dashed #0ea5e9;
}

.coupon-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 16px;
}

.coupon-icon {
    width: 32px;
    height: 32px;
    background: linear-gradient(135deg, #0ea5e9, #0369a1);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 16px;
}

.coupon-title {
    font-size: 16px;
    font-weight: 700;
    color: #0369a1;
}

.coupon-input-group {
    display: flex;
    gap: 12px;
    margin-bottom: 12px;
}

.coupon-input {
    flex: 1;
    padding: 12px 16px;
    border: 2px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    transition: all 0.2s ease;
    background: white;
}

.coupon-input:focus {
    border-color: #0ea5e9;
    box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.1);
    outline: none;
}

.btn-coupon {
    padding: 12px 20px;
    background: linear-gradient(135deg, #0ea5e9, #0369a1);
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
}

.btn-coupon:hover:not(:disabled) {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
}

.btn-coupon:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
}

.coupon-result {
    padding: 12px;
    border-radius: 8px;
    margin-top: 8px;
    font-size: 14px;
    font-weight: 500;
    display: none;
}

.coupon-success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #a7f3d0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.coupon-error {
    background: #fef2f2;
    color: #991b1b;
    border: 1px solid #fecaca;
    display: flex;
    align-items: center;
    gap: 8px;
}

.coupon-loading {
    background: #fffbeb;
    color: #92400e;
    border: 1px solid #fed7aa;
    display: flex;
    align-items: center;
    gap: 8px;
}

.discount-breakdown {
    background: white;
    padding: 16px;
    border-radius: 8px;
    border-left: 4px solid #10b981;
    margin-top: 12px;
    display: none;
}

.discount-item {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 14px;
}

.discount-total {
    border-top: 1px solid #e2e8f0;
    padding-top: 8px;
    margin-top: 8px;
    font-weight: 700;
    font-size: 16px;
    color: #059669;
}

.remove-coupon {
    background: none;
    border: none;
    color: #ef4444;
    cursor: pointer;
    font-size: 12px;
    text-decoration: underline;
    margin-left: auto;
}

.coupon-applied {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #d1fae5;
    padding: 12px 16px;
    border-radius: 8px;
    border: 1px solid #a7f3d0;
}
    </style>
</head>
<body>
    <div class="contenedor-principal">
        <div class="payment-container">
            <div class="card">
                <div class="header">
                    <div class="logo-badge">
                        <img src="./Logooo Yp.png" alt="YoPracticando Logo">
                    </div>
                    <h1 class="title">Finaliza tu suscripción</h1>
                    <p class="subtitle">Completa tus datos de forma segura. Procesado por Stripe.</p>
                </div>

                <div class="stepper">
                    <div class="stepper-progress" id="stepper-progress" style="width: 60px;"></div>
                    <div class="step completed" id="step-1">
                        <div class="step-circle"><i class="fas fa-check"></i></div>
                        <span class="step-label">Plan</span>
                    </div>
                    <div class="step active" id="step-2">
                        <div class="step-circle">2</div>
                        <span class="step-label">Datos</span>
                    </div>
                    <div class="step" id="step-3">
                        <div class="step-circle">3</div>
                        <span class="step-label">Pago</span>
                    </div>
                </div>

                <div class="coupon-section" id="coupon-section">
                    <div class="coupon-header">
                        <div class="coupon-icon">
                            <i class="fas fa-tag"></i>
                        </div>
                        <h3 class="coupon-title">¿Tienes un código de descuento?</h3>
                    </div>
                    
                    <div id="coupon-input-container">
                        <div class="coupon-input-group">
                            <input 
                                type="text" 
                                class="coupon-input" 
                                id="coupon-code" 
                                placeholder="Ingresa tu código de descuento"
                                maxlength="50"
                            >
                            <button class="btn-coupon" id="apply-coupon">
                                <i class="fas fa-check"></i>
                                Aplicar
                            </button>
                        </div>
                        <div class="coupon-result" id="coupon-result"></div>
                    </div>

                    <div class="discount-breakdown" id="discount-breakdown">
                        <div class="coupon-applied">
                            <span>
                                <i class="fas fa-check-circle"></i>
                                <strong id="coupon-name">Cupón aplicado</strong>
                            </span>
                            <button class="remove-coupon" id="remove-coupon">
                                <i class="fas fa-times"></i> Quitar
                            </button>
                        </div>
                        <div class="discount-item">
                            <span>Subtotal:</span>
                            <span id="original-price"><?php echo '$' . number_format($unitAmount / 100, 2); ?> MXN</span>
                        </div>
                        <div class="discount-item">
                            <span>Descuento:</span>
                            <span id="discount-amount">-$0.00 MXN</span>
                        </div>
                        <div class="discount-item discount-total">
                            <span>Total con descuento:</span>
                            <span id="final-price"><?php echo $displayPrice; ?></span>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-icon"><i class="fas fa-user"></i></span>
                        Información Personal
                    </h2>
                    <div class="form-grid">
                        <div class="input-group">
                            <label class="input-label">Nombre completo *</label>
                            <input class="input-field" id="nombre" type="text" placeholder="Juan Pérez" value="<?php echo htmlspecialchars($_SESSION['usuario_nombre'] ?? ''); ?>">
                            <i class="fas fa-check-circle input-icon" id="nombre-icon" style="display:none;"></i>
                            <div class="error-message" id="nombre-error"></div>
                        </div>
                        <div class="input-group">
                            <label class="input-label">Correo electrónico *</label>
                            <input class="input-field" id="email" type="email" placeholder="juan@ejemplo.com" value="<?php echo htmlspecialchars($_SESSION['usuario_email'] ?? ''); ?>">
                            <i class="fas fa-check-circle input-icon" id="email-icon" style="display:none;"></i>
                            <div class="error-message" id="email-error"></div>
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="input-group country-select-wrapper">
                            <label class="input-label">País *</label>
                            <div class="country-select-trigger" id="country-trigger" tabindex="0">
                                <span class="selected-country" id="selected-country">
                                    <span class="country-flag">🇲🇽</span>
                                    <span>México</span>
                                </span>
                                <i class="fas fa-chevron-down"></i>
                            </div>
                            <div class="country-dropdown" id="country-dropdown">
                                <div class="country-option" data-value="México" data-code="+52" data-flag="🇲🇽">
                                    <span class="country-flag">🇲🇽</span>
                                    <span class="country-name">México</span>
                                    <span class="country-code">+52</span>
                                </div>
                                <div class="country-option" data-value="Estados Unidos" data-code="+1" data-flag="🇺🇸">
                                    <span class="country-flag">🇺🇸</span>
                                    <span class="country-name">Estados Unidos</span>
                                    <span class="country-code">+1</span>
                                </div>
                                <div class="country-option" data-value="Canadá" data-code="+1" data-flag="🇨🇦">
                                    <span class="country-flag">🇨🇦</span>
                                    <span class="country-name">Canadá</span>
                                    <span class="country-code">+1</span>
                                </div>
                                <div class="country-option" data-value="España" data-code="+34" data-flag="🇪🇸">
                                    <span class="country-flag">🇪🇸</span>
                                    <span class="country-name">España</span>
                                    <span class="country-code">+34</span>
                                </div>
                                <div class="country-option" data-value="Argentina" data-code="+54" data-flag="🇦🇷">
                                    <span class="country-flag">🇦🇷</span>
                                    <span class="country-name">Argentina</span>
                                    <span class="country-code">+54</span>
                                </div>
                                <div class="country-option" data-value="Colombia" data-code="+57" data-flag="🇨🇴">
                                    <span class="country-flag">🇨🇴</span>
                                    <span class="country-name">Colombia</span>
                                    <span class="country-code">+57</span>
                                </div>
                                <div class="country-option" data-value="Chile" data-code="+56" data-flag="🇨🇱">
                                    <span class="country-flag">🇨🇱</span>
                                    <span class="country-name">Chile</span>
                                    <span class="country-code">+56</span>
                                </div>
                                <div class="country-option" data-value="Perú" data-code="+51" data-flag="🇵🇪">
                                    <span class="country-flag">🇵🇪</span>
                                    <span class="country-name">Perú</span>
                                    <span class="country-code">+51</span>
                                </div>
                            </div>
                            <input type="hidden" id="pais" value="México">
                            <i class="fas fa-check-circle input-icon" id="pais-icon" style="display:none;"></i>
                            <div class="error-message" id="pais-error"></div>
                        </div>
                        <div class="input-group">
                            <label class="input-label">Teléfono *</label>
                            <input class="input-field" id="telefono" type="tel" placeholder="+52 555 123 4567" value="<?php echo htmlspecialchars($_SESSION['usuario_telefono'] ?? ''); ?>">
                            <i class="fas fa-check-circle input-icon" id="telefono-icon" style="display:none;"></i>
                            <div class="error-message" id="telefono-error"></div>
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="input-group">
                            <label class="input-label">Compañía *</label>
                            <input class="input-field" id="compania" type="text" placeholder="Mi Empresa SA" value="<?php echo htmlspecialchars($_SESSION['usuario_compania'] ?? ''); ?>">
                            <i class="fas fa-check-circle input-icon" id="compania-icon" style="display:none;"></i>
                            <div class="error-message" id="compania-error"></div>
                        </div>
                        <div class="input-group">
                            <label class="input-label">Dirección *</label>
                            <input class="input-field" id="direccion" type="text" placeholder="Calle Ejemplo 123, Colonia Centro" value="<?php echo htmlspecialchars($_SESSION['usuario_direccion'] ?? ''); ?>">
                            <i class="fas fa-check-circle input-icon" id="direccion-icon" style="display:none;"></i>
                            <div class="error-message" id="direccion-error"></div>
                        </div>
                    </div>
                </div>
                
                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-icon"><i class="fas fa-credit-card"></i></span>
                        Información de Pago
                    </h2>

                    <div class="card-info-note">
                        <i class="fas fa-info-circle"></i>
                        <span>Ingresa los datos de tu tarjeta de forma segura</span>
                    </div>

                    <div class="stripe-container" id="stripe-container">
                        <div id="card-element"></div>
                    </div>
                    <div class="error-message" id="card-errors"></div>
                </div>

                <div class="security-badges">
                    <div class="badge"><i class="fas fa-shield-alt"></i> Pago 100% seguro</div>
                    <div class="badge"><i class="fas fa-lock"></i> Cifrado SSL</div>
                    <div class="badge"><i class="fab fa-stripe"></i> Powered by Stripe</div>
                </div>
            </div>

            <div class="payment-summary-card">
                <div class="card">
                    <div class="summary-header">
                        <h3 class="summary-title">Resumen del pedido</h3>
                        
                        <?php if ($isUpgrade): ?>
                            <div style="background: linear-gradient(135deg, #e0f2fe, #dbeafe); padding: 12px; border-radius: 8px; margin-bottom: 16px; border-left: 3px solid #0066ff;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                                    <i class="fas fa-arrow-up" style="color: #0066ff; font-size: 14px;"></i>
                                    <span style="color: #0066ff; font-weight: 600; font-size: 14px;">Upgrade de Plan</span>
                                </div>
                                <div style="font-size: 13px; color: #1e293b; line-height: 1.4;">
                                    De <strong><?php echo ucfirst($existingPlan); ?> (<?php echo $existingPeriod; ?>)</strong> a <strong><?php echo $planName; ?> (<?php echo $period_for_db; ?>)</strong>
                                </div>
                                <?php if ($upgradeDifference !== null && $upgradeDifference > 0): ?>
                                <div style="font-size: 12px; color: #1e293b; margin-top: 6px;">
                                    <i class="fas fa-info-circle"></i> Solo pagas la diferencia de precio
                                </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($isDowngrade): ?>
                            <div style="background: linear-gradient(135deg, #fef3c7, #fde68a); padding: 12px; border-radius: 8px; margin-bottom: 16px; border-left: 3px solid #f59e0b;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                                    <i class="fas fa-arrow-down" style="color: #f59e0b; font-size: 14px;"></i>
                                    <span style="color: #f59e0b; font-weight: 600; font-size: 14px;">Cambio de Plan</span>
                                </div>
                                <div style="font-size: 13px; color: #1e293b; line-height: 1.4;">
                                    De <strong><?php echo ucfirst($existingPlan); ?></strong> a <strong><?php echo $planName; ?></strong>
                                </div>
                                <div style="font-size: 12px; color: #1e293b; margin-top: 6px;">
                                    <i class="fas fa-info-circle"></i> El cambio se aplicará al finalizar tu período actual
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <div class="summary-item">
                            <span>Plan <?php echo $planName; ?></span>
                            <span>Suscripción <?php echo $periodText; ?></span>
                        </div>
                        
                        <?php if ($upgradeDifference !== null && $upgradeDifference > 0): ?>
                            <div class="summary-item" style="font-size: 13px; color: #ffffff;">
                                <span>Plan actual (<?php echo ucfirst($existingPlan); ?>)</span>
                                <span>$<?php echo number_format($currentPlanPrice / 100, 2); ?> MXN</span>
                            </div>
                            <div class="summary-item" style="font-size: 13px; color: #ffffff;">
                                <span>Plan nuevo (<?php echo $planName; ?>)</span>
                                <span>$<?php echo number_format($unitAmount / 100, 2); ?> MXN</span>
                            </div>
                            <div class="summary-item" style="color: #ffffff; font-weight: 600;">
                                <span><i class="fas fa-tag"></i> Solo pagas la diferencia</span>
                                <span><?php echo $displayPrice; ?></span>
                            </div>
                        <?php else: ?>
                            <div class="summary-item">
                                <span>Subtotal</span>
                                <span><?php echo $displayPrice; ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <div class="summary-item" id="discount-line" style="display: none;">
                            <span>Descuento</span>
                            <span id="discount-summary">-$0.00 MXN</span>
                        </div>
                        
                        <div class="summary-item">
                            <span>Impuestos</span>
                            <span>$0.00 MXN</span>
                        </div>
                        <div class="summary-item summary-total">
                            <span>Total a pagar hoy</span>
                            <span id="total-price"><?php echo $displayPrice; ?></span>
                        </div>
                    </div>

                    <button class="btn-pay" id="pay-button" disabled>
                        <i class="fas fa-lock"></i>
                        <span id="pay-button-text">Completa los datos</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="loader" id="loader">
        <div class="spinner"></div>
        <div class="loader-text">Procesando pago...</div>
    </div>

    <div class="modal" id="error-modal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal()">&times;</button>
            <div class="modal-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3 class="modal-title">Error en el Pago</h3>
            <p class="modal-message" id="modal-message">Ha ocurrido un error.</p>
            <button class="btn-modal" onclick="closeModal()">Entendido</button>
        </div>
    </div>

<script>
const stripe = Stripe('<?php echo htmlspecialchars($stripePublishableKey); ?>');
const elements = stripe.elements({
    appearance: {
        theme: 'stripe',
        variables: {
            colorPrimary: '#0066ff',
            colorBackground: '#ffffff',
            colorText: '#1e293b',
            colorDanger: '#ef4444',
            fontFamily: 'Inter, sans-serif',
            spacingUnit: '4px',
            borderRadius: '10px'
        }
    }
});

const $ = id => document.getElementById(id);
const payButton = $('pay-button');
const payButtonText = $('pay-button-text');
const loader = $('loader');
const errorModal = $('error-modal');
const modalMessage = $('modal-message');
const stepperProgress = $('stepper-progress');
const stripeContainer = $('stripe-container');
const step2 = $('step-2');
const step3 = $('step-3');

const fields = {
    nombre: $('nombre'),
    email: $('email'),
    telefono: $('telefono'),
    compania: $('compania'),
    direccion: $('direccion'),
    pais: $('pais')
};

const cardElement = elements.create('card', {
    style: {
        base: {
            fontSize: '16px',
            color: '#1e293b',
            fontFamily: 'Inter, sans-serif',
            '::placeholder': { color: '#94a3b8' }
        },
        invalid: { color: '#ef4444' }
    }
});
cardElement.mount('#card-element');

let cardData = { 
    complete: false,
    empty: true
};

cardElement.on('focus', () => stripeContainer.classList.add('focused'));
cardElement.on('blur', () => stripeContainer.classList.remove('focused'));

cardElement.on('change', e => {
    const errorElement = $('card-errors');
    
    cardData.complete = e.complete || false;
    cardData.empty = e.empty !== false;
    
    if (e.error) {
        errorElement.innerHTML = `<i class="fas fa-exclamation-triangle"></i> ${e.error.message}`;
        errorElement.classList.add('active');
    } else {
        errorElement.textContent = '';
        errorElement.classList.remove('active');
    }
    
    checkFormCompletion(); 
});

const showLoader = () => loader.classList.add('active');
const hideLoader = () => loader.classList.remove('active');

const showModal = msg => {
    modalMessage.textContent = msg;
    errorModal.classList.add('active');
};

window.closeModal = () => errorModal.classList.remove('active');

const validateEmail = email => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
const validatePhone = phone => /^\+?[\d\s\-()]{7,20}$/.test(phone.trim());

const showFieldError = (field, message) => {
    const errorElement = $(field.id + '-error');
    const icon = $(field.id + '-icon');
    
    field.classList.add('error');
    field.classList.remove('success');
    errorElement.innerHTML = `<i class="fas fa-exclamation-triangle"></i> ${message}`;
    errorElement.classList.add('active');
    
    if (icon) icon.style.display = 'none';
};

const showFieldSuccess = field => {
    const errorElement = $(field.id + '-error');
    const icon = $(field.id + '-icon');
    
    field.classList.remove('error');
    field.classList.add('success');
    errorElement.classList.remove('active');
    
    if (icon) {
        icon.style.display = 'block';
        icon.className = 'fas fa-check-circle input-icon success';
    }
};

const clearFieldState = field => {
    const errorElement = $(field.id + '-error');
    const icon = $(field.id + '-icon');
    
    field.classList.remove('error', 'success');
    errorElement.classList.remove('active');
    
    if (icon) icon.style.display = 'none';
};

const validateField = (field, showError = true) => {
    const value = field.value.trim();
    let isValid = true;
    let errorMsg = '';
    
    switch(field.id) {
        case 'nombre':
            if (value.length === 0) {
                errorMsg = 'El nombre es requerido';
                isValid = false;
            } else if (value.length < 3) {
                errorMsg = 'El nombre debe tener al menos 3 caracteres';
                isValid = false;
            }
            break;
            
        case 'email':
            if (value.length === 0) {
                errorMsg = 'El correo es requerido';
                isValid = false;
            } else if (!validateEmail(value)) {
                errorMsg = 'Correo electrónico inválido';
                isValid = false;
            }
            break;
            
        case 'telefono':
            if (value.length === 0) {
                errorMsg = 'El teléfono es requerido';
                isValid = false;
            } else if (!validatePhone(value)) {
                errorMsg = 'Formato de teléfono inválido';
                isValid = false;
            }
            break;
            
        case 'compania':
            if (value.length === 0) {
                errorMsg = 'La compañía es requerida';
                isValid = false;
            } else if (value.length < 2) {
                errorMsg = 'La compañía debe tener al menos 2 caracteres';
                isValid = false;
            }
            break;
            
        case 'direccion':
            if (value.length === 0) {
                errorMsg = 'La dirección es requerida';
                isValid = false
            } else if (value.length < 5) {
                errorMsg = 'La dirección debe tener al menos 5 caracteres';
                isValid = false;
            }
            break;
            
        case 'pais':
            if (value.length === 0) {
                errorMsg = 'Debes seleccionar un país';
                isValid = false;
            }
            break;
    }
    
    if (showError || field.dataset.touched) {
        if (isValid) {
            showFieldSuccess(field);
        } else {
            showFieldError(field, errorMsg);
        }
    }
    
    return isValid;
};

const updateProgressBar = () => {
    const formFieldsValid = [fields.nombre, fields.email, fields.pais, fields.telefono, fields.compania, fields.direccion]
        .every(f => {
            const value = f.value.trim();
            if (f.id === 'email') return validateEmail(value);
            if (f.id === 'telefono') return validatePhone(value);
            return value.length >= 2;
        });
    
    const cardComplete = cardData.complete && !cardData.empty;
    
    const stepperWidth = document.querySelector('.stepper')?.offsetWidth || 600;
    const step1Pos = 80;
    const step2Pos = stepperWidth / 2;
    const step3Pos = stepperWidth - 80;
    
    if (formFieldsValid && cardComplete) {
        stepperProgress.style.width = `${step3Pos - step1Pos}px`;
        
        step2.classList.remove('active');
        step2.classList.add('completed');
        step2.querySelector('.step-circle').innerHTML = '<i class="fas fa-check"></i>';
        
        step3.classList.add('active');
        step3.classList.remove('completed');
        step3.querySelector('.step-circle').innerHTML = '<i class="fas fa-credit-card"></i>';
        
    } else if (formFieldsValid) {
        stepperProgress.style.width = `${step2Pos - step1Pos}px`;
        
        step2.classList.remove('active');
        step2.classList.add('completed');
        step2.querySelector('.step-circle').innerHTML = '<i class="fas fa-check"></i>';
        
        step3.classList.remove('active', 'completed');
        step3.querySelector('.step-circle').textContent = '3';
        
    } else {
        stepperProgress.style.width = '60px';
        
        step2.classList.add('active');
        step2.classList.remove('completed');
        step2.querySelector('.step-circle').innerHTML = '<i class="fas fa-user"></i>';
        
        step3.classList.remove('active', 'completed');
        step3.querySelector('.step-circle').textContent = '3';
    }
};

const checkFormCompletion = () => {
    const allFieldsValid = Object.values(fields).every(f => validateField(f, false));
    const cardComplete = cardData.complete && !cardData.empty;
    
    updateProgressBar();
    
    if (allFieldsValid && cardComplete) {
        payButton.disabled = false;
        if (couponState.applied) {
            payButtonText.textContent = `Pagar ${formatCurrency(couponState.finalAmount)}`;
        } else {
            payButtonText.textContent = `Pagar ${formatCurrency(couponState.originalAmount)}`;
        }
    } else {
        payButton.disabled = true;
        
        if (!allFieldsValid) {
            payButtonText.textContent = 'Completa los datos personales';
        } else if (!cardComplete) {
            payButtonText.textContent = 'Completa los datos de la tarjeta';
        } else {
            payButtonText.textContent = 'Completa los datos';
        }
    }
    
    return allFieldsValid && cardComplete;
};

const fieldListeners = new Map();

Object.values(fields).forEach(field => {
    const blurHandler = () => {
        field.dataset.touched = 'true';
        validateField(field, true);
        checkFormCompletion();
    };
    
    let inputTimeout = null;
    const inputHandler = () => {
        if (inputTimeout) clearTimeout(inputTimeout);
        
        inputTimeout = setTimeout(() => {
            if (field.dataset.touched) {
                validateField(field, true);
            }
            checkFormCompletion();
            inputTimeout = null;
        }, 50);
    };
    
    const focusHandler = () => {
        if (!field.dataset.touched) {
            clearFieldState(field);
        }
    };
    
    fieldListeners.set(field, { blurHandler, inputHandler, focusHandler });
    
    field.addEventListener('blur', blurHandler);
    field.addEventListener('input', inputHandler);
    field.addEventListener('focus', focusHandler);
});

const countryTrigger = $('country-trigger');
const countryDropdown = $('country-dropdown');
const selectedCountryEl = $('selected-country');
const paisInput = $('pais');
const telefonoInput = $('telefono');

const selectCountry = (option) => {
    const value = option.dataset.value;
    const code = option.dataset.code;
    const flag = option.dataset.flag;
    
    selectedCountryEl.innerHTML = `
        <span class="country-flag">${flag}</span>
        <span>${value}</span>
    `;
    paisInput.value = value;
    paisInput.dataset.touched = 'true';
    
    const currentPhone = telefonoInput.value.trim();
    
    if (!currentPhone || currentPhone.match(/^\+\d+[\s\-]*/)) {
        telefonoInput.value = code + ' ';
    } else {
        const phoneWithoutCode = currentPhone.replace(/^\+\d+[\s\-]*/, '');
        if (phoneWithoutCode) {
            telefonoInput.value = code + ' ' + phoneWithoutCode;
        } else {
            telefonoInput.value = code + ' ';
        }
    }
    
    telefonoInput.focus();
    validateField(paisInput, true);
    checkFormCompletion();
};

if (!telefonoInput.value.trim()) {
    telefonoInput.value = '+52 ';
}

countryTrigger.addEventListener('click', (e) => {
    e.stopPropagation();
    countryTrigger.classList.toggle('open');
    countryDropdown.classList.toggle('open');
});

countryTrigger.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        countryTrigger.click();
    }
});

document.querySelectorAll('.country-option').forEach(option => {
    option.addEventListener('click', () => {
        selectCountry(option);
        countryTrigger.classList.remove('open');
        countryDropdown.classList.remove('open');
    });
});

document.addEventListener('click', (e) => {
    if (!countryTrigger.contains(e.target) && !countryDropdown.contains(e.target)) {
        countryTrigger.classList.remove('open');
        countryDropdown.classList.remove('open');
    }
});

// ==========================================
// GESTIÓN DE CUPONES - CORREGIDO
// ==========================================

const couponState = {
    applied: false,
    couponId: null,
    promotionCode: null,
    discountAmount: 0,

    // CORRECCIÓN: Usar el monto base correcto para cálculos de cupones
    originalAmount: <?php echo $baseAmountForCoupons; ?>,
    finalAmount: <?php echo $baseAmountForCoupons; ?>,

    attempts: 0,
    maxAttempts: <?php echo $couponConfig['max_attempts']; ?>
};

const couponCodeInput = document.getElementById('coupon-code');
const applyCouponBtn = document.getElementById('apply-coupon');
const couponResult = document.getElementById('coupon-result');
const discountBreakdown = document.getElementById('discount-breakdown');
const removeCouponBtn = document.getElementById('remove-coupon');
const discountLine = document.getElementById('discount-line');
const discountSummary = document.getElementById('discount-summary');
const totalPriceElement = document.getElementById('total-price');

// Función para validar cupón
async function validateCoupon(couponCode) {
    if (!couponCode.trim()) {
        showCouponResult('Por favor, ingresa un código de descuento', 'error');
        return;
    }

    if (couponState.attempts >= couponState.maxAttempts) {
        showCouponResult('Demasiados intentos fallidos. Intenta más tarde.', 'error');
        return;
    }

    showCouponResult('Validando código...', 'loading');
    applyCouponBtn.disabled = true;

    try {
        const response = await fetch('./validate_coupon.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                coupon_code: couponCode.trim(),
                price_id: '<?php echo $priceId; ?>',
                plan: '<?php echo $plan; ?>',
                period: '<?php echo $period; ?>',
                amount: couponState.originalAmount,
                csrf_token: '<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>'
            })
        });

        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.error || 'Error de conexión');
        }

        if (result.success) {
            applyCoupon(result);
        } else {
            couponState.attempts++;
            showCouponResult(result.error || 'Código inválido', 'error');
        }

    } catch (error) {
        console.error('Coupon validation error:', error);
        showCouponResult('Error al validar el código. Intenta nuevamente.', 'error');
    } finally {
        applyCouponBtn.disabled = false;
    }
}

// Función para aplicar cupón
function applyCoupon(result) {
    couponState.applied = true;
    couponState.couponId = result.coupon_id;
    couponState.promotionCode = result.promotion_code;
    couponState.discountAmount = result.discount_amount;
    couponState.finalAmount = result.final_amount;

    // Actualizar UI
    updatePriceDisplay();
    showDiscountBreakdown(result);
    showCouponResult(`¡Cupón aplicado! ${result.discount_text}`, 'success');
    
    // Ocultar input, mostrar breakdown
    document.getElementById('coupon-input-container').style.display = 'none';
    discountBreakdown.style.display = 'block';

    couponState.attempts = 0;
}

// Función para remover cupón
function removeCoupon() {
    couponState.applied = false;
    couponState.couponId = null;
    couponState.promotionCode = null;
    couponState.discountAmount = 0;
    couponState.finalAmount = couponState.originalAmount;

    // Restaurar UI
    updatePriceDisplay();
    document.getElementById('coupon-input-container').style.display = 'block';
    discountBreakdown.style.display = 'none';
    couponResult.style.display = 'none';
    couponCodeInput.value = '';

    showCouponResult('Cupón removido', 'success');
    setTimeout(() => {
        couponResult.style.display = 'none';
    }, 2000);
}

// Actualizar display de precios
function updatePriceDisplay() {
    const discountFormatted = formatCurrency(couponState.discountAmount);
    const finalFormatted = formatCurrency(couponState.finalAmount);

    // Actualizar breakdown
    document.getElementById('original-price').textContent = formatCurrency(couponState.originalAmount);
    document.getElementById('discount-amount').textContent = `-${discountFormatted}`;
    document.getElementById('final-price').textContent = finalFormatted;

    // Actualizar resumen
    if (couponState.applied) {
        discountLine.style.display = 'flex';
        discountSummary.textContent = `-${discountFormatted}`;
        totalPriceElement.textContent = finalFormatted;
    } else {
        discountLine.style.display = 'none';
        totalPriceElement.textContent = formatCurrency(couponState.originalAmount);
    }

    // Actualizar botón de pago
    updatePayButtonText();
}

// Mostrar breakdown de descuento
function showDiscountBreakdown(result) {
    document.getElementById('coupon-name').textContent = result.coupon_name || 'Cupón aplicado';
    document.getElementById('original-price').textContent = formatCurrency(couponState.originalAmount);
    document.getElementById('discount-amount').textContent = `-${formatCurrency(result.discount_amount)}`;
    document.getElementById('final-price').textContent = formatCurrency(result.final_amount);
}

// Mostrar resultado del cupón
function showCouponResult(message, type) {
    couponResult.textContent = message;
    couponResult.className = 'coupon-result';
    
    switch (type) {
        case 'success':
            couponResult.classList.add('coupon-success');
            couponResult.innerHTML = `<i class="fas fa-check-circle"></i> ${message}`;
            break;
        case 'error':
            couponResult.classList.add('coupon-error');
            couponResult.innerHTML = `<i class="fas fa-exclamation-triangle"></i> ${message}`;
            break;
        case 'loading':
            couponResult.classList.add('coupon-loading');
            couponResult.innerHTML = `<i class="fas fa-spinner fa-spin"></i> ${message}`;
            break;
    }
    
    couponResult.style.display = 'flex';
}

// Formatear moneda
function formatCurrency(amount) {
    return `$${(amount / 100).toFixed(2)} MXN`;
}

// Actualizar texto del botón de pago
function updatePayButtonText() {
    if (payButton.disabled) {
        return;
    }
    
    if (couponState.applied) {
        payButtonText.textContent = `Pagar ${formatCurrency(couponState.finalAmount)}`;
    } else {
        payButtonText.textContent = `Pagar ${formatCurrency(couponState.originalAmount)}`;
    }
}

// Event Listeners para cupones
applyCouponBtn.addEventListener('click', () => {
    validateCoupon(couponCodeInput.value);
});

couponCodeInput.addEventListener('keypress', (e) => {
    if (e.key === 'Enter') {
        validateCoupon(couponCodeInput.value);
    }
});

removeCouponBtn.addEventListener('click', removeCoupon);

// ==========================================
// MANEJO DE PAGO - CORREGIDO
// ==========================================

const handleSubmit = async () => {
    console.log('🔄 Starting payment process...');
    
    // Validar todos los campos
    Object.values(fields).forEach(f => {
        f.dataset.touched = 'true';
        validateField(f, true);
    });
    
    if (!checkFormCompletion()) {
        showModal('Por favor, completa todos los campos correctamente antes de continuar.');
        return;
    }

    showLoader();
    payButton.disabled = true;
    
    const paymentTimeout = setTimeout(() => {
        hideLoader();
        payButton.disabled = false;
        showModal('El proceso está tomando más tiempo de lo esperado. Por favor, intenta de nuevo.');
    }, 30000);

    try {
        console.log('💳 Creating payment method...');
        const { paymentMethod, error: pmError } = await stripe.createPaymentMethod({
            type: 'card',
            card: cardElement,
            billing_details: {
                name: fields.nombre.value.trim(),
                email: fields.email.value.trim(),
                phone: fields.telefono.value.trim(),
                address: {
                    country: 'MX',
                    line1: fields.direccion.value.trim()
                }
            }
        });

        if (pmError) {
            clearTimeout(paymentTimeout);
            hideLoader();
            payButton.disabled = false;
            console.error('Payment method error:', pmError);
            showModal(pmError.message);
            return;
        }

        console.log('✅ Payment method created:', paymentMethod.id);
        
        // PREPARAR DATOS CORRECTOS PARA EL SERVIDOR
        const paymentData = {
            // Datos de pago esenciales
            paymentMethodId: paymentMethod.id,
            amount: <?php echo $unitAmount; ?>, // Monto ORIGINAL del plan nuevo (Full price)
            currency: 'mxn',
            plan: '<?php echo $plan; ?>',
            period: '<?php echo $period; ?>',
            user_id: '<?php echo $_SESSION['usuario_id'] ?? ''; ?>',
            
            // Datos del cliente
            nombre: fields.nombre.value.trim(),
            email: fields.email.value.trim(),
            telefono: fields.telefono.value.trim(),
            pais: fields.pais.value.trim(),
            compania: fields.compania.value.trim(),
            direccion: fields.direccion.value.trim(),
            
            // CORRECCIÓN CRÍTICA: Enviar el monto base para cálculos de cupones
            baseAmount: couponState.originalAmount,
            finalAmount: couponState.finalAmount,
            discountAmount: couponState.discountAmount || 0,
            
            // Datos del cupón (si aplica)
            couponId: couponState.couponId || null,
            promotionCode: couponState.promotionCode || null,
            
            // Token de seguridad
            csrf_token: '<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>'
        };

        console.log('📤 Sending payment data to server...', {
            plan: paymentData.plan,
            period: paymentData.period,
            amount: paymentData.amount,
            baseAmount: paymentData.baseAmount,
            finalAmount: paymentData.finalAmount,
            couponApplied: couponState.applied
        });

        // ENVIAR SOLICITUD AL SERVIDOR
        const response = await fetch('./pago.php', {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(paymentData)
        });

        console.log('📥 Server response status:', response.status);
        
        const responseText = await response.text();
        console.log('📥 Raw server response:', responseText);
        
        let result;
        try {
            result = JSON.parse(responseText);
        } catch (e) {
            console.error('❌ Invalid JSON response:', responseText);
            throw new Error('Respuesta inválida del servidor');
        }

        if (!response.ok) {
            console.error('❌ Server error response:', result);
            throw new Error(result.error || `Error del servidor: ${response.status}`);
        }

        console.log('✅ Server response:', result);

        if (result.success) {
            clearTimeout(paymentTimeout);
            
            if (result.requiresAction && result.clientSecret) {
                console.log('🔐 Additional authentication required...');
                const { error: confirmError, paymentIntent } = await stripe.confirmCardPayment(result.clientSecret);
                
                if (confirmError) {
                    hideLoader();
                    payButton.disabled = false;
                    console.error('Payment confirmation error:', confirmError);
                    showModal(confirmError.message);
                    
                    step3.classList.add('error');
                    setTimeout(() => step3.classList.remove('error'), 500);
                } else if (paymentIntent && paymentIntent.status === 'succeeded') {
                    console.log('✅ Payment confirmed successfully');
                    handlePaymentSuccess(result);
                } else {
                    throw new Error('Estado de pago desconocido');
                }
            } else {
                console.log('✅ Payment completed without additional action');
                handlePaymentSuccess(result);
            }
        } else {
            clearTimeout(paymentTimeout);
            hideLoader();
            payButton.disabled = false;
            console.error('❌ Payment failed:', result.error);
            showModal(result.error || 'Error al procesar el pago. Intenta de nuevo.');
        }
    } catch (error) {
        clearTimeout(paymentTimeout);
        hideLoader();
        payButton.disabled = false;
        console.error('❌ Payment process error:', error);
        
        if (error.name === 'TypeError' && error.message.includes('fetch')) {
            showModal('Error de conexión con el servidor. Verifica tu internet e intenta de nuevo.');
        } else if (error.message.includes('Failed to fetch')) {
            showModal('No se pudo conectar con el servidor. Verifica tu conexión a internet.');
        } else if (error.message.includes('400')) {
            showModal('Error en los datos enviados. Por favor, recarga la página e intenta de nuevo.');
        } else {
            showModal('Error inesperado: ' + error.message);
        }
    }
};

// Función para manejar pago exitoso
function handlePaymentSuccess(result) {
    stepperProgress.style.width = 'calc(100% - 80px)';
    step2.classList.add('completed');
    step2.classList.remove('active');
    step3.classList.add('completed');
    step3.classList.remove('active');
    step3.querySelector('.step-circle').innerHTML = '<i class="fas fa-check"></i>';
    
    payButtonText.textContent = '¡Pago exitoso!';
    payButton.style.background = 'linear-gradient(135deg, #10b981, #059669)';
    payButton.disabled = true;
    
    setTimeout(() => {
        window.location.href = result.redirect || 'https://yopracticando.com/dashboard.php';
    }, 2000);
}

payButton.addEventListener('click', handleSubmit);

// ==========================================
// CONFIGURACIÓN ADICIONAL
// ==========================================

Object.values(fields).forEach(field => {
    field.addEventListener('keypress', (e) => {
        if (e.key === 'Enter' && field.tagName !== 'TEXTAREA') {
            e.preventDefault();
            
            const fieldArray = Object.values(fields);
            const currentIndex = fieldArray.indexOf(field);
            if (currentIndex < fieldArray.length - 1) {
                fieldArray[currentIndex + 1].focus();
            }
        }
    });
});

window.addEventListener('DOMContentLoaded', () => {
    if (!telefonoInput.value.trim()) {
        telefonoInput.value = '+52 ';
    }
    
    checkFormCompletion();
});

console.log('✅ Payment Gateway JavaScript loaded successfully');
console.log('🎫 Coupon system initialized');
console.log('🔒 Security: HTTPS enforced, CSRF protected');
console.log('💳 Stripe Elements initialized');
</script>
</body>
</html>