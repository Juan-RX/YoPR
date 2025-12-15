<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
include("../functions.php"); // Ajusta la ruta si es diferente

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Validar parámetros requeridos
    if (!isset($_GET['usuario_id']) || !isset($_GET['tipo_usuario'])) {
        throw new Exception("Faltan parámetros: usuario_id, tipo_usuario");
    }

    $usuario_id = intval($_GET['usuario_id']);
    $tipo_usuario = $_GET['tipo_usuario'];
    $filtro = $_GET['filtro'] ?? 'todos';
    $busqueda = $_GET['busqueda'] ?? '';

    if (!in_array($tipo_usuario, ['empresa', 'alumno'])) {
        throw new Exception("tipo_usuario debe ser 'empresa' o 'alumno'");
    }

    // Obtener ID de entidad (empresa o perfil)
    $id_entidad = obtenerIdEntidad($conexion, $usuario_id, $tipo_usuario);
    if ($id_entidad === 0) {
        throw new Exception("Usuario no encontrado");
    }

    // Construir query con filtros
    $where_conditions = ["c.eliminado = 0"];
    $params = [$id_entidad];
    $param_types = "i";

    // Aplicar filtros
    switch ($filtro) {
        case 'favoritos':
            $where_conditions[] = "c.favorito = 1";
            break;
        case 'archivados':
            $where_conditions[] = "c.archivado = 1";
            break;
        case 'no_leidos':
            if ($tipo_usuario === 'empresa') {
                $where_conditions[] = "(SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id = c.id AND m.leido = 0 AND m.remitente_tipo = 'alumno') > 0";
            } else {
                $where_conditions[] = "(SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id = c.id AND m.leido = 0 AND m.remitente_tipo = 'empresa') > 0";
            }
            break;
    }

    // Aplicar búsqueda
    if (!empty($busqueda)) {
        if ($tipo_usuario === 'empresa') {
            $where_conditions[] = "(LOWER(CONCAT(p.nombre, ' ', p.apellido)) LIKE LOWER(?) OR LOWER(v.titulo) LIKE LOWER(?))";
            $params[] = "%$busqueda%";
            $params[] = "%$busqueda%";
            $param_types .= "ss";
        } else {
            $where_conditions[] = "(LOWER(e.nombre_empresa) LIKE LOWER(?) OR LOWER(v.titulo) LIKE LOWER(?))";
            $params[] = "%$busqueda%";
            $params[] = "%$busqueda%";
            $param_types .= "ss";
        }
    }

    // Query principal
    if ($tipo_usuario === 'empresa') {
        $sql = "SELECT 
                    c.id, c.perfil_id, c.ultimo_mensaje, c.archivado, c.favorito,
                    p.nombre, p.apellido, v.titulo,
                    (SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id = c.id AND m.leido = 0 AND m.remitente_tipo = 'alumno') as no_leidos,
                    (SELECT m.mensaje FROM mensajes m WHERE m.conversacion_id = c.id ORDER BY m.fecha_envio DESC LIMIT 1) as ultimo_mensaje_texto,
                    (SELECT m.fecha_envio FROM mensajes m WHERE m.conversacion_id = c.id ORDER BY m.fecha_envio DESC LIMIT 1) as ultimo_mensaje_fecha
                FROM conversaciones c 
                INNER JOIN perfil_infob p ON c.perfil_id = p.id 
                INNER JOIN postulaciones po ON c.postulacion_id = po.id 
                INNER JOIN vacantes v ON po.vacante_id = v.id 
                WHERE c.empresa_id = ? AND " . implode(' AND ', $where_conditions) . "
                ORDER BY c.favorito DESC, c.ultimo_mensaje DESC";
    } else {
        $sql = "SELECT 
                    c.id, c.empresa_id, c.ultimo_mensaje, c.archivado, c.favorito,
                    e.nombre_empresa, v.titulo,
                    (SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id = c.id AND m.leido = 0 AND m.remitente_tipo = 'empresa') as no_leidos,
                    (SELECT m.mensaje FROM mensajes m WHERE m.conversacion_id = c.id ORDER BY m.fecha_envio DESC LIMIT 1) as ultimo_mensaje_texto,
                    (SELECT m.fecha_envio FROM mensajes m WHERE m.conversacion_id = c.id ORDER BY m.fecha_envio DESC LIMIT 1) as ultimo_mensaje_fecha
                FROM conversaciones c 
                INNER JOIN empresas e ON c.empresa_id = e.id 
                INNER JOIN postulaciones po ON c.postulacion_id = po.id 
                INNER JOIN vacantes v ON po.vacante_id = v.id 
                WHERE c.perfil_id = ? AND " . implode(' AND ', $where_conditions) . "
                ORDER BY c.favorito DESC, c.ultimo_mensaje DESC";
    }

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param($param_types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $conversaciones = [];
    while ($row = $result->fetch_assoc()) {
        $fecha_formateada = formatearFecha($row['ultimo_mensaje_fecha'] ?? $row['ultimo_mensaje']);
        
        $iniciales = '';
        if ($tipo_usuario === 'empresa') {
            $iniciales = strtoupper(substr($row['nombre'], 0, 1) . substr($row['apellido'], 0, 1));
            $nombre_contacto = $row['nombre'] . ' ' . $row['apellido'];
        } else {
            $iniciales = strtoupper(substr($row['nombre_empresa'], 0, 2));
            $nombre_contacto = $row['nombre_empresa'];
        }
        
        $conversaciones[] = [
            'id' => (int)$row['id'],
            'nombre_contacto' => $nombre_contacto,
            'titulo_vacante' => $row['titulo'],
            'ultimo_mensaje' => $row['ultimo_mensaje_texto'] ?? '',
            'ultimo_mensaje_fecha' => $fecha_formateada,
            'ultimo_mensaje_timestamp' => $row['ultimo_mensaje_fecha'] ?? $row['ultimo_mensaje'],
            'no_leidos' => (int)$row['no_leidos'],
            'favorito' => (bool)$row['favorito'],
            'archivado' => (bool)$row['archivado'],
            'iniciales' => $iniciales,
            'contacto_id' => $tipo_usuario === 'empresa' ? (int)$row['perfil_id'] : (int)$row['empresa_id']
        ];
    }

    $stmt->close();

    echo json_encode([
        "success" => true,
        "conversaciones" => $conversaciones,
        "total" => count($conversaciones)
    ]);

    $conexion->close();
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}

/**
 * Funciones auxiliares
 */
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

function formatearFecha($fecha) {
    if (!$fecha) return '';
    
    $hoy = date('Y-m-d');
    $fecha_formateada = date('Y-m-d', strtotime($fecha));
    
    if ($fecha_formateada === $hoy) {
        return date('H:i', strtotime($fecha));
    } else if (date('Y-m-d', strtotime('-1 day')) === $fecha_formateada) {
        return 'Ayer';
    } else {
        $diff = (new DateTime())->diff(new DateTime($fecha));
        if ($diff->days < 7) {
            $dias = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
            return $dias[date('w', strtotime($fecha))];
        } else {
            return date('d/m/Y', strtotime($fecha));
        }
    }
}
?>