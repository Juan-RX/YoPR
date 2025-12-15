<?php
session_start();
require_once 'functions.php';

/* =========================
   Helpers de respuesta JSON
   ========================= */
function respond(array $payload, int $code = 200): void {
    // Limpia cualquier salida previa (auto_prepend, notices, BOM, etc.)
    if (ob_get_level()) { ob_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* Opcional: registrar errores en archivo sin mostrarlos */
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/error_log.txt');

try {
    // Sólo POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(['success' => false, 'message' => 'Método no permitido'], 405);
    }

    // Sesión
    if (!isset($_SESSION['usuario_id'])) {
        respond(['success' => false, 'message' => 'No has iniciado sesión'], 401);
    }

    // Datos mínimos
    $accion = $_POST['accion'] ?? null;
    $conversacion_id = isset($_POST['conversacion_id']) ? (int)$_POST['conversacion_id'] : 0;
    if (!$accion || !$conversacion_id) {
        respond(['success' => false, 'message' => 'Datos incompletos'], 400);
    }

    // Validaciones básicas
    $usuario_id   = (int) $_SESSION['usuario_id'];
    $tipo_usuario = $_SESSION['tipo_usuario'] ?? '';
    if (!in_array($tipo_usuario, ['empresa', 'alumno'], true)) {
        respond(['success' => false, 'message' => 'Tipo de usuario no válido'], 403);
    }
    if (!in_array($accion, ['favorito', 'archivar', 'eliminar'], true)) {
        respond(['success' => false, 'message' => 'Acción no válida'], 400);
    }

    // Conexión
    $cn = conectarDB();
    if (!$cn) {
        respond(['success' => false, 'message' => 'Error de conexión a la base de datos'], 500);
    }

    // Resolver id_entidad y checar acceso
    if ($tipo_usuario === 'empresa') {
        $stmt = $cn->prepare("SELECT id FROM empresas WHERE usuario_id = ?");
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $rs = $stmt->get_result();
        if ($rs->num_rows === 0) {
            $stmt->close();
            respond(['success' => false, 'message' => 'Empresa no encontrada'], 403);
        }
        $empresa_id = (int)$rs->fetch_assoc()['id'];
        $stmt->close();

        // Acceso a la conversación (no eliminada)
        $stmt = $cn->prepare("SELECT favorito, archivado FROM conversaciones WHERE id = ? AND empresa_id = ? AND eliminado = 0");
        $stmt->bind_param("ii", $conversacion_id, $empresa_id);
    } else {
        $stmt = $cn->prepare("SELECT id FROM perfil_infob WHERE usuario_id = ?");
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $rs = $stmt->get_result();
        if ($rs->num_rows === 0) {
            $stmt->close();
            respond(['success' => false, 'message' => 'Perfil no encontrado'], 403);
        }
        $perfil_id = (int)$rs->fetch_assoc()['id'];
        $stmt->close();

        $stmt = $cn->prepare("SELECT favorito, archivado FROM conversaciones WHERE id = ? AND perfil_id = ? AND eliminado = 0");
        $stmt->bind_param("ii", $conversacion_id, $perfil_id);
    }

    $stmt->execute();
    $rs = $stmt->get_result();
    if ($rs->num_rows === 0) {
        $stmt->close();
        respond(['success' => false, 'message' => 'No tienes acceso a esta conversación o no existe'], 404);
    }
    $conv = $rs->fetch_assoc();
    $stmt->close();

    /* =========================
       Acciones
       ========================= */
    if ($accion === 'favorito') {
        $nuevo = (int)!((int)$conv['favorito']);
        $stmt = $cn->prepare("UPDATE conversaciones SET favorito = ? WHERE id = ?");
        $stmt->bind_param("ii", $nuevo, $conversacion_id);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) respond(['success' => false, 'message' => 'No se pudo actualizar favorito'], 500);

        respond([
            'success'  => true,
            'favorito' => $nuevo,
            'message'  => $nuevo ? 'Conversación agregada a favoritos' : 'Conversación removida de favoritos'
        ]);
    }

    if ($accion === 'archivar') {
        $nuevo = (int)!((int)$conv['archivado']);
        $stmt = $cn->prepare("UPDATE conversaciones SET archivado = ? WHERE id = ?");
        $stmt->bind_param("ii", $nuevo, $conversacion_id);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) respond(['success' => false, 'message' => 'No se pudo actualizar archivado'], 500);

        respond([
            'success'   => true,
            'archivado' => $nuevo,
            'message'   => $nuevo ? 'Conversación archivada' : 'Conversación desarchivada'
        ]);
    }

    if ($accion === 'eliminar') {
        // Transacción: marcar conversación y mensajes
        $cn->begin_transaction();

        try {
            $stmt = $cn->prepare("UPDATE conversaciones SET eliminado = 1, fecha_eliminacion = NOW() WHERE id = ?");
            $stmt->bind_param("i", $conversacion_id);
            $stmt->execute();
            $af1 = $stmt->affected_rows;
            $stmt->close();

            // Marcar mensajes como eliminados (si existe columna)
            $stmt = $cn->prepare("UPDATE mensajes SET eliminado = 1 WHERE conversacion_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $conversacion_id);
                $stmt->execute();
                $stmt->close();
            }

            if ($af1 < 1) {
                // Nada actualizado -> rollback
                $cn->rollback();
                respond(['success' => false, 'message' => 'No se pudo eliminar la conversación'], 500);
            }

            $cn->commit();
            respond(['success' => true, 'message' => 'Conversación eliminada exitosamente']);
        } catch (Throwable $t) {
            $cn->rollback();
            error_log('TX eliminar falló: ' . $t->getMessage());
            respond(['success' => false, 'message' => 'Error al eliminar la conversación'], 500);
        }
    }

    // Fallback (no debería alcanzarse)
    respond(['success' => false, 'message' => 'Acción no procesada'], 400);

} catch (Throwable $e) {
    error_log("Error en acciones_conversacion.php: " . $e->getMessage());
    respond(['success' => false, 'message' => 'Error interno'], 500);
}
