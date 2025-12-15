
<?php
// config.php - Configuración y claves (debería estar fuera del directorio público)
require_once 'secrets.php'; // Archivo con las claves

// Inicializar Stripe
require_once 'vendor/autoload.php'; // Asegúrate de instalar la biblioteca de Stripe con Composer
\Stripe\Stripe::setApiKey($stripeSecretKey);

// Definir los planes disponibles
$plans = [
    'basic' => [
        'id' => 'price_1RB0dzH0kpgdEo6UkpaoNKYk',
        'name' => 'Plan Básico',
        'description' => 'Acceso a funciones básicas',
        'price' => '1.00'
    ],
    'premium' => [
        'id' => 'price_1RB0euH0kpgdEo6UNiMovdt2',
        'name' => 'Plan Premium',
        'description' => 'Acceso a todas las funciones con soporte prioritario',
        'price' => '1.00'
    ],
    'business' => [
        'id' => 'price_1RB0fNH0kpgdEo6U0NfatOMh',
        'name' => 'Plan Empresarial',
        'description' => 'Para equipos con funciones avanzadas',
        'price' => '1.00'
    ]
];
?>