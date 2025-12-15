<?php
// Incluir el autoload de Composer
require_once 'vendor/autoload.php';

// Verificar si la clase \Stripe\Stripe existe
if (class_exists('\Stripe\Stripe')) {
    echo "La clase \Stripe\Stripe está disponible.";
} else {
    echo "La clase \Stripe\Stripe NO está disponible.";
}
?>