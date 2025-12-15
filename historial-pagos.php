<?php
session_start();
require_once 'functions.php';
require_once 'vendor/autoload.php';
require_once 'secrets.php';

use Stripe\Stripe;
use Dompdf\Dompdf;
use Dompdf\Options; 

// Verificar que el usuario esté logueado
if (!isset($_SESSION['usuario_id'])) {
    header("Location: iniciar_sesion.php");
    exit();
}

$user_id = $_SESSION['usuario_id'];
Stripe::setApiKey($stripeSecretKey);

// Conectar a la base de datos
$conn = conectarDB();
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

// ===================================================================
// FUNCIONES DE UTILIDAD Y GENERACIÓN DE PDF MEJORADO
// ===================================================================

/**
 * Convierte un número a su representación en letras para el importe (en español).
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
 * Función que obtiene los objetos de Stripe necesarios para generar la factura.
 */
function fetchStripeObjectsForInvoice($payment) {
    try {
        $subscriptionId = $payment['subscription_id'];
        
        $subscription = \Stripe\Subscription::retrieve([
            'id' => $subscriptionId, 
            'expand' => ['latest_invoice', 'customer']
        ]);

        $latestInvoice = $subscription->latest_invoice;
        $customer = $subscription->customer;
        
        if (is_string($latestInvoice)) {
             $latestInvoice = \Stripe\Invoice::retrieve([
                 'id' => $latestInvoice, 
                 'expand' => ['lines']
             ]);
        } else {
             if (empty($latestInvoice->lines->data)) {
                 $latestInvoice = \Stripe\Invoice::retrieve([
                     'id' => $latestInvoice->id, 
                     'expand' => ['lines']
                 ]);
             }
        }
        
        if (is_string($customer)) {
             $customer = \Stripe\Customer::retrieve($customer);
        }

        return [
            'stripeInvoice' => $latestInvoice,
            'stripeCustomer' => $customer,
            'stripeSubscription' => $subscription
        ];

    } catch (\Stripe\Exception\ApiErrorException $e) {
        error_log("Error de Stripe al obtener objetos para la factura: " . $e->getMessage());
        return false;
    } catch (\Exception $e) {
        error_log("Error genérico al obtener objetos de Stripe: " . $e->getMessage());
        return false;
    }
}

/**
 * Genera el PDF de la factura con el nuevo formato basado en la imagen.
 */
function generateInvoicePdf($facturaData, $stripeInvoice, $stripeCustomer, $stripeSubscription) {
    setlocale(LC_TIME, 'es_ES.UTF-8', 'es_ES', 'es'); 

    $options = new Options();
    $options->set('isRemoteEnabled', true);
    $options->set('defaultFont', 'Helvetica'); 
    $options->set('isHtml5ParserEnabled', true);

    $dompdf = new Dompdf($options);

    // ===== DATOS PRINCIPALES =====
    $amount_total = $facturaData['amount'];
    $amount_total_formatted = number_format($amount_total, 2, '.', ',');
    
    // USAR FECHAS DE RECIBO SI ESTÁN DISPONIBLES
    $periodo_inicio = $facturaData['periodo_inicio_recibo'] ?: $facturaData['periodo_inicio'];
    $periodo_fin = $facturaData['periodo_fin_recibo'] ?: $facturaData['periodo_fin'];
    
    $nombre = $stripeCustomer->name ?? ($facturaData['nombre'] ?? 'Cliente suscriptor');
    $email = $stripeCustomer->email ?? ($facturaData['email'] ?? 'N/A');
    
    // Formato de fecha simplificado para el diseño de la imagen: "14 de noviembre de 2025"
    $fechaExpedicion = date('d \d\e F \d\e Y', strtotime($facturaData['fecha_pago'])); 
    
    $pagoId = $stripeInvoice->payment_intent ?? $stripeInvoice->charge ?? $facturaData['payment_intent_id'] ?? 'N/A';
    
    // <--- LÓGICA DE TARJETA (USA DATOS DE DB) --->
    $ultimosDigitos = $facturaData['card_last4'] ?? null;
    $brandRaw = $facturaData['card_brand'] ?? null;
    $tipoTarjeta = $brandRaw ? ucfirst($brandRaw) : null;
    
    // Fallback a Stripe API si no está en DB (para pagos antiguos)
    if (!$ultimosDigitos || !$tipoTarjeta) {
        try {
            if ($stripeInvoice->payment_intent) {
                $paymentIntent = \Stripe\PaymentIntent::retrieve($stripeInvoice->payment_intent);
                if ($paymentIntent->payment_method) {
                    $paymentMethod = \Stripe\PaymentMethod::retrieve($paymentIntent->payment_method);
                    $ultimosDigitos = $paymentMethod->card->last4 ?? '••••';
                    $tipoTarjeta = ucfirst($paymentMethod->card->brand ?? 'Tarjeta');
                }
            }
        } catch (Exception $e) {
            $ultimosDigitos = '••••';
            $tipoTarjeta = 'Tarjeta';
        }
    }
    
    $ultimosDigitos = $ultimosDigitos ?? '••••';
    $tipoTarjeta = $tipoTarjeta ?? 'Tarjeta';
    $formaPago = "$tipoTarjeta (•••• $ultimosDigitos)"; // Formato para la línea de método
    
    // <--- LÍNEA DE CONCEPTO PRINCIPAL --->
    $planName = ucfirst($facturaData['plan']);
    $periodDisplay = ($facturaData['period'] === 'anual') ? 'año' : 'month';
    $amountPerCycle = number_format($facturaData['base_amount'] / 100, 2, '.', ','); // Usar monto base
    $conceptLine = "1 x " . $planName . " (" . ucfirst($facturaData['period']) . ") at $" . $amountPerCycle . " / " . $periodDisplay;

    // <--- DATOS FIJOS (NÚMERO ACTUALIZADO) --->
    $empresaNombre = "YoPracticando S.A. de C.V.";
    $empresaTelefono = "+52 6624043398"; // <--- NÚMERO SOLICITADO --->
    $logoUrl = 'https://yopracticando.com/logo_yopracticando.png'; 

    // ===== HTML con el NUEVO DISEÑO CENTRADO =====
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
                
                ' . ($facturaData['discount_amount'] > 0 ? 
                    '<div class="data-line" style="color: #28a745; font-weight: bold;">Descuento aplicado: -$' . number_format($facturaData['discount_amount'], 2) . ' MXN</div>' : '') . '
            </div>

            <div class="total-line">
                <span class="total-label">Total pagado: </span>
                <span class="total-paid-amount">$' . htmlspecialchars($amount_total_formatted) . ' ' . strtoupper($facturaData['currency']) . '</span>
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
 * Verifica si un recibo puede ser descargado (SOLO verifica estado exitoso)
 */
function puedeDescargarRecibo($facturaData) {
    // ÚNICA VERIFICACIÓN: Estado debe ser exitoso
    return in_array($facturaData['status'], ['active', 'trialing', 'paid', 'succeeded']);
}

/**
 * Obtiene el motivo por el cual un recibo no está disponible
 */
function obtenerMotivoNoDisponible($facturaData) {
    if (!in_array($facturaData['status'], ['active', 'trialing', 'paid', 'succeeded'])) {
        return "Pago no completado o fallido";
    }
    
    return "Recibo no disponible por motivos técnicos";
}

// Obtener facturas del usuario desde la nueva tabla
$query = "
    SELECT 
        f.*,
        m.compania, m.direccion, m.email, m.nombre, m.pais, m.telefono
    FROM facturas f
    LEFT JOIN membresias m ON f.subscription_id = m.sub_id
    WHERE f.user_id = ? 
    ORDER BY f.fecha_pago DESC, f.created_at DESC
";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$payments = [];
$total_paid = 0;
$successful_payments = 0;
$last_payment_date = null;

while ($row = $result->fetch_assoc()) {
    $payments[] = $row;
    
    // Considerar pagos exitosos
    if (in_array($row['status'], ['active', 'trialing', 'paid', 'succeeded'])) {
        $total_paid += $row['amount'];
        $successful_payments++;
        
        // Usar fecha_pago si existe, sino created_at
        $fecha_referencia = $row['fecha_pago'] ?: $row['created_at'];
        if (!$last_payment_date || strtotime($fecha_referencia) > strtotime($last_payment_date)) {
            $last_payment_date = $fecha_referencia;
        }
    }
}
$stmt->close();

// Formatear valores
$total_paid_formatted = '$' . number_format($total_paid, 2, '.', ',');
$last_payment_formatted = $last_payment_date ? date('d M Y', strtotime($last_payment_date)) : 'N/A';

// Manejo de descarga de factura usando la nueva tabla
if (isset($_GET['download_invoice']) && isset($_GET['factura_id'])) {
    $factura_id = $_GET['factura_id'];
    $verify_stmt = $conn->prepare("
        SELECT f.*, m.* FROM facturas f 
        LEFT JOIN membresias m ON f.subscription_id = m.sub_id 
        WHERE f.id = ? AND f.user_id = ?
    ");
    $verify_stmt->bind_param("ii", $factura_id, $user_id);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->get_result();
    
    if ($verify_result->num_rows > 0) {
        $facturaData = $verify_result->fetch_assoc();
        
        // Verificar si el recibo puede ser descargado (SOLO verifica estado exitoso)
        if (!puedeDescargarRecibo($facturaData)) {
            $_SESSION['error'] = "El recibo no está disponible: " . obtenerMotivoNoDisponible($facturaData);
            header("Location: historial_de_pagos.php");
            exit;
        }
        
        // 1. Obtener datos de Stripe
        $stripeObjects = fetchStripeObjectsForInvoice($facturaData);

        if ($stripeObjects) {
            // 2. Generar PDF con el nuevo formato
            $pdfContent = generateInvoicePdf(
                $facturaData,  // ← Pasa los datos de la factura
                $stripeObjects['stripeInvoice'], 
                $stripeObjects['stripeCustomer'], 
                $stripeObjects['stripeSubscription']
            );

            // 3. Devolver PDF al navegador
            $invoiceNumber = $stripeObjects['stripeInvoice']->number ?? $facturaData['id'];
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="recibo_yopracticando_'.$invoiceNumber.'.pdf"');
            echo $pdfContent;
            exit;
        } else {
            http_response_code(500);
            die("Error al obtener los detalles de la factura desde Stripe.");
        }
    }
    $verify_stmt->close();
}

$conn->close();

// Variables para sidebar
$show_sidebar = true;
$current_plan = 'gratis';
$plan_period = 'monthly';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial de Pagos - YoPracticando</title>
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/empresa/historial_de_pagos.css"/>
    <style>
        .action-btn.expired {
            background-color: #6c757d !important;
            cursor: not-allowed !important;
            opacity: 0.6;
        }
        
        .action-btn.expired:hover {
            background-color: #6c757d !important;
            transform: none !important;
        }
        
        .status-badge.expired {
            background-color: #6c757d !important;
        }
        
        .hidden {
            display: none;
        }
        
        /* Mejoras para los badges de tipo */
        .tipo-badge.nueva {
            background: #28a745;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
        }
        
        .tipo-badge.upgrade {
            background: #007bff;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
        }
        
        .tipo-badge.downgrade {
            background: #ffc107;
            color: #212529;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
        }
        
        .historical-badge {
            background: #6c757d;
            color: white;
            padding: 2px 6px;
            border-radius: 8px;
            font-size: 9px;
            margin-left: 5px;
        }
    </style>
</head>
<body>
    <?php include './userbar.php'; ?>
    <?php include './sidebar.php'; ?>
    
    <div class="main-with-sidebar">
        <div class="container">
            <div class="header">
                <h1 class="title">Historial de Pagos</h1>
                <p class="subtitle">Gestiona y revisa todas tus transacciones</p>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-error" style="background: #f8d7da; color: #721c24; padding: 12px; border-radius: 8px; margin: 15px 0; border: 1px solid #f5c6cb;">
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success" style="background: #d4edda; color: #155724; padding: 12px; border-radius: 8px; margin: 15px 0; border: 1px solid #c3e6cb;">
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-credit-card"></i></div>
                    <div class="stat-label">Total Pagado</div>
                    <div class="stat-value"><?php echo $total_paid_formatted; ?> MXN</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                    <div class="stat-label">Pagos Exitosos</div>
                    <div class="stat-value"><?php echo $successful_payments; ?></div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="fas fa-calendar-alt"></i></div>
                    <div class="stat-label">Último Pago</div>
                    <div class="stat-value"><?php echo $last_payment_formatted; ?></div>
                </div>
            </div>
            
            <div class="table-container">
                <div class="table-header">
                    <h2 class="table-title">Transacciones Recientes</h2>
                    <div class="filter-group">
                        <button class="filter-btn active" data-filter="all">Todos</button>
                        <button class="filter-btn" data-filter="completado">Completados</button>
                        <button class="filter-btn" data-filter="pendiente">Pendientes</button>
                        <button class="filter-btn" data-filter="fallido">Fallidos</button>
                    </div>
                </div>
                
                <div class="table-wrapper">
                    <?php 
                    // Mapeo de estados actualizado
                    $status_map = [
                        'active' => ['class' => 'completado', 'icon' => 'fa-check-circle', 'text' => 'Activo'],
                        'trialing' => ['class' => 'completado', 'icon' => 'fa-check-circle', 'text' => 'Prueba'],
                        'paid' => ['class' => 'completado', 'icon' => 'fa-check-circle', 'text' => 'Pagado'],
                        'succeeded' => ['class' => 'completado', 'icon' => 'fa-check-circle', 'text' => 'Exitoso'],
                        'past_due' => ['class' => 'pendiente', 'icon' => 'fa-clock', 'text' => 'Vencido'],
                        'canceled' => ['class' => 'fallido', 'icon' => 'fa-times-circle', 'text' => 'Cancelado'],
                        'incomplete' => ['class' => 'pendiente', 'icon' => 'fa-clock', 'text' => 'Incompleto'],
                        'failed' => ['class' => 'fallido', 'icon' => 'fa-times-circle', 'text' => 'Fallido']
                    ];
                    ?>
                    <?php if (count($payments) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID Factura</th>
                                <th>Fecha Pago</th>
                                <th>Plan</th>
                                <th>Tipo</th>
                                <th>Período</th>
                                <th>Monto</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): 
                                $status = $status_map[$p['status']] ?? ['class' => 'pendiente', 'icon' => 'fa-clock', 'text' => ucfirst($p['status'])];
                                $period = ($p['period'] === 'mensual') ? 'Mensual' : 'Anual';
                                $amount = '$' . number_format($p['amount'], 2, '.', ',');
                                
                                // Usar fecha_pago si existe, sino created_at
                                $fecha_display = $p['fecha_pago'] ?: $p['created_at'];
                                $date = date('d M Y', strtotime($fecha_display));
                                
                                $tx_id = $p['payment_intent_id'] ? substr($p['payment_intent_id'], 0, 20) . '...' : 
                                         ($p['invoice_id'] ? substr($p['invoice_id'], 0, 20) . '...' : 'N/A');
                                
                                // Badge para el tipo de transacción
                                $tipo_badge = '';
                                $tipo_class = '';
                                if ($p['tipo'] === 'upgrade') {
                                    $tipo_badge = 'Upgrade';
                                    $tipo_class = 'upgrade';
                                } elseif ($p['tipo'] === 'downgrade') {
                                    $tipo_badge = 'Downgrade';
                                    $tipo_class = 'downgrade';
                                } elseif ($p['tipo'] === 'nueva') {
                                    $tipo_badge = 'Nueva';
                                    $tipo_class = 'nueva';
                                }
                                
                                // Verificar si puede descargar recibo (SOLO por estado exitoso)
                                $puede_descargar = puedeDescargarRecibo($p);
                                $motivo_no_disponible = $puede_descargar ? '' : obtenerMotivoNoDisponible($p);
                                
                                // Verificar si es histórico (período expirado)
                                $es_historico = false;
                                $periodo_fin = $p['periodo_fin_recibo'] ?: $p['periodo_fin'];
                                if ($periodo_fin && $periodo_fin < date('Y-m-d')) {
                                    $es_historico = true;
                                }
                            ?>
                            <tr data-status="<?php echo $status['class']; ?>">
                                <td>
                                    <span class="payment-id" title="<?php echo htmlspecialchars($p['payment_intent_id'] ?? $p['invoice_id'] ?? ''); ?>">
                                        <?php echo htmlspecialchars($tx_id); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo $date; ?>
                                    <?php if ($es_historico && $puede_descargar): ?>
                                        <span class="historical-badge" title="Período finalizado">Histórico</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="plan-badge <?php echo htmlspecialchars($p['plan']); ?>"><?php echo ucfirst($p['plan']); ?></span></td>
                                <td><span class="tipo-badge <?php echo $tipo_class; ?>"><?php echo $tipo_badge; ?></span></td>
                                <td><?php echo $period; ?></td>
                                <td><span class="amount"><?php echo $amount; ?> <?php echo strtoupper($p['currency']); ?></span></td>
                                <td><span class="status-badge <?php echo $status['class']; ?>"><i class="fas <?php echo $status['icon']; ?>"></i> <?php echo $status['text']; ?></span></td>
                                <td>
                                    <?php if ($puede_descargar): ?>
                                        <a href="?download_invoice=1&factura_id=<?php echo urlencode($p['id']); ?>" 
                                            class="action-btn" 
                                            title="Descargar recibo de pago">
                                            <i class="fas fa-download"></i> Recibo
                                        </a>
                                    <?php else: ?>
                                        <button class="action-btn expired" 
                                                disabled 
                                                title="<?php echo htmlspecialchars($motivo_no_disponible); ?>">
                                            <i class="fas fa-ban"></i> No disponible
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-icon"><i class="fas fa-receipt"></i></div>
                        <div class="empty-title">No hay pagos registrados</div>
                        <div class="empty-text">Aún no has realizado ningún pago. <a href="planes.php" style="color: #0066ff; font-weight: 600;">Suscríbete a un plan</a> para comenzar.</div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                
                const filter = this.dataset.filter;
                
                document.querySelectorAll('tbody tr').forEach(row => {
                    const status = row.dataset.status;
                    if (filter === 'all') {
                        row.classList.remove('hidden');
                    } else {
                        row.classList.toggle('hidden', status !== filter);
                    }
                });
            });
        });
        
        // Mostrar tooltips para los botones deshabilitados
        document.querySelectorAll('.action-btn.expired').forEach(btn => {
            btn.addEventListener('mouseenter', function(e) {
                const title = this.getAttribute('title');
                if (title) {
                    console.log('Motivo de no disponibilidad:', title);
                }
            });
        });
    </script>
</body>
</html>