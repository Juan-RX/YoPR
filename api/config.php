<?php
// Iniciar sesión si no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Incluir funciones de base de datos
require_once 'db_functions.php';

// Configuración de Google OAuth
define('GOOGLE_CLIENT_ID', '960743861040-k5clkc09i1632sco2hrsve0ts4cnncpk.apps.googleusercontent.com');

// Configuración de la aplicación
define('APP_URL', 'https://yopracticando.com');
define('APP_ENV', 'production'); // 'development' o 'production'

// Configuración de zona horaria
date_default_timezone_set('America/Mexico_City');

// Configuración de manejo de errores
if (APP_ENV === 'development') {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

// Función helper para respuestas JSON
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

// Función para verificar si el usuario está autenticado (usando JWT)
function verificarAutenticacion() {
    $headers = getallheaders();
    if (!isset($headers['Authorization'])) {
        jsonResponse(['success' => false, 'message' => 'Token no proporcionado'], 401);
    }

    $token = str_replace('Bearer ', '', $headers['Authorization']);
    require_once 'jwt_helper.php';
    $userData = verifyJWT($token);
    
    if (!$userData) {
        jsonResponse(['success' => false, 'message' => 'Token inválido o expirado'], 401);
    }

    return $userData;
}
?> 