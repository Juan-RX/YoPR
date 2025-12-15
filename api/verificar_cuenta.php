<?php
// api/verificar_cuenta.php
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once '../functions.php';

function sendJson($data, $code=200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD']==='OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    $body = json_decode(file_get_contents('php://input'), true);
    $token = trim($body['token'] ?? '');
    if ($token === '') {
        sendJson(['success'=>false,'message'=>'Token es requerido'], 400);
    }

    // aquí define processVerification() en functions.php
    $userData = processVerification($token);

    // genera JWT/session para la app
    $jwt = generateJwtForUser($userData['usuario_id']);

    sendJson([
      'success' => true,
      'usuario' => $userData,
      'jwt'     => $jwt
    ]);
} catch (Exception $e) {
    sendJson(['success'=>false,'message'=>$e->getMessage()], 400);
}