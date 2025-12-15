<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
include("../functions.php");

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Validar parámetros requeridos
    if (!isset($_GET['conversacion_id']) || !isset($_GET['usuario_id']) || !isset($_GET['tipo_usuario'])) {
        throw new Exception("Faltan parámetros: conversacion_id, usuario_id, tipo_usuario");
    }

    $conversacion_id = intval($_GET['conversacion_id']);
    $usuario_id = intval($_GET['usuario_id']);
    $tipo_usuario = $_GET['tipo_usuario'];
    $limite = isset($_GET['limite']) ? intval($_GET['limite']) : 50;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    $ultimo_mensaje_id = isset($_GET['ultimo_mensaje_id']) ? intval($_GET['ultimo_mensaje_id']) : 0;

    if (!in_array($tipo_usuario, ['empresa', 'alumno'])) {
        throw new Exception("tipo_usuario debe ser 'empresa' o 'alumno'");
    }

    $id_entidad = obtenerIdEntidad($conexion, $usuario_id, $tipo_usuario);
    if ($id_entidad === 0) {
        throw new Exception("Usuario no encontrado");
    }

    // Verificar acceso a la conversación
    $campo_verificacion = ($tipo_usuario === 'empresa') ? 'empresa_id' : 'perfil_id';
    $query_verificacion = "SELECT c.*, p.nombre, p.apellido, e.nombre_empresa, v.titulo 
                           FROM conversaciones c 
                           LEFT JOIN perfil_infob p ON c.perfil_id = p.id 
                           LEFT JOIN empresas e ON c.empresa_id = e.id 
                           LEFT JOIN postulaciones po ON c.postulacion_id = po.id 
                           LEFT JOIN vacantes v ON po.vacante_id = v.id 
                           WHERE c.id = ? AND c.$campo_verificacion = ? AND c.eliminado = 0";

    $stmt = $conexion->prepare($query_verificacion);
    $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception("No tienes acceso a esta conversación");
    }

    $conversacion_info = $result->fetch_assoc();
    $stmt->close();

    // Marcar mensajes como leídos
    $remitente_tipo = ($tipo_usuario === 'empresa') ? 'alumno' : 'empresa';
    $query_marcar = "UPDATE mensajes SET leido = 1 
                     WHERE conversacion_id = ? AND remitente_tipo = ? AND leido = 0";
    $stmt_marcar = $conexion->prepare($query_marcar);
    $stmt_marcar->bind_param("is", $conversacion_id, $remitente_tipo);
    $stmt_marcar->execute();
    $stmt_marcar->close();

    // Obtener mensajes
    $where_conditions = ["conversacion_id = ?"];
    $params = [$conversacion_id];
    $param_types = "i";

    if ($ultimo_mensaje_id > 0) {
        $where_conditions[] = "id > ?";
        $params[] = $ultimo_mensaje_id;
        $param_types .= "i";
    }

    $sql = "SELECT id, remitente_tipo, remitente_id, mensaje, fecha_envio, leido 
            FROM mensajes 
            WHERE " . implode(' AND ', $where_conditions) . " 
            ORDER BY fecha_envio DESC 
            LIMIT ? OFFSET ?";

    $params[] = $limite;
    $params[] = $offset;
    $param_types .= "ii";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param($param_types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $mensajes = [];
    while ($row = $result->fetch_assoc()) {
        $es_enviado = false;
        if ($tipo_usuario === 'empresa' && $row['remitente_tipo'] === 'empresa') {
            $es_enviado = true;
        } elseif ($tipo_usuario === 'alumno' && $row['remitente_tipo'] === 'alumno') {
            $es_enviado = true;
        }
        
        $mensajes[] = [
            'id' => (int)$row['id'],
            'texto' => $row['mensaje'],
            'fecha_envio' => $row['fecha_envio'],
            'fecha_formateada' => formatearFechaMensaje($row['fecha_envio']),
            'es_enviado' => $es_enviado,
            'leido' => (bool)$row['leido'],
            'remitente_tipo' => $row['remitente_tipo'],
            'remitente_id' => (int)$row['remitente_id']
        ];
    }

    $mensajes = array_reverse($mensajes);
    $stmt->close();

    // Información del contacto
    $info_contacto = [];
    if ($tipo_usuario === 'empresa') {
        $info_contacto = [
            'nombre' => $conversacion_info['nombre'] . ' ' . $conversacion_info['apellido'],
            'iniciales' => strtoupper(substr($conversacion_info['nombre'], 0, 1) . substr($conversacion_info['apellido'], 0, 1)),
            'id' => (int)$conversacion_info['perfil_id']
        ];
    } else {
        $info_contacto = [
            'nombre' => $conversacion_info['nombre_empresa'],
            'iniciales' => strtoupper(substr($conversacion_info['nombre_empresa'], 0, 2)),
            'id' => (int)$conversacion_info['empresa_id']
        ];
    }

    echo json_encode([
        "success" => true,
        "mensajes" => $mensajes,
        "conversacion" => [
            'id' => (int)$conversacion_id,
            'titulo_vacante' => $conversacion_info['titulo'],
            'contacto' => $info_contacto,
            'favorito' => (bool)$conversacion_info['favorito'],
            'archivado' => (bool)$conversacion_info['archivado']
        ],
        "total_mensajes" => count($mensajes),
        "hay_mas" => count($mensajes) === $limite
    ]);

    $conexion->close();
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}

function obtenerIdEntidad($conn, $usuario_id, $tipo_usuario) {
    $id_entidad = 0;
    if ($tipo_usuario === 'empresa') {
        $query = "SELECT id FROM empresas WHERE usuario_id = ?";
    } else {
        $query = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
    }
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $id_entidad = $result->fetch_assoc()['id'];
    }
    $stmt->close();
    
    return $id_entidad;
}

function formatearFechaMensaje($fecha) {
    $timestamp = strtotime($fecha);
    $hoy = date('Y-m-d');
    $fecha_mensaje = date('Y-m-d', $timestamp);
    
    if ($fecha_mensaje === $hoy) {
        return date('H:i', $timestamp);
    } else if (date('Y-m-d', strtotime('-1 day')) === $fecha_mensaje) {
        return 'Ayer ' . date('H:i', $timestamp);
    } else {
        $diff = (new DateTime())->diff(new DateTime($fecha));
        if ($diff->days < 7) {
            $dias = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
            return $dias[date('w', $timestamp)] . ' ' . date('H:i', $timestamp);
        } else {
            return date('d/m/Y H:i', $timestamp);
        }
    }
}
?>