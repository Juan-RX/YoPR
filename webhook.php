<?php
// ===================================================================
// webhook.php - OPTIMIZADO PARA YOPRACTICANDO
// FUNCIÓN: Actualiza DB (Rápido) + Procesa PDF Asíncrono (Lento)
// Compatible con el nuevo sistema de pagos
// ===================================================================

use Stripe\Stripe;
use Stripe\Webhook;
use Stripe\Exception\SignatureVerificationException;

// Clases necesarias para el autoload
use Dompdf\Dompdf; 
use Dompdf\Options;
use PHPMailer\PHPMailer\PHPMailer; 
use PHPMailer\PHPMailer\Exception as PHPMailerException;

// ==========================================
// 1. CONFIGURACIÓN INICIAL
// ==========================================
ini_set('display_errors', 0);
ini_set('error_log', __DIR__ . '/webhook_error.log');

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/secrets.php'; 

Stripe::setApiKey($stripeSecretKey);

// ==========================================
// FUNCIÓN DE CONEXIÓN A DB
// ==========================================
function conectarDB() {
    global $servername, $username, $password, $dbname;

    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        error_log("DB Connection failed: " . $conn->connect_error);
        return false;
    }
    $conn->set_charset("utf8mb4");
    $conn->query("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");
    return $conn;
}

// ==========================================
// 2. RECUPERACIÓN Y VERIFICACIÓN DE FIRMA
// ==========================================
$payload = @file_get_contents('php://input');
$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? null;
$event = null;
$is_manual_test = isset($_GET['test']) && $_GET['test'] === 'skip_sig'; 

error_log("=== WEBHOOK RECEIVED " . date('Y-m-d H:i:s') . " ===");

try {
    if ($is_manual_test) {
        // Modo de prueba manual
        $data = json_decode($payload, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Payload no es JSON válido para prueba manual.");
        }
        $event = \Stripe\Event::constructFrom($data);
        error_log("⚠️  MODO DE PRUEBA MANUAL - Firma omitida");
    } else {
        // Producción: Verificar firma de Stripe
        $event = Webhook::constructEvent($payload, $sig_header, $stripeWebhookSecret);
        error_log("✅ Firma verificada correctamente");
    }
} catch (SignatureVerificationException $e) {
    error_log("❌ Webhook Error: Invalid signature - " . $e->getMessage());
    http_response_code(400); 
    exit();
} catch (Exception $e) {
    error_log("❌ Webhook Error: " . $e->getMessage());
    http_response_code(400); 
    exit();
}

// Log del tipo de evento
error_log("📨 Event Type: " . $event->type);
error_log("🆔 Event ID: " . ($event->id ?? 'N/A'));

// ==========================================
// 3. FUNCIÓN DELEGADORA ASÍNCRONA DE PDF
// ==========================================
function triggerPdfProcessor($invoice) {
    $targetUrl = 'https://yopracticando.com/pdf_processor.php'; 

    $ch = curl_init();
    $invoiceData = json_encode($invoice);
    
    curl_setopt($ch, CURLOPT_URL, $targetUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['invoice_data' => $invoiceData]));
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 2);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); 
    curl_setopt($ch, CURLOPT_NOSIGNAL, 1); 

    $response = curl_exec($ch);
    if ($response === false) {
        error_log("❌ cURL trigger ERROR for invoice " . ($invoice->id ?? 'N/A') . ": " . curl_error($ch));
    } else {
        error_log("✅ cURL trigger SUCCESS for invoice " . ($invoice->id ?? 'N/A'));
    }
    curl_close($ch);

    error_log("📄 PDF processing triggered asynchronously for invoice: " . ($invoice->id ?? 'N/A'));
}

// ==========================================
// 4. NUEVA FUNCIÓN: ACTUALIZAR FECHAS EN FACTURAS
// ==========================================
/**
 * Actualiza las fechas de período en la tabla facturas
 */
function updateFacturaPeriodDates($subscriptionId, $periodStart, $periodEnd) {
    $conn = conectarDB();
    if (!$conn) {
        error_log("❌ DB connection failed in updateFacturaPeriodDates");
        return false;
    }
    
    // Calcular días cubiertos
    $startDate = new DateTime($periodStart);
    $endDate = new DateTime($periodEnd);
    $diasCubiertos = $startDate->diff($endDate)->days;
    
    // Actualizar la factura más reciente para esta suscripción
    $stmt = $conn->prepare("
        UPDATE facturas 
        SET periodo_inicio_recibo = ?, 
            periodo_fin_recibo = ?,
            dias_cubiertos = ?,
            updated_at = NOW()
        WHERE subscription_id = ? 
        AND status IN ('active', 'trialing', 'paid', 'succeeded')
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    
    if (!$stmt) {
        error_log("❌ Prepare failed: " . $conn->error);
        $conn->close();
        return false;
    }
    
    $stmt->bind_param("ssis", $periodStart, $periodEnd, $diasCubiertos, $subscriptionId);
    
    if ($stmt->execute()) {
        $affected = $stmt->affected_rows;
        if ($affected > 0) {
            error_log("✅ Factura dates updated for subscription: $subscriptionId ($periodStart to $periodEnd, $diasCubiertos days)");
        } else {
            error_log("⚠️  No factura found to update for subscription: $subscriptionId");
        }
    } else {
        error_log("❌ Failed to update factura dates: " . $stmt->error);
    }
    
    $stmt->close();
    $conn->close();
    return true;
}

// ==========================================
// 5. MANEJO DE EVENTOS (OPTIMIZADO)
// ==========================================
switch ($event->type) {
    
    // PAGO EXITOSO - Evento más importante
    case 'invoice.payment_succeeded':
    case 'invoice.paid':
        $invoice = $event->data->object;
        if ($invoice->subscription) {
            error_log("💳 Invoice paid for subscription: " . $invoice->subscription);
            handleSubscriptionUpdate(
                $invoice->subscription, 
                'active', 
                $invoice->payment_intent,
                $invoice,
                null
            );
            triggerPdfProcessor($invoice); 
        }
        break;

    // PAGO FALLIDO
    case 'invoice.payment_failed':
        $invoice = $event->data->object;
        if ($invoice->subscription) {
            error_log("⚠️  Invoice payment failed for subscription: " . $invoice->subscription);
            handleSubscriptionUpdate(
                $invoice->subscription, 
                'past_due', 
                $invoice->payment_intent,
                $invoice,
                null
            );
        }
        break;

    // SUSCRIPCIÓN CREADA
    case 'customer.subscription.created':
        $subscription = $event->data->object;
        if ($subscription->status === 'incomplete') {
            error_log("🆕 Subscription created but incomplete: " . $subscription->id . " - Skipping update");
            break;
        }
        error_log("🆕 Subscription created: " . $subscription->id . " - Status: " . $subscription->status);
        handleSubscriptionUpdate(
            $subscription->id, 
            $subscription->status, 
            $subscription->latest_invoice,
            null,
            $subscription
        );
        break;

    // SUSCRIPCIÓN ACTUALIZADA
    case 'customer.subscription.updated':
        $subscription = $event->data->object;
        error_log("🔄 Subscription updated: " . $subscription->id . " - Status: " . $subscription->status);
        handleSubscriptionUpdate(
            $subscription->id, 
            $subscription->status, 
            $subscription->latest_invoice,
            null,
            $subscription
        );
        break;

    // SUSCRIPCIÓN CANCELADA
    case 'customer.subscription.deleted':
        $subscription = $event->data->object;
        error_log("🗑️  Subscription deleted: " . $subscription->id);
        handleSubscriptionUpdate(
            $subscription->id, 
            'canceled', 
            $subscription->latest_invoice,
            null,
            $subscription
        );
        break;

    // PAYMENT INTENT EXITOSO
    case 'payment_intent.succeeded':
        $paymentIntent = $event->data->object;
        error_log("✅ PaymentIntent succeeded: " . $paymentIntent->id);
        if (isset($paymentIntent->metadata->sub_id)) {
            updateTransactionId($paymentIntent->metadata->sub_id, $paymentIntent->id);
        }
        break;

    // PAYMENT INTENT FALLIDO
    case 'payment_intent.payment_failed':
        $paymentIntent = $event->data->object;
        error_log("❌ PaymentIntent failed: " . $paymentIntent->id);
        break;

    // CAMBIOS PENDIENTES APLICADOS
    case 'customer.subscription.pending_update_applied':
        $subscription = $event->data->object;
        error_log("🔄 Pending update applied for subscription: " . $subscription->id);
        handleSubscriptionUpdate(
            $subscription->id, 
            $subscription->status, 
            $subscription->latest_invoice,
            null,
            $subscription
        );
        break;

    // CAMBIOS PENDIENTES EXPIRADOS
    case 'customer.subscription.pending_update_expired':
        $subscription = $event->data->object;
        error_log("⏰ Pending update expired for subscription: " . $subscription->id);
        handleSubscriptionUpdate(
            $subscription->id, 
            $subscription->status, 
            $subscription->latest_invoice,
            null,
            $subscription
        );
        break;

    // FACTURA FINALIZADA
    case 'invoice.finalized':
        $invoice = $event->data->object;
        if ($invoice->subscription) {
            error_log("📄 Invoice finalized for subscription: " . $invoice->subscription);
            // Optionally trigger PDF early: triggerPdfProcessor($invoice);
        }
        break;

    // FACTURA PRÓXIMA (RENEWAL REMINDER)
    case 'invoice.upcoming':
        $invoice = $event->data->object;
        if ($invoice->subscription) {
            error_log("📅 Upcoming invoice for subscription: " . $invoice->subscription);
            // Add logic for renewal reminders if needed
        }
        break;

    default:
        error_log("ℹ️  Unhandled event type: " . $event->type);
        break;
}

// ==========================================
// 6. RESPUESTA RÁPIDA A STRIPE
// ==========================================
http_response_code(200);
echo json_encode(['status' => 'received', 'event' => $event->type]);
error_log("✅ Webhook processed successfully in " . (microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) . "s");
exit;

// ==========================================
// 7. FUNCIONES AUXILIARES DE DB (MODIFICADAS)
// ==========================================

/**
 * Actualiza el estado de la suscripción en la DB
 * Optimizado para evitar llamadas innecesarias a Stripe API
 *
 * VERSIÓN 2.0: Ahora actualiza plan, periodo y monto
 * si están presentes en el payload de la suscripción.
 */
function handleSubscriptionUpdate($subId, $newStatus, $transactionId = null, $invoiceObject = null, $subscriptionObject = null) {
    $conn = conectarDB();
    if (!$conn) {
        error_log("❌ DB connection failed in handleSubscriptionUpdate");
        return;
    }

    // Buscar la membresía por sub_id
    $stmt = $conn->prepare("SELECT id, user_id, status FROM membresias WHERE sub_id = ?");
    $stmt->bind_param("s", $subId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row) {
        error_log("⚠️  No DB record found for sub_id: $subId");
        $conn->close();
        return;
    }

    $membershipId = $row['id'];
    $userId = $row['user_id'];
    $currentStatus = $row['status'];

    error_log("📊 Current status: $currentStatus → New status: $newStatus");

    try {
        // --- INICIO DE LÓGICA DE DATOS ---
        $plan = null;
        $period = null;
        $amount = null;
        $subscriptionApi = null;
        $finalStatus = $newStatus;

        if ($subscriptionObject) {
            // Evento: customer.subscription.updated / created
            error_log("📅 Using subscription object for all data");
            $subscriptionApi = $subscriptionObject;
            $finalStatus = $subscriptionApi->status;
            
        } elseif ($invoiceObject) {
            // Evento: invoice.paid / invoice.payment_failed
            error_log("📅 Using invoice object for dates");
            $periodStart = date('Y-m-d H:i:s', $invoiceObject->lines->data[0]->period->start);
            $periodEnd = date('Y-m-d H:i:s', $invoiceObject->lines->data[0]->period->end);
            
        } else {
            // Evento: customer.subscription.deleted u otro sin payload
            error_log("⚠️  Fetching subscription from Stripe API (slow)");
            $subscriptionApi = \Stripe\Subscription::retrieve($subId);
            $finalStatus = $subscriptionApi->status;
        }

        // Si tenemos el objeto de suscripción (de payload o API), extraemos todos los datos
        if ($subscriptionApi) {
            $periodStart = date('Y-m-d H:i:s', $subscriptionApi->current_period_start);
            $periodEnd = date('Y-m-d H:i:s', $subscriptionApi->current_period_end);
            
            // <-- CAMBIO CLAVE: Extraer plan, período y monto
            if (isset($subscriptionApi->metadata->plan) && isset($subscriptionApi->metadata->period) && isset($subscriptionApi->items->data[0]->price->unit_amount)) {
                $plan = $subscriptionApi->metadata->plan;
                $period = $subscriptionApi->metadata->period;
                $amount = $subscriptionApi->items->data[0]->price->unit_amount; // en centavos
                error_log("✅ Plan details found: $plan, $period, $amount");
            } else {
                error_log("⚠️  Plan details not found in subscription metadata.");
            }
        }
        // --- FIN DE LÓGICA DE DATOS ---

        // Preparar la actualización de la base de datos
        $sql_parts = [
            "status = ?",
            "current_period_start = ?",
            "current_period_end = ?",
            "transaction_id = COALESCE(?, transaction_id)",
            "updated_at = NOW()"
        ];
        
        $params_types = "ssss";
        $params_values = [
            $finalStatus,
            $periodStart,
            $periodEnd,
            $transactionId
        ];

        // <-- CAMBIO CLAVE: Añadir dinámicamente la actualización del plan si los datos existen
        if ($plan && $period && $amount !== null) {
            $sql_parts[] = "plan = ?";
            $sql_parts[] = "period = ?";
            $sql_parts[] = "amount = ?";
            
            $params_types .= "ssd";
            $params_values[] = $plan;
            $params_values[] = $period;
            $params_values[] = $amount / 100.0; // Convertir centavos a decimal
        }

        // Construir la consulta final
        $sql = "UPDATE membresias SET " . implode(", ", $sql_parts) . " WHERE id = ?";
        $params_types .= "i";
        $params_values[] = $membershipId;

        // Actualizar tabla 'membresias'
        $updateStmt = $conn->prepare($sql);
        
        // Usar call_user_func_array para bind_param dinámico
        $bind_names = [$params_types];
        for ($i = 0; $i < count($params_values); $i++) {
            $bind_names[] = &$params_values[$i];
        }
        call_user_func_array([$updateStmt, 'bind_param'], $bind_names);
        
        if ($updateStmt->execute()) {
            $affected = $updateStmt->affected_rows;
            error_log("✅ Updated $affected row(s) in membresias for sub_id: $subId");
            
            // NUEVO: ACTUALIZAR TABLA FACTURAS con fechas de período
            updateFacturaPeriodDates($subId, $periodStart, $periodEnd);
            
            // Actualizar acceso del usuario en 'registro_usuarios'
            verifyAndUpdateSuccessfulPayments($conn, $userId, $finalStatus);
        } else {
            error_log("❌ DB update failed for sub_id: $subId - " . $conn->error);
        }
        $updateStmt->close();
        
    } catch (\Stripe\Exception\ApiErrorException $e) {
        error_log("❌ Stripe API Error retrieving subscription $subId: " . $e->getMessage());
    } catch (Exception $e) {
        error_log("❌ Error in handleSubscriptionUpdate: " . $e->getMessage());
    }

    $conn->close();
}

/**
 * Actualiza el estado del usuario en registro_usuarios
 * Solo usuarios con status 'active' o 'trialing' tienen acceso
 */
function verifyAndUpdateSuccessfulPayments($conn, $userId, $membershipStatus) {
    if (!$conn) return;

    $activeStatuses = ['active', 'trialing'];
    $isVerified = in_array($membershipStatus, $activeStatuses) ? 1 : 0;
    
    error_log("👤 Updating user $userId - Verified: $isVerified (Status: $membershipStatus)");
    
    $updateUserStmt = $conn->prepare("
        UPDATE registro_usuarios 
        SET verificado = ?, 
            fecha_verificacion = NOW() 
        WHERE id = ?
    ");
    $updateUserStmt->bind_param("ii", $isVerified, $userId);
    
    if ($updateUserStmt->execute()) {
        $affected = $updateUserStmt->affected_rows;
        error_log("✅ User $userId access updated: " . ($isVerified ? 'GRANTED' : 'REVOKED') . " ($affected row(s) affected)");
    } else {
        error_log("❌ Failed to update user $userId: " . $conn->error);
    }
    $updateUserStmt->close();
}

/**
 * Actualiza solo el transaction_id de una suscripción
 */
function updateTransactionId($subId, $transactionId) {
    $conn = conectarDB();
    if (!$conn) return;
    
    $stmt = $conn->prepare("UPDATE membresias SET transaction_id = ? WHERE sub_id = ?");
    $stmt->bind_param("ss", $transactionId, $subId);
    
    if ($stmt->execute()) {
        error_log("✅ Transaction ID updated for sub_id: $subId");
    } else {
        error_log("❌ Failed to update transaction ID: " . $stmt->error);
    }
    
    $stmt->close();
    $conn->close();
}
?>