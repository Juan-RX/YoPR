<?php
/**
 * Sistema de Procesamiento de Pagos - YoPracticando
 * Versión: 3.2 - Agregado registro de tarjeta (Last4 y Brand)
 */

session_start();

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

$stripeLiveSecretKey = $stripeSecretKey ?? getenv('STRIPE_LIVE_SECRET_KEY');

if (empty($stripeLiveSecretKey)) {
    error_log("CRITICAL: Stripe secret key is missing");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Configuración de pago no disponible']);
    exit;
}

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://yopracticando.com');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Credentials: true');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

// ==========================================
// LEER Y VALIDAR INPUT
// ==========================================

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Los datos enviados no son válidos']);
    exit;
}

if (!$data || !is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No se recibieron datos']);
    exit;
}

// ==========================================
// VALIDAR CSRF TOKEN
// ==========================================

$csrf_token = $data['csrf_token'] ?? '';
if (empty($csrf_token) || !isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token de seguridad inválido. Recarga la página.']);
    exit;
}

// ==========================================
// CONFIGURACIÓN DE PRECIOS
// ==========================================

$priceIdsMonthly = [
    'basico' => 'price_1S6GZtH0kpgdEo6U0tTbmK07',
    'profesional' => 'price_1SH7OmH0kpgdEo6USVLfNV2h',
    'empresarial' => 'price_1SH7Q0H0kpgdEo6U2dLyIaDt'
];

$priceIdsAnnual = [
    'basico' => 'price_1RGekOH0kpgdEo6UTK8saFZ2',
    'profesional' => 'price_1SH7S2H0kpgdEo6Ueab1gOYs',
    'empresarial' => 'price_1SH7TKH0kpgdEo6U2sED6rnU'
];

$planHierarchy = [
    'basico' => 1,
    'profesional' => 2,
    'empresarial' => 3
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
    if (!isset($data[$field]) || trim($data[$field]) === '') {
        $missingFields[] = $label;
    }
}

if (!empty($missingFields)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Por favor, completa todos los campos']);
    exit;
}

// ==========================================
// EXTRAER Y VALIDAR DATOS
// ==========================================

$paymentMethodId = trim($data['paymentMethodId']);
if (!preg_match('/^pm_[a-zA-Z0-9]{24,}$/', $paymentMethodId)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Método de pago inválido']);
    exit;
}

$amount = filter_var($data['amount'], FILTER_VALIDATE_INT);
if ($amount === false || $amount < 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Monto inválido']);
    exit;
}

$currency = strtolower(trim($data['currency']));
if ($currency !== 'mxn') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Moneda no soportada']);
    exit;
}

$plan = strtolower(trim($data['plan']));
if (!array_key_exists($plan, $priceIdsMonthly)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Plan no válido']);
    exit;
}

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
    echo json_encode(['success' => false, 'error' => 'Período no válido']);
    exit;
}

$period = $periodMapping[$input_period];
$period_for_db = ($period === 'annual') ? 'anual' : 'mensual';

$user_id = trim($data['user_id'] ?? $_SESSION['usuario_id'] ?? '');
if (empty($user_id)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Usuario no identificado']);
    exit;
}

$nombre = trim($data['nombre']);
$email = filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL);
if (!$email) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Correo electrónico inválido']);
    exit;
}

$telefono = trim($data['telefono']);
$pais = trim($data['pais']);
$compania = trim($data['compania']);
$direccion = trim($data['direccion']);

// ==========================================
// DATOS DEL CUPÓN - CORREGIDO
// ==========================================

$coupon_id = $data['couponId'] ?? null;
$promotion_code = $data['promotionCode'] ?? null;
$base_amount = filter_var($data['baseAmount'], FILTER_VALIDATE_INT);
$final_amount = filter_var($data['finalAmount'], FILTER_VALIDATE_INT);
$discount_amount = filter_var($data['discountAmount'], FILTER_VALIDATE_INT);

// Validar montos
if ($base_amount === false || $base_amount < 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Monto base inválido']);
    exit;
}

if ($final_amount === false || $final_amount < 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Monto final inválido']);
    exit;
}

$coupon_applied = false;
if ($discount_amount > 0 || !empty($coupon_id) || !empty($promotion_code)) {
    $coupon_applied = true;
    error_log("Coupon data received: coupon_id=$coupon_id, promotion_code=$promotion_code, base_amount=$base_amount, final_amount=$final_amount, discount_amount=$discount_amount");
}

// Determinar Price ID correcto
$priceId = ($period === 'annual') ? $priceIdsAnnual[$plan] : $priceIdsMonthly[$plan];

// ==========================================
// INICIAR STRIPE
// ==========================================

Stripe::setApiKey($stripeLiveSecretKey);

try {
    error_log("Processing payment for user_id: $user_id, plan: $plan, period: $period_for_db, coupon_applied: " . ($coupon_applied ? 'YES' : 'NO'));
    
    // ==========================================
    // VERIFICAR SUSCRIPCIÓN EXISTENTE
    // ==========================================
    
    $conn = conectarDB();
    if (!$conn) {
        throw new Exception("Error de conexión a la base de datos");
    }
    
    $conn->set_charset("utf8mb4");
    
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
        
        $currentLevel = $planHierarchy[$existingPlan] ?? 0;
        $newLevel = $planHierarchy[$plan] ?? 0;
        
        $isPeriodChange = ($existingPeriod !== $period_for_db);
        $isPlanUpgrade = ($newLevel > $currentLevel);
        $isPlanDowngrade = ($newLevel < $currentLevel);
        
        if ($isPlanUpgrade || $isPeriodChange) {
            $isUpgrade = true;
            error_log("Detected UPGRADE/CHANGE from $existingPlan ($existingPeriod) to $plan ($period_for_db)");
        } elseif ($isPlanDowngrade && !$isPeriodChange) {
            $isDowngrade = true;
            error_log("Detected DOWNGRADE from $existingPlan to $plan");
        } else {
            $conn->close();
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Ya tienes este plan activo.']);
            exit;
        }
    }
    
    // ==========================================
    // PROCESAR PAGO Y CUSTOMER
    // ==========================================
    
    $paymentMethod = PaymentMethod::retrieve($paymentMethodId);
    
    // <--- NUEVO: Extraer datos de la tarjeta para guardarlos ---
    $card_last4 = $paymentMethod->card->last4 ?? '****';
    $card_brand = $paymentMethod->card->brand ?? 'desconocida';
    // ----------------------------------------------------------
    
    if ($existingCustomerId) {
        $customer = Customer::retrieve($existingCustomerId);
        $paymentMethod->attach(['customer' => $customer->id]);
        Customer::update($customer->id, [
            'invoice_settings' => ['default_payment_method' => $paymentMethodId],
        ]);
        error_log("Using existing customer: {$customer->id}");
    } else {
        $existingCustomers = Customer::all(['email' => $email, 'limit' => 1]);
        
        if (count($existingCustomers->data) > 0) {
            $customer = $existingCustomers->data[0];
            $paymentMethod->attach(['customer' => $customer->id]);
            Customer::update($customer->id, [
                'name' => $nombre,
                'phone' => $telefono,
                'address' => ['line1' => $direccion, 'country' => 'MX'],
                'invoice_settings' => ['default_payment_method' => $paymentMethodId],
                'metadata' => ['user_id' => $user_id, 'compania' => $compania],
            ]);
            error_log("Using existing customer: {$customer->id}");
        } else {
            $customer = Customer::create([
                'name' => $nombre,
                'email' => $email,
                'phone' => $telefono,
                'address' => ['line1' => $direccion, 'country' => 'MX'],
                'payment_method' => $paymentMethodId,
                'invoice_settings' => ['default_payment_method' => $paymentMethodId],
                'metadata' => ['user_id' => $user_id, 'compania' => $compania],
            ]);
            error_log("Created new customer: {$customer->id}");
        }
    }
    
    // ==========================================
    // CREAR O ACTUALIZAR SUSCRIPCIÓN - CORREGIDO PARA MONTOS MÍNIMOS
    // ==========================================
    
    // MONTO MÍNIMO DE STRIPE PARA MXN
    $MINIMUM_AMOUNT = 1000; // $10.00 MXN en centavos
    
    if ($isUpgrade || $isDowngrade) {
        // UPGRADE O DOWNGRADE
        error_log("Updating existing subscription: $existingSubId");
        
        try {
            $existingSub = Subscription::retrieve($existingSubId);
            
            $subscriptionData = [
                'items' => [['id' => $existingSub->items->data[0]->id, 'price' => $priceId]],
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
            
            // APLICAR CUPÓN A LA SUSCRIPCIÓN PARA FUTUROS PAGOS
            if ($coupon_applied) {
                $subscriptionData['metadata']['coupon_applied'] = true;
                $subscriptionData['metadata']['discount_amount'] = $discount_amount;

                if (!empty($promotion_code)) {
                    $subscriptionData['promotion_code'] = $promotion_code;
                    error_log("Applying promotion_code to subscription: $promotion_code");
                } elseif (!empty($coupon_id)) {
                    $subscriptionData['coupon'] = $coupon_id;
                    error_log("Applying coupon to subscription: $coupon_id");
                }
            }
            
            // CORRECCIÓN CRÍTICA: SOLO CREAR PAYMENT INTENT SI EL MONTO ES SUFICIENTE
            $paymentIntent = null;
            $requiresPayment = false;
            
            if ($isUpgrade && $final_amount > 0) {
                if ($final_amount >= $MINIMUM_AMOUNT) {
                    error_log("Creating PaymentIntent for upgrade difference: $final_amount (meets minimum)");
                    
                    $paymentIntent = PaymentIntent::create([
                        'amount' => $final_amount,
                        'currency' => $currency,
                        'customer' => $customer->id,
                        'payment_method' => $paymentMethodId,
                        'off_session' => true,
                        'confirm' => true,
                        'description' => "Upgrade de $existingPlan a $plan - Pago final",
                        'metadata' => [
                            'user_id' => $user_id,
                            'subscription_id' => $existingSubId,
                            'upgrade_from' => $existingPlan,
                            'upgrade_to' => $plan,
                            'coupon_applied' => $coupon_applied,
                            'discount_amount' => $discount_amount,
                            'final_charge' => $final_amount
                        ]
                    ]);
                    
                    error_log("PaymentIntent created for upgrade: {$paymentIntent->id}");
                    $requiresPayment = true;
                } else {
                    // Monto menor al mínimo - no crear PaymentIntent
                    error_log("Skipping PaymentIntent for upgrade - amount too low: $final_amount (minimum: $MINIMUM_AMOUNT)");
                    $requiresPayment = false;
                    
                    // Agregar nota en metadata
                    $subscriptionData['metadata']['skip_payment'] = true;
                    $subscriptionData['metadata']['skip_reason'] = "amount_below_minimum";
                    $subscriptionData['metadata']['calculated_amount'] = $final_amount;
                }
            } else {
                error_log("No PaymentIntent needed for upgrade/downgrade (final_amount: $final_amount)");
                $requiresPayment = false;
            }
            
            $subscription = Subscription::update($existingSubId, $subscriptionData);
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
            'expand' => ['latest_invoice.payment_intent'],
            'description' => "Membresía " . ucfirst($plan) . " - " . ucfirst($period_for_db),
            'metadata' => [
                'user_id' => $user_id,
                'plan' => $plan,
                'period' => $period_for_db
            ]
        ];
        
        // APLICAR CUPÓN A LA NUEVA SUSCRIPCIÓN
        if ($coupon_applied) {
            $subscriptionData['metadata']['coupon_applied'] = true;
            $subscriptionData['metadata']['discount_amount'] = $discount_amount;

            if (!empty($promotion_code)) {
                $subscriptionData['promotion_code'] = $promotion_code;
                error_log("Applying promotion_code to new subscription: $promotion_code");
            } elseif (!empty($coupon_id)) {
                $subscriptionData['coupon'] = $coupon_id;
                error_log("Applying coupon to new subscription: $coupon_id");
            }
        }
        
        $subscription = Subscription::create($subscriptionData);
        $paymentIntent = $subscription->latest_invoice->payment_intent;
        
        // Para nuevas suscripciones, Stripe maneja automáticamente el monto mínimo
        if (!$paymentIntent) {
            if ($final_amount > 0 && $final_amount < $MINIMUM_AMOUNT) {
                error_log("New subscription with amount below minimum: $final_amount");
                // Stripe no creará un PaymentIntent si el monto es 0 después del cupón
            }
            error_log("No PaymentIntent created for new subscription");
        } else {
            error_log("Subscription created: {$subscription->id}, PaymentIntent: " . ($paymentIntent ? $paymentIntent->id : 'none'));
        }
        
        $requiresPayment = ($paymentIntent !== null);
    }
    
// ==========================================
// ACTUALIZAR BASE DE DATOS - SISTEMA DE FACTURAS MEJORADO
// ==========================================

// Para upgrades, si el monto es menor al mínimo, guardar 0 en la base de datos
$amount_to_store = $final_amount;
if ($isUpgrade && $final_amount > 0 && $final_amount < $MINIMUM_AMOUNT) {
    $amount_to_store = 0;
    error_log("Storing 0 in database for upgrade (amount $final_amount below minimum)");
}

// Determinar el tipo de transacción
$tipo_transaccion = 'nueva';
if ($isUpgrade) {
    $tipo_transaccion = 'upgrade';
} elseif ($isDowngrade) {
    $tipo_transaccion = 'downgrade';
}

// Obtener el invoice_id si está disponible
$invoice_id = null;
$payment_intent_id = $paymentIntent ? $paymentIntent->id : null;

if (isset($subscription->latest_invoice) && is_string($subscription->latest_invoice)) {
    $invoice_id = $subscription->latest_invoice;
} elseif (isset($subscription->latest_invoice) && is_object($subscription->latest_invoice)) {
    $invoice_id = $subscription->latest_invoice->id;
}

// FECHAS PARA EL SISTEMA Y PARA EL RECIBO
$fecha_pago_actual = date('Y-m-d H:i:s');

if ($isUpgrade || $isDowngrade) {
    // ==========================================
    // UPGRADE/DOWNGRADE - FECHAS SEPARADAS
    // ==========================================
    
    // Obtener fechas actuales de la suscripción existente
    $stmt_dates = $conn->prepare("
        SELECT current_period_start, current_period_end 
        FROM membresias 
        WHERE sub_id = ?
    ");
    $stmt_dates->bind_param("s", $existingSubId);
    $stmt_dates->execute();
    $result_dates = $stmt_dates->get_result();
    $current_dates = $result_dates->fetch_assoc();
    $stmt_dates->close();
    
    // FECHAS PARA EL SISTEMA (membresias) - mantener período original
    $periodo_inicio_sistema = $current_dates['current_period_start'];
    $periodo_fin_sistema = $current_dates['current_period_end'];
    
    // FECHAS PARA EL RECIBO (facturas) - inicio desde upgrade, mismo fin
    $periodo_inicio_recibo = $fecha_pago_actual; // Inicia desde el upgrade
    $periodo_fin_recibo = $periodo_fin_sistema; // Mismo fin
    
    // Calcular días cubiertos por este upgrade
    $dias_cubiertos = 0;
    if ($periodo_inicio_recibo && $periodo_fin_recibo) {
        $inicio = new DateTime($periodo_inicio_recibo);
        $fin = new DateTime($periodo_fin_recibo);
        $dias_cubiertos = $inicio->diff($fin)->days + 1; // +1 para incluir ambos días
    }
    
    // <-- CAMBIO: Solo actualizamos 'membresias' si es un UPGRADE
    if ($isUpgrade) {
        // 1. ACTUALIZAR LA SUSCRIPCIÓN ACTUAL (con fechas del sistema)
        $stmt = $conn->prepare("
            UPDATE membresias 
            SET plan = ?, amount = ?, period = ?, status = ?,
                current_period_start = ?, current_period_end = ?, updated_at = NOW()
            WHERE sub_id = ?
        ");
        
        $amount_decimal = $amount_to_store / 100;
        $status = $subscription->status;
        $current_period_start = date('Y-m-d H:i:s', $subscription->current_period_start);
        $current_period_end = date('Y-m-d H:i:s', $subscription->current_period_end);
        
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
        
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            error_log("Membership record updated for sub_id: $existingSubId (Upgrade)");
        } else {
            error_log("Warning: No rows affected when updating membership for sub_id: $existingSubId (Upgrade)");
        }
        $stmt->close();
        
    } elseif ($isDowngrade) {
        // <-- CAMBIO: Si es downgrade, no actualizamos 'membresias'.
        // El webhook (customer.subscription.updated) lo hará cuando el ciclo de facturación cambie.
        error_log("Downgrade detected. Skipping 'membresias' update for sub_id: $existingSubId. Webhook will handle the change at cycle end.");
    }
    
    // 2. REGISTRAR EL PAGO/UPGRADE EN FACTURAS (con fechas para recibo)
    // <-- ACTUALIZADO: Agregados card_last4 y card_brand
    $stmt_factura = $conn->prepare("
        INSERT INTO facturas (
            user_id, subscription_id, invoice_id, payment_intent_id,
            plan, period, amount, currency, status, tipo,
            discount_amount, base_amount, customer_id, card_last4, card_brand, 
            fecha_pago, periodo_inicio, periodo_fin,
            periodo_inicio_recibo, periodo_fin_recibo, dias_cubiertos, metadata
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $amount_factura = $amount_to_store / 100;
    $base_amount_factura = $base_amount / 100;
    $discount_amount_factura = $discount_amount / 100;
    
    $metadata = json_encode([
        'change_type' => $isUpgrade ? 'upgrade' : 'downgrade',
        'previous_plan' => $existingSubscription['plan'],
        'previous_period' => $existingSubscription['period'],
        'previous_amount' => $existingSubscription['amount'],
        'system_period_start' => $periodo_inicio_sistema,
        'system_period_end' => $periodo_fin_sistema,
        'coupon_applied' => $coupon_applied,
        'coupon_id' => $coupon_id,
        'promotion_code' => $promotion_code,
        'requires_payment' => $requiresPayment,
        'skip_payment_reason' => ($isUpgrade && $final_amount > 0 && $final_amount < $MINIMUM_AMOUNT) ? 'amount_below_minimum' : null,
        'upgrade_timestamp' => time()
    ]);
    
    // <-- ACTUALIZADO: String de tipos "ssssssdsssddssssssssis" (22 vars)
    $stmt_factura->bind_param(
        "ssssssdsssddssssssssis", 
        $user_id,
        $existingSubId,
        $invoice_id,
        $payment_intent_id,
        $plan,
        $period_for_db,
        $amount_factura,
        $currency,
        $status,
        $tipo_transaccion,
        $discount_amount_factura,
        $base_amount_factura,
        $customer->id,
        $card_last4,    // Nuevo
        $card_brand,    // Nuevo
        $fecha_pago_actual,
        $periodo_inicio_sistema, 
        $periodo_fin_sistema, 
        $periodo_inicio_recibo, 
        $periodo_fin_recibo, 
        $dias_cubiertos, 
        $metadata
    );
    
    $stmt_factura->execute();
    $factura_id = $stmt_factura->insert_id;
    $stmt_factura->close();
    error_log("✅ Factura creada para upgrade/downgrade: ID $factura_id, días cubiertos: $dias_cubiertos, monto: $amount_factura");
    
} else {
    // ==========================================
    // NUEVA SUSCRIPCIÓN - FECHAS NORMALES
    // ==========================================
    
    $periodo_inicio = date('Y-m-d H:i:s', $subscription->current_period_start);
    $periodo_fin = date('Y-m-d H:i:s', $subscription->current_period_end);
    
    // Calcular días cubiertos
    $dias_cubiertos = 0;
    if ($periodo_inicio && $periodo_fin) {
        $inicio = new DateTime($periodo_inicio);
        $fin = new DateTime($periodo_fin);
        $dias_cubiertos = $inicio->diff($fin)->days;
    }
    
    // 1. INSERTAR EN MEMBRESIAS - CORREGIDO (21 columnas)
    $stmt = $conn->prepare("
        INSERT INTO membresias (
            user_id, amount, currency, is_test, plan, compania, direccion,
            email, nombre, pais, period, telefono, transaction_id,
            customer_id, sub_id, status, current_period_start, current_period_end,
            created_at, updated_at, cancel_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NULL)
    ");
    
    $customer_id = $customer->id;
    $sub_id = $subscription->id;
    $transaction_id = $paymentIntent ? $paymentIntent->id : null;
    $status = $subscription->status;
    $is_test = 0;
    $amount_decimal = $amount_to_store / 100;
    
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
        $periodo_inicio,
        $periodo_fin
    );
    
    $stmt->execute();
    $stmt->close();
    error_log("✅ Membresía creada para user_id: $user_id, sub_id: $sub_id");
    
    // 2. REGISTRAR LA NUEVA FACTURA
    // <-- ACTUALIZADO: Agregados card_last4 y card_brand
    $stmt_factura = $conn->prepare("
        INSERT INTO facturas (
            user_id, subscription_id, invoice_id, payment_intent_id,
            plan, period, amount, currency, status, tipo,
            discount_amount, base_amount, customer_id, card_last4, card_brand,
            fecha_pago, periodo_inicio, periodo_fin,
            periodo_inicio_recibo, periodo_fin_recibo, dias_cubiertos, metadata
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
   
    $amount_factura = $amount_to_store / 100;
    $base_amount_factura = $base_amount / 100;
    $discount_amount_factura = $discount_amount / 100;
    
    $metadata = json_encode([
        'coupon_applied' => $coupon_applied,
        'coupon_id' => $coupon_id,
        'promotion_code' => $promotion_code,
        'is_new_subscription' => true,
        'subscription_timestamp' => time()
    ]);
    
    // <-- ACTUALIZADO: String de tipos "ssssssdsssddssssssssis"
    $stmt_factura->bind_param(
        "ssssssdsssddssssssssis", 
        $user_id,
        $sub_id,
        $invoice_id,
        $payment_intent_id,
        $plan,
        $period_for_db,
        $amount_factura,
        $currency,
        $status,
        $tipo_transaccion,
        $discount_amount_factura,
        $base_amount_factura,
        $customer->id,
        $card_last4,    // Nuevo
        $card_brand,    // Nuevo
        $fecha_pago_actual,
        $periodo_inicio, 
        $periodo_fin, 
        $periodo_inicio, 
        $periodo_fin, 
        $dias_cubiertos, 
        $metadata
    );
    
    $stmt_factura->execute();
    $factura_id = $stmt_factura->insert_id;
    $stmt_factura->close();
    error_log("✅ Factura creada para nueva suscripción: ID $factura_id, días cubiertos: $dias_cubiertos, monto: $amount_factura");
}

$conn->close();
    
    // ==========================================
    // RESPUESTA EXITOSA
    // ==========================================
    
    $response = [
        'success' => true,
        'subscriptionId' => $subscription->id,
        'customerId' => $customer->id,
        'status' => $subscription->status,
        'couponApplied' => $coupon_applied,
        'discountAmount' => $discount_amount,
        'redirect' => 'https://yopracticando.com/dashboard.php'
    ];
    
    // CORRECCIÓN: Solo incluir clientSecret si el PaymentIntent existe y requiere acción
    if ($paymentIntent && $paymentIntent->status !== 'succeeded') {
        $response['clientSecret'] = $paymentIntent->client_secret;
        $response['requiresAction'] = true;
    } else {
        $response['clientSecret'] = null;
        $response['requiresAction'] = false;
        
        // Si es un upgrade con monto menor al mínimo, indicar que no se requiere pago
        if ($isUpgrade && $final_amount > 0 && $final_amount < $MINIMUM_AMOUNT) {
            $response['noPaymentRequired'] = true;
            $response['message'] = 'Upgrade completado sin cargo adicional';
        }
    }
    
    http_response_code(200);
    echo json_encode($response);
    
    error_log("Payment processed successfully for user_id: $user_id, requiresPayment: " . ($requiresPayment ? 'YES' : 'NO'));
    
} catch (\Stripe\Exception\CardException $e) {
    http_response_code(400);
    $body = $e->getJsonBody();
    $err = $body['error'];
    
    $errorMessage = match($err['code']) {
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
    
    // Manejar específicamente el error de monto mínimo
    if (strpos($e->getMessage(), 'Amount must be at least') !== false) {
        echo json_encode(['success' => false, 'error' => 'El monto del pago es muy bajo. El monto mínimo es de $10.00 MXN.']);
    } else {
        echo json_encode(['success' => false, 'error' => 'Solicitud inválida. Contacta soporte.']);
    }
    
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