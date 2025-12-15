<?php
// ===================================================================
// pdf_processor.php - SCRIPT LENTO (REVISADO CON LOG DE INICIO Y RESPUESTA RÁPIDA)
// ===================================================================

use Dompdf\Dompdf;
use Dompdf\Options;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

// 1. CONFIGURACIÓN Y LIBRERÍAS
// -----------------------------------------------------------
set_time_limit(300); 
ini_set('display_errors', 0);
ini_set('error_log', __DIR__ . '/pdf_processor_error.log');

error_log("PDF Processor: [START] Script execution started."); 

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/secrets.php'; 

\Stripe\Stripe::setApiKey($stripeSecretKey);

// 2. RECUPERACIÓN DE DATOS
// -----------------------------------------------------------
if (!isset($_POST['invoice_data'])) {
    error_log("PDF Processor: No data received. Exiting.");
    http_response_code(400); 
    exit;
}

$invoiceData = $_POST['invoice_data'];
$invoice = json_decode($invoiceData);

if (json_last_error() !== JSON_ERROR_NONE || !$invoice) {
    error_log("PDF Processor: Invalid JSON data received. Exiting.");
    http_response_code(400); 
    exit;
}

// 3. RESPUESTA INMEDIATA Y PROCESAMIENTO EN BACKGROUND
// -----------------------------------------------------------
error_log("PDF Processor: Data received successfully. Sending immediate response.");
http_response_code(200);
echo json_encode(['status' => 'received']);

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
    error_log("PDF Processor: fastcgi_finish_request called - continuing in background.");
} else {
    ignore_user_abort(true);
    ob_end_flush();
    flush();
    error_log("PDF Processor: Fallback flush used - attempting background continuation.");
}

// Procesamiento en background
sendInvoiceEmailWithPdf($invoice);

error_log("PDF Processor: [END] Processing completed.");

// ===================================================================
// 4. FUNCIONES DE FACTURACIÓN Y CORREO (Lógica Pesada)
// ===================================================================

/**
 * Convierte un número a su representación en letras para el importe (en español).
 * (Replicado de historial_de_pagos.php)
 */
function convertirNumeroALetras($numero) {
    if (!extension_loaded('intl')) {
        error_log("Error: La extensión PHP 'intl' no está cargada.");
        return "ERROR DE CONVERSIÓN (REQUIERE EXTENSIÓN INTL)";
    }
    
    $formatter = new NumberFormatter("es", NumberFormatter::SPELLOUT);
    return strtoupper($formatter->format(floor($numero))) . ' PESOS ' . 
           str_pad(round(($numero - floor($numero)) * 100), 2, '0', STR_PAD_LEFT) . '/100 M.N.';
}


/**
 * Genera el PDF de la factura con diseño mejorado.
 * (Diseño replicado de historial_de_pagos.php con logo a 150px)
 */
function generateInvoicePdf($invoice, $customer, $subscription, $paymentMethod = null) {
    setlocale(LC_TIME, 'es_ES.UTF-8', 'es_ES', 'es'); 

    $options = new Options();
    $options->set('isRemoteEnabled', true);
    $options->set('defaultFont', 'Helvetica'); 
    $options->set('isHtml5ParserEnabled', true);

    $dompdf = new Dompdf($options);

    // ===== DATOS PRINCIPALES (Extracción de Stripe) =====
    $amount_total = $invoice->amount_paid / 100; // Usar amount_paid para reflejar el pago final
    $amount_total_formatted = number_format($amount_total, 2, '.', ',');
    
    // Periodo cubierto (tomado directamente de la invoice de Stripe)
    $periodo_inicio = date('Y-m-d', $invoice->period_start);
    $periodo_fin = date('Y-m-d', $invoice->period_end);
    
    $nombre = $customer->name ?? 'Cliente suscriptor';
    $email = $customer->email ?? 'N/A';
    
    // Formato de fecha simplificado: "18 de noviembre de 2025"
    $fechaExpedicion = strftime('%d de %B de %Y', $invoice->created); 
    
    $pagoId = $invoice->payment_intent ?? $invoice->charge ?? 'N/A';
    $currency = strtoupper($invoice->currency ?? 'MXN');

    // <--- LÓGICA DE TARJETA --->
    $ultimosDigitos = '••••';
    $tipoTarjeta = 'Tarjeta';
    if ($paymentMethod && isset($paymentMethod->card)) {
        $ultimosDigitos = $paymentMethod->card->last4 ?? '••••';
        $tipoTarjeta = ucfirst($paymentMethod->card->brand ?? 'Tarjeta');
    }
    $formaPago = "$tipoTarjeta (•••• $ultimosDigitos)"; // Formato para la línea de método
    
    // <--- LÍNEA DE CONCEPTO PRINCIPAL y DESCUENTO --->
    $conceptLine = 'Pago de suscripción';
    $discount_amount = 0;

    if (!empty($invoice->lines->data)) {
        $item = $invoice->lines->data[0];
        
        // 1. Determinar Nombre y Periodo del Plan (de price object o description)
        $planName = $item->description ?? 'Suscripción';
        $periodDisplay = '';
        $amountPerCycle = $item->amount / 100;

        if (isset($item->price->recurring)) {
            $interval = $item->price->recurring->interval;
            $planName = $item->price->nickname ?? $planName;
            $periodDisplay = ($interval === 'year') ? 'año' : 'month';
        }

        $conceptLine = "1 x " . ucfirst($planName) . " at $" . number_format($amountPerCycle, 2, '.', ',') . " / " . $periodDisplay;

        // 2. Calcular Descuento (Stripe discounts en la línea de la factura)
        $discount_amount_cents = 0;
        if (!empty($item->discounts)) {
            foreach ($item->discounts as $discount) {
                // El amount_off puede estar en el objeto discount o en la línea de factura (mejor usar invoice->total_discount_amounts)
                // Usaremos amount_off del objeto line item
                $discount_amount_cents += $discount->amount ?? 0;
            }
        }
        // Fallback a usar el total_discount_amounts de la invoice si está disponible
        if (isset($invoice->total_discount_amounts) && is_array($invoice->total_discount_amounts)) {
             foreach ($invoice->total_discount_amounts as $discount_obj) {
                 $discount_amount_cents += $discount_obj->amount ?? 0;
             }
        }
        $discount_amount = $discount_amount_cents / 100;
    }
    
    // <--- DATOS FIJOS (REPLICADOS) --->
    $empresaTelefono = "+52 6624043398"; 
    $logoUrl = 'https://yopracticando.com/logo_yopracticando.png'; 

    // ===== HTML con el NUEVO DISEÑO CENTRADO (Mismo formato que el archivo anterior) =====
    $html = '
    <html>
    <head>
        <style>
            body { font-family: Helvetica, Arial, sans-serif; font-size: 11pt; color: #333; line-height: 1.5; margin: 30px; }
            .content-box { width: 100%; max-width: 600px; margin: 0 auto; text-align: center; }
            
            .header-info { margin-bottom: 25px; }
            .logo { max-width: 150px; height: auto; margin: 0 auto 10px; display: block; }
            
            .company-name { font-size: 16pt; font-weight: bold; color: #007bff; margin-bottom: 5px; }
            .company-tel { font-size: 11pt; color: #007bff; margin-bottom: 25px; border-bottom: 1px solid #ddd; padding-bottom: 25px; }
            
            .title { font-size: 14pt; font-weight: bold; margin-bottom: 25px; }
            
            .data-section { text-align: left; width: 90%; margin: 0 auto 30px; }
            .data-line { margin-bottom: 5px; }
            .data-label { font-weight: bold; }
            
            .payment-header { font-weight: bold; margin-top: 20px; border-top: 1px solid #ddd; padding-top: 15px; }
            
            .total-line { margin-top: 20px; text-align: right; border-top: 1px solid #ddd; padding-top: 10px; }
            .total-paid-amount { font-size: 16pt; font-weight: bold; color: #007bff; }
            .total-label { font-weight: bold; }
            
            .footer-text { margin-top: 40px; font-size: 10pt; color: #666; }
        </style>
    </head>
    <body>
        <div class="content-box">
            <div class="header-info">
                <img src="' . $logoUrl . '" alt="YoPracticando Logo" class="logo">
                <div class="company-tel">Tel: ' . htmlspecialchars($empresaTelefono) . '</div>
            </div>

            <div class="title">RECIBO DE PAGO</div>

            <div class="data-section">
                <div class="data-line"><span class="data-label">Cliente:</span> ' . htmlspecialchars($nombre) . '</div>
                <div class="data-line"><span class="data-label">Correo:</span> ' . htmlspecialchars($email) . '</div>
            </div>

            <div class="data-section">
                <div class="payment-header">Detalles del Pago:</div>
                
                <div class="data-line"><span class="data-label">Fecha:</span> ' . htmlspecialchars($fechaExpedicion) . '</div>
                
                <div class="data-line">
                    <span class="data-label">Concepto:</span> ' . htmlspecialchars($conceptLine) . '
                </div>
                <div class="data-line" style="font-size: 10pt; margin-left: 5px;">
                    <span style="font-weight: bold;">Período cubierto:</span> ' . date('d M Y', strtotime($periodo_inicio)) . ' - ' . date('d M Y', strtotime($periodo_fin)) . '
                </div>

                <div class="data-line"><span class="data-label">Método de Pago:</span> ' . htmlspecialchars($formaPago) . '</div>
                <div class="data-line"><span class="data-label">ID de Transacción:</span> ' . htmlspecialchars($pagoId) . '</div>
                
                ' . ($discount_amount > 0 ? 
                    '<div class="data-line" style="color: #28a745; font-weight: bold;">Descuento aplicado: -$' . number_format($discount_amount, 2) . ' ' . $currency . '</div>' : '') . '
            </div>

            <div class="total-line">
                <span class="total-label">Total pagado: </span>
                <span class="total-paid-amount">$' . htmlspecialchars($amount_total_formatted) . ' ' . $currency . '</span>
            </div>
            
            <div class="footer-text" style="margin-top: 5px;">
                ' . convertirNumeroALetras($amount_total) . '
            </div>

            <div class="footer-text">
                ¡Gracias por tu pago y por confiar en YoPracticando!
            </div>
        </div>
    </body>
    </html>';

    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    return $dompdf->output();
}

/**
 * Envía el correo electrónico con el PDF de la factura adjunto usando PHPMailer.
 */
function sendInvoiceEmailWithPdf($invoice) {
    global $smtpHost, $smtpUsername, $smtpPassword, $smtpPort, $emailFrom, $nameFrom; 

    try {
        // --- 1. Recuperación de objetos Stripe (CON MÉTODO DE PAGO) ---
        // Asegúrate de que customer y subscription estén expandidos o existan
        $customer = \Stripe\Customer::retrieve($invoice->customer); 
        $subscription = \Stripe\Subscription::retrieve($invoice->subscription);
        
        // OBTENER MÉTODO DE PAGO
        $paymentMethod = null;
        if ($invoice->payment_intent) {
            $paymentIntent = \Stripe\PaymentIntent::retrieve($invoice->payment_intent);
            if ($paymentIntent->payment_method) {
                $paymentMethod = \Stripe\PaymentMethod::retrieve($paymentIntent->payment_method);
            }
        }
        
        $email = $customer->email;
        $nombre = $customer->name ?? 'Cliente';
        $invoiceNumber = $invoice->number ?? 'N/A';
        $amount_due = $invoice->amount_paid / 100;
        $currency = strtoupper($invoice->currency ?? 'MXN');

        // --- 2. Generar el contenido del PDF CON MÉTODO DE PAGO ---
        $pdfContent = generateInvoicePdf($invoice, $customer, $subscription, $paymentMethod);

        // --- 3. Configuración y Envío con PHPMailer ---
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtpHost; 
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUsername; 
        $mail->Password = $smtpPassword; 
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; 
        $mail->Port = 465; 

        // Configurar remitente y destinatario
        $mail->setFrom($emailFrom, mb_encode_mimeheader($nameFrom, 'UTF-8'));
        $mail->addReplyTo($emailFrom, mb_encode_mimeheader($nameFrom, 'UTF-8'));
        $mail->addAddress($email, $nombre);

        // Configurar contenido
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = mb_encode_mimeheader("¡Tu recibo de YoPracticando está listo! #$invoiceNumber", 'UTF-8');
        $mail->Body = "
            <html>
            <head>
                <meta charset='UTF-8'>
                <style>
                    body { font-family: Arial, sans-serif; color: #333; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: #007bff; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                    .content { padding: 30px; background: #f8f9fa; border-radius: 0 0 10px 10px; }
                    .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #666; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h1>¡Gracias por tu pago, " . htmlspecialchars($nombre) . "!</h1>
                    </div>
                    <div class='content'>
                        <p>Hemos procesado exitosamente tu pago y adjuntamos el recibo digital para tus registros.</p>
                        <p><strong>Detalles del recibo:</strong></p>
                        <ul>
                            <li><strong>Número de recibo:</strong> #" . htmlspecialchars($invoiceNumber) . "</li>
                            <li><strong>Fecha:</strong> " . date('d/m/Y', $invoice->created) . "</li>
                            <li><strong>Monto:</strong> $" . number_format($amount_due, 2) . " " . $currency . "</li>
                        </ul>
                        <p>Guarda este recibo para cualquier aclaración futura.</p>
                    </div>
                    <div class='footer'>
                        <p>Atentamente,<br><strong>Equipo YoPracticando</strong></p>
                        <p>Tel: +52 6624043398 | Email: contacto@yopracticando.com</p>
                    </div>
                </div>
            </body>
            </html>
        ";

        // Adjuntar el PDF
        $mail->addStringAttachment($pdfContent, "recibo-yopracticando-$invoiceNumber.pdf", 'base64', 'application/pdf');

        // Enviar el correo
        $mail->send();
        error_log("✅ Recibo enviado exitosamente a: $email (Factura #$invoiceNumber)");

    } catch (PHPMailerException $e) {
        error_log("❌ Error PHPMailer al enviar recibo a $email: {$mail->ErrorInfo}");
    } catch (Exception $e) {
        error_log("❌ Error CRÍTICO en el PDF Processor: " . $e->getMessage());
    }
}
?>