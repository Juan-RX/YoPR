<?php
session_start();

// ===================================================================
// PLANES.PHP - VERSIÓN MODIFICADA
// Muestra planes con precios dinámicos desde Stripe
// Usa secrets.php para credenciales y envía correos con PHPMailer
// ===================================================================

// ======================= INICIO: CÓDIGO NUEVO =======================
// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
// ======================== FIN: CÓDIGO NUEVO =========================

// Manejo de errores mejorado
error_reporting(E_ALL);
ini_set('display_errors', 0); // No mostrar errores en producción
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/php_errors.log');

// Función para registrar errores
function logError($message, $context = []) {
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? ' | Context: ' . json_encode($context) : '';
    error_log("[$timestamp] $message$contextStr");
}

// Verificar que el usuario esté logueado
if (!isset($_SESSION['usuario_id'])) {
    header("Location: iniciar_sesion.php");
    exit();
}

// ===================================================================
// CARGAR DEPENDENCIAS
// ===================================================================

try {
    // Cargar secrets.php
    if (!file_exists(__DIR__ . '/secrets.php')) {
        throw new Exception('El archivo secrets.php no existe');
    }
    require_once __DIR__ . '/secrets.php';
    
    // Cargar functions.php
    if (!file_exists(__DIR__ . '/functions.php')) {
        throw new Exception('El archivo functions.php no existe');
    }
    require_once __DIR__ . '/functions.php';
    
    // Cargar Stripe
    if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
        throw new Exception('Stripe SDK no instalado. Ejecuta: composer require stripe/stripe-php');
    }
    require __DIR__ . '/vendor/autoload.php';
    
    // Cargar PHPMailer (usando autoloader)
    if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        throw new Exception('PHPMailer no instalado. Ejecuta: composer require phpmailer/phpmailer');
    }
    
} catch (Exception $e) {
    logError('Error cargando dependencias: ' . $e->getMessage());
    die('Error del servidor. Por favor, contacta al administrador.');
}

// ===================================================================
// CONFIGURAR STRIPE
// ===================================================================

use Stripe\Stripe;
use Stripe\Price;

try {
    if (empty($stripeSecretKey)) {
        throw new Exception('Clave de Stripe no configurada en secrets.php');
    }
    Stripe::setApiKey($stripeSecretKey);
} catch (Exception $e) {
    logError('Error configurando Stripe: ' . $e->getMessage());
    die('Error de configuración. Por favor, contacta al administrador.');
}

// ===================================================================
// DEFINIR IDS DE PRECIOS
// ===================================================================

$priceIdsMonthly = [
    'basico' => 'price_1S6GZtH0kpgdEo6U0tTbmK07',
    'profesional' => 'price_1SH7OmH0kpgdEo6USVLfNV2h',
    'empresarial' => 'price_1SH7Q0H0kpgdEo6U2dLyIaDt'
];

$priceIdsAnnual = [
    'basico' => 'price_1S6GZtH0kpgdEo6U0tTbmK07',
    'profesional' => 'price_1SH7S2H0kpgdEo6Ueab1gOYs',
    'empresarial' => 'price_1SH7TKH0kpgdEo6U2sED6rnU'
];

// ===================================================================
// FUNCIÓN PARA OBTENER INFORMACIÓN DE PRECIOS
// ===================================================================

function getPriceInfo($priceId) {
    try {
        $price = Price::retrieve($priceId);
        if (!$price->recurring) {
            throw new Exception("El precio $priceId no es recurrente.");
        }
        return [
            'amount' => $price->unit_amount / 100,
            'currency' => strtoupper($price->currency),
            'interval' => $price->recurring->interval
        ];
    } catch (Exception $e) {
        logError("Error obteniendo precio $priceId: " . $e->getMessage());
        return [
            'amount' => 0,
            'currency' => 'MXN',
            'interval' => 'month',
            'error' => true
        ];
    }
}

// ===================================================================
// OBTENER PRECIOS DINÁMICAMENTE
// ===================================================================

try {
    $pricesMonthly = array_map('getPriceInfo', $priceIdsMonthly);
    $pricesAnnual = array_map('getPriceInfo', $priceIdsAnnual);
    foreach ([$pricesMonthly, $pricesAnnual] as $prices) {
        foreach ($prices as $plan => $info) {
            if (isset($info['error'])) {
                logError("No se pudieron cargar los precios para el plan: $plan");
            }
        }
    }
} catch (Exception $e) {
    logError('Error obteniendo precios de Stripe: ' . $e->getMessage());
    die('Error cargando información de planes. Intenta de nuevo más tarde.');
}

// ===================================================================
// OBTENER PLAN ACTUAL DEL USUARIO
// ===================================================================

$show_sidebar = true;
$current_plan = 'gratis';
$plan_period = 'monthly';
$plan_info = null;
$hasActivePlan = false;

// ======================= INICIO: CÓDIGO NUEVO =======================
$current_stripe_sub_id = null;
$current_stripe_customer_id = null;
$subscription_pending_cancel = false;
$subscription_cancel_date = null;
// ======================== FIN: CÓDIGO NUEVO =========================

$conexion = conectarDB();

if ($conexion) {
    $usuario_id = $_SESSION['usuario_id'];
    
    // ======================= INICIO: CÓDIGO MODIFICADO =======================
    // Consulta para obtener la última membresía activa (con más campos)
    $query = "SELECT sub_id, customer_id, plan, period, created_at, amount, status, cancel_at 
              FROM membresias 
              WHERE user_id = ? AND status = 'active' 
              ORDER BY created_at DESC 
              LIMIT 1";
    // ======================== FIN: CÓDIGO MODIFICADO =========================
    
    $stmt = $conexion->prepare($query);
    
    if ($stmt) {
        $stmt->bind_param("i", $usuario_id);
        
        if ($stmt->execute()) {
            $resultado = $stmt->get_result();
            
            if ($resultado->num_rows > 0) {
                $plan_info = $resultado->fetch_assoc();
                $hasActivePlan = true;
                
                // ======================= INICIO: CÓDIGO NUEVO =======================
                $current_stripe_sub_id = $plan_info['sub_id'] ?? null;
                $current_stripe_customer_id = $plan_info['customer_id'] ?? null;
                $subscription_pending_cancel = $plan_info['cancel_at'] !== NULL;
                $subscription_cancel_date = $subscription_pending_cancel ? date('d/m/Y', strtotime($plan_info['cancel_at'])) : null;
                // ======================== FIN: CÓDIGO NUEVO =========================

                $plan_period_spanish = $plan_info['period'];
                $plan_period_english = ($plan_period_spanish === 'mensual') ? 'monthly' : 
                                       (($plan_period_spanish === 'anual') ? 'annual' : 'monthly');
                $plan_period = $plan_period_english;
                $current_plan = $plan_info['plan'];
                
                logError("Plan activo encontrado", [
                    'user_id' => $usuario_id,
                    'plan' => $current_plan,
                    'period' => $plan_period,
                    'sub_id' => $current_stripe_sub_id, // Loguear el ID
                    'pending_cancel' => $subscription_pending_cancel // Loguear estado
                ]);
            } else {
                logError("No se encontraron membresías activas", ['user_id' => $usuario_id]);
            }
        } else {
            logError("Error ejecutando consulta de membresías: " . $stmt->error);
        }
        
        $stmt->close();
    } else {
        logError("Error preparando consulta de membresías: " . $conexion->error);
    }
    
    // Fallback a tabla empresas si no hay membresía activa
    if ($current_plan === 'gratis') {
        $query = "SELECT plan FROM empresas WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        
        if ($stmt) {
            $stmt->bind_param("i", $usuario_id);
            
            if ($stmt->execute()) {
                $resultado = $stmt->get_result();
                
                if ($resultado->num_rows > 0) {
                    $datos = $resultado->fetch_assoc();
                    $current_plan = $datos['plan'] ?? 'gratis';
                    $hasActivePlan = ($current_plan !== 'gratis');
                    
                    logError("Plan fallback desde empresas", [
                        'user_id' => $usuario_id,
                        'plan' => $current_plan
                    ]);
                }
            } else {
                logError("Error ejecutando consulta de empresas: " . $stmt->error);
            }
            
            $stmt->close();
        }
    }
    
    $conexion->close();
} else {
    logError("Error de conexión a la base de datos");
}

// ===================================================================
// MANEJO DE SOLICITUD POST (AJAX Y FORMULARIO DE CONTACTO)
// ===================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    try {
        if (isset($_POST['contact_form'])) {
            // Manejo del formulario de contacto
            $nombre = filter_input(INPUT_POST, 'nombre', FILTER_SANITIZE_STRING);
            $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
            $empresa = filter_input(INPUT_POST, 'empresa', FILTER_SANITIZE_STRING);
            $telefono = filter_input(INPUT_POST, 'telefono', FILTER_SANITIZE_STRING);
            $mensaje = filter_input(INPUT_POST, 'mensaje', FILTER_SANITIZE_STRING);
            
            if (!$nombre || !$email) {
                throw new Exception('Nombre y correo electrónico son obligatorios');
            }
            
            // Configurar PHPMailer
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $smtpUsername;
            $mail->Password = $smtpPassword;
            $mail->SMTPSecure = $smtpSecure;
            $mail->Port = $smtpPort;
            $mail->setFrom($emailFrom, $nameFrom);
            $mail->addAddress($emailFrom, $nameFrom);
            $mail->addReplyTo($email, $nombre);
            $mail->isHTML(true);
            $mail->Subject = 'Solicitud de Plan Personalizado - YoPracticando';
            $mail->Body = "
                <h2>Nueva solicitud de plan personalizado</h2>
                <p><strong>Nombre:</strong> $nombre</p>
                <p><strong>Correo:</strong> $email</p>
                <p><strong>Empresa/Universidad:</strong> " . ($empresa ?: 'No especificado') . "</p>
                <p><strong>Teléfono:</strong> " . ($telefono ?: 'No especificado') . "</p>
                <p><strong>Mensaje:</strong><br>" . nl2br(htmlspecialchars($mensaje)) . "</p>
            ";
            $mail->AltBody = "Nueva solicitud de plan personalizado\n\nNombre: $nombre\nCorreo: $email\nEmpresa/Universidad: " . ($empresa ?: 'No especificado') . "\nTeléfono: " . ($telefono ?: 'No especificado') . "\nMensaje: $mensaje";
            
            if (!$mail->send()) {
                throw new Exception('Error al enviar el correo: ' . $mail->ErrorInfo);
            }
            
            echo json_encode([
                'success' => true,
                'message' => '¡Gracias por tu interés! Nuestro equipo se pondrá en contacto contigo pronto.'
            ]);
        } else {
            // Manejo de selección de plan
            $plan = filter_input(INPUT_POST, 'plan', FILTER_SANITIZE_STRING);
            $period = filter_input(INPUT_POST, 'period', FILTER_SANITIZE_STRING) ?? 'mensual';
            $backendPeriod = ($period === 'anual') ? 'annual' : 'monthly';
            
            $priceIds = ($backendPeriod === 'annual') ? $priceIdsAnnual : $priceIdsMonthly;
            $prices = ($backendPeriod === 'annual') ? $pricesAnnual : $pricesMonthly;
            
            if (!isset($priceIds[$plan])) {
                throw new Exception('Plan inválido');
            }
            
            $priceInfo = $prices[$plan];
            if ($priceInfo['interval'] !== $backendPeriod) {
                throw new Exception('Período no coincide con el precio');
            }
            
            $finalPrice = (int)($priceInfo['amount'] * 100); // En centavos
            
            $response = [
                'success' => true,
                'plan' => $plan,
                'price' => $finalPrice,
                'period' => $period,
                'currency' => $priceInfo['currency']
            ];
            
            logError("Plan Selection Response", $response);
            echo json_encode($response);
        }
        exit;
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>YoPracticando - Planes</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    <?php include './userbar.php'; ?>
    <?php include './sidebar.php'; ?>  
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #0066ff 0%, #00c6ff 100%);
            --accent-gradient: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            --success-gradient: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            --premium-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --dark-gradient: linear-gradient(135deg, #2a2a5a 0%, #1a1a3a 100%);
            --glass-bg: rgba(255, 255, 255, 0.1);
            --glass-border: rgba(0, 0, 0, 0.1);
            --shadow-light: 0 8px 32px rgba(0, 0, 0, 0.1);
            --shadow-heavy: 0 20px 60px rgba(0, 0, 0, 0.1);
            --free-card-bg: linear-gradient(135deg, rgba(17, 153, 142, 0.95) 0%, rgba(56, 239, 125, 0.95) 100%);
            --professional-card-bg: linear-gradient(135deg, rgba(0, 102, 255, 0.95) 0%, rgba(0, 198, 255, 0.95) 100%);
            --enterprise-card-bg: linear-gradient(135deg, rgba(102, 126, 234, 0.95) 0%, rgba(118, 75, 162, 0.95) 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f5f7ff;
            min-height: 100vh;
            color: #333;
            line-height: 1.6;
            overflow-x: hidden;
        }

        .contenedor-principal {
            position: absolute;
            left: 70px;
            right: 0;
            transition: left 0.3s ease-in-out;
            min-height: 100vh;
            width: auto;
        }

        .sidebar:hover + .contenedor-principal {
            left: 250px;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 20px;
            position: relative;
            z-index: 2;
        }

        .header {
            text-align: center;
        }
        .header .main-title{
          -webkit-text-fill-color: initial;
          -webkit-background-clip: border-box;
          background-clip: border-box;
        
          /* la pastilla */
          display: block;                /* para poder controlar el ancho */
          width: 100%;                   /* igual que .subtitle */
          max-width: 600px;              /* MISMO valor que .subtitle */
          margin: 0 auto 16px;           /* centrado */
          text-align: center;
        
          padding: 16px 28px;            /* más largo/respirado */
          border-radius: 25px;
          background: #ffffff;           
          border: 2px solid #e6efff;     
          color: #2563eb;               
          font-weight: 800;
          line-height: 1;
        
          /* sombra sutil como la imagen */
          box-shadow: 0 10px 24px rgba(37, 99, 235, 0.08);
        }
        
        /* halo exterior suave (opcional) */
        .header .main-title::before{
          content: "";
          position: absolute;
          inset: -6px;
          border-radius: inherit;
          background: #f3f7ff;
          z-index: -1;
        }
        
        /* Para pantallas pequeñas, que no se vea exagerado */
        @media (max-width: 640px){
          .header .main-title{
            max-width: 90vw;             /* mantiene proporción en móviles */
            padding: 14px 22px;
          }
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .main-title {
            font-size: clamp(28px, 4vw, 40px);
            font-weight: 900;
            color: #0066ff;
            margin-bottom: 15px;
            background: linear-gradient(135deg, #2a2a5a 0%, #0066ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .subtitle {
            font-size: 16px;
            color: #666666;
            max-width: 600px;
            margin: 0 auto 30px;
            font-weight: 400;
        }

        .billing-toggle {
            display: inline-flex;
            background: #ffffff;
            border-radius: 50px;
            padding: 4px;
            border: 2px solid #e9ecef;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            position: relative;
            overflow: visible;
        }

        .billing-option {
            padding: 12px 24px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            color: #6c757d;
            position: relative;
            z-index: 1;
        }

        .billing-option.active {
            background: var(--primary-gradient);
            color: white;
            box-shadow: 0 4px 12px rgba(0, 102, 255, 0.3);
        }

        .discount-badge {
            position: absolute;
            top: -12px;
            right: -8px;
            background: var(--success-gradient);
            color: white;
            font-size: 11px;
            padding: 6px 10px;
            border-radius: 12px;
            font-weight: 700;
            animation: pulse 2s infinite;
            z-index: 10;
            white-space: nowrap;
            box-shadow: 0 2px 8px rgba(17, 153, 142, 0.4);
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .plans-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-top: 40px;
            margin-bottom: 40px;
        }

        .plan-card {
            border-radius: 24px;
            padding: 30px 24px;
            text-align: center;
            position: relative;
            border: 2px solid transparent;
            transition: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: var(--shadow-heavy);
            overflow: visible;
            animation: slideInUp 0.8s ease-out;
            animation-fill-mode: both;
            backdrop-filter: blur(20px);
        }

        @keyframes slideInUp {
            from { opacity: 0; transform: translateY(60px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .plan-card:nth-child(1) { animation-delay: 0.1s; }
        .plan-card:nth-child(2) { animation-delay: 0.2s; }
        .plan-card:nth-child(3) { animation-delay: 0.3s; }

        .plan-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255,255,255,0.1), transparent);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .plan-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.15);
        }

        .plan-card:hover::before {
            opacity: 1;
        }

        .plan-card.basico {
            background: var(--free-card-bg);
            color: white;
            border-color: rgba(17, 153, 142, 0.5);
        }

        .plan-card.basico:hover {
            box-shadow: 0 30px 60px rgba(17, 153, 142, 0.4);
            border-color: rgba(17, 153, 142, 0.8);
        }

        .plan-card.profesional {
            background: var(--professional-card-bg);
            color: white;
            border-color: rgba(0, 102, 255, 0.5);
            transform: scale(1.03);
        }

        .plan-card.profesional:hover {
            box-shadow: 0 30px 60px rgba(0, 102, 255, 0.4);
            border-color: rgba(0, 102, 255, 0.8);
        }

        .plan-card.empresarial {
            background: var(--enterprise-card-bg);
            color: white;
            border-color: rgba(102, 126, 234, 0.5);
        }

        .plan-card.empresarial:hover {
            box-shadow: 0 30px 60px rgba(102, 126, 234, 0.4);
            border-color: rgba(102, 126, 234, 0.8);
        }

        .plan-card.current-plan {
            border-color: #11998e !important;
            border-width: 3px;
            box-shadow: 0 0 0 4px rgba(17, 153, 142, 0.2), var(--shadow-heavy);
        }

        .plan-badge {
            position: absolute;
            top: -15px;
            left: 50%;
            transform: translateX(-50%);
            padding: 8px 20px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            color: white;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
            animation: slideDown 0.8s ease-out 0.6s both;
            z-index: 10;
            white-space: nowrap;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateX(-50%) translateY(-20px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        .plan-card.profesional .plan-badge {
            background: linear-gradient(135deg, #00c6ff 0%, #4facfe 100%);
        }

        .current-plan-badge {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
        }

        .plan-icon {
            width: 60px;
            height: 60px;
            margin: 0 auto 20px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border: 2px solid rgba(255, 255, 255, 0.2);
            color: white;
        }

        .plan-icon::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s ease;
        }

        .plan-card:hover .plan-icon::before {
            left: 100%;
        }

        .plan-card:hover .plan-icon {
            transform: scale(1.1) rotate(5deg);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .plan-name {
            font-size: 22px;
            font-weight: 800;
            margin-bottom: 12px;
            letter-spacing: -0.5px;
            color: white;
        }

        .plan-description {
            font-size: 14px;
            opacity: 0.9;
            margin-bottom: 20px;
            min-height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 400;
            color: rgba(255, 255, 255, 0.9);
        }

        .plan-price {
            margin-bottom: 25px;
            position: relative;
        }

        .price-amount {
            font-size: 36px;
            font-weight: 900;
            line-height: 1;
            color: white;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        .price-currency {
            font-size: 16px;
            font-weight: 700;
            opacity: 0.9;
        }

        .price-period {
            font-size: 12px;
            opacity: 0.8;
            margin-top: 5px;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.8);
        }

        .plan-features {
            list-style: none;
            margin-bottom: 30px;
            text-align: left;
        }

        .plan-features li {
            padding: 8px 0;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 13px;
            font-weight: 500;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.3s ease;
            color: rgba(255, 255, 255, 0.95);
        }

        .plan-features li:hover {
            padding-left: 8px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 6px;
            border-bottom-color: transparent;
        }

        .plan-features li:last-child {
            border-bottom: none;
        }

        .plan-features li i {
            color: rgba(255, 255, 255, 0.9);
            font-size: 14px;
            width: 18px;
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 18px;
        }

        .plan-button {
            width: 100%;
            padding: 14px 24px;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-align: center;
            font-family: inherit;
            position: relative;
            overflow: hidden;
            letter-spacing: 0.5px;
            background: rgba(255, 255, 255, 0.95);
            color: #2a2a5a;
            box-shadow: 0 6px 24px rgba(0, 0, 0, 0.2);
        }

        .plan-button::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s ease;
        }

        .plan-button:hover::before {
            left: 100%;
        }

        .plan-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 36px rgba(0, 0, 0, 0.3);
            background: white;
        }

        .plan-button:active {
            transform: translateY(-1px);
        }

        .plan-button.current {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
            cursor: default;
        }

        .plan-button.current:hover {
            transform: none;
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }

        .plan-button[disabled] {
            background: #d3d3d3;
            color: #666;
            cursor: not-allowed;
            box-shadow: none;
        }

        .plan-button[disabled]:hover {
            transform: none;
            background: #d3d3d3;
        }

        .enterprise-container {
            margin-top: 30px;
            background: var(--enterprise-card-bg);
            border-radius: 20px;
            padding: 30px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 20px 60px rgba(102, 126, 234, 0.3);
            color: white;
            border: 2px solid rgba(102, 126, 234, 0.5);
            transition: all 0.4s ease;
            overflow: hidden;
            position: relative;
        }

        .enterprise-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255,255,255,0.1), transparent);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .enterprise-container:hover {
            transform: translateY(-4px);
            box-shadow: 0 30px 80px rgba(102, 126, 234, 0.4);
            border-color: rgba(102, 126, 234, 0.8);
        }

        .enterprise-container:hover::before {
            opacity: 1;
        }

        .enterprise-left {
            flex: 1;
            padding-right: 30px;
        }

        .enterprise-icon {
            width: 60px;
            height: 60px;
            background: rgba(255, 255, 255, 0.15);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            margin-bottom: 15px;
            border: 2px solid rgba(255, 255, 255, 0.2);
            transition: all 0.3s ease;
        }

        .enterprise-container:hover .enterprise-icon {
            transform: scale(1.1) rotate(5deg);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .enterprise-title {
            font-size: 24px;
            font-weight: 800;
            margin-bottom: 8px;
            color: white;
        }

        .enterprise-subtitle {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 15px;
        }

        .enterprise-features {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
        }

        .enterprise-feature {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.95);
        }

        .enterprise-feature i {
            color: rgba(255, 255, 255, 0.9);
            font-size: 12px;
            width: 16px;
            height: 16px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .enterprise-right {
            flex-shrink: 0;
        }

        .enterprise-price {
            text-align: center;
            margin-bottom: 20px;
        }

        .enterprise-price-text {
            font-size: 32px;
            font-weight: 900;
            color: white;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        .enterprise-price-sub {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.8);
            margin-top: 5px;
        }

        .enterprise-button {
            background: rgba(255, 255, 255, 0.95);
            color: #667eea;
            border: none;
            padding: 16px 32px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.4s ease;
            position: relative;
            overflow: hidden;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .enterprise-button::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s ease;
        }

        .enterprise-button:hover::before {
            left: 100%;
        }

        .enterprise-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 16px 48px rgba(0, 0, 0, 0.3);
            background: white;
        }

        .features-section {
            margin-top: 50px;
            text-align: center;
            animation: fadeInUp 1s ease-out 1s both;
        }

        .features-title {
            font-size: 28px;
            font-weight: 800;
            color: #2a2a5a;
            margin-bottom: 30px;
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
        }

        .feature-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 25px 20px;
            text-align: center;
            border: 2px solid #e9ecef;
            transition: all 0.4s ease;
            position: relative;
            overflow: hidden;
        }

        .feature-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.1);
            border-color: #0066ff;
        }

        .feature-icon {
            width: 50px;
            height: 50px;
            background: var(--primary-gradient);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
            margin: 0 auto 15px;
            transition: all 0.3s ease;
        }

        .feature-card:hover .feature-icon {
            transform: scale(1.1) rotate(5deg);
        }

        .feature-title {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 10px;
            color: #2a2a5a;
        }

        .feature-description {
            font-size: 13px;
            color: #666666;
            line-height: 1.6;
        }

        .contact-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(10px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            animation: fadeIn 0.3s ease;
            padding: 20px;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .contact-modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            padding: 32px;
            max-width: 95vw;
            max-height: 90vh;
            width: 100%;
            max-width: 600px;
            text-align: center;
            position: relative;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideInScale 0.4s ease;
            overflow-y: auto;
        }

        @keyframes slideInScale {
            from { opacity: 0; transform: scale(0.8) translateY(40px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }

        .modal-close {
            position: absolute;
            top: 16px;
            right: 16px;
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #666;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            z-index: 1001;
        }

        .modal-close:hover {
            background: #f3f4f6;
            color: #333;
            transform: rotate(90deg);
        }

        .modal-title {
            font-size: 28px;
            font-weight: 800;
            margin-bottom: 12px;
            color: #2a2a5a;
            padding-right: 40px;
        }

        .modal-subtitle {
            font-size: 16px;
            color: #666;
            margin-bottom: 32px;
            line-height: 1.6;
        }

        .contact-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .form-group {
            text-align: left;
        }

        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
        }

        .form-input {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 16px;
            font-family: inherit;
            transition: all 0.3s ease;
            background: #f9fafb;
        }

        .form-input:focus {
            outline: none;
            border-color: #0066ff;
            background: white;
            box-shadow: 0 0 0 3px rgba(0, 102, 255, 0.1);
        }

        .form-textarea {
            resize: vertical;
            min-height: 100px;
        }

        .submit-btn {
            background: var(--primary-gradient);
            color: white;
            border: none;
            padding: 16px 32px;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-top: 8px;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 40px rgba(0, 102, 255, 0.4);
        }

        .alert {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 12px;
            color: #ffffff;
            font-size: 14px;
            font-weight: 500;
            z-index: 1000;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            animation: slideInRight 0.5s ease;
            max-width: 400px;
        }

        .alert.success {
            background-color: #28a745; /* Vibrant green for success */
            border-left: 4px solid #1e7e34; /* Stronger border for emphasis */
        }

        .alert.error {
            background-color: #dc3545; /* Bold red for errors */
            border-left: 4px solid #a71d2a; /* Stronger border for emphasis */
        }

        .alert i {
            font-size: 16px;
        }

        @keyframes slideInRight {
            from { opacity: 0; transform: translateX(100px); }
            to { opacity: 1; transform: translateX(0); }
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 0;
                width: 100%;
            }

            .container {
                padding: 20px 16px;
            }

            .main-title {
                font-size: 28px;
            }

            .subtitle {
                font-size: 14px;
            }

            .plans-grid {
                grid-template-columns: 1fr;
                gap: 20px;
                margin-top: 30px;
            }

            .plan-card {
                padding: 24px 20px;
            }

            .plan-card.profesional {
                transform: none;
            }

            .enterprise-container {
                flex-direction: column;
                text-align: center;
                padding: 25px 20px;
            }

            .enterprise-left {
                padding-right: 0;
                margin-bottom: 20px;
            }

            .enterprise-features {
                justify-content: center;
            }

            .modal-content {
                padding: 24px;
                margin: 10px;
                max-height: 85vh;
            }

            .modal-title {
                font-size: 24px;
            }

            .features-grid {
                grid-template-columns: 1fr;
            }

            .contact-form {
                gap: 16px;
            }

            .form-input {
                padding: 12px 14px;
            }

            .alert {
                top: 10px;
                right: 10px;
                max-width: calc(100% - 20px);
                padding: 12px 16px;
                font-size: 13px;
            }
        }

        @media (max-width: 480px) {
            .modal-content {
                padding: 20px;
                margin: 5px;
                max-height: 95vh;
            }

            .modal-title {
                font-size: 22px;
                padding-right: 35px;
            }

            .modal-close {
                width: 36px;
                height: 36px;
                font-size: 20px;
            }

            .enterprise-title {
                font-size: 20px;
            }

            .enterprise-price-text {
                font-size: 24px;
            }
            
            
        }
        
        /* ======================= INICIO: CSS NUEVO ======================= */
        /* --- ESTILOS PARA EL BANNER DE GESTIÓN DE SUSCRIPCIÓN --- */
        .current-plan-banner {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border: 2px solid #b6e0fe;
            border-radius: 20px;
            padding: 20px 24px;
            margin-top: 30px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 20px;
            box-shadow: 0 10px 30px rgba(0, 102, 255, 0.1);
            animation: fadeInUp 0.8s ease-out;
        }

        .current-plan-banner.pending-cancel {
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
            border-color: #fde68a;
        }

        .current-plan-info {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-grow: 1;
        }

        .current-plan-info i {
            font-size: 28px;
            color: #0066ff;
            width: 44px;
            height: 44px;
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pending-cancel .current-plan-info i {
            color: #f59e0b;
        }

        .current-plan-info div {
            display: flex;
            flex-direction: column;
        }

        .current-plan-info strong {
            font-size: 16px;
            font-weight: 700;
            color: #2a2a5a;
        }

        .pending-cancel .current-plan-info strong {
            color: #92400e;
        }

        .current-plan-info span {
            font-size: 14px;
            color: #4b5563;
        }

        .plan-button.cancel-button {
            background: #ffebee;
            color: #ef4444;
            font-weight: 600;
            border: 2px solid #fecaca;
            box-shadow: none;
            flex-shrink: 0;
        }

        .plan-button.cancel-button:hover {
            background: #ef4444;
            color: white;
            border-color: #ef4444;
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.3);
        }

        .plan-button.cancel-button:disabled {
            background: #e0e0e0;
            color: #9e9e9e;
            border-color: #e0e0e0;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .cancel-status-message {
            width: 100%;
            font-size: 13px;
            font-weight: 500;
            padding: 8px 12px;
            border-radius: 8px;
            margin-top: -10px;
        }
        .cancel-status-message.success {
            background: #d1fae5;
            color: #065f46;
        }
        .cancel-status-message.error {
            background: #fef2f2;
            color: #991b1b;
        }

        @media (max-width: 768px) {
            .current-plan-banner {
                flex-direction: column;
                align-items: flex-start;
                padding: 20px;
            }
            .plan-button.cancel-button {
                width: 100%;
            }
        }
        /* --- FIN DE ESTILOS --- */
        /* ======================== FIN: CSS NUEVO ======================== */

    </style>
</head>
<body>
    <div class="contenedor-principal">
        <div class="container">
            <div class="header">
                <h1 class="main-title">Planes</h1>
                <p class="subtitle">Conecta con estudiantes talentosos y construye el futuro de tu empresa con las mejores prácticas profesionales.</p>
                <div class="billing-toggle">
                    <div class="billing-option active" data-period="mensual">Mensual</div>
                    <div class="billing-option" data-period="anual">Anual<div class="discount-badge">-20%</div></div>
                </div>

                <?php if ($hasActivePlan && !empty($current_stripe_sub_id)): ?>
                    
                    <?php if ($subscription_pending_cancel): ?>
                        <div class="current-plan-banner pending-cancel">
                            <div class="current-plan-info">
                                <i class="fas fa-info-circle"></i>
                                <div>
                                    <strong>Tu renovación está cancelada.</strong>
                                    <span>Tu plan <?php echo ucfirst($plan_info['plan']); ?> seguirá activo hasta el <?php echo $subscription_cancel_date; ?>.</span>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="current-plan-banner">
                            <div class="current-plan-info">
                                <i class="fas fa-user-check"></i>
                                <div>
                                    <strong>Tu Plan Actual:</strong>
                                    <span><?php echo ucfirst($plan_info['plan']); ?> (<?php echo ucfirst($plan_info['period']); ?>)</span>
                                </div>
                            </div>
                            <button class="plan-button cancel-button" id="cancel-sub-btn" data-sub-id="<?php echo htmlspecialchars($current_stripe_sub_id); ?>">
                                <i class="fas fa-times-circle"></i> Cancelar Renovación
                            </button>
                            <div id="cancel-status" class="cancel-status-message" style="display:none;"></div>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
                </div>

            <div class="plans-grid">
                <div class="plan-card basico <?php echo ($current_plan === 'basico' && $plan_period === 'monthly') ? 'current-plan' : ''; ?>">
                    <div class="plan-icon"><i class="fas fa-graduation-cap"></i></div>
                    <h3 class="plan-name">Básico</h3>
                    <p class="plan-description">Ideal para pequeñas empresas que inician su programa de prácticas</p>
                    <div class="plan-price">
                        <div class="price-amount">$<?php echo number_format($pricesMonthly['basico']['amount'], 2, '.', ','); ?><span class="price-currency"><?php echo $pricesMonthly['basico']['currency']; ?></span></div>
                        <div class="price-period" id="basico-period">por mes</div>
                    </div>
                    <ul class="plan-features">
                        <li><i class="fas fa-check"></i> Hasta 3 vacantes activas</li>
                        <li><i class="fas fa-check"></i> Máximo 5 postulaciones por vacante</li>
                        <li><i class="fas fa-check"></i> Acceso básico al panel de control</li>
                        <li><i class="fas fa-check"></i> Filtros básicos de candidatos</li>
                        <li><i class="fas fa-check"></i> Soporte por correo electrónico</li>
                    </ul>
                    <button class="plan-button <?php echo ($current_plan === 'basico' && $plan_period === 'monthly') ? 'current' : ''; ?>" onclick="selectPlan('basico', 'mensual')" <?php echo ($current_plan === 'basico' && $plan_period === 'monthly') ? 'disabled' : ''; ?>>
                        <i class="fas fa-arrow-right"></i> <?php echo ($current_plan === 'basico' && $plan_period === 'monthly') ? 'Plan Actual' : 'Elegir Básico'; ?>
                    </button>
                    <?php if ($current_plan === 'basico' && $plan_period === 'monthly'): ?>
                        <div class="plan-badge current-plan-badge">Plan Actual</div>
                    <?php endif; ?>
                </div>

                <div class="plan-card profesional <?php echo ($current_plan === 'profesional' && $plan_period === 'monthly') ? 'current-plan' : ''; ?>">
                    <div class="plan-badge">Más Popular</div>
                    <div class="plan-icon"><i class="fas fa-star"></i></div>
                    <h3 class="plan-name">Profesional</h3>
                    <p class="plan-description">Diseñado para empresas con programas de prácticas consolidados</p>
                    <div class="plan-price">
                        <div class="price-amount">$<?php echo number_format($pricesMonthly['profesional']['amount'], 2, '.', ','); ?><span class="price-currency"><?php echo $pricesMonthly['profesional']['currency']; ?></span></div>
                        <div class="price-period" id="profesional-period">por mes</div>
                    </div>
                    <ul class="plan-features">
                        <li><i class="fas fa-check"></i> Hasta 5 vacantes activas</li>
                        <li><i class="fas fa-check"></i> Hasta 50 postulaciones por vacante</li>
                        <li><i class="fas fa-check"></i> Filtros avanzados (carrera, semestre, habilidades)</li>
                        <li><i class="fas fa-check"></i> Soporte prioritario vía correo</li>
                        <li><i class="fas fa-check"></i> Preguntas filtro personalizadas</li>
                        <li><i class="fas fa-check"></i> Estadísticas de postulaciones</li>
                    </ul>
                    <button class="plan-button <?php echo ($current_plan === 'profesional' && $plan_period === 'monthly') ? 'current' : ''; ?>" onclick="selectPlan('profesional', 'mensual')" <?php echo ($current_plan === 'profesional' && $plan_period === 'monthly') ? 'disabled' : ''; ?>>
                        <i class="fas fa-crown"></i> <?php echo ($current_plan === 'profesional' && $plan_period === 'monthly') ? 'Plan Actual' : 'Elegir Profesional'; ?>
                    </button>
                    <?php if ($current_plan === 'profesional' && $plan_period === 'monthly'): ?>
                        <div class="plan-badge current-plan-badge">Plan Actual</div>
                    <?php endif; ?>
                </div>

                <div class="plan-card empresarial <?php echo ($current_plan === 'empresarial' && $plan_period === 'monthly') ? 'current-plan' : ''; ?>">
                    <div class="plan-icon"><i class="fas fa-building"></i></div>
                    <h3 class="plan-name">Empresarial</h3>
                    <p class="plan-description">Para empresas con alto volumen de practicantes y necesidades específicas</p>
                    <div class="plan-price">
                        <div class="price-amount">$<?php echo number_format($pricesMonthly['empresarial']['amount'], 2, '.', ','); ?><span class="price-currency"><?php echo $pricesMonthly['empresarial']['currency']; ?></span></div>
                        <div class="price-period" id="empresarial-period">por mes</div>
                    </div>
                    <ul class="plan-features">
                        <li><i class="fas fa-check"></i> Hasta 10 vacantes activas</li>
                        <li><i class="fas fa-check"></i> Postulaciones ilimitadas por vacante</li>
                        <li><i class="fas fa-check"></i> Todos los filtros avanzados</li>
                        <li><i class="fas fa-check"></i> Posicionamiento destacado de vacantes</li>
                        <li><i class="fas fa-check"></i> Panel analítico con métricas detalladas</li>
                        <li><i class="fas fa-check"></i> Soporte premium (correo, WhatsApp, llamadas)</li>
                        <li><i class="fas fa-check"></i> Exportación de CVs a Excel</li>
                        <li><i class="fas fa-check"></i> Gestión de múltiples usuarios</li>
                    </ul>
                    <button class="plan-button <?php echo ($current_plan === 'empresarial' && $plan_period === 'monthly') ? 'current' : ''; ?>" onclick="selectPlan('empresarial', 'mensual')" <?php echo ($current_plan === 'empresarial' && $plan_period === 'monthly') ? 'disabled' : ''; ?>>
                        <i class="fas fa-diamond"></i> <?php echo ($current_plan === 'empresarial' && $plan_period === 'monthly') ? 'Plan Actual' : 'Elegir Empresarial'; ?>
                    </button>
                    <?php if ($current_plan === 'empresarial' && $plan_period === 'monthly'): ?>
                        <div class="plan-badge current-plan-badge">Plan Actual</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="enterprise-container">
                <div class="enterprise-left">
                    <div class="enterprise-icon"><i class="fas fa-cog"></i></div>
                    <h3 class="enterprise-title">Plan Personalizado</h3>
                    <p class="enterprise-subtitle">Soluciones a medida para universidades y grandes empresas</p>
                    <div class="enterprise-features">
                        <div class="enterprise-feature"><i class="fas fa-check"></i><span>Todo lo incluido en Empresarial</span></div>
                        <div class="enterprise-feature"><i class="fas fa-check"></i><span>Integración con sistemas universitarios</span></div>
                        <div class="enterprise-feature"><i class="fas fa-check"></i><span>API personalizada</span></div>
                        <div class="enterprise-feature"><i class="fas fa-check"></i><span>Soporte técnico dedicado</span></div>
                        <div class="enterprise-feature"><i class="fas fa-check"></i><span>Capacitación incluida</span></div>
                        <div class="enterprise-feature"><i class="fas fa-check"></i><span>Reportes personalizados</span></div>
                    </div>
                </div>
                <div class="enterprise-right">
                    <div class="enterprise-price">
                        <div class="enterprise-price-text">Contacto</div>
                        <div class="enterprise-price-sub">Cotización personalizada</div>
                    </div>
                    <button class="enterprise-button" onclick="openContactModal()">
                        <i class="fas fa-envelope"></i> Solicitar Información
                    </button>
                </div>
            </div>

            <div class="features-section">
                <h2 class="features-title">¿Por qué elegir YoPracticando?</h2>
                <div class="features-grid">
                    <div class="feature-card">
                        <div class="feature-icon"><i class="fas fa-users"></i></div>
                        <h3 class="feature-title">Talento Universitario</h3>
                        <p class="feature-description">Accede a estudiantes verificados de las mejores universidades de México.</p>
                    </div>
                    <div class="feature-card">
                        <div class="feature-icon"><i class="fas fa-shield-alt"></i></div>
                        <h3 class="feature-title">Perfiles Verificados</h3>
                        <p class="feature-description">Todos los estudiantes son verificados para garantizar calidad y compromiso.</p>
                    </div>
                    <div class="feature-card">
                        <div class="feature-icon"><i class="fas fa-rocket"></i></div>
                        <h3 class="feature-title">Proceso Simplificado</h3>
                        <p class="feature-description">Publica, selecciona y contrata en días, no en semanas.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="contact-modal" id="contactModal">
        <div class="modal-content">
            <button class="modal-close" onclick="openContactModal()"><i class="fas fa-times"></i></button>
            <h2 class="modal-title">Solicitar Plan Personalizado</h2>
            <p class="modal-subtitle">Nuestro equipo se pondrá en contacto contigo para crear una solución a medida.</p>
            <form class="contact-form" method="POST" id="contactForm">
                <input type="hidden" name="contact_form" value="1">
                <div class="form-group">
                    <label class="form-label">Nombre completo *</label>
                    <input type="text" name="nombre" class="form-input" required placeholder="Tu nombre completo">
                </div>
                <div class="form-group">
                    <label class="form-label">Correo electrónico *</label>
                    <input type="email" name="email" class="form-input" required placeholder="tu@empresa.com">
                </div>
                <div class="form-group">
                    <label class="form-label">Empresa/Universidad</label>
                    <input type="text" name="empresa" class="form-input" placeholder="Nombre de tu organización">
                </div>
                <div class="form-group">
                    <label class="form-label">Teléfono</label>
                    <input type="tel" name="telefono" class="form-input" placeholder="Tu número de teléfono">
                </div>
                <div class="form-group">
                    <label class="form-label">Cuéntanos sobre tus necesidades</label>
                    <textarea name="mensaje" class="form-input form-textarea" placeholder="Describe qué necesitas..."></textarea>
                </div>
                <button type="submit" class="submit-btn"><i class="fas fa-paper-plane"></i> Enviar Solicitud</button>
            </form>
        </div>
    </div>

    <script>
        // ======================= INICIO: CÓDIGO NUEVO =======================
        const CSRF_TOKEN = '<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>';
        // ======================== FIN: CÓDIGO NUEVO =========================

        // Función para mostrar mensaje temporal
        function showTemporaryMessage(message, type = 'success') {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert ${type}`;
            alertDiv.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`;
            document.body.appendChild(alertDiv);

            setTimeout(() => {
                alertDiv.style.transition = 'opacity 0.5s ease';
                alertDiv.style.opacity = '0';
                setTimeout(() => {
                    alertDiv.remove();
                }, 500);
            }, 10000);
        }

        // ======================= INICIO: CÓDIGO NUEVO =======================
        // Función para manejar la cancelación de suscripción
        function handleCancelSubscription(event) {
            const button = event.currentTarget;
            const subId = button.dataset.subId;
            const statusMessage = document.getElementById('cancel-status');
            const banner = button.closest('.current-plan-banner');

            if (!confirm('¿Estás seguro de que deseas cancelar la renovación automática?\n\nTu plan seguirá activo hasta el final del ciclo de facturación actual.')) {
                return;
            }

            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Cancelando...';
            statusMessage.style.display = 'none';

            fetch('cancelar_suscripcion.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    sub_id: subId,
                    csrf_token: CSRF_TOKEN
                })
            })
            .then(response => {
                if (!response.ok) {
                    // Si el servidor responde con un error (4xx, 5xx), intentar leer el JSON
                    return response.json().then(errData => {
                        throw new Error(errData.error || `Error ${response.status}`);
                    });
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Éxito: transformar el banner
                    banner.classList.add('pending-cancel');
                    const infoDiv = banner.querySelector('.current-plan-info');
                    infoDiv.innerHTML = `
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Tu renovación está cancelada.</strong>
                            <span>Tu plan seguirá activo hasta el ${data.cancel_at_date}.</span>
                        </div>`;
                    button.remove(); // Eliminar el botón
                    statusMessage.remove(); // Eliminar el contenedor de mensajes
                } else {
                    throw new Error(data.error || 'Ocurrió un error desconocido.');
                }
            })
            .catch(error => {
                button.disabled = false;
                button.innerHTML = '<i class="fas fa-times-circle"></i> Cancelar Renovación';
                statusMessage.textContent = `Error: ${error.message}`;
                statusMessage.className = 'cancel-status-message error';
                statusMessage.style.display = 'block';
                console.error('Error al cancelar:', error);
            });
        }
        // ======================== FIN: CÓDIGO NUEVO =========================

        // Función para seleccionar un plan
        function selectPlan(plan, period) {
            const currency = 'mxn';
            const userId = '<?php echo htmlspecialchars($_SESSION['usuario_id'] ?? 'user123'); ?>';
            const email = '<?php echo htmlspecialchars($_SESSION['usuario_email'] ?? ''); ?>';
            const nombre = '<?php echo htmlspecialchars($_SESSION['usuario_nombre'] ?? ''); ?>';

            if (plan === 'basico' && period === 'mensual') {
                fetch('https://yopracticando.com/activate_free_plan.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        plan: plan,
                        period: period,
                        user_id: userId,
                        email: email,
                        nombre: nombre
                    })
                })
                .then(response => {
                    if (!response.ok) throw new Error('Error en la respuesta');
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        showTemporaryMessage('¡Plan Básico Mensual activado con éxito!');
                        setTimeout(() => {
                            window.location.href = 'mis-vacantes.php';
                        }, 2000);
                    } else {
                        showTemporaryMessage('Error al activar el plan: ' + (data.error || 'Desconocido'), 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showTemporaryMessage('Error al procesar la activación del plan.', 'error');
                });
            } else {
                window.location.href = `https://yopracticando.com/pasarela_de_pagos.php?plan=${encodeURIComponent(plan)}&period=${encodeURIComponent(period)}&currency=${encodeURIComponent(currency)}`;
            }
        }

        // Función para abrir/cerrar el modal de contacto
        function openContactModal() {
            const modal = document.getElementById('contactModal');
            modal.classList.toggle('active');
            document.body.style.overflow = modal.classList.contains('active') ? 'hidden' : 'auto';
        }

        // Manejar envío del formulario de contacto
        document.getElementById('contactForm').addEventListener('submit', function(event) {
            event.preventDefault();
            const formData = new FormData(this);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) throw new Error('Error en la respuesta');
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    showTemporaryMessage(data.message, 'success');
                    openContactModal();
                    document.getElementById('contactForm').reset();
                } else {
                    showTemporaryMessage('Error: ' + data.error, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showTemporaryMessage('Error al enviar la solicitud.', 'error');
            });
        });

        // Toggle de facturación mensual/anual
        document.querySelectorAll('.billing-option').forEach(option => {
            option.addEventListener('click', function() {
                document.querySelectorAll('.billing-option').forEach(opt => opt.classList.remove('active'));
                this.classList.add('active');
                updatePricing(this.dataset.period);
            });
        });

        function updatePricing(period) {
            const prices = period === 'anual' ? <?php echo json_encode($pricesAnnual); ?> : <?php echo json_encode($pricesMonthly); ?>;
            const periodText = period === 'anual' ? 'por año' : 'por mes';
            const currentPlan = '<?php echo $current_plan; ?>';
            const currentPeriod = '<?php echo $plan_period; ?>';
            const backendPeriod = (period === 'anual') ? 'annual' : 'monthly';

            document.querySelectorAll('.plan-card').forEach(card => {
                const planName = card.classList.contains('basico') ? 'basico' :
                                 card.classList.contains('profesional') ? 'profesional' :
                                 card.classList.contains('empresarial') ? 'empresarial' : null;
                if (planName && prices[planName]) {
                    const priceElement = card.querySelector('.price-amount');
                    const periodElement = card.querySelector('.price-period');
                    const button = card.querySelector('.plan-button');
                    if (priceElement && periodElement && button) {
                        priceElement.innerHTML = `$${Number(prices[planName].amount).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}<span class="price-currency">${prices[planName].currency}</span>`;
                        periodElement.textContent = periodText;
                        const isCurrent = (planName === currentPlan && currentPeriod === backendPeriod);
                        button.setAttribute('onclick', `selectPlan('${planName}', '${period}')`);
                        button.innerHTML = `<i class="fas fa-${planName === 'basico' ? 'arrow-right' : planName === 'profesional' ? 'crown' : 'diamond'}"></i> ${isCurrent ? 'Plan Actual' : 'Elegir ' + planName.charAt(0).toUpperCase() + planName.slice(1)}`;
                        button.classList.toggle('current', isCurrent);
                        button.disabled = isCurrent;
                    }
                }
            });
        }

        // Inicializar al cargar la página
        document.addEventListener('DOMContentLoaded', () => {
            updatePricing(document.querySelector('.billing-option.active').dataset.period);

            // ======================= INICIO: CÓDIGO NUEVO =======================
            const cancelButton = document.getElementById('cancel-sub-btn');
            if (cancelButton) {
                cancelButton.addEventListener('click', handleCancelSubscription);
            }
            // ======================== FIN: CÓDIGO NUEVO =========================

            const isMobile = window.innerWidth <= 768;
            const isPinned = localStorage.getItem('sidebarPinned') === 'true';

            if (isPinned && !isMobile) {
                document.querySelector('.contenedor-principal').style.left = '250px';
            }

            document.addEventListener('click', function(e) {
                if (e.target.id === 'pinSidebar' || e.target.closest('#pinSidebar')) {
                    if (!isMobile) {
                        setTimeout(() => {
                            const sidebar = document.getElementById('sidebar');
                            const contenedor = document.querySelector('.contenedor-principal');
                            if (sidebar && contenedor) {
                                if (sidebar.classList.contains('pinned')) {
                                    contenedor.style.left = '250px';
                                } else {
                                    contenedor.style.left = '70px';
                                }
                            }
                        }, 100);
                    }
                }
            });

            const sidebar = document.getElementById('sidebar');
            if (sidebar) {
                sidebar.addEventListener('mouseenter', function() {
                    if (!isMobile && !this.classList.contains('pinned')) {
                        document.querySelector('.contenedor-principal').style.left = '250px';
                    }
                });

                sidebar.addEventListener('mouseleave', function() {
                    if (!isMobile && !this.classList.contains('pinned')) {
                        document.querySelector('.contenedor-principal').style.left = '70px';
                    }
                });
            }
        });
    </script>
</body>
</html>