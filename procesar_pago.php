<?php
// Desactivar la salida de errores en la respuesta
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

// Registrar errores en un archivo de log
ini_set('log_errors', 1);
ini_set('error_log', 'php_errors.log');

// Configurar el encabezado para devolver siempre JSON
header('Content-Type: application/json');

// Función para devolver una respuesta JSON
function sendResponse($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Función para sanitizar y validar el nombre
function sanitizeAndValidateName($name) {
    $name = trim($name);
    $name = filter_var($name, FILTER_SANITIZE_STRING, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH);
    $nameRegex = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{2,50}$/';
    if (!preg_match($nameRegex, $name)) {
        throw new Exception('Nombre inválido. Solo se permiten letras, espacios y acentos (2-50 caracteres).');
    }
    return $name;
}

// Función para sanitizar y validar el correo electrónico
function sanitizeAndValidateEmail($email) {
    $email = trim($email);
    $email = filter_var($email, FILTER_SANITIZE_EMAIL);
    if (strlen($email) > 100) {
        throw new Exception('El correo electrónico no puede exceder los 100 caracteres.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Correo electrónico inválido.');
    }
    return $email;
}

// Función para sanitizar la nota de venta (opcional)
function sanitizeSaleNote($saleNote) {
    $saleNote = trim($saleNote);
    $saleNote = filter_var($saleNote, FILTER_SANITIZE_STRING, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH);
    return $saleNote;
}

// Depuración: Verificar que los archivos necesarios se puedan incluir
try {
    if (!file_exists('secrets.php')) {
        throw new Exception('El archivo secrets.php no existe.');
    }
    
    // Determinar la ruta correcta para autoload.php
    $autoloadPath = __DIR__ . '/vendor/autoload.php';
    if (!file_exists($autoloadPath)) {
        throw new Exception('El archivo vendor/autoload.php no existe en ' . $autoloadPath . '. Asegúrate de haber instalado las dependencias con Composer (ejecuta: composer require stripe/stripe-php).');
    }

    // Verificar permisos del archivo
    if (!is_readable($autoloadPath)) {
        throw new Exception('El archivo vendor/autoload.php no es legible. Verifica los permisos del archivo.');
    }

    // Incluir los archivos
    require_once 'secrets.php';
    require_once $autoloadPath;

    // Depuración: Verificar que la clase Stripe exista después de incluir autoload.php
    if (!class_exists('\Stripe\Stripe')) {
        throw new Exception('La clase \Stripe\Stripe no está disponible después de incluir vendor/autoload.php. Verifica la instalación de la librería de Stripe.');
    }
} catch (Exception $e) {
    error_log('Error al incluir archivos: ' . $e->getMessage());
    sendResponse(['error' => 'Error del servidor: ' . $e->getMessage()], 500);
}

// Validar y sanitizar los datos recibidos
try {
    $name = isset($_POST['name']) ? sanitizeAndValidateName($_POST['name']) : null;
    $email = isset($_POST['email']) ? sanitizeAndValidateEmail($_POST['email']) : null;
    $saleNote = isset($_POST['saleNote']) ? sanitizeSaleNote($_POST['saleNote']) : '';

    if (!$name || !$email) {
        throw new Exception('Nombre y correo electrónico son obligatorios.');
    }
} catch (Exception $e) {
    error_log('Error al validar datos: ' . $e->getMessage());
    sendResponse(['error' => $e->getMessage()], 400);
}

// Stripe - Crear sesión de Checkout
if (isset($_POST['method']) && $_POST['method'] === 'stripe') {
    try {
        // Verificar que la clave secreta esté configurada
        if (empty($stripeSecretKey)) {
            throw new Exception('Clave secreta de Stripe no configurada');
        }

        // Configurar la clave secreta de Stripe
        \Stripe\Stripe::setApiKey($stripeSecretKey);

        // Depuración: Verificar que la clase Checkout\Session exista
        if (!class_exists('\Stripe\Checkout\Session')) {
            throw new Exception('La clase \Stripe\Checkout\Session no está disponible. Asegúrate de que la librería de Stripe esté instalada correctamente.');
        }

        // Obtener el plan seleccionado (si se proporciona)
        $planType = isset($_POST['plan']) ? $_POST['plan'] : 'Basico';
        
        // Configurar el ID del precio según el plan seleccionado
        $priceId = 'price_1RB0dzH0kpgdEo6UkpaoNKYk'; // Plan Básico por defecto
        $planName = 'Básico';
        
        if ($planType === 'Profesional') {
            $priceId = 'price_1RB0euH0kpgdEo6UNiMovdt2';
            $planName = 'Profesional';
        } elseif ($planType === 'Empresarial') {
            $priceId = 'price_1RB0fNH0kpgdEo6U0NfatOMh';
            $planName = 'Empresarial';
        }
        
        // Crear la sesión de Checkout
        $session = \Stripe\Checkout\Session::create([
            'payment_method_types' => ['card', 'link'],
            'line_items' => [['price' => $priceId, 'quantity' => 1]],
            'mode' => 'subscription',
            'success_url' => 'https://yopracticando.com/success.php?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => 'https://yopracticando.com/cancel.php',
            'customer_email' => $email, // Enviar el correo del cliente a Stripe
            'metadata' => [
                'company_email' => $email,
                'company_name' => $name,
                'plan_name' => $planName
            ]
        ]);

        sendResponse(['sessionId' => $session->id]);
    } catch (\Stripe\Exception\ApiErrorException $e) {
        // Errores específicos de Stripe
        error_log('Error de Stripe: ' . $e->getMessage());
        sendResponse(['error' => 'Error de Stripe: ' . $e->getMessage()], 500);
    } catch (Exception $e) {
        // Otros errores
        error_log('Error en Stripe: ' . $e->getMessage());
        sendResponse(['error' => 'Error del servidor: ' . $e->getMessage()], 500);
    }
}

// Si no se especifica un método válido
sendResponse(['error' => 'Método no especificado'], 400);
?>