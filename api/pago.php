<?php
/**
 * Sistema de Procesamiento de Pagos - YoPracticando
 * Optimizado para Stripe Subscriptions con soporte para cupones (Opción B: código legible por usuario)
 * Versión: 2.4.1 - Cálculo seguro del monto en servidor, búsqueda de promotion codes por 'code', idempotency
 */

session_start();

// MEJORA: Mejor manejo de errores desde el inicio
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/payment_errors.log');

// Log de inicio de proceso
error_log("=== PAYMENT PROCESS STARTED ===");
error_log("Timestamp: " . date('Y-m-d H:i:s'));
error_log("Remote IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

require 'vendor/autoload.php';
require 'functions.php';
require_once 'secrets.php';

use Stripe\Stripe;
use Stripe\Customer;
use Stripe\Subscription;
use Stripe\Price;
use Stripe\PaymentMethod;
use Stripe\PromotionCode;
use Stripe\Coupon;
use Stripe\PaymentIntent;

// ==========================================
// CONFIGURACIÓN Y HEADERS
// ==========================================

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://yopracticando.com');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Credentials: true');

// Responder a preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Solo permitir POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

// ==========================================
// LEER Y VALIDAR INPUT
// ==========================================

$input = file_get_contents('php://input');
error_log("Raw input received: " . substr($input, 0, 500)); // Log primeros 500 chars

$data = json_decode($input, true);

// Validar JSON
if (json_last_error() !== JSON_ERROR_NONE) {
    $errorMsg = 'Datos inválidos. Error JSON: ' . json_last_error_msg();
    error_log("JSON decode error: " . $errorMsg);
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Los datos enviados no son válidos']);
    exit;
}

// Validar que se recibieron datos
if (!$data || !is_array($data)) {
    error_log("No data received or invalid format");
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No se recibieron datos']);
    exit;
}

error_log("Data decoded successfully, keys: " . implode(', ', array_keys($data)));

// ==========================================
// VALIDAR CSRF TOKEN
// ==========================================

$csrf_token = $data['csrf_token'] ?? '';
if (empty($csrf_token) || !isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
    error_log("CSRF token validation failed. Session token: " . ($_SESSION['csrf_token'] ?? 'not set') . ", Received: $csrf_token");
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token de seguridad inválido. Recarga la página.']);
    exit;
}

error_log("CSRF token validated successfully");

// ==========================================
// SANITIZACIÓN DE DATOS
// ==========================================

foreach ($data as $key => $value) {
    if (is_string($value)) {
        // Remover caracteres peligrosos
        $value = str_replace(['..', "\0"], '', $value);
        
        // Validar que no contenga caracteres de control
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            http_response_code(400);
            error_log("Control characters detected in field: $key");
            echo json_encode(['success' => false, 'error' => "El campo $key contiene caracteres no válidos"]);
            exit;
        }
        
        // Convertir a UTF-8 y limpiar espacios
        $data[$key] = mb_convert_encoding(trim($value), 'UTF-8', 'auto');
    }
}

// ==========================================
// CONFIGURACIÓN DE PRECIOS Y JERARQUÍA
// ==========================================

$priceIdsMonthly = [
    'basico' => 'price_1S6GZtH0kpgdEo6U0tTbmK07',
    'profesional' => 'price_1SH7OmH0kpgdEo6USVLfNV2h',
    'empresarial' => 'price_1SH7Q0H0kpgdEo6U2dLyIaDt'
];

$priceIdsAnnual = [
    // Nota: revisa / actualiza el price id anual de 'basico' si es distinto en tu Stripe Dashboard
    'basico' => 'price_1S6GZtH0kpgdEo6U0tTbmK07', // <-- si este es un duplicado por error, corrígelo en tu configuración
    'profesional' => 'price_1SH7S2H0kpgdEo6Ueab1gOYs',
    'empresarial' => 'price_1SH7TKH0kpgdEo6U2sED6rnU'
];

// Verificar y advertir si hay price IDs duplicados (ayuda para detectar copia/pegado errado)
foreach ($priceIdsMonthly as $k => $v) {
    if (isset($priceIdsAnnual[$k]) && $priceIdsAnnual[$k] === $v) {
        error_log("WARNING: Price ID for plan '$k' is identical for monthly and annual. Verify priceIdsAnnual['$k'] value.");
    }
}

// Jerarquía de planes (para determinar upgrades/downgrades)
$planHierarchy = [
    'basico' => 1,
    'profesional' => 2,
    'empresarial' => 3
];

$countryCodes = [
    'México' => 'MX',
    'Estados Unidos' => 'US',
    'Canadá' => 'CA',
    'España' => 'ES',
    'Argentina' => 'AR',
    'Colombia' => 'CO',
    'Chile' => 'CL',
    'Perú' => 'PE',
    'Brasil' => 'BR',
    'Venezuela' => 'VE'
];

// ==========================================
// VALIDACIÓN DE CAMPOS REQUERIDOS
// ==========================================

$requiredFields = [
    'paymentMethodId' => 'Método de pago',
    'amount' => 'Monto',
    'currency' => 'Moneda',
    'plan' => 'Plan',
    'period' => 'Período',
    'nombre' => 'Nombre',
    'email' => 'Correo electrónico',
    'telefono' => 'Teléfono',
    'pais' => 'País',
    'compania' => 'Compañía',
    'direccion' => 'Dirección'
];

$missingFields = [];
foreach ($requiredFields as $field => $label) {
    if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
        $missingFields[] = $label;
    }
}

if (!empty($missingFields)) {
    http_response_code(400);
    $errorMsg = 'Faltan campos requeridos: ' . implode(', ', $missingFields);
    error_log($errorMsg);
    echo json_encode(['success' => false, 'error' => 'Por favor, completa todos los campos']);
    exit;
}

// ==========================================
// EXTRAER Y VALIDAR DATOS - CORREGIDO
// ==========================================

// DEBUG: Log de montos recibidos (sin exponer datos sensibles)
error_log("DEBUG - Amounts received:");
error_log("  - amount: " . ($data['amount'] ?? 'not set'));
error_log("  - finalAmount: " . ($data['finalAmount'] ?? 'not set'));
error_log("  - discountAmount: " . ($data['discountAmount'] ?? 'not set'));
error_log("  - couponId: " . ($data['couponId'] ?? 'not set'));
error_log("  - promotionCode: " . ($data['promotionCode'] ?? 'not set'));

// Payment Method ID
$paymentMethodId = trim($data['paymentMethodId']);
if (!preg_match('/^pm_[a-zA-Z0-9_]+$/', $paymentMethodId)) {
    http_response_code(400);
    error_log("Invalid payment method ID format: $paymentMethodId");
    echo json_encode(['success' => false, 'error' => 'Método de pago inválido']);
    exit;
}

// NOTE: $data['amount'] here is only used as reference; do not trust it as source of truth.
$clientReportedAmount = filter_var($data['amount'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
if ($clientReportedAmount === false) {
    http_response_code(400);
    error_log("Invalid client reported amount: " . ($data['amount'] ?? 'null'));
    echo json_encode(['success' => false, 'error' => 'Monto inválido enviado por el cliente']);
    exit;
}

// Currency
$currency = strtolower(trim($data['currency']));
if ($currency !== 'mxn') {
    http_response_code(400);
    error_log("Invalid currency: $currency");
    echo json_encode(['success' => false, 'error' => 'Moneda no soportada']);
    exit;
}

// Plan
$plan = strtolower(trim($data['plan']));
if (!array_key_exists($plan, $priceIdsMonthly)) {
    http_response_code(400);
    error_log("Invalid plan: $plan");
    echo json_encode(['success' => false, 'error' => 'Plan no válido']);
    exit;
}

// Period - Normalizar variaciones
$input_period = strtolower(trim($data['period']));
$periodMapping = [
    'mensual' => 'monthly',
    'monthly' => 'monthly',
    'mes' => 'monthly',
    'anual' => 'annual',
    'annual' => 'annual',
    'año' => 'annual',
    'year' => 'annual'
];

if (!isset($periodMapping[$input_period])) {
    http_response_code(400);
    error_log("Invalid period: $input_period");
    echo json_encode(['success' => false, 'error' => 'Período no válido']);
    exit;
}

$period = $periodMapping[$input_period];
$period_for_db = ($period === 'annual') ? 'anual' : 'mensual';

// User ID - Ajustado para varchar(50)
$user_id = trim($data['user_id'] ?? $_SESSION['usuario_id'] ?? '');
if (empty($user_id)) {
    http_response_code(400);
    error_log("Missing user_id");
    echo json_encode(['success' => false, 'error' => 'Usuario no identificado']);
    exit;
}

// Datos del cliente
$nombre = trim($data['nombre']);
$email = filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL);
if (!$email) {
    http_response_code(400);
    error_log("Invalid email: " . $data['email']);
    echo json_encode(['success' => false, 'error' => 'Correo electrónico inválido']);
    exit;
}

$telefono = trim($data['telefono']);
$pais = trim($data['pais']);
$compania = trim($data['compania']);
$direccion = trim($data['direccion']);
$country_code = $countryCodes[$pais] ?? 'MX';

// ==========================================
// INICIAR STRIPE
// ==========================================

// MEJORA: Validación más robusta de la clave de Stripe
if (empty($stripeSecretKey)) {
    error_log("CRITICAL: Stripe secret key is empty in secrets.php");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Configuración de pago no disponible']);
    exit;
}

// MEJORA: Verificar formato de la clave de Stripe
if (!preg_match('/^sk_(live|test)_[a-zA-Z0-9]+$/', $stripeSecretKey)) {
    error_log("CRITICAL: Stripe secret key has invalid format");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Configuración de pago inválida']);
    exit;
}

try {
    Stripe::setApiKey($stripeSecretKey);
    // NO loguear partes de la clave secreta
    error_log("Stripe initialized successfully");
} catch (Exception $e) {
    error_log("Stripe initialization failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error al inicializar el servicio de pagos']);
    exit;
}

// ==========================================
// DETERMINAR PRICE ID CORRECTO - CON VALIDACIÓN
// ==========================================

$priceId = ($period === 'annual') ? ($priceIdsAnnual[$plan] ?? '') : $priceIdsMonthly[$plan];

// VALIDAR QUE EL PRICE ID EXISTA Y TENGA FORMATO VÁLIDO
if (empty($priceId) || !preg_match('/^price_[a-zA-Z0-9_]+$/', $priceId)) {
    error_log("CRITICAL: Invalid or missing price ID for plan: $plan, period: $period");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error en la configuración del plan seleccionado']);
    exit;
}

error_log("Using price ID: $priceId for plan: $plan, period: $period");

// ==========================================
// VERIFICAR QUE EL PRICE EXISTE EN STRIPE
// ==========================================
try {
    $priceObj = Price::retrieve($priceId);
    error_log("Price validation successful: " . $priceObj->id . " - Active: " . ($priceObj->active ? 'YES' : 'NO'));
    
    if (!$priceObj->active) {
        throw new Exception('Price no está activo');
    }
    
} catch (Exception $e) {
    error_log("Price validation failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'El plan seleccionado no está disponible temporalmente']);
    exit;
}

// ==========================================
// CALCULAR EL MONTO ESPERADO EN SERVIDOR (NO CONFIAR EN FRONT)
// ==========================================

$promotion_code_input = isset($data['promotionCode']) && $data['promotionCode'] !== '' ? trim($data['promotionCode']) : null;
$coupon_id_input = isset($data['couponId']) && $data['couponId'] !== '' ? trim($data['couponId']) : null;

$coupon_applied = false;
$discount_amount = 0; // en centavos
$unitAmount = (int)($priceObj->unit_amount ?? 0); // en centavos
$expectedAmount = $unitAmount;

try {
    if (!empty($promotion_code_input) || !empty($coupon_id_input)) {
        // Si frontend envía código legible (Opción B), buscamos PromotionCode por 'code'
        $couponObj = null;
        $promoObj = null;

        if (!empty($promotion_code_input)) {
            // Buscar promotion code por su código legible
            // Nota: la búsqueda es sensible a cómo guardaste el 'code' en Stripe
            $promoList = PromotionCode::all([
                'limit' => 1,
                'active' => true,
                'code' => $promotion_code_input
            ]);

            if (isset($promoList->data) && count($promoList->data) > 0) {
                $promoObj = $promoList->data[0];
                // $promoObj->coupon puede ser un objeto o un id dependiendo de la API
                if (is_string($promoObj->coupon)) {
                    // Recuperar coupon por id
                    $couponObj = Coupon::retrieve($promoObj->coupon);
                } else {
                    $couponObj = $promoObj->coupon;
                }
            } else {
                // No se encontró promotion code por 'code' -> posiblemente inválido
                throw new Exception('Código de descuento no válido o no activo.');
            }
        } elseif (!empty($coupon_id_input)) {
            // Si se envió couponId (id de coupon), recuperarlo directamente
            $couponObj = Coupon::retrieve($coupon_id_input);
        }

        // Validaciones adicionales
        // Si tenemos promoObj, validar límites
        if ($promoObj) {
            if (isset($promoObj->max_redemptions) && $promoObj->max_redemptions > 0 &&
                isset($promoObj->times_redeemed) && $promoObj->times_redeemed >= $promoObj->max_redemptions) {
                throw new Exception('El código de descuento ha alcanzado su límite de usos.');
            }
            if (isset($promoObj->active) && !$promoObj->active) {
                throw new Exception('El código de descuento no está activo.');
            }
        }

        // Validar couponObj y calcular descuento
        if (!$couponObj) {
            throw new Exception('Coupon object no recuperado correctamente.');
        }

        // Verificar fecha de expiración si aplica
        if (isset($couponObj->redeem_by) && $couponObj->redeem_by && time() > $couponObj->redeem_by) {
            throw new Exception('Coupon expirado.');
        }

        // Calcular descuento
        if (isset($couponObj->percent_off) && $couponObj->percent_off > 0) {
            $discount_amount = intval(round($unitAmount * ($couponObj->percent_off / 100)));
        } elseif (isset($couponObj->amount_off) && $couponObj->amount_off > 0) {
            $discount_amount = (int)$couponObj->amount_off;
        } else {
            $discount_amount = 0;
        }

        // Aplicar descuento (no menor que 0)
        $expectedAmount = max(0, $unitAmount - $discount_amount);
        $coupon_applied = true;

        error_log("Server-calculated expectedAmount: $expectedAmount (unit $unitAmount, discount $discount_amount)");
    } else {
        error_log("No coupon applied - Using original unit amount: $unitAmount");
    }
} catch (\Stripe\Exception\ApiErrorException $e) {
    error_log("Stripe error while validating coupon: " . $e->getMessage());
    // Continuar sin cupón
    $coupon_applied = false;
    $discount_amount = 0;
    $expectedAmount = $unitAmount;
} catch (Exception $e) {
    error_log("Coupon calc error: " . $e->getMessage());
    $coupon_applied = false;
    $discount_amount = 0;
    $expectedAmount = $unitAmount;
}

// Finalmente, usamos el monto calculado por el servidor
$amount = $expectedAmount;

// DEBUG: log final amounts (en centavos)
error_log("FINAL AMOUNT (server): $amount, discount_amount: $discount_amount, unit: $unitAmount");

// ==========================================
// CONTINUAR PROCESO: CREAR/ACTUALIZAR SUSCRIPCIÓN
// ==========================================

try {
    error_log("Processing payment for user_id: $user_id, plan: $plan, period: $period_for_db, coupon_applied: " . ($coupon_applied ? 'YES' : 'NO') . ", amount: $amount");

    // ==========================================
    // VERIFICAR SUSCRIPCIÓN EXISTENTE
    // ==========================================
    
    $conn = conectarDB();
    if (!$conn) {
        throw new Exception("Error de conexión a la base de datos");
    }
    
    $conn->set_charset("utf8mb4");
    
    // Buscar suscripción activa del usuario
    $stmt = $conn->prepare("
        SELECT sub_id, plan, period, amount, customer_id 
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
    
    $isUpgrade = false;
    $isDowngrade = false;
    $existingSubId = null;
    $existingCustomerId = null;
    
    if ($existingSubscription) {
        $existingSubId = $existingSubscription['sub_id'];
        $existingCustomerId = $existingSubscription['customer_id'];
        $existingPlan = $existingSubscription['plan'];
        $existingPeriod = $existingSubscription['period'];
        
        // Determinar si es upgrade o downgrade
        $currentLevel = $planHierarchy[$existingPlan] ?? 0;
        $newLevel = $planHierarchy[$plan] ?? 0;
        
        // Detectar cambio de período
        $isPeriodChange = ($existingPeriod !== $period_for_db);
        $isPlanUpgrade = ($newLevel > $currentLevel);
        $isPlanDowngrade = ($newLevel < $currentLevel);
        
        // Es upgrade si: mejora el plan O cambia el período (mensual a anual o viceversa)
        if ($isPlanUpgrade || $isPeriodChange) {
            $isUpgrade = true;
            error_log("Detected UPGRADE/CHANGE from $existingPlan ($existingPeriod) to $plan ($period_for_db)");
        } elseif ($isPlanDowngrade && !$isPeriodChange) {
            $isDowngrade = true;
            error_log("Detected DOWNGRADE from $existingPlan to $plan");
        } else {
            // Mismo plan y mismo período
            $conn->close();
            http_response_code(400);
            echo json_encode([
                'success' => false, 
                'error' => 'Ya tienes este plan activo.'
            ]);
            exit;
        }
    }

    // ==========================================
    // PROCESAR PAGO / CUSTOMER
    // ==========================================

    // Recuperar PaymentMethod (verifica existencia)
    $paymentMethod = PaymentMethod::retrieve($paymentMethodId);

    if ($existingCustomerId) {
        // Usar customer existente
        $customer = Customer::retrieve($existingCustomerId);

        // Adjuntar método de pago al cliente existente (idempotent)
        $paymentMethod->attach(['customer' => $customer->id]);

        // Actualizar método de pago predeterminado
        Customer::update($customer->id, [
            'invoice_settings' => [
                'default_payment_method' => $paymentMethodId,
            ],
        ]);

        error_log("Using existing customer: {$customer->id}");
    } else {
        // Verificar si el cliente ya existe por email
        $existingCustomers = Customer::all([
            'email' => $email,
            'limit' => 1
        ]);

        if (count($existingCustomers->data) > 0) {
            // Usar cliente existente
            $customer = $existingCustomers->data[0];

            // Adjuntar método de pago
            $paymentMethod->attach(['customer' => $customer->id]);

            // Actualizar información del cliente
            Customer::update($customer->id, [
                'name' => $nombre,
                'phone' => $telefono,
                'address' => [
                    'line1' => $direccion,
                    'country' => $country_code,
                ],
                'invoice_settings' => [
                    'default_payment_method' => $paymentMethodId,
                ],
                'metadata' => [
                    'user_id' => $user_id,
                    'compania' => $compania,
                ],
            ]);

            error_log("Using existing customer: {$customer->id} for email: {$email}");
        } else {
            // Crear nuevo cliente (con idempotency key)
            $custIdemp = 'cust_' . md5($user_id . '|' . $email . '|' . $priceId);
            $customer = Customer::create([
                'name' => $nombre,
                'email' => $email,
                'phone' => $telefono,
                'address' => [
                    'line1' => $direccion,
                    'country' => $country_code,
                ],
                'payment_method' => $paymentMethodId,
                'invoice_settings' => [
                    'default_payment_method' => $paymentMethodId,
                ],
                'metadata' => [
                    'user_id' => $user_id,
                    'compania' => $compania,
                ],
            ], ['idempotency_key' => $custIdemp]);

            error_log("Created new customer: {$customer->id} for email: {$email}");
        }
    }

    // ==========================================
    // CREAR O ACTUALIZAR SUSCRIPCIÓN CON CUPÓN - CORREGIDO
    // ==========================================

    // Generar idempotency key base para esta operación (usar user/price para evitar duplicados)
    $idempBase = 'sub_' . md5($user_id . '|' . $priceId . '|' . ($existingSubId ?: 'new') . '|' . time());

    if ($isUpgrade || $isDowngrade) {
        // UPGRADE O DOWNGRADE: Actualizar suscripción existente
        error_log("Updating existing subscription: $existingSubId");
        
        try {
            $existingSub = Subscription::retrieve($existingSubId);

            // Configuración base para actualización
            $subscriptionData = [
                'items' => [
                    [
                        'id' => $existingSub->items->data[0]->id,
                        'price' => $priceId,
                    ]
                ],
                'proration_behavior' => 'none',
                'default_payment_method' => $paymentMethodId,
                'description' => "Membresía " . ucfirst($plan) . " - " . ucfirst($period_for_db),
                'metadata' => [
                    'user_id' => $user_id,
                    'plan' => $plan,
                    'period' => $period_for_db,
                    'changed_from' => $existingSubscription['plan'],
                    'change_type' => $isUpgrade ? 'upgrade' : 'downgrade'
                ]
            ];

            // AGREGAR CUPÓN SI EXISTE (usamos promotion code id si tenemos promoObj->id)
            if ($coupon_applied) {
                if (!empty($promoObj) && isset($promoObj->id)) {
                    $subscriptionData['promotion_code'] = $promoObj->id;
                } elseif (!empty($coupon_id_input)) {
                    // Stripe API permite coupon (id) directamente en ciertos flujos, pero para subscriptions lo correcto es promotion_code
                    // Si solo dispones de coupon id, puedes dejarlo en metadata para auditoría y manejar promociones manualmente.
                    $subscriptionData['metadata']['coupon_id'] = $coupon_id_input;
                }
                $subscriptionData['metadata']['coupon_applied'] = true;
                $subscriptionData['metadata']['discount_amount'] = $discount_amount;
                error_log("Applying coupon to subscription update: " . ($promoObj->id ?? $coupon_id_input));
            }

            if ($isUpgrade) {
                // Para UPGRADE: Usar los priceIds correctos para el cálculo
                $currentPriceId = ($existingPeriod === 'anual') ? ($priceIdsAnnual[$existingPlan] ?? '') : ($priceIdsMonthly[$existingPlan] ?? '');
                
                try {
                    $currentPrice = $currentPriceId ? Price::retrieve($currentPriceId) : null;
                    $newPrice = Price::retrieve($priceId);
                    
                    $currentAmountCents = $currentPrice ? (int)$currentPrice->unit_amount : 0;
                    $newAmountCents = (int)$newPrice->unit_amount;
                    $difference = $newAmountCents - $currentAmountCents;
                    
                    error_log("Upgrade calculation - Current price: $currentAmountCents, New price: $newAmountCents, Difference: $difference");
                    
                    if ($difference > 0) {
                        // Crear PaymentIntent solo si hay diferencia positiva (idempotent)
                        $piIdemp = $idempBase . '_pi_' . md5($difference . '|' . $user_id);
                        $paymentIntent = PaymentIntent::create([
                            'amount' => $difference,
                            'currency' => $currency,
                            'customer' => $customer->id,
                            'payment_method' => $paymentMethodId,
                            'off_session' => true,
                            'confirm' => true,
                            'description' => "Upgrade de $existingPlan a $plan - Diferencia",
                            'metadata' => [
                                'user_id' => $user_id,
                                'subscription_id' => $existingSubId,
                                'upgrade_from' => $existingPlan,
                                'upgrade_to' => $plan
                            ]
                        ], ['idempotency_key' => $piIdemp]);

                        error_log("Payment for upgrade difference created: {$paymentIntent->id}, amount: $difference");
                    } else {
                        error_log("No charge needed for upgrade, difference: $difference");
                        $paymentIntent = null;
                    }
                    
                } catch (Exception $e) {
                    error_log("Error retrieving prices for upgrade calculation: " . $e->getMessage());
                    // Continuar sin prorrateo en caso de error
                    $paymentIntent = null;
                }
            } else {
                $paymentIntent = null;
            }

            // Actualizar la suscripción (ops con idempotency key)
            $subscription = Subscription::update($existingSubId, $subscriptionData, ['idempotency_key' => $idempBase . '_update']);

            error_log("Subscription updated successfully: {$subscription->id}");

        } catch (\Stripe\Exception\InvalidRequestException $e) {
            error_log("Error updating subscription: " . $e->getMessage());
            throw new Exception("No se pudo actualizar la suscripción: " . $e->getMessage());
        }
        
    } else {
        // NUEVA SUSCRIPCIÓN
        error_log("Creating new subscription");

        $subscriptionData = [
            'customer' => $customer->id,
            'items' => [['price' => $priceId]],
            'default_payment_method' => $paymentMethodId,
            'payment_behavior' => 'default_incomplete',
            'payment_settings' => [
                'save_default_payment_method' => 'on_subscription',
                'payment_method_types' => ['card']
            ],
            'expand' => ['latest_invoice.payment_intent'],
            'description' => "Membresía " . ucfirst($plan) . " - " . ucfirst($period_for_db),
            'metadata' => [
                'user_id' => $user_id,
                'plan' => $plan,
                'period' => $period_for_db
            ]
        ];

        // AGREGAR CUPÓN SI EXISTE
        if ($coupon_applied) {
            if (!empty($promoObj) && isset($promoObj->id)) {
                $subscriptionData['promotion_code'] = $promoObj->id;
            } elseif (!empty($coupon_id_input)) {
                $subscriptionData['metadata']['coupon_id'] = $coupon_id_input;
            }
            $subscriptionData['metadata']['coupon_applied'] = true;
            $subscriptionData['metadata']['discount_amount'] = $discount_amount;
            error_log("Applying coupon to new subscription: " . ($promoObj->id ?? $coupon_id_input));
        }

        // Crear la suscripción (idempotency)
        $subscription = Subscription::create($subscriptionData, ['idempotency_key' => $idempBase . '_create']);

        // Obtener el PaymentIntent (si existe)
        $paymentIntent = null;
        if (isset($subscription->latest_invoice) && isset($subscription->latest_invoice->payment_intent)) {
            $paymentIntent = $subscription->latest_invoice->payment_intent;
        } else {
            // Es posible que no haya payment_intent inmediato; se maneja según flujo
            $paymentIntent = null;
        }

        if (!$subscription) {
            throw new Exception("No se pudo crear la suscripción");
        }

        error_log("Subscription created: " . ($subscription->id ?? 'unknown') . ", PaymentIntent: " . ($paymentIntent->id ?? 'none'));
    }

    // ==========================================
    // ACTUALIZAR BASE DE DATOS
    // ==========================================

    if ($isUpgrade || $isDowngrade) {
        // Actualizar registro existente
        $stmt = $conn->prepare("
            UPDATE membresias 
            SET plan = ?,
                amount = ?,
                period = ?,
                status = ?,
                current_period_start = ?,
                current_period_end = ?,
                updated_at = NOW()
            WHERE sub_id = ?
        ");

        $amount_decimal = $amount / 100; // centavos -> decimal
        $status = $subscription->status ?? 'unknown';
        $current_period_start = isset($subscription->current_period_start) ? date('Y-m-d H:i:s', $subscription->current_period_start) : null;
        $current_period_end = isset($subscription->current_period_end) ? date('Y-m-d H:i:s', $subscription->current_period_end) : null;

        $stmt->bind_param(
            "sdsssss",
            $plan,
            $amount_decimal,
            $period_for_db,
            $status,
            $current_period_start,
            $current_period_end,
            $existingSubId
        );

        if (!$stmt->execute()) {
            error_log("Database update error: " . $stmt->error);
        } else {
            error_log("Membership record updated for sub_id: $existingSubId");
        }

        $stmt->close();

    } else {
        // Insertar nuevo registro
        $stmt = $conn->prepare("
            INSERT INTO membresias (
                user_id, amount, currency, is_test, plan, compania, direccion,
                email, nombre, pais, period, telefono, transaction_id,
                customer_id, sub_id, status, current_period_start, current_period_end,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        if (!$stmt) {
            throw new Exception("Error al preparar consulta: " . $conn->error);
        }

        $customer_id = $customer->id;
        $sub_id = $subscription->id;
        $transaction_id = isset($paymentIntent) && $paymentIntent ? ($paymentIntent->id ?? null) : null;
        $status = $subscription->status ?? 'unknown';
        $current_period_start = isset($subscription->current_period_start) ? date('Y-m-d H:i:s', $subscription->current_period_start) : null;
        $current_period_end = isset($subscription->current_period_end) ? date('Y-m-d H:i:s', $subscription->current_period_end) : null;
        $is_test = 0;
        $amount_decimal = $amount / 100; // centavos -> decimal

        $stmt->bind_param(
            "sdsissssssssssssss",
            $user_id,
            $amount_decimal,
            $currency,
            $is_test,
            $plan,
            $compania,
            $direccion,
            $email,
            $nombre,
            $pais,
            $period_for_db,
            $telefono,
            $transaction_id,
            $customer_id,
            $sub_id,
            $status,
            $current_period_start,
            $current_period_end
        );

        if (!$stmt->execute()) {
            error_log("Database insert error: " . $stmt->error);
        } else {
            error_log("Membership record created for user_id: $user_id, sub_id: $sub_id");
        }

        $stmt->close();

        // Limpiar registros incompletos antiguos
        $cleanupStmt = $conn->prepare("
            DELETE FROM membresias 
            WHERE user_id = ? 
            AND status IN ('incomplete', 'incomplete_expired') 
            AND TIMESTAMPDIFF(MINUTE, created_at, NOW()) > 5
            AND sub_id != ?
        ");

        if ($cleanupStmt) {
            $cleanupStmt->bind_param("ss", $user_id, $sub_id);
            $cleanupStmt->execute();
            $deleted = $cleanupStmt->affected_rows;
            if ($deleted > 0) {
                error_log("Cleaned up $deleted old incomplete records for user_id: $user_id");
            }
            $cleanupStmt->close();
        }
    }

    $conn->close();

    // ==========================================
    // RESPUESTA EXITOSA
    // ==========================================

    $response = [
        'success' => true,
        'subscriptionId' => $subscription->id ?? null,
        'customerId' => $customer->id ?? null,
        'status' => $subscription->status ?? null,
        'couponApplied' => $coupon_applied,
        'discountAmount' => $discount_amount,
        'redirect' => 'https://yopracticando.com/dashboard.php'
    ];

    // Para upgrades con prorrateo, incluir clientSecret para confirmar pago
    if ($isUpgrade && isset($paymentIntent) && $paymentIntent && $paymentIntent->status !== 'succeeded') {
        $response['clientSecret'] = $paymentIntent->client_secret ?? null;
        $response['requiresAction'] = true;
    } elseif (!$isUpgrade && !$isDowngrade && isset($paymentIntent) && $paymentIntent) {
        // Nueva suscripción con payment intent pendiente
        $response['clientSecret'] = $paymentIntent->client_secret ?? null;
    } else {
        // Downgrade o upgrade ya pagado
        $response['clientSecret'] = null;
        $response['requiresAction'] = false;
    }

    http_response_code(200);
    echo json_encode($response);

    $changeType = $isUpgrade ? 'UPGRADE' : ($isDowngrade ? 'DOWNGRADE' : 'NEW');
    error_log("Payment request processed successfully [$changeType] for user_id: $user_id, coupon: " . ($coupon_applied ? 'YES' : 'NO') . ", amount: $amount");

} catch (\Stripe\Exception\CardException $e) {
    // Error de la tarjeta
    http_response_code(400);
    $body = $e->getJsonBody();
    $err = $body['error'];

    $errorMessage = match($err['code'] ?? '') {
        'card_declined' => 'Tu tarjeta fue declinada. Por favor, verifica con tu banco.',
        'insufficient_funds' => 'Fondos insuficientes en la tarjeta.',
        'expired_card' => 'Tu tarjeta ha expirado.',
        'incorrect_cvc' => 'El código de seguridad (CVC) es incorrecto.',
        'processing_error' => 'Error al procesar la tarjeta. Intenta de nuevo.',
        'incorrect_number' => 'El número de tarjeta es incorrecto.',
        default => 'Error con tu tarjeta: ' . ($err['message'] ?? 'Desconocido')
    };

    error_log("Card error: " . json_encode($err));
    echo json_encode(['success' => false, 'error' => $errorMessage]);

} catch (\Stripe\Exception\RateLimitException $e) {
    http_response_code(429);
    error_log("Rate limit error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Demasiadas solicitudes. Intenta en unos minutos.']);

} catch (\Stripe\Exception\InvalidRequestException $e) {
    http_response_code(400);
    error_log("Invalid request error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Solicitud inválida. Contacta soporte.']);

} catch (\Stripe\Exception\AuthenticationException $e) {
    http_response_code(401);
    error_log("Authentication error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Error de autenticación. Contacta al administrador.']);

} catch (\Stripe\Exception\ApiConnectionException $e) {
    http_response_code(503);
    error_log("API connection error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Error de conexión. Intenta más tarde.']);

} catch (\Stripe\Exception\ApiErrorException $e) {
    http_response_code(500);
    error_log("Stripe API error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Error del servicio de pagos. Intenta más tarde.']);

} catch (Exception $e) {
    http_response_code(500);
    error_log("General error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
