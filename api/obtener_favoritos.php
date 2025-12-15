<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Manejar preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../functions.php"); // Ajusta la ruta si es diferente

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        // OBTENER FAVORITOS (código existente)
        $usuario_id = isset($_GET['usuario_id']) ? (int)$_GET['usuario_id'] : null;
        $tipo = isset($_GET['tipo']) ? $_GET['tipo'] : null;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : null;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

        if (!$usuario_id) {
            throw new Exception("ID de usuario requerido");
        }

        if ($tipo && !in_array($tipo, ['empresa', 'vacante'])) {
            throw new Exception("Tipo debe ser 'empresa' o 'vacante'");
        }

        $favoritos = [];

        // Obtener favoritos de empresas
        if (!$tipo || $tipo === 'empresa') {
            $query_empresas = "
                SELECT 
                    f.id as favorito_id,
                    f.tipo,
                    f.fecha_creacion as fecha_favorito,
                    e.id as empresa_id,
                    e.nombre_empresa,
                    e.logo,
                    e.descripcion as empresa_descripcion,
                    e.ubicacion,
                    e.anio_fundacion,
                    e.categorias,
                    e.tamanio_empresa,
                    e.pagina_web,
                    e.telefono,
                    e.email,
                    e.direccion,
                    e.facebook,
                    e.instagram,
                    e.x,
                    e.tiktok,
                    e.activo,
                    e.fecha_creacion
                FROM favoritos f
                JOIN empresas e ON f.item_id = e.id
                WHERE f.usuario_id = ? AND f.tipo = 'empresa'
                ORDER BY f.fecha_creacion DESC
            ";

            if ($limit) {
                $query_empresas .= " LIMIT $limit OFFSET $offset";
            }

            $stmt_empresas = $conexion->prepare($query_empresas);
            if (!$stmt_empresas) {
                throw new Exception("Error en preparación de consulta empresas: " . $conexion->error);
            }
            
            $stmt_empresas->bind_param("i", $usuario_id);
            $stmt_empresas->execute();
            $resultado_empresas = $stmt_empresas->get_result();

            while ($row = $resultado_empresas->fetch_assoc()) {
                $favoritos[] = $row;
            }
            $stmt_empresas->close();
        }

        // Obtener favoritos de vacantes
        if (!$tipo || $tipo === 'vacante') {
            $query_vacantes = "
                SELECT 
                    f.id as favorito_id,
                    f.tipo,
                    f.fecha_creacion as fecha_favorito,
                    v.id as vacante_id,
                    v.titulo,
                    v.categoria,
                    v.tipo as tipo_vacante,
                    v.descripcion,
                    v.carrera,
                    v.ciudad,
                    v.modalidad,
                    v.cantidad,
                    v.dias_cierre,
                    v.tipo_pago,
                    v.moneda,
                    v.salario_minimo,
                    v.salario_maximo,
                    v.salario_fijo,
                    v.tipo_tarifa,
                    v.fecha_publicacion,
                    v.fecha_expiracion,
                    v.empresa_id,
                    v.usuario_id as vacante_usuario_id,
                    v.created_at,
                    v.estado,
                    e.nombre_empresa,
                    e.logo,
                    e.descripcion as empresa_descripcion
                FROM favoritos f
                JOIN vacantes v ON f.item_id = v.id
                JOIN empresas e ON v.empresa_id = e.id
                WHERE f.usuario_id = ? AND f.tipo = 'vacante'
                ORDER BY f.fecha_creacion DESC
            ";

            if ($limit) {
                $query_vacantes .= " LIMIT $limit OFFSET $offset";
            }

            $stmt_vacantes = $conexion->prepare($query_vacantes);
            if (!$stmt_vacantes) {
                throw new Exception("Error en preparación de consulta vacantes: " . $conexion->error);
            }
            
            $stmt_vacantes->bind_param("i", $usuario_id);
            $stmt_vacantes->execute();
            $resultado_vacantes = $stmt_vacantes->get_result();

            while ($row = $resultado_vacantes->fetch_assoc()) {
                if ($row['fecha_expiracion']) {
                    $today = new DateTime();
                    $fecha_expiracion = new DateTime($row['fecha_expiracion']);
                    $diff = $today->diff($fecha_expiracion);
                    $row['dias_cierre'] = $diff->days;
                    
                    if ($today > $fecha_expiracion) {
                        $row['dias_cierre'] = -$row['dias_cierre'];
                    }
                } else {
                    $row['dias_cierre'] = null;
                }
                
                $favoritos[] = $row;
            }
            $stmt_vacantes->close();
        }

        // Obtener contadores totales
        $contadores = [];
        
        $query_count_empresas = "SELECT COUNT(*) as total FROM favoritos WHERE usuario_id = ? AND tipo = 'empresa'";
        $stmt_count_empresas = $conexion->prepare($query_count_empresas);
        if ($stmt_count_empresas) {
            $stmt_count_empresas->bind_param("i", $usuario_id);
            $stmt_count_empresas->execute();
            $contadores['empresas'] = $stmt_count_empresas->get_result()->fetch_assoc()['total'];
            $stmt_count_empresas->close();
        } else {
            $contadores['empresas'] = 0;
        }

        $query_count_vacantes = "SELECT COUNT(*) as total FROM favoritos WHERE usuario_id = ? AND tipo = 'vacante'";
        $stmt_count_vacantes = $conexion->prepare($query_count_vacantes);
        if ($stmt_count_vacantes) {
            $stmt_count_vacantes->bind_param("i", $usuario_id);
            $stmt_count_vacantes->execute();
            $contadores['vacantes'] = $stmt_count_vacantes->get_result()->fetch_assoc()['total'];
            $stmt_count_vacantes->close();
        } else {
            $contadores['vacantes'] = 0;
        }

        $contadores['total'] = $contadores['empresas'] + $contadores['vacantes'];

        echo json_encode([
            "success" => true,
            "favoritos" => $favoritos,
            "contadores" => $contadores,
            "filtros" => [
                "usuario_id" => $usuario_id,
                "tipo" => $tipo,
                "limit" => $limit,
                "offset" => $offset
            ],
            "total_resultados" => count($favoritos)
        ], JSON_UNESCAPED_UNICODE);

    } elseif ($method === 'POST') {
        // AGREGAR FAVORITO
        $input = json_decode(file_get_contents('php://input'), true);
        
        $usuario_id = isset($input['usuario_id']) ? (int)$input['usuario_id'] : null;
        $item_id = isset($input['item_id']) ? (int)$input['item_id'] : null;
        $tipo = isset($input['tipo']) ? $input['tipo'] : null;

        if (!$usuario_id || !$item_id || !$tipo) {
            throw new Exception("Faltan parámetros requeridos: usuario_id, item_id, tipo");
        }

        if (!in_array($tipo, ['empresa', 'vacante'])) {
            throw new Exception("Tipo debe ser 'empresa' o 'vacante'");
        }

        // Verificar si ya existe el favorito
        $query_check = "SELECT id FROM favoritos WHERE usuario_id = ? AND item_id = ? AND tipo = ?";
        $stmt_check = $conexion->prepare($query_check);
        $stmt_check->bind_param("iis", $usuario_id, $item_id, $tipo);
        $stmt_check->execute();
        $resultado_check = $stmt_check->get_result();

        if ($resultado_check->num_rows > 0) {
            $stmt_check->close();
            throw new Exception("Este elemento ya está en favoritos");
        }
        $stmt_check->close();

        // Verificar que el item existe
        $tabla = ($tipo === 'empresa') ? 'empresas' : 'vacantes';
        $query_exists = "SELECT id FROM $tabla WHERE id = ?";
        $stmt_exists = $conexion->prepare($query_exists);
        $stmt_exists->bind_param("i", $item_id);
        $stmt_exists->execute();
        $resultado_exists = $stmt_exists->get_result();

        if ($resultado_exists->num_rows === 0) {
            $stmt_exists->close();
            throw new Exception("El elemento no existe");
        }
        $stmt_exists->close();

        // Insertar favorito
        $query_insert = "INSERT INTO favoritos (usuario_id, item_id, tipo, fecha_creacion) VALUES (?, ?, ?, NOW())";
        $stmt_insert = $conexion->prepare($query_insert);
        $stmt_insert->bind_param("iis", $usuario_id, $item_id, $tipo);
        
        if ($stmt_insert->execute()) {
            $favorito_id = $conexion->insert_id;
            $stmt_insert->close();
            
            echo json_encode([
                "success" => true,
                "message" => "Favorito agregado correctamente",
                "favorito_id" => $favorito_id
            ], JSON_UNESCAPED_UNICODE);
        } else {
            $stmt_insert->close();
            throw new Exception("Error al agregar favorito: " . $conexion->error);
        }

    } elseif ($method === 'DELETE') {
        // QUITAR FAVORITO
        $usuario_id = isset($_GET['usuario_id']) ? (int)$_GET['usuario_id'] : null;
        $item_id = isset($_GET['item_id']) ? (int)$_GET['item_id'] : null;
        $tipo = isset($_GET['tipo']) ? $_GET['tipo'] : null;

        if (!$usuario_id || !$item_id || !$tipo) {
            throw new Exception("Faltan parámetros requeridos: usuario_id, item_id, tipo");
        }

        if (!in_array($tipo, ['empresa', 'vacante'])) {
            throw new Exception("Tipo debe ser 'empresa' o 'vacante'");
        }

        // Eliminar favorito
        $query_delete = "DELETE FROM favoritos WHERE usuario_id = ? AND item_id = ? AND tipo = ?";
        $stmt_delete = $conexion->prepare($query_delete);
        $stmt_delete->bind_param("iis", $usuario_id, $item_id, $tipo);
        
        if ($stmt_delete->execute()) {
            $affected_rows = $stmt_delete->affected_rows;
            $stmt_delete->close();
            
            if ($affected_rows > 0) {
                echo json_encode([
                    "success" => true,
                    "message" => "Favorito eliminado correctamente"
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode([
                    "success" => false,
                    "message" => "El favorito no existía"
                ], JSON_UNESCAPED_UNICODE);
            }
        } else {
            $stmt_delete->close();
            throw new Exception("Error al eliminar favorito: " . $conexion->error);
        }
    } else {
        throw new Exception("Método no permitido");
    }

    $conexion->close();

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>