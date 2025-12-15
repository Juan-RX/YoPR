<?php
// === LOGS INICIALES (SIN leer php://input aquí) ===
error_log("=== INICIO verificar_codigo.php ===");
error_log("REQUEST_METHOD: " . ($_SERVER['REQUEST_METHOD'] ?? ''));
if (function_exists('getallheaders')) {
    error_log("HEADERS: " . json_encode(getallheaders(), JSON_UNESCAPED_UNICODE));
}
error_log("DEBUG _GET: " . print_r($_GET, true));
error_log("DEBUG _POST: " . print_r($_POST, true));

header('Access-Control-Allow-Origin: *'); // ajustar en prod
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

// HAZ QUE mysqli LANCE EXCEPCIONES
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'db_functions.php'; // Debe definir conectarDB()

// ----------------- Helpers -----------------
function sendJsonResponse($data, $statusCode = 200) {
    error_log("sendJsonResponse($statusCode): " . json_encode($data, JSON_UNESCAPED_UNICODE));
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function sendHtmlResponse($html, $statusCode = 200) {
    error_log("sendHtmlResponse: status $statusCode - contenido enviado.");
    http_response_code($statusCode);
    header('Content-Type: text/html; charset=UTF-8');
    echo $html;
    exit;
}

function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim((string)$input)));
}

function validarCodigoNumerico($codigo) {
    return preg_match('/^\d{6}$/', $codigo) === 1;
}

function safe_str($val, $default = '') {
    $val = isset($val) ? (string)$val : '';
    $val = trim($val);
    return ($val !== '') ? $val : $default;
}

function verifyGoogleIdToken($idToken, $expectedClientId = null) {
    try {
        error_log("verifyGoogleIdToken len=" . strlen($idToken));
        if (empty($idToken)) return false;
        $url = "https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($idToken);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            error_log("Google tokeninfo curl error: " . $err);
            return false;
        }
        $data = json_decode($resp, true);
        if (!$data || !isset($data['email'])) {
            error_log("Google tokeninfo sin email o inválido");
            return false;
        }
        if ($expectedClientId && isset($data['aud']) && $data['aud'] !== $expectedClientId) {
            error_log("Google token aud mismatch: expected {$expectedClientId} got " . $data['aud']);
            return false;
        }
        if (isset($data['exp']) && time() > intval($data['exp'])) {
            error_log("Google token expirado");
            return false;
        }
        error_log("Google token verificado OK para " . $data['email']);
        return $data;
    } catch (Throwable $e) {
        error_log("verifyGoogleIdToken exception: " . $e->getMessage());
        return false;
    }
}

// ----------------- Main -----------------
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(200);
        exit();
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $isGet = ($method === 'GET');

    $email = '';
    $codigo6 = '';
    $tokenLargo = '';
    $googleToken = '';
    $googleId = '';

    if ($isGet) {
        $email       = sanitizeInput($_GET['email'] ?? '');
        $codigo6     = sanitizeInput($_GET['codigo'] ?? '');        // 6 dígitos (si viene)
        $tokenLargo  = sanitizeInput($_GET['token'] ?? '');         // token largo (magic link)
        $googleToken = sanitizeInput($_GET['googleToken'] ?? $_GET['id_token'] ?? $_GET['credential'] ?? '');
        $googleId    = sanitizeInput($_GET['googleId'] ?? $_GET['google_id'] ?? '');
    } else {
        $raw = file_get_contents('php://input');
        error_log("DEBUG RAW_BODY: " . $raw);
        $input = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($input)) {
            $input = $_POST ?: [];
        }
        error_log("DEBUG parsed input: " . json_encode($input, JSON_UNESCAPED_UNICODE));
        $email       = sanitizeInput($input['email'] ?? '');
        $codigo6     = sanitizeInput($input['codigo'] ?? '');
        $tokenLargo  = sanitizeInput($input['token'] ?? '');
        $googleToken = sanitizeInput($input['googleToken'] ?? $input['id_token'] ?? $input['credential'] ?? '');
        $googleId    = sanitizeInput($input['googleId'] ?? $input['google_id'] ?? '');
    }

    error_log("FINAL params => email=$email | codigo6=$codigo6 | tokenLargo=$tokenLargo | googleTokenLen=" . strlen($googleToken) . " | googleId=$googleId");

    // ¿Es flujo Google?
    $isGoogleFlow = !empty($googleToken) || !empty($googleId);

    // -------- Validaciones de entrada --------
    if ($isGoogleFlow) {
        if (empty($email) && !empty($googleToken)) {
            $payload = verifyGoogleIdToken($googleToken);
            if ($payload && isset($payload['email'])) {
                $email = sanitizeInput($payload['email']);
            }
        }
        if (empty($email)) {
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Email requerido para verificación por Google.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'Email requerido para verificación por Google'], 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Formato de email inválido.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'Formato de email inválido'], 400);
        }
    } else {
        if (empty($email)) {
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Falta el email.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'Falta el email'], 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Formato de email inválido.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'Formato de email inválido'], 400);
        }
        if (empty($tokenLargo)) {
            if (empty($codigo6)) {
                if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Falta el código de verificación.</p></body></html>", 400);
                sendJsonResponse(['success' => false, 'message' => 'Email y código son obligatorios'], 400);
            }
            if (!validarCodigoNumerico($codigo6)) {
                if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>El código debe ser de 6 dígitos numéricos.</p></body></html>", 400);
                sendJsonResponse(['success' => false, 'message' => 'El código debe ser de 6 dígitos numéricos'], 400);
            }
        }
    }

    // -------- Conectar DB --------
    $cn = conectarDB();
    if (!$cn) {
        if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Error de conexión a la base de datos.</p></body></html>", 500);
        sendJsonResponse(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }
    $cn->set_charset("utf8mb4");

    // -------- Validación Google (si aplica) --------
    $googlePayload = null;
    if ($isGoogleFlow && !empty($googleToken)) {
        $googlePayload = verifyGoogleIdToken($googleToken);
        if (!$googlePayload) {
            $cn->close();
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Token de Google inválido.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'Token de Google inválido'], 400);
        }
        if (!empty($googleId) && isset($googlePayload['sub']) && $googlePayload['sub'] !== $googleId) {
            $cn->close();
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>Token de Google no corresponde al usuario.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'Token de Google no corresponde al usuario'], 400);
        }
        if (empty($googleId) && isset($googlePayload['sub'])) {
            $googleId = sanitizeInput($googlePayload['sub']);
        }
    }

    // -------- Cargar registro_temporal correcto --------
    $temp_user = null;
    $temp_id   = null;

    if (!$isGoogleFlow && !empty($tokenLargo)) {
        $sqlTok = "SELECT usuario_id FROM verificacion_cuenta WHERE token = ? AND usado = 0 AND fecha_expiracion > NOW() LIMIT 1";
        $stTok = $cn->prepare($sqlTok);
        $stTok->bind_param("s", $tokenLargo);
        $stTok->execute();
        $resTok = $stTok->get_result();
        $rowTok = $resTok->fetch_assoc();
        $stTok->close();

        if (!$rowTok) {
            $cn->close();
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>El enlace de verificación es inválido o expiró.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'Token de verificación inválido o expirado'], 400);
        }

        $temp_id = (int)$rowTok['usuario_id'];
        $sqlTmp = "SELECT id, email, nombre, tipo_usuario, nombre_empresa, password, telefono, codigo_pais, google_id
                   FROM registro_temporal
                   WHERE id = ? AND fecha_expiracion > NOW()
                   LIMIT 1";
        $stTmp = $cn->prepare($sqlTmp);
        $stTmp->bind_param("i", $temp_id);
        $stTmp->execute();
        $resTmp = $stTmp->get_result();
        $temp_user = $resTmp->fetch_assoc();
        $stTmp->close();

        if (!$temp_user || strcasecmp($temp_user['email'], $email) !== 0) {
            if ($temp_user && empty($email)) {
                $email = $temp_user['email'];
            } else if ($temp_user && strcasecmp($temp_user['email'], $email) !== 0) {
                $cn->close();
                sendJsonResponse(['success' => false, 'message' => 'El enlace no corresponde a este email'], 400);
            } else {
                $cn->close();
                sendJsonResponse(['success' => false, 'message' => 'Registro temporal no válido o expirado'], 400);
            }
        }
    } else {
        if (!$isGoogleFlow && !empty($codigo6)) {
            $sqlTmp = "SELECT id, email, nombre, tipo_usuario, nombre_empresa, password, telefono, codigo_pais, google_id
                       FROM registro_temporal
                       WHERE email = ? AND token_verificacion = ? AND fecha_expiracion > NOW()
                       LIMIT 1";
            $stTmp = $cn->prepare($sqlTmp);
            $stTmp->bind_param("ss", $email, $codigo6);
            $stTmp->execute();
            $resTmp = $stTmp->get_result();
            $temp_user = $resTmp->fetch_assoc();
            $stTmp->close();
        }

        if (!$temp_user) {
            $qry = "SELECT id, email, nombre, tipo_usuario, nombre_empresa, password, telefono, codigo_pais, google_id
                    FROM registro_temporal
                    WHERE (email = ? ";
            if (!empty($googleId)) $qry .= " OR google_id = ? ";
            $qry .= ") AND fecha_expiracion > NOW()
                      ORDER BY fecha_expiracion DESC
                      LIMIT 1";
            $st = $cn->prepare($qry);
            if (!empty($googleId)) {
                $st->bind_param("ss", $email, $googleId);
            } else {
                $st->bind_param("s", $email);
            }
            $st->execute();
            $res = $st->get_result();
            $temp_user = $res->fetch_assoc();
            $st->close();
        }

        if (!$temp_user) {
            $st2 = $cn->prepare("SELECT id, nombre, tipo_usuario, nombre_empresa FROM registro_usuarios WHERE email = ? LIMIT 1");
            $st2->bind_param("s", $email);
            $st2->execute();
            $res2 = $st2->get_result();
            $existing_user = $res2->fetch_assoc();
            $st2->close();
            if ($existing_user) {
                $cn->close();
                if ($isGet) {
                    sendHtmlResponse("<html><body><h1>Ya verificado</h1><p>Tu cuenta ya está registrada y verificada.</p></body></html>", 200);
                }
                sendJsonResponse(['success' => true, 'message' => 'Usuario ya existe y está registrado', 'usuario' => [
                    'id' => $existing_user['id'],
                    'email' => $email,
                    'nombre_usuario' => $existing_user['nombre'],
                    'tipo_usuario'   => $existing_user['tipo_usuario'],
                    'nombre_empresa' => $existing_user['nombre_empresa'],
                    'fecha_verificacion' => date('Y-m-d H:i:s')
                ]]);
            }

            $cn->close();
            if ($isGet) sendHtmlResponse("<html><body><h1>Error</h1><p>No se encontró registro temporal válido o el token/código expiró.</p></body></html>", 400);
            sendJsonResponse(['success' => false, 'message' => 'No se encontró registro temporal o el token/código es inválido/expirado'], 400);
        }

        $temp_id = (int)$temp_user['id'];
    }

    // -------- Normaliza/fusiona datos --------
    $g_email = $googlePayload['email'] ?? null;
    $g_name  = $googlePayload['name']  ?? ($googlePayload['given_name'] ?? null);

    $tp_password       = safe_str($temp_user['password']);
    $tp_codigo_pais    = safe_str($temp_user['codigo_pais'], '+52');
    $tp_telefono       = safe_str($temp_user['telefono']);
    $tp_nombre_usuario = safe_str($temp_user['nombre'], safe_str($g_name));
    $tp_tipo_usuario   = safe_str($temp_user['tipo_usuario'], 'alumno');
    $tp_nombre_empresa = safe_str($temp_user['nombre_empresa']);

    $tp_google_id = null;
    if ($isGoogleFlow) {
        if (!empty($googlePayload['sub']))      $tp_google_id = sanitizeInput($googlePayload['sub']);
        elseif (!empty($googleId))              $tp_google_id = sanitizeInput($googleId);
        if ($tp_google_id === '') $tp_google_id = null;
    }

    // -------- Crear/actualizar registro_usuarios --------
    $usuario_final_id = null;
    $userRow = null;

    $st = $cn->prepare("SELECT id FROM registro_usuarios WHERE email = ? LIMIT 1");
    $st->bind_param("s", $email);
    $st->execute();
    $res = $st->get_result();
    $userRow = $res->fetch_assoc();
    $st->close();

    if (!$userRow && $tp_google_id) {
        $stg = $cn->prepare("SELECT id FROM registro_usuarios WHERE google_id = ? LIMIT 1");
        $stg->bind_param("s", $tp_google_id);
        $stg->execute();
        $resg = $stg->get_result();
        $userRow = $resg->fetch_assoc();
        $stg->close();
    }

    if ($userRow) {
        $usuario_final_id = (int)$userRow['id'];
        $sqlUp = "UPDATE registro_usuarios
                  SET password = ?, codigo_pais = ?, telefono = ?, nombre = ?, tipo_usuario = ?, nombre_empresa = ?, verificado = 1, fecha_verificacion = NOW(), google_id = ?
                  WHERE id = ?";
        $up = $cn->prepare($sqlUp);
        $up->bind_param(
            "sssssssi",
            $tp_password,
            $tp_codigo_pais,
            $tp_telefono,
            $tp_nombre_usuario,
            $tp_tipo_usuario,
            $tp_nombre_empresa,
            $tp_google_id,
            $usuario_final_id
        );
        $up->execute();
        $up->close();
    } else {
        try {
            $sqlIns = "INSERT INTO registro_usuarios
                       (email, password, codigo_pais, telefono, nombre, tipo_usuario, nombre_empresa, verificado, google_id, fecha_verificacion)
                       VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())";
            $ins = $cn->prepare($sqlIns);
            $ins->bind_param(
                "ssssssss",
                $email,
                $tp_password,
                $tp_codigo_pais,
                $tp_telefono,
                $tp_nombre_usuario,
                $tp_tipo_usuario,
                $tp_nombre_empresa,
                $tp_google_id
            );
            $ins->execute();
            $usuario_final_id = $cn->insert_id;
            $ins->close();
        } catch (mysqli_sql_exception $ex) {
            if ($tp_google_id && $ex->getCode() == 1062) {
                $stg = $cn->prepare("SELECT id FROM registro_usuarios WHERE google_id = ? LIMIT 1");
                $stg->bind_param("s", $tp_google_id);
                $stg->execute();
                $resg = $stg->get_result();
                $rowg = $resg->fetch_assoc();
                $stg->close();
                if ($rowg) {
                    $usuario_final_id = (int)$rowg['id'];
                    $sqlUp2 = "UPDATE registro_usuarios
                               SET email = ?, password = ?, codigo_pais = ?, telefono = ?, nombre = ?, tipo_usuario = ?, nombre_empresa = ?, verificado = 1, fecha_verificacion = NOW()
                               WHERE id = ?";
                    $up2 = $cn->prepare($sqlUp2);
                    $up2->bind_param(
                        "sssssssi",
                        $email,
                        $tp_password,
                        $tp_codigo_pais,
                        $tp_telefono,
                        $tp_nombre_usuario,
                        $tp_tipo_usuario,
                        $tp_nombre_empresa,
                        $usuario_final_id
                    );
                    $up2->execute();
                    $up2->close();
                } else {
                    throw $ex;
                }
            } else {
                throw $ex;
            }
        }
    }

    // -------- Marcar tokens usados / limpiar temporales --------
    if (!empty($tokenLargo)) {
        try {
            $stv = $cn->prepare("UPDATE verificacion_cuenta SET usado = 1, fecha_verificacion = NOW() WHERE token = ?");
            if ($stv) {
                $stv->bind_param("s", $tokenLargo);
                $stv->execute();
                $stv->close();
            }
        } catch (Throwable $e) {
            error_log("WARN: marcar token largo usado: " . $e->getMessage());
        }
    } else {
        try {
            if (!empty($temp_id)) {
                $stv2 = $cn->prepare("UPDATE verificacion_cuenta SET usado = 1, fecha_verificacion = NOW() WHERE usuario_id = ?");
                if ($stv2) {
                    $stv2->bind_param("i", $temp_id);
                    $stv2->execute();
                    $stv2->close();
                }
            }
        } catch (Throwable $e) {
            error_log("WARN: marcar tokens por usuario_id: " . $e->getMessage());
        }
    }

    try {
        if (!empty($temp_id)) {
            $std = $cn->prepare("DELETE FROM registro_temporal WHERE id = ?");
            if ($std) {
                $std->bind_param("i", $temp_id);
                $std->execute();
                $std->close();
            }
        } else {
            $std2 = $cn->prepare("DELETE FROM registro_temporal WHERE email = ?");
            if ($std2) {
                $std2->bind_param("s", $email);
                $std2->execute();
                $std2->close();
            }
        }
    } catch (Throwable $e) {
        error_log("WARN: delete registro_temporal: " . $e->getMessage());
    }

    $cn->close();

    // -------- HTML Simple con 2 botones (sin redirecciones automáticas) --------
    if ($isGet) {
        $packageAndroid = 'com.yopracticando';
        $playStoreUrl   = 'https://play.google.com/store/apps/details?id=' . $packageAndroid . '&pcampaignid=web_share';

        // Enlace scheme que tu APK maneja (sin intent:// para evitar redirecciones raras)
        $dlParams = [
            'action'       => 'verify',
            'verified'     => '1',
            'userId'       => (string)$usuario_final_id,
            'email'        => $email,
            'tipoUsuario'  => $tp_tipo_usuario,
            'ts'           => (string)time(),
            'source'       => 'email'
        ];
        $query     = http_build_query($dlParams);
        $schemeUrl = "yopracticando://verify?{$query}";

        error_log("UA: " . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        error_log("DeepLink scheme (solo botón): {$schemeUrl}");
        error_log("PlayStore URL: {$playStoreUrl}");

        $emailEsc = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $schemeEsc = htmlspecialchars($schemeUrl, ENT_QUOTES, 'UTF-8');
        $playEsc   = htmlspecialchars($playStoreUrl, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>Verificación completa</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background:#f9fafb; color:#111827; margin:0; padding:0; }
    .wrap { max-width: 640px; margin: 72px auto; background:#fff; border-radius:16px; padding:28px; box-shadow: 0 12px 30px rgba(0,0,0,.08); text-align:center; }
    h1 { color:#16A34A; margin:8px 0 12px; font-size: 26px; }
    p { color:#374151; line-height:1.5; margin:8px 0; }
    .buttons { display:flex; gap:12px; justify-content:center; flex-wrap:wrap; margin-top:18px; }
    .btn { display:inline-block; padding:12px 20px; border-radius:10px; text-decoration:none; font-weight:700; transition:all .2s ease-in-out; min-width:200px; }
    .btn-primary { background:#16A34A; color:#fff; }
    .btn-primary:hover { background:#15803d; }
    .btn-outline { border:2px solid #16A34A; color:#16A34A; background:#fff; }
    .btn-outline:hover { background:#ecfdf5; }
    .muted { color:#6B7280; font-size:13px; margin-top:14px; }
    code { background:#f3f4f6; padding:2px 6px; border-radius:6px; }
  </style>
</head>
<body>
  <div class="wrap">
    <svg width="56" height="56" viewBox="0 0 24 24" fill="none" style="margin-bottom:8px">
      <path d="M12 22C17.523 22 22 17.523 22 12 22 6.478 17.523 2 12 2 6.477 2 2 6.478 2 12 2 17.523 6.477 22 12 22Z" fill="#DCFCE7"/>
      <path d="M10.2426 13.4142L8.12132 11.2929L6.70711 12.7071L10.2426 16.2426L17.3137 9.17157L15.8995 7.75736L10.2426 13.4142Z" fill="#16A34A"/>
    </svg>

    <h1>Verificación completa</h1>
    <p>Tu cuenta <strong>{$emailEsc}</strong> ha sido verificada.</p>
    <p>Elige una opción:</p>

    <div class="buttons">
      <!-- Botón que reabre el APK ya instalado -->
      <a class="btn btn-primary" href="{$schemeEsc}">Abrir en la app</a>

      <!-- Botón para Play Store -->
      <a class="btn btn-outline" href="{$playEsc}" target="_blank" rel="noopener">Abrir Google Play</a>
    </div>

    <p class="muted">Si no se abre la app, verifica que la tengas instalada y que acepte el esquema <code>yopracticando://</code>.</p>
  </div>
</body>
</html>
HTML;

        sendHtmlResponse($html, 200);
    } else {
        $usuarioResp = [
            'id' => $usuario_final_id,
            'email' => $email,
            'nombre_usuario' => $tp_nombre_usuario,
            'tipo_usuario' => $tp_tipo_usuario,
            'nombre_empresa' => $tp_nombre_empresa,
            'fecha_verificacion' => date('Y-m-d H:i:s'),
            'status' => 'verificado'
        ];
        sendJsonResponse(['success' => true, 'message' => 'Usuario verificado exitosamente', 'usuario' => $usuarioResp], 200);
    }

} catch (Throwable $e) {
    error_log("EXCEPCION en verificar_codigo.php: " . $e->getMessage() . " en línea " . $e->getLine());
    sendJsonResponse(['success' => false, 'message' => 'Error interno del servidor: ' . $e->getMessage()], 500);
}
