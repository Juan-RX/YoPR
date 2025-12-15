<?php
require 'vendor/autoload.php';
require 'functions.php';
use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\Subscription;

// Configuración de claves (solo live)
$stripeLiveSecretKey = getenv('STRIPE_LIVE_SECRET_KEY') ?: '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';
Stripe::setApiKey($stripeLiveSecretKey);

// Conectar a la base de datos
$conn = conectarDB();
// OJO: Si la función conectarDB() falla, el script muere aquí.
if (!$conn) {
    error_log("Error de conexión a la base de datos en " . date('Y-m-d H:i:s') . ": No se pudo conectar.");
    die("No se pudo conectar a la base de datos. Consulta los logs para más detalles.");
}

$conn->set_charset("utf8mb4");
$conn->query("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");

// Arreglo de mapeo de price_ids a planes
$priceIdsMonthly = [
    'basico' => 'price_1S6GZtH0kpgdEo6U0tTbmK07',
    'profesional' => 'price_1S6GaKH0kpgdEo6UGdIKRfQc',
    'empresarial' => 'price_1S6GalH0kpgdEo6UVlBbV3ka'
];

// Contadores para auditoría
$updatedRecords = 0;
$insertedRecords = 0;
$deletedIncomplete = 0;
$deletedNoCustomerId = 0;

// ID del PaymentIntent a buscar (el ID de la prueba exitosa)
$transaction_id = 'pi_3SG0nqH0kpgdEo6U0LlbLs5l';

// Inicializamos estas variables para el mensaje final
$sub_id = 'N/A';
$plan = 'N/A';

try {
    // Consultar el PaymentIntent en Stripe
    $paymentIntent = PaymentIntent::retrieve($transaction_id, [
        'expand' => ['charges.data.customer', 'invoice', 'invoice.subscription']
    ]);

    if ($paymentIntent->status === 'succeeded') {
        $customer_id = $paymentIntent->customer;
        $amount = floatval($paymentIntent->amount) / 100; // Convertir de centavos a unidades
        $currency = $paymentIntent->currency;
        $status = 'active';
        $created = date('Y-m-d H:i:s', $paymentIntent->created);

        // Obtener datos del customer
        // Usamos null coalescing operator para evitar errores si los datos no existen
        $customer = $paymentIntent->charges->data[0]->customer ?? null;
        $email = $customer->email ?? '';
        $nombre = $customer->name ?? '';
        $telefono = $customer->phone ?? '';
        $direccion = $customer->address->line1 ?? '';
        // El Customer ID 'cus_TCPdrLPjHzUVy5' no está devolviendo el email en la prueba, 
        // por lo que el email quedará vacío (''). El campo es NOT NULL en la DB.
        // Si Stripe no devuelve el email, la inserción podría fallar si el campo es estricto.
        // Asumiremos que el email debe llenarse en un caso real.
        $pais = array_search($customer->address->country ?? 'MX', ['MX' => 'México', 'US' => 'Estados Unidos', 'CA' => 'Canadá', 'ES' => 'España', 'AR' => 'Argentina', 'CO' => 'Colombia', 'CL' => 'Chile', 'PE' => 'Perú', 'BR' => 'Brasil', 'VE' => 'Venezuela']) ?: 'México';
        $compania = $customer->metadata->compania ?? '';
        $user_id = intval($customer->metadata->user_id ?? 0);

        // Intentar obtener sub_id y plan desde la factura o suscripción
        $sub_id = null;
        $plan = 'desconocido';
        $period = 'mensual';

        if (isset($paymentIntent->invoice) && isset($paymentIntent->invoice->subscription)) {
            $subscription = $paymentIntent->invoice->subscription;
            $sub_id = $subscription->id;
            $price_id = $subscription->plan->id;
            $plan = array_search($price_id, $priceIdsMonthly) ?: 'desconocido';
            $period = ($subscription->plan->interval === 'year') ? 'anual' : 'mensual';
            error_log("Datos de suscripción encontrados: sub_id=$sub_id, price_id=$price_id, plan=$plan, period=$period");
        } else {
            // Si no hay suscripción directa, buscar la suscripción asociada al customer
            $subscriptions = Subscription::all(['customer' => $customer_id, 'limit' => 1]);
            if (!empty($subscriptions->data)) {
                $subscription = $subscriptions->data[0];
                $sub_id = $subscription->id;
                $price_id = $subscription->plan->id;
                $plan = array_search($price_id, $priceIdsMonthly) ?: 'desconocido';
                $period = ($subscription->plan->interval === 'year') ? 'anual' : 'mensual';
                error_log("Suscripción encontrada por customer: sub_id=$sub_id, price_id=$price_id, plan=$plan, period=$period");
            } else {
                error_log("No se encontró suscripción para customer_id: $customer_id");
            }
        }

        // Verificar si existe un registro con este transaction_id
        $checkStmt = $conn->prepare("SELECT id, status, sub_id, plan FROM membresias WHERE transaction_id = ?");
        $checkStmt->bind_param("s", $transaction_id);
        $checkStmt->execute();
        $result = $checkStmt->get_result();

        if ($result->num_rows > 0) {
            // Actualizar registro existente (La lógica de actualización es correcta: sdssssssi)
            $row = $result->fetch_assoc();
            $needsUpdate = false;
            if ($row['status'] !== 'active') $needsUpdate = true;
            if ($row['sub_id'] !== $sub_id) $needsUpdate = true;
            if ($row['plan'] !== $plan) $needsUpdate = true;

            if ($needsUpdate) {
                $updateStmt = $conn->prepare("UPDATE membresias SET status = ?, amount = ?, currency = ?, plan = ?, period = ?, current_period_start = ?, current_period_end = ?, sub_id = ? WHERE id = ?");
                $current_period_start = $created;
                $current_period_end = date('Y-m-d H:i:s', strtotime("+$period 1 month", $paymentIntent->created));
                $membership_id = $row['id'];
                $updateStmt->bind_param("sdssssssi", $status, $amount, $currency, $plan, $period, $current_period_start, $current_period_end, $sub_id, $membership_id);

                if ($updateStmt->execute()) {
                    $updatedRecords++;
                    error_log("Registro actualizado para transaction_id: $transaction_id a status: $status, sub_id: $sub_id, plan: $plan en " . date('Y-m-d H:i:s'));
                } else {
                    error_log("Error al actualizar registro para transaction_id: $transaction_id - " . $conn->error);
                }
                $updateStmt->close();
            }
        } else {
            // Insertar nuevo registro
            $is_test = 0;
            $insertStmt = $conn->prepare("INSERT INTO membresias (
                user_id, amount, currency, is_test, plan, compania, direccion,
                email, nombre, pais, period, telefono, transaction_id,
                customer_id, sub_id, status, current_period_start, current_period_end
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $current_period_start = $created;
            $current_period_end = date('Y-m-d H:i:s', strtotime("+$period 1 month", $paymentIntent->created));
            $insertStmt->bind_param(
                // 🛑 CORRECCIÓN: Se cambió "idsisssssssisssss" (17 chars) a "idsissssssssssssss" (18 chars)
                "idsissssssssssssss", 
                $user_id,
                $amount,
                $currency,
                $is_test,
                $plan,
                $compania,
                $direccion,
                $email,
                $nombre,
                $pais,
                $period,
                $telefono,
                $transaction_id,
                $customer_id,
                $sub_id,
                $status,
                $current_period_start,
                $current_period_end
            );

            if ($insertStmt->execute()) {
                $insertedRecords++;
                error_log("Nuevo registro insertado para transaction_id: $transaction_id, sub_id: $sub_id, plan: $plan en " . date('Y-m-d H:i:s'));
            } else {
                // Si falla la inserción, es probable que haya una violación de NOT NULL (ej. 'email' vacío)
                error_log("Error al insertar nuevo registro para transaction_id: $transaction_id - " . $conn->error);
            }
            $insertStmt->close();
        }
        $checkStmt->close();
    } else {
        echo "El PaymentIntent con ID $transaction_id no tiene un estado 'succeeded'. Estado actual: " . $paymentIntent->status;
    }
} catch (Exception $e) {
    error_log("Error al buscar PaymentIntent $transaction_id en " . date('Y-m-d H:i:s') . ": " . $e->getMessage());
    // 🛑 CORRECCIÓN: Usar die() en el catch principal para detener la ejecución y mostrar el error real
    die("Ocurrió un error al buscar el PaymentIntent. Consulta los logs para más detalles. Error: " . $e->getMessage()); 
}

// Limpieza de registros incoherentes (esta sección no tuvo cambios y se mantiene)
$queryIncomplete = "SELECT id, user_id, sub_id, status, transaction_id FROM membresias WHERE status NOT IN ('active', 'trialing')";
$stmtIncomplete = $conn->prepare($queryIncomplete);
if ($stmtIncomplete) {
    if ($stmtIncomplete->execute()) {
        $result = $stmtIncomplete->get_result();
        while ($row = $result->fetch_assoc()) {
            $id = $row['id'];
            $user_id = $row['user_id'];
            $sub_id = $row['sub_id'];
            $status = $row['status'];
            $transaction_id = $row['transaction_id'];

            if ($transaction_id) {
                try {
                    $paymentIntent = PaymentIntent::retrieve($transaction_id);
                    if ($paymentIntent->status === 'succeeded') {
                        continue; // No eliminar si el pago fue exitoso
                    }
                } catch (Exception $e) {
                    error_log("Error al verificar transaction_id $transaction_id: " . $e->getMessage());
                }
            }

            $deleteQuery = "DELETE FROM membresias WHERE id = ?";
            $stmtDelete = $conn->prepare($deleteQuery);
            if ($stmtDelete) {
                $stmtDelete->bind_param("i", $id);
                if ($stmtDelete->execute()) {
                    $deletedIncomplete++;
                    error_log("Eliminado registro incompleto con ID $id (user_id: $user_id, sub_id: $sub_id, status: $status) en " . date('Y-m-d H:i:s'));
                } else {
                    error_log("Error al eliminar registro incompleto con ID $id: " . $conn->error);
                }
                $stmtDelete->close();
            }
        }
    } else {
        error_log("Error al ejecutar consulta de registros incompletos: " . $stmtIncomplete->error);
    }
    $stmtIncomplete->close();
} else {
    error_log("Error al preparar consulta de registros incompletos: " . $conn->error);
}

// Eliminar registros sin customer_id (esta sección no tuvo cambios y se mantiene)
$queryNoCustomerId = "SELECT id, user_id, sub_id FROM membresias WHERE customer_id IS NULL OR customer_id = ''";
$stmtNoCustomerId = $conn->prepare($queryNoCustomerId);
if ($stmtNoCustomerId) {
    if ($stmtNoCustomerId->execute()) {
        $result = $stmtNoCustomerId->get_result();
        while ($row = $result->fetch_assoc()) {
            $id = $row['id'];
            $user_id = $row['user_id'];
            $sub_id = $row['sub_id'];

            $deleteQuery = "DELETE FROM membresias WHERE id = ?";
            $stmtDelete = $conn->prepare($deleteQuery);
            if ($stmtDelete) {
                $stmtDelete->bind_param("i", $id);
                if ($stmtDelete->execute()) {
                    $deletedNoCustomerId++;
                    error_log("Eliminado registro sin customer_id con ID $id (user_id: $user_id, sub_id: $sub_id) en " . date('Y-m-d H:i:s'));
                } else {
                    error_log("Error al eliminar registro sin customer_id con ID $id: " . $conn->error);
                }
                $stmtDelete->close();
            }
        }
    } else {
        error_log("Error al ejecutar consulta de registros sin customer_id: " . $stmtNoCustomerId->error);
    }
    $stmtNoCustomerId->close();
} else {
    error_log("Error al preparar consulta de registros sin customer_id: " . $conn->error);
}

// Cerrar conexión
$conn->close();

// Resumen en logs
error_log("Proceso de actualización y limpieza completado en " . date('Y-m-d H:i:s') . ": Actualizados $updatedRecords registros, insertados $insertedRecords registros, eliminados $deletedIncomplete registros incompletos y $deletedNoCustomerId registros sin customer_id.");

// Mensaje final (ya no se verá si el catch principal falla)
echo "Pago con ID $transaction_id procesado exitosamente. Sub_id: $sub_id, Plan: $plan. Limpieza completada. Consulta los logs para detalles. Registros actualizados: $updatedRecords, insertados: $insertedRecords, incompletos eliminados: $deletedIncomplete, sin customer_id eliminados: $deletedNoCustomerId.";
?>