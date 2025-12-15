<?php
// ===================================================================
// secrets.php - CLAVES DE CONFIGURACIÓN
// Este archivo contiene las credenciales sensibles.
// ===================================================================

// --- CLAVES DE STRIPE ---
// CLAVE SECRETA (Live) - Necesaria para que el PDF Processor recupere Customer/Subscription
$stripeSecretKey = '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';

// Secreto del Webhook de Stripe para verificación de firma.
$stripeWebhookSecret = 'whsec_i0uitDwNCMM2zHe0tWx62Yk0kRxQmHDz';

// CLAVE PUBLICABLE (Live) - Opcional, pero incluida por completitud
$stripePublishableKey = 'pk_live_51R76cwH0kpgdEo6UfUYi7RSqtUEdXjmQENykmNIVb9M5wdDpNQQWYoOgnqZKSqb2YbSTLbqKZ0ooy6A2RxVrKMHP00aXXfV7EG';


// --- CREDENCIALES DE BASE DE DATOS ---
$servername = "localhost";
$username = "u881824383_skopp";
$password = "Slpc2901#$";
$dbname = "u881824383_yopracticandoo"; 


// --- CREDENCIALES SMTP (Hostinger) ---
$smtpHost = 'smtp.hostinger.com';
$smtpUsername = 'contacto@yopracticando.com';
$smtpPassword = 'Hermosillo2025#';
$smtpPort = 465; 
$smtpSecure = 'ssl'; 

// --- INFORMACIÓN DE CONTACTO DEL REMITENTE ---
$emailFrom = 'contacto@yopracticando.com';
$nameFrom = 'YoPracticando';

?>