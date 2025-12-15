<?php
// db_functions.php - Funciones de base de datos combinadas

// Función para conectar a la base de datos (usando MySQLi con configuración específica)
function conectarDB() {
    $host = "localhost";
    $usuario = "u881824383_skopp";
    $clave = "Slpc2901#$";
    $bd = "u881824383_yopracticandoo";

    try {
        $conexion = new mysqli($host, $usuario, $clave, $bd);
        $conexion->set_charset("utf8mb4");
        $conexion->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

        if ($conexion->connect_error) {
            logError("Error de conexión MySQL: " . $conexion->connect_error);
            return false;
        }

        return $conexion;
    } catch (Exception $e) {
        logError("Excepción en conexión a BD: " . $e->getMessage());
        return false;
    }
}

// Función para verificar si el usuario ha iniciado sesión
function verificarSesion() {
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: index.php");
        exit;
    }
}

// Función para verificar si un usuario está verificado
function usuarioEstaVerificado($usuario_id) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        $query = "SELECT COUNT(*) FROM verificacion_cuenta WHERE usuario_id = ? AND usado = 1";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            logError("Error al preparar usuarioEstaVerificado: " . $conexion->error);
            $conexion->close();
            return false;
        }
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $count = $resultado->fetch_row()[0];

        $stmt->close();
        $conexion->close();
        return $count > 0;
    } catch (Exception $e) {
        logError("Error en usuarioEstaVerificado: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Función para eliminar usuarios no verificados y tokens expirados después de 24 horas
function eliminarUsuariosNoVerificados() {
    $conexion = conectarDB();
    if (!$conexion) {
        logError("Error: No se pudo conectar a la base de datos para eliminar usuarios no verificados.");
        return false;
    }

    try {
        $resultado = true;

        // 1. Eliminar registros de registro_temporal expirados
        $query_temp = "DELETE FROM registro_temporal WHERE fecha_expiracion < NOW()";
        if (!$conexion->query($query_temp)) {
            logError("Error al eliminar registros de registro_temporal: " . $conexion->error);
            $resultado = false;
        } else {
            $affected_rows = $conexion->affected_rows;
            debugLog("Eliminados $affected_rows registros de registro_temporal.");
        }

        // 2. Eliminar usuarios no verificados después de 24 horas
        $query_usuarios = "DELETE FROM registro_usuarios WHERE verificado = 0 AND fecha_registro < DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        if (!$conexion->query($query_usuarios)) {
            logError("Error al eliminar usuarios de registro_usuarios: " . $conexion->error);
            $resultado = false;
        } else {
            $affected_rows = $conexion->affected_rows;
            debugLog("Eliminados $affected_rows usuarios no verificados de registro_usuarios.");
        }

        // 3. Obtener IDs de registros temporales expirados
        $query_temp_ids = "SELECT id FROM registro_temporal WHERE fecha_expiracion < NOW()";
        $result_temp_ids = $conexion->query($query_temp_ids);

        if ($result_temp_ids && $result_temp_ids->num_rows > 0) {
            $temp_ids = [];
            while ($row = $result_temp_ids->fetch_assoc()) {
                $temp_ids[] = $row['id'];
            }

            if (!empty($temp_ids)) {
                // Eliminar tokens de verificación asociados
                $placeholders = str_repeat('?,', count($temp_ids) - 1) . '?';
                $query_delete_tokens = "DELETE FROM verificacion_cuenta WHERE usuario_id IN ($placeholders)";
                $stmt_delete_tokens = $conexion->prepare($query_delete_tokens);
                if ($stmt_delete_tokens) {
                    $stmt_delete_tokens->bind_param(str_repeat('i', count($temp_ids)), ...$temp_ids);
                    $stmt_delete_tokens->execute();
                    $affected_rows = $stmt_delete_tokens->affected_rows;
                    debugLog("Eliminados $affected_rows tokens de verificacion_cuenta asociados.");
                    $stmt_delete_tokens->close();
                } else {
                    logError("Error al preparar eliminación de tokens asociados: " . $conexion->error);
                    $resultado = false;
                }
            }
        }

        // 4. Eliminar tokens de verificación expirados que no tengan usuario temporal asociado
        $query_orphan_tokens = "DELETE vc FROM verificacion_cuenta vc 
                               LEFT JOIN registro_temporal rt ON vc.usuario_id = rt.id 
                               LEFT JOIN registro_usuarios ru ON vc.usuario_id = ru.id 
                               WHERE rt.id IS NULL AND ru.id IS NULL AND vc.fecha_expiracion < NOW()";
        if (!$conexion->query($query_orphan_tokens)) {
            logError("Error al eliminar tokens huérfanos de verificacion_cuenta: " . $conexion->error);
            $resultado = false;
        } else {
            $affected_rows = $conexion->affected_rows;
            debugLog("Eliminados $affected_rows tokens huérfanos de verificacion_cuenta.");
        }

        $conexion->close();
        return $resultado;
    } catch (Exception $e) {
        logError("Error en eliminarUsuariosNoVerificados: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Alias para mantener compatibilidad
function limpiarRegistrosExpirados() {
    return eliminarUsuariosNoVerificados();
}

// Función para verificar favoritos
function checkFavorito($item_id, $tipo) {
    if (!isset($_SESSION['usuario_id'])) {
        return false;
    }

    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        $usuario_id = $_SESSION['usuario_id'];
        $query = "SELECT id FROM favoritos WHERE usuario_id = ? AND tipo = ? AND item_id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            logError("Error al preparar checkFavorito: " . $conexion->error);
            $conexion->close();
            return false;
        }
        $stmt->bind_param("isi", $usuario_id, $tipo, $item_id);
        $stmt->execute();
        $resultado = $stmt->get_result();

        $existe = $resultado->num_rows > 0;
        $stmt->close();
        $conexion->close();
        return $existe;
    } catch (Exception $e) {
        logError("Error en checkFavorito: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Función para guardar suscripción
function guardarSuscripcion($email, $nombreEmpresa, $plan, $metodoPago, $monto, $fechaPago, $sessionId, $paymentIntentId) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        $sql = "INSERT INTO dashboard
                (email_empresa, nombre_empresa, plan_activo, metodo_pago_ultimo, monto_ultimo, fecha_ultimo_pago, stripe_session_id, stripe_payment_intent_id, fecha_actualizacion, estado_pago)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'completado')
                ON DUPLICATE KEY UPDATE
                    nombre_empresa = VALUES(nombre_empresa),
                    plan_activo = VALUES(plan_activo),
                    metodo_pago_ultimo = VALUES(metodo_pago_ultimo),
                    monto_ultimo = VALUES(monto_ultimo),
                    fecha_ultimo_pago = VALUES(fecha_ultimo_pago),
                    stripe_payment_intent_id = VALUES(stripe_payment_intent_id),
                    fecha_actualizacion = NOW(),
                    estado_pago = 'completado'";

        $stmt = $conexion->prepare($sql);
        if (!$stmt) {
            logError("Error al preparar guardarSuscripcion: " . $conexion->error);
            $conexion->close();
            return false;
        }
        $stmt->bind_param("ssssssss", $email, $nombreEmpresa, $plan, $metodoPago, $monto, $fechaPago, $sessionId, $paymentIntentId);

        $resultado = $stmt->execute();
        $stmt->close();
        $conexion->close();
        return $resultado;
    } catch (Exception $e) {
        logError("Error en guardarSuscripcion: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Función para verificar si una sesión de Stripe ya fue procesada
function yaFueProcesado($sessionId) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        $query = "SELECT id FROM dashboard WHERE stripe_session_id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            logError("Error al preparar yaFueProcesado: " . $conexion->error);
            $conexion->close();
            return false;
        }
        $stmt->bind_param("s", $sessionId);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $existe = $resultado->num_rows > 0;
        $stmt->close();
        $conexion->close();
        return $existe;
    } catch (Exception $e) {
        logError("Error en yaFueProcesado: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Función para crear notificaciones
function crearNotificacion($usuario_id, $tipo, $titulo, $mensaje, $enlace = '', $datos_adicionales = '') {
    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        $query = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, datos_adicionales) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            logError("Error al preparar crearNotificacion: " . $conexion->error);
            $conexion->close();
            return false;
        }
        $stmt->bind_param("isssss", $usuario_id, $tipo, $titulo, $mensaje, $enlace, $datos_adicionales);
        $resultado = $stmt->execute();
        $stmt->close();
        $conexion->close();
        return $resultado;
    } catch (Exception $e) {
        logError("Error en crearNotificacion: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Función para insertar token de verificación
function insertarTokenVerificacionCuenta($usuario_id, $token, $fecha_expiracion = null) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        // Eliminar tokens anteriores para este usuario
        $query_delete = "DELETE FROM verificacion_cuenta WHERE usuario_id = ?";
        $stmt_delete = $conexion->prepare($query_delete);
        if ($stmt_delete) {
            $stmt_delete->bind_param("i", $usuario_id);
            $stmt_delete->execute();
            $stmt_delete->close();
        } else {
            logError("Error al preparar eliminación de tokens anteriores: " . $conexion->error);
        }

        // Usar una expiración de 5 minutos si no se proporciona una fecha
        if ($fecha_expiracion === null) {
            $fecha_expiracion = date('Y-m-d H:i:s', strtotime('+5 minutes'));
        }

        // Generar token seguro
        $token_seguro = bin2hex(random_bytes(32));
        $query = "INSERT INTO verificacion_cuenta (usuario_id, token, fecha_expiracion, usado) VALUES (?, ?, ?, 0)";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            logError("Error al preparar insertarTokenVerificacionCuenta: " . $conexion->error);
            $conexion->close();
            return false;
        }
        $stmt->bind_param("iss", $usuario_id, $token_seguro, $fecha_expiracion);
        $resultado = $stmt->execute();
        $stmt->close();
        $conexion->close();
        return $resultado;
    } catch (Exception $e) {
        logError("Error en insertarTokenVerificacionCuenta: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}


// Función para validar token de verificación
function validarTokenVerificacion($email, $token) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        $query = "SELECT rt.id as temp_id, rt.email, vc.usado 
                 FROM registro_temporal rt 
                 INNER JOIN verificacion_cuenta vc ON rt.id = vc.usuario_id 
                 WHERE rt.email = ? AND vc.token = ? 
                 AND vc.fecha_expiracion > NOW()";
        
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            logError("Error al preparar validarTokenVerificacion: " . $conexion->error);
            $conexion->close();
            return false;
        }
        
        $stmt->bind_param("ss", $email, $token);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $token_data = $resultado->fetch_assoc();
        $stmt->close();
        $conexion->close();
        
        if (!$token_data || $token_data['usado'] == 1) {
            return false;
        }
        
        return $token_data;
    } catch (Exception $e) {
        logError("Error en validarTokenVerificacion: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Función para obtener usuario por email
function obtenerUsuarioPorEmail($email) {
    $conexion = conectarDB();
    if (!$conexion) return false;

    try {
        $query = "SELECT * FROM registro_usuarios WHERE email = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            logError("Error al preparar obtenerUsuarioPorEmail: " . $conexion->error);
            $conexion->close();
            return false;
        }
        
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $usuario = $resultado->fetch_assoc();
        $stmt->close();
        $conexion->close();
        
        return $usuario;
    } catch (Exception $e) {
        logError("Error en obtenerUsuarioPorEmail: " . $e->getMessage());
        $conexion->close();
        return false;
    }
}

// Función para registrar errores
function logError($message, $context = []) {
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? ' - Context: ' . json_encode($context) : '';
    error_log("[$timestamp] $message$contextStr");
}

// Función para sanitizar entradas
function sanitizeDbInput($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

// Función para validar campos requeridos
function validateRequired($fields, $data) {
    $errors = [];
    foreach ($fields as $field) {
        if (empty($data[$field])) {
            $errors[] = ucfirst($field) . ' es requerido';
        }
    }
    return $errors;
}

// Función para debug (remover en producción)
function debugLog($message, $data = null) {
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        $timestamp = date('Y-m-d H:i:s');
        $dataStr = $data ? ' - Data: ' . json_encode($data) : '';
        error_log("DEBUG [$timestamp] $message$dataStr");
    }
}
?>