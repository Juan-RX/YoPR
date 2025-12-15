<?php
// ===================================================================
// DIAGNÓSTICO COMPLETO DE STRIPE - YoPracticando
// Verifica claves, precios, configuración y posibles problemas
// ===================================================================

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'secrets.php';
require 'vendor/autoload.php';

use Stripe\Stripe;
use Stripe\Balance;
use Stripe\Price;
use Stripe\PaymentIntent;

// Variables de estado
$errorsFound = [];
$warningsFound = [];
$testsTotal = 0;
$testsPassed = 0;

// ===================================================================
// FUNCIONES AUXILIARES
// ===================================================================

function printSuccess($message) {
    echo "<div class='alert success'><i class='icon'>✅</i> <strong>ÉXITO:</strong> $message</div>";
    global $testsPassed, $testsTotal;
    $testsPassed++;
    $testsTotal++;
}

function printError($message, $details = '') {
    echo "<div class='alert error'><i class='icon'>❌</i> <strong>ERROR:</strong> $message";
    if ($details) echo "<div class='details'>$details</div>";
    echo "</div>";
    global $errorsFound, $testsTotal;
    $errorsFound[] = $message;
    $testsTotal++;
}

function printWarning($message, $details = '') {
    echo "<div class='alert warning'><i class='icon'>⚠️</i> <strong>ADVERTENCIA:</strong> $message";
    if ($details) echo "<div class='details'>$details</div>";
    echo "</div>";
    global $warningsFound;
    $warningsFound[] = $message;
}

function printInfo($message) {
    echo "<div class='alert info'><i class='icon'>ℹ️</i> $message</div>";
}

function printSectionHeader($title, $icon = '🔍') {
    echo "<div class='section-header'><h2>$icon $title</h2></div>";
}

function formatException($e) {
    $details = "<strong>Tipo:</strong> " . get_class($e) . "<br>";
    $details .= "<strong>Mensaje:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
    $details .= "<strong>Código:</strong> " . $e->getCode() . "<br>";
    
    if (method_exists($e, 'getStripeCode')) {
        $details .= "<strong>Stripe Code:</strong> " . $e->getStripeCode() . "<br>";
    }
    
    if (method_exists($e, 'getHttpStatus')) {
        $details .= "<strong>HTTP Status:</strong> " . $e->getHttpStatus() . "<br>";
    }
    
    return $details;
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnóstico Stripe - YoPracticando</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
            color: #333;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #0066ff 0%, #00c6ff 100%);
            color: #fff;
            padding: 40px;
            text-align: center;
        }
        
        .header h1 {
            font-size: 36px;
            font-weight: 800;
            margin-bottom: 10px;
            text-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        
        .header p {
            font-size: 16px;
            opacity: 0.95;
        }
        
        .content {
            padding: 40px;
        }
        
        .section-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 20px 30px;
            margin: 30px -40px 20px;
            border-left: 5px solid #0066ff;
        }
        
        .section-header h2 {
            font-size: 24px;
            font-weight: 700;
            color: #2a2a5a;
        }
        
        .alert {
            padding: 16px 20px;
            margin: 15px 0;
            border-radius: 12px;
            border-left: 5px solid;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        .alert .icon {
            font-size: 24px;
            line-height: 1;
        }
        
        .alert.success {
            background: #ecfdf5;
            border-color: #10b981;
            color: #065f46;
        }
        
        .alert.error {
            background: #fef2f2;
            border-color: #ef4444;
            color: #991b1b;
        }
        
        .alert.warning {
            background: #fffbeb;
            border-color: #f59e0b;
            color: #92400e;
        }
        
        .alert.info {
            background: #eff6ff;
            border-color: #3b82f6;
            color: #1e40af;
        }
        
        .details {
            margin-top: 10px;
            padding: 12px;
            background: rgba(0,0,0,0.05);
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.6;
            font-family: 'Courier New', monospace;
        }
        
        .price-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        
        .price-card {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            transition: all 0.3s ease;
        }
        
        .price-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        
        .price-card.ok {
            border-color: #10b981;
            background: #f0fdf4;
        }
        
        .price-card.fail {
            border-color: #ef4444;
            background: #fef2f2;
        }
        
        .price-card h3 {
            font-size: 18px;
            margin-bottom: 12px;
            color: #2a2a5a;
        }
        
        .price-card .price-id {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            color: #666;
            margin-bottom: 10px;
            word-break: break-all;
        }
        
        .price-card .price-info {
            font-size: 14px;
            line-height: 1.8;
            color: #333;
        }
        
        .price-card .price-amount {
            font-size: 24px;
            font-weight: 800;
            color: #0066ff;
            margin: 10px 0;
        }
        
        .summary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            padding: 30px;
            border-radius: 12px;
            margin: 30px 0;
        }
        
        .summary h3 {
            font-size: 22px;
            margin-bottom: 20px;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .summary-item {
            text-align: center;
        }
        
        .summary-value {
            font-size: 48px;
            font-weight: 900;
            margin-bottom: 5px;
        }
        
        .summary-label {
            font-size: 14px;
            opacity: 0.9;
        }
        
        .code-block {
            background: #1e293b;
            color: #e2e8f0;
            padding: 20px;
            border-radius: 8px;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            overflow-x: auto;
            margin: 15px 0;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin: 2px;
        }
        
        .badge.live {
            background: #fef3c7;
            color: #92400e;
        }
        
        .badge.test {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .badge.active {
            background: #d1fae5;
            color: #065f46;
        }
        
        .badge.inactive {
            background: #fee2e2;
            color: #991b1b;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        th {
            background: #f9fafb;
            font-weight: 700;
            color: #374151;
        }
        
        tr:hover {
            background: #f9fafb;
        }
        
        .footer {
            background: #f8f9fa;
            padding: 20px 40px;
            text-align: center;
            color: #666;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔍 Diagnóstico Completo de Stripe</h1>
            <p>YoPracticando - Sistema de Verificación de Configuración</p>
            <p style="margin-top: 10px; font-size: 14px; opacity: 0.8;">
                Generado: <?php echo date('d/m/Y H:i:s'); ?>
            </p>
        </div>
        
        <div class="content">
            <?php
            // ===================================================================
            // SECCIÓN 1: INFORMACIÓN DEL SISTEMA
            // ===================================================================
            printSectionHeader('Información del Sistema', '💻');
            
            echo "<table>";
            echo "<tr><th>Parámetro</th><th>Valor</th></tr>";
            echo "<tr><td>PHP Version</td><td>" . phpversion() . "</td></tr>";
            echo "<tr><td>Stripe SDK Version</td><td>" . \Stripe\Stripe::VERSION . "</td></tr>";
            echo "<tr><td>Servidor</td><td>" . $_SERVER['SERVER_SOFTWARE'] ?? 'Desconocido' . "</td></tr>";
            echo "<tr><td>Sistema Operativo</td><td>" . PHP_OS . "</td></tr>";
            echo "<tr><td>Memory Limit</td><td>" . ini_get('memory_limit') . "</td></tr>";
            echo "<tr><td>Max Execution Time</td><td>" . ini_get('max_execution_time') . "s</td></tr>";
            echo "</table>";
            
            // ===================================================================
            // SECCIÓN 2: VERIFICACIÓN DE ARCHIVOS Y DEPENDENCIAS
            // ===================================================================
            printSectionHeader('Verificación de Archivos', '📁');
            
            $requiredFiles = [
                'secrets.php' => __DIR__ . '/secrets.php',
                'functions.php' => __DIR__ . '/functions.php',
                'vendor/autoload.php' => __DIR__ . '/vendor/autoload.php',
                'planes.php' => __DIR__ . '/planes.php',
                'pasarela_de_pagos.php' => __DIR__ . '/pasarela_de_pagos.php',
                'pago.php' => __DIR__ . '/pago.php'
            ];
            
            foreach ($requiredFiles as $name => $path) {
                if (file_exists($path)) {
                    printSuccess("Archivo encontrado: <strong>$name</strong>");
                } else {
                    printError("Archivo NO encontrado: <strong>$name</strong>", "Ruta esperada: $path");
                }
            }
            
            // ===================================================================
            // SECCIÓN 3: VERIFICACIÓN DE CLAVES
            // ===================================================================
            printSectionHeader('Verificación de Claves de Stripe', '🔑');
            
            // Verificar existencia de variables
            $keysConfigured = true;
            
            if (empty($stripeSecretKey)) {
                printError('Variable $stripeSecretKey NO está configurada en secrets.php');
                $keysConfigured = false;
            } else {
                printSuccess('Variable $stripeSecretKey encontrada');
            }
            
            if (empty($stripePublishableKey)) {
                printError('Variable $stripePublishableKey NO está configurada en secrets.php');
                $keysConfigured = false;
            } else {
                printSuccess('Variable $stripePublishableKey encontrada');
            }
            
            if (empty($stripeWebhookSecret)) {
                printWarning('Variable $stripeWebhookSecret NO está configurada', 'Esto puede afectar la verificación de webhooks');
            } else {
                printSuccess('Variable $stripeWebhookSecret encontrada');
            }
            
            if (!$keysConfigured) {
                printError('Configuración incompleta. No se pueden continuar las pruebas.');
                goto END_TESTS;
            }
            
            // Verificar formato de claves
            printInfo('<strong>Análisis de formato de claves:</strong>');
            
            echo "<table>";
            echo "<tr><th>Clave</th><th>Tipo</th><th>Formato</th><th>Primeros caracteres</th></tr>";
            
            $secretKeyType = 'DESCONOCIDO';
            if (strpos($stripeSecretKey, 'sk_live_') === 0) {
                $secretKeyType = '<span class="badge live">PRODUCCIÓN (LIVE)</span>';
            } elseif (strpos($stripeSecretKey, 'sk_test_') === 0) {
                $secretKeyType = '<span class="badge test">PRUEBA (TEST)</span>';
            }
            
            $pubKeyType = 'DESCONOCIDO';
            if (strpos($stripePublishableKey, 'pk_live_') === 0) {
                $pubKeyType = '<span class="badge live">PRODUCCIÓN (LIVE)</span>';
            } elseif (strpos($stripePublishableKey, 'pk_test_') === 0) {
                $pubKeyType = '<span class="badge test">PRUEBA (TEST)</span>';
            }
            
            echo "<tr>";
            echo "<td>Secret Key</td>";
            echo "<td>$secretKeyType</td>";
            echo "<td>" . (strlen($stripeSecretKey) > 30 ? '✅ Válido' : '❌ Inválido') . "</td>";
            echo "<td><code>" . substr($stripeSecretKey, 0, 20) . "...</code></td>";
            echo "</tr>";
            
            echo "<tr>";
            echo "<td>Publishable Key</td>";
            echo "<td>$pubKeyType</td>";
            echo "<td>" . (strlen($stripePublishableKey) > 30 ? '✅ Válido' : '❌ Inválido') . "</td>";
            echo "<td><code>" . substr($stripePublishableKey, 0, 20) . "...</code></td>";
            echo "</tr>";
            
            echo "</table>";
            
            // Verificar coherencia (ambas claves deben ser del mismo tipo)
            $secretIsLive = strpos($stripeSecretKey, 'sk_live_') === 0;
            $pubIsLive = strpos($stripePublishableKey, 'pk_live_') === 0;
            
            if ($secretIsLive !== $pubIsLive) {
                printError(
                    'INCONSISTENCIA: Las claves no coinciden en tipo (test/live)',
                    'La clave secreta es de ' . ($secretIsLive ? 'PRODUCCIÓN' : 'PRUEBA') . 
                    ' pero la clave pública es de ' . ($pubIsLive ? 'PRODUCCIÓN' : 'PRUEBA')
                );
            } else {
                printSuccess('Las claves son coherentes (ambas ' . ($secretIsLive ? 'LIVE' : 'TEST') . ')');
            }
            
            // ===================================================================
            // SECCIÓN 4: PRUEBA DE CONEXIÓN CON STRIPE
            // ===================================================================
            printSectionHeader('Prueba de Conexión con API de Stripe', '🌐');
            
            try {
                Stripe::setApiKey($stripeSecretKey);
                printSuccess('Stripe API Key configurada correctamente');
                
                // Test 1: Obtener Balance
                printInfo('Obteniendo balance de la cuenta...');
                $balance = Balance::retrieve();
                
                printSuccess('Conexión exitosa con API de Stripe');
                
                echo "<div class='code-block'>";
                echo "<strong>Información de Balance:</strong><br><br>";
                
                if (!empty($balance->available)) {
                    foreach ($balance->available as $bal) {
                        $amount = $bal->amount / 100;
                        $currency = strtoupper($bal->currency);
                        echo "💰 Balance Disponible: $" . number_format($amount, 2) . " $currency<br>";
                    }
                }
                
                if (!empty($balance->pending)) {
                    foreach ($balance->pending as $bal) {
                        $amount = $bal->amount / 100;
                        $currency = strtoupper($bal->currency);
                        echo "⏳ Balance Pendiente: $" . number_format($amount, 2) . " $currency<br>";
                    }
                }
                
                echo "<br>🏦 Cuenta: " . ($balance->livemode ? 'PRODUCCIÓN' : 'PRUEBA');
                echo "</div>";
                
            } catch (\Stripe\Exception\AuthenticationException $e) {
                printError(
                    'CLAVE SECRETA INVÁLIDA O EXPIRADA',
                    formatException($e) . 
                    "<br><br><strong>Soluciones:</strong>" .
                    "<ul style='margin-top: 10px;'>" .
                    "<li>Verifica que la clave en secrets.php sea correcta</li>" .
                    "<li>Genera una nueva clave en el Dashboard de Stripe</li>" .
                    "<li>Verifica que estés usando el tipo correcto (test/live)</li>" .
                    "</ul>"
                );
            } catch (\Stripe\Exception\RateLimitException $e) {
                printError(
                    'LÍMITE DE PETICIONES EXCEDIDO',
                    formatException($e) . 
                    "<br><br>Has excedido el límite de peticiones a la API. Espera unos minutos."
                );
            } catch (\Stripe\Exception\ApiConnectionException $e) {
                printError(
                    'ERROR DE CONEXIÓN CON STRIPE',
                    formatException($e) . 
                    "<br><br>Verifica tu conexión a internet y que no haya un firewall bloqueando."
                );
            } catch (Exception $e) {
                printError('ERROR GENERAL', formatException($e));
            }
            
            // ===================================================================
            // SECCIÓN 5: VERIFICACIÓN DE PRICE IDs
            // ===================================================================
            printSectionHeader('Verificación de Price IDs', '💰');
            
            $priceIdsMonthly = [
                'basico' => 'price_1S6GZtH0kpgdEo6U0tTbmK07',
                'profesional' => 'price_1S6GaKH0kpgdEo6UGdIKRfQc',
                'empresarial' => 'price_1S6GalH0kpgdEo6UVlBbV3ka'
            ];
            
            $priceIdsAnnual = [
                'basico' => 'price_1RGekOH0kpgdEo6UTK8saFZ2',
                'profesional' => 'price_1S6GfpH0kpgdEo6U3WQkT6mS',
                'empresarial' => 'price_1S6GgmH0kpgdEo6U0oz70klC'
            ];
            
            $allPrices = [
                'Mensuales' => $priceIdsMonthly,
                'Anuales' => $priceIdsAnnual
            ];
            
            foreach ($allPrices as $periodType => $prices) {
                echo "<h3 style='margin: 20px 0 10px; color: #2a2a5a;'>📅 Planes $periodType:</h3>";
                echo "<div class='price-grid'>";
                
                foreach ($prices as $planName => $priceId) {
                    $planNameCap = ucfirst($planName);
                    
                    try {
                        $price = Price::retrieve($priceId);
                        
                        $cardClass = 'ok';
                        $statusIcon = '✅';
                        
                        // Verificaciones
                        $issues = [];
                        
                        if (!$price->active) {
                            $issues[] = "⚠️ Precio INACTIVO en Stripe";
                            $cardClass = 'fail';
                            $statusIcon = '❌';
                        }
                        
                        if (!$price->recurring) {
                            $issues[] = "⚠️ NO es un precio recurrente";
                            $cardClass = 'fail';
                            $statusIcon = '❌';
                        }
                        
                        $expectedInterval = ($periodType === 'Mensuales') ? 'month' : 'year';
                        if ($price->recurring && $price->recurring->interval !== $expectedInterval) {
                            $issues[] = "⚠️ Intervalo incorrecto: {$price->recurring->interval} (esperado: $expectedInterval)";
                            $cardClass = 'fail';
                            $statusIcon = '❌';
                        }
                        
                        echo "<div class='price-card $cardClass'>";
                        echo "<h3>$statusIcon $planNameCap</h3>";
                        echo "<div class='price-id'>$priceId</div>";
                        
                        echo "<div class='price-amount'>";
                        echo "$" . number_format($price->unit_amount / 100, 2) . " ";
                        echo strtoupper($price->currency);
                        echo "</div>";
                        
                        echo "<div class='price-info'>";
                        if ($price->recurring) {
                            echo "<strong>Intervalo:</strong> " . $price->recurring->interval . "<br>";
                            echo "<strong>Conteo:</strong> " . ($price->recurring->interval_count ?? 1) . "<br>";
                        }
                        echo "<strong>Estado:</strong> " . ($price->active ? 
                            '<span class="badge active">Activo</span>' : 
                            '<span class="badge inactive">Inactivo</span>') . "<br>";
                        echo "<strong>Modo:</strong> " . ($price->livemode ? 
                            '<span class="badge live">LIVE</span>' : 
                            '<span class="badge test">TEST</span>') . "<br>";
                        
                        if (!empty($issues)) {
                            echo "<br><strong style='color: #ef4444;'>Problemas encontrados:</strong><br>";
                            foreach ($issues as $issue) {
                                echo "• $issue<br>";
                            }
                        }
                        echo "</div>";
                        
                        echo "</div>";
                        
                        if (empty($issues)) {
                            printSuccess("Price ID $planNameCap ($periodType) válido y funcional");
                        } else {
                            printError("Price ID $planNameCap ($periodType) tiene problemas", implode('<br>', $issues));
                        }
                        
                    } catch (\Stripe\Exception\InvalidRequestException $e) {
                        echo "<div class='price-card fail'>";
                        echo "<h3>❌ $planNameCap</h3>";
                        echo "<div class='price-id'>$priceId</div>";
                        echo "<div class='price-info' style='color: #dc2626;'>";
                        echo "<strong>ERROR:</strong> Price ID no encontrado<br><br>";
                        echo "<strong>Posibles causas:</strong><br>";
                        echo "• El ID no existe en tu cuenta<br>";
                        echo "• El ID fue eliminado<br>";
                        echo "• Estás usando claves de test pero el ID es de producción (o viceversa)<br>";
                        echo "</div>";
                        echo "</div>";
                        
                        printError(
                            "Price ID $planNameCap ($periodType) NO ENCONTRADO",
                            "ID: $priceId<br>" . formatException($e)
                        );
                        
                    } catch (Exception $e) {
                        echo "<div class='price-card fail'>";
                        echo "<h3>❌ $planNameCap</h3>";
                        echo "<div class='price-id'>$priceId</div>";
                        echo "<div class='price-info' style='color: #dc2626;'>";
                        echo "<strong>ERROR:</strong> " . htmlspecialchars($e->getMessage());
                        echo "</div>";
                        echo "</div>";
                        
                        printError("Error al obtener Price ID $planNameCap ($periodType)", formatException($e));
                    }
                }
                
                echo "</div>";
            }
            
            // ===================================================================
            // SECCIÓN 6: PRUEBA DE CONEXIÓN A BASE DE DATOS
            // ===================================================================
            printSectionHeader('Verificación de Base de Datos', '🗄️');
            
            try {
                require_once 'functions.php';
                $conn = conectarDB();
                
                if ($conn) {
                    printSuccess('Conexión a base de datos exitosa');
                    
                    // Verificar tablas necesarias
                    $requiredTables = ['membresias', 'empresas', 'registro_usuarios'];
                    
                    foreach ($requiredTables as $table) {
                        $result = $conn->query("SHOW TABLES LIKE '$table'");
                        if ($result && $result->num_rows > 0) {
                            printSuccess("Tabla <strong>$table</strong> existe");
                            
                            // Contar registros
                            $count = $conn->query("SELECT COUNT(*) as total FROM $table")->fetch_assoc()['total'];
                            printInfo("Registros en <strong>$table</strong>: $count");
                        } else {
                            printError("Tabla <strong>$table</strong> NO existe");
                        }
                    }
                    
                    $conn->close();
                } else {
                    printError('No se pudo conectar a la base de datos');
                }
            } catch (Exception $e) {
                printError('Error al conectar con la base de datos', formatException($e));
            }
            
            // ===================================================================
            // SECCIÓN 7: RESUMEN FINAL
            // ===================================================================
            END_TESTS:
            
            printSectionHeader('Resumen del Diagnóstico', '📊');
            
            $successRate = $testsTotal > 0 ? round(($testsPassed / $testsTotal) * 100) : 0;
            $statusColor = $successRate >= 80 ? '#10b981' : ($successRate >= 50 ? '#f59e0b' : '#ef4444');
            
            ?>
            
            <div class="summary">
                <h3>🎯 Resultados Globales</h3>
                <div class="summary-grid">
                    <div class="summary-item">
                        <div class="summary-value"><?php echo $testsTotal; ?></div>
                        <div class="summary-label">Tests Ejecutados</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-value"><?php echo $testsPassed; ?></div>
                        <div class="summary-label">Tests Exitosos</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-value"><?php echo count($errorsFound); ?></div>
                        <div class="summary-label">Errores Encontrados</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-value" style="color: <?php echo $statusColor; ?>">
                            <?php echo $successRate; ?>%
                        </div>
                        <div class="summary-label">Tasa de Éxito</div>
                    </div>
                </div>
            </div>
            
            <?php if (!empty($errorsFound)): ?>
                <div class="alert error">
                    <div class="icon">🚨</div>
                    <div>
                        <strong>Se encontraron <?php echo count($errorsFound); ?> errores críticos:</strong>
                        <ul style="margin: 10px 0 0 20px;">
                            <?php foreach ($errorsFound as $error): ?>
                                <li><?php echo $error; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert success">
                    <div class="icon">🎉</div>
                    <div>
                        <strong>¡Excelente! No se encontraron errores críticos.</strong><br>
                        Tu configuración de Stripe está correcta y funcional.
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($warningsFound)): ?>
                <div class="alert warning">
                    <div class="icon">⚠️</div>
                    <div>
                        <strong>Advertencias encontradas:</strong>
                        <ul style="margin: 10px 0 0 20px;">
                            <?php foreach ($warningsFound as $warning): ?>
                                <li><?php echo $warning; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>
            
            <div style="margin-top: 40px;">
                <h3 style="color: #2a2a5a; margin-bottom: 15px;">📚 Próximos Pasos Recomendados:</h3>
                
                <?php if (count($errorsFound) > 0): ?>
                    <div class="alert error">
                        <div class="icon">1️⃣</div>
                        <div>
                            <strong>Corregir los errores encontrados</strong><br>
                            Revisa cada error reportado y corrígelo antes de continuar.
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="alert info">
                    <div class="icon">2️⃣</div>
                    <div>
                        <strong>Implementar el código corregido</strong><br>
                        Usa las versiones mejoradas de planes.php y pasarela_de_pagos.php que incluyen mejor manejo de errores.
                    </div>
                </div>
                
                <div class="alert info">
                    <div class="icon">3️⃣</div>
                    <div>
                        <strong>Habilitar logging</strong><br>
                        Crea el directorio <code>logs/</code> y verifica que PHP pueda escribir en él.
                    </div>
                </div>
                
                <div class="alert info">
                    <div class="icon">4️⃣</div>
                    <div>
                        <strong>Realizar pruebas con pagos de test</strong><br>
                        Si estás en modo LIVE, considera usar claves de test primero para verificar el flujo completo.
                    </div>
                </div>
            </div>
            
        </div>
        
        <div class="footer">
            <p><strong>YoPracticando</strong> - Sistema de Diagnóstico de Stripe</p>
            <p style="margin-top: 5px; font-size: 12px;">
                Para soporte, revisa los logs en <code>logs/php_errors.log</code> o contacta al equipo de desarrollo.
            </p>
        </div>
    </div>
</body>
</html>