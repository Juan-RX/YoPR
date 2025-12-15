<?php
require_once 'vendor/autoload.php';
use \Firebase\JWT\JWT;

// Clave secreta para firmar los tokens - DEBE SER UNA CADENA LARGA Y SEGURA
define('JWT_SECRET', 'tu_clave_secreta_muy_larga_y_segura_aqui');

function generateJWT($payload) {
    $issuedAt = time();
    $expirationTime = $issuedAt + 60 * 60 * 24; // 24 horas

    $token = array(
        "iat" => $issuedAt,
        "exp" => $expirationTime,
        "data" => $payload
    );

    return JWT::encode($token, JWT_SECRET, 'HS256');
}

function verifyJWT($token) {
    try {
        $decoded = JWT::decode($token, JWT_SECRET, array('HS256'));
        return $decoded->data;
    } catch (Exception $e) {
        return false;
    }
}

function getBearerToken() {
    $headers = getallheaders();
    if (isset($headers['Authorization'])) {
        if (preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) {
            return $matches[1];
        }
    }
    return null;
}

function requireAuth() {
    $token = getBearerToken();
    if (!$token) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Token no proporcionado']);
        exit;
    }

    $userData = verifyJWT($token);
    if (!$userData) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Token inválido o expirado']);
        exit;
    }

    return $userData;
}
?> 