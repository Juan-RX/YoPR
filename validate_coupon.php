<?php
/**
 * Validación de Cupones - YoPracticando
 * Versión: 1.0
 */

session_start();

require 'vendor/autoload.php';
require 'functions.php';
require_once 'secrets.php';

use Stripe\Stripe;
use Stripe\Coupon;
use Stripe\PromotionCode;

// ==========================================
// CONFIGURACIÓN
// ==========================================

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
// VALIDACIÓN DE ENTRADA
// ==========================================

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (json_last_error() !== JSON_ERROR_NONE || !$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
    exit;
}

// Validar CSRF token
$csrf_token = $data['csrf_token'] ?? '';
if (empty($csrf_token) || !isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token de seguridad inválido']);
    exit;
}

// Validar campos requeridos
$requiredFields = ['coupon_code', 'price_id', 'plan', 'period', 'amount'];
foreach ($requiredFields as $field) {
    if (empty($data[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Campo requerido: $field"]);
        exit;
    }
}

$coupon_code = trim($data['coupon_code']);
$price_id = trim($data['price_id']);
$plan = trim($data['plan']);
$period = trim($data['period']);
$original_amount = intval($data['amount']);

// Validaciones básicas
if (strlen($coupon_code) < 4 || strlen($coupon_code) > 50) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Código de cupón inválido']);
    exit;
}

if ($original_amount < 100) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Monto inválido']);
    exit;
}

// ==========================================
// CONFIGURAR STRIPE
// ==========================================

$stripeLiveSecretKey = $stripeSecretKey ?? getenv('STRIPE_LIVE_SECRET_KEY');
if (empty($stripeLiveSecretKey)) {
    error_log("CRITICAL: Stripe secret key is missing in coupon validation");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de configuración']);
    exit;
}

Stripe::setApiKey($stripeLiveSecretKey);

// ==========================================
// VALIDAR CUPÓN
// ==========================================

try {
    error_log("Validating coupon: $coupon_code for plan: $plan, amount: $original_amount");

    // Buscar el código de promoción
    $promotion_codes = PromotionCode::all([
        'code' => $coupon_code,
        'limit' => 1,
        'active' => true
    ]);

    if (empty($promotion_codes->data)) {
        error_log("Coupon not found or inactive: $coupon_code");
        throw new Exception('Código de descuento no encontrado o inactivo');
    }

    $promotion_code = $promotion_codes->data[0];
    $coupon = $promotion_code->coupon;

    // Validar que el cupón esté activo
    if (!$coupon->valid) {
        error_log("Coupon is not valid: $coupon_code");
        throw new Exception('Este código de descuento ya no es válido');
    }

    // Validar fecha de expiración
    if ($coupon->redeem_by && $coupon->redeem_by < time()) {
        error_log("Coupon expired: $coupon_code");
        throw new Exception('Este código de descuento ha expirado');
    }

    // Validar límite de usos
    if ($promotion_code->max_redemptions && 
        $promotion_code->times_redeemed >= $promotion_code->max_redemptions) {
        error_log("Coupon max redemptions reached: $coupon_code");
        throw new Exception('Este código de descuento ya ha sido utilizado el máximo de veces');
    }

    // Validar que el cupón aplique al producto
    if ($coupon->applies_to && $coupon->applies_to->products) {
        $applies_to_product = false;
        foreach ($coupon->applies_to->products as $product_id) {
            // Obtener el precio para verificar el producto
            $price = \Stripe\Price::retrieve($price_id);
            if ($price->product === $product_id) {
                $applies_to_product = true;
                break;
            }
        }
        
        if (!$applies_to_product) {
            error_log("Coupon does not apply to this product: $coupon_code");
            throw new Exception('Este código no aplica para el plan seleccionado');
        }
    }

    // Calcular descuento
    $discount_amount = calculateDiscount($coupon, $original_amount);
    $final_amount = $original_amount - $discount_amount;

    // Validar que el monto final sea válido
    if ($final_amount < 0) {
        $final_amount = 0;
    }

    if ($final_amount < 100 && $final_amount > 0) {
        error_log("Final amount too low after discount: $final_amount");
        throw new Exception('El monto después del descuento es muy bajo');
    }

    // Preparar respuesta
    $response = [
        'success' => true,
        'coupon_id' => $coupon->id,
        'promotion_code' => $promotion_code->id,
        'coupon_name' => $coupon->name ?? 'Descuento',
        'discount_amount' => $discount_amount,
        'final_amount' => $final_amount,
        'discount_text' => getDiscountText($coupon, $discount_amount, $original_amount),
        'coupon_details' => [
            'type' => $coupon->amount_off ? 'amount_off' : 'percent_off',
            'duration' => $coupon->duration,
            'duration_in_months' => $coupon->duration_in_months
        ]
    ];

    error_log("Coupon validated successfully: $coupon_code, discount: $discount_amount, final: $final_amount");
    
    http_response_code(200);
    echo json_encode($response);

} catch (\Stripe\Exception\ApiErrorException $e) {
    error_log("Stripe API error in coupon validation: " . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Error al validar el código de descuento']);
    
} catch (Exception $e) {
    error_log("Coupon validation error: " . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

// ==========================================
// FUNCIONES AUXILIARES
// ==========================================

function calculateDiscount($coupon, $original_amount) {
    if ($coupon->amount_off) {
        // Descuento por monto fijo
        return $coupon->amount_off;
    } elseif ($coupon->percent_off) {
        // Descuento por porcentaje
        $discount = ($original_amount * $coupon->percent_off) / 100;
        return round($discount);
    }
    
    return 0;
}

function getDiscountText($coupon, $discount_amount, $original_amount) {
    if ($coupon->amount_off) {
        $amount = number_format($coupon->amount_off / 100, 2);
        return "Descuento de $$amount MXN aplicado";
    } elseif ($coupon->percent_off) {
        $percent = $coupon->percent_off;
        $amount = number_format($discount_amount / 100, 2);
        return "{$percent}% de descuento ($$amount MXN) aplicado";
    }
    
    return "Descuento aplicado";
}
?>