<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

// Manejar preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$conn = conectarDB();
if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error de conexión DB']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

// ==================== FUNCIONES AUXILIARES ====================

// Función para convertir fechas
function convertirFecha($fecha) {
    if (empty($fecha)) return null;
    
    $formatos = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d'];
    foreach ($formatos as $formato) {
        $date = DateTime::createFromFormat($formato, $fecha);
        if ($date !== false) {
            return $date->format('Y-m-d');
        }
    }
    return false;
}

// Función para obtener o crear perfil
function obtenerOCrearPerfil($conn, $usuario_id) {
    $sql = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $perfil = $result->fetch_assoc();
        $stmt->close();
        return $perfil['id'];
    }
    
    $stmt->close();
    
    // Crear perfil si no existe
    $sql = "INSERT INTO perfil_infob (usuario_id) VALUES (?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al crear perfil: " . $stmt->error);
    }
    $perfil_id = $conn->insert_id;
    $stmt->close();
    return $perfil_id;
}

// ==================== MANEJO DE MÉTODOS ====================

try {
    if ($method === 'GET') {
        // OBTENER INFORMACIÓN COMPLETA DEL PERFIL
        
        $id = isset($_GET['id']) ? intval($_GET['id']) : null;
        $usuario_id = isset($_GET['usuario_id']) ? intval($_GET['usuario_id']) : null;
        $seccion = isset($_GET['seccion']) ? $_GET['seccion'] : 'all'; // all, info_basica, educacion, habilidades, reconocimientos

        if (!$id && !$usuario_id) {
            throw new Exception('Falta el id del perfil o usuario_id');
        }

        // 1. Información básica
        if ($usuario_id) {
            $sql = "SELECT id, usuario_id, nombre, apellido, email, codigo_pais, telefono, idiomas, universidad, carrera, descripcion, foto, cv, fecha_actualizacion, fecha_creacion
                    FROM perfil_infob WHERE usuario_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $usuario_id);
        } else {
            $sql = "SELECT id, usuario_id, nombre, apellido, email, codigo_pais, telefono, idiomas, universidad, carrera, descripcion, foto, cv, fecha_actualizacion, fecha_creacion
                    FROM perfil_infob WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $id);
        }

        $stmt->execute();
        $res = $stmt->get_result();
        $info = $res->fetch_assoc();
        $stmt->close();

        if (!$info) {
            if ($usuario_id) {
                // Crear perfil automáticamente
                $perfil_id = obtenerOCrearPerfil($conn, $usuario_id);
                $sql = "SELECT id, usuario_id, nombre, apellido, email, codigo_pais, telefono, idiomas, universidad, carrera, descripcion, foto, cv, fecha_actualizacion, fecha_creacion
                        FROM perfil_infob WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("i", $perfil_id);
                $stmt->execute();
                $res = $stmt->get_result();
                $info = $res->fetch_assoc();
                $stmt->close();
            } else {
                throw new Exception('Perfil no encontrado');
            }
        }

        $perfil_id = $info['id'];
        $response = ['success' => true];

        // Información básica
        if ($seccion === 'all' || $seccion === 'info_basica') {
            $response['informacion_basica'] = $info;
        }

        // Educación
        if ($seccion === 'all' || $seccion === 'educacion') {
            $sql = "SELECT id, titulo, nivel, fecha_desde, fecha_hasta, estudia_actualmente, fecha_creacion, fecha_actualizacion
                    FROM educacion WHERE perfil_id = ? ORDER BY fecha_desde DESC";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $perfil_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $educacion = [];
            while ($row = $res->fetch_assoc()) {
                $educacion[] = $row;
            }
            $stmt->close();
            $response['educacion'] = $educacion;
        }

        // Habilidades blandas
        if ($seccion === 'all' || $seccion === 'habilidades') {
            $sql = "SELECT habilidad FROM habilidades WHERE perfil_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $perfil_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $habilidades = [];
            while ($row = $res->fetch_assoc()) {
                $habilidades[] = $row['habilidad'];
            }
            $stmt->close();
            $response['habilidades_blandas'] = $habilidades;

            // Habilidades técnicas
            $sql = "SELECT habilidad FROM habilidades_tecnicas WHERE perfil_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $perfil_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $habilidades_tecnicas = [];
            while ($row = $res->fetch_assoc()) {
                $habilidades_tecnicas[] = $row['habilidad'];
            }
            $stmt->close();
            $response['habilidades_tecnicas'] = $habilidades_tecnicas;
        }

        // Reconocimientos
        if ($seccion === 'all' || $seccion === 'reconocimientos') {
            $sql = "SELECT id, titulo, fecha_otorgamiento, descripcion, fecha_creacion, fecha_actualizacion
                    FROM reconocimientos WHERE perfil_id = ? ORDER BY fecha_otorgamiento DESC";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $perfil_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $reconocimientos = [];
            while ($row = $res->fetch_assoc()) {
                $reconocimientos[] = $row;
            }
            $stmt->close();
            $response['reconocimientos'] = $reconocimientos;
        }

        echo json_encode($response, JSON_UNESCAPED_UNICODE);

    } elseif ($method === 'POST') {
        // GUARDAR/ACTUALIZAR INFORMACIÓN DEL PERFIL
        
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $seccion = isset($_POST['seccion']) ? $_POST['seccion'] : (isset($_GET['seccion']) ? $_GET['seccion'] : null);
        
        // Si no hay sección específica, intentar detectar por los datos enviados
        if (!$seccion) {
            if (isset($_POST['nombre']) || isset($_POST['apellido'])) {
                $seccion = 'info_basica';
            } elseif (isset($_POST['educacion'])) {
                $seccion = 'educacion';
            } elseif (isset($_POST['habilidades_blandas']) || isset($_POST['habilidades_tecnicas'])) {
                $seccion = 'habilidades';
            } elseif (isset($_POST['reconocimientos'])) {
                $seccion = 'reconocimientos';
            }
        }

        if (!$seccion) {
            // Si es JSON, obtener datos
            $input = json_decode(file_get_contents('php://input'), true);
            if (isset($input['seccion'])) {
                $seccion = $input['seccion'];
            } elseif (isset($input['nombre']) || isset($input['apellido'])) {
                $seccion = 'info_basica';
            } elseif (isset($input['educacion'])) {
                $seccion = 'educacion';
            } elseif (isset($input['habilidades_blandas']) || isset($input['habilidades_tecnicas'])) {
                $seccion = 'habilidades';
            } elseif (isset($input['reconocimientos'])) {
                $seccion = 'reconocimientos';
            }
        }

        if (!$seccion) {
            throw new Exception("Sección no especificada");
        }

        $conn->begin_transaction();

        try {
            switch ($seccion) {
                case 'info_basica':
                    $result = guardarInfoBasica($conn, $contentType);
                    break;
                case 'educacion':
                    $result = guardarEducacion($conn);
                    break;
                case 'habilidades':
                    $result = guardarHabilidades($conn);
                    break;
                case 'reconocimientos':
                    $result = guardarReconocimientos($conn);
                    break;
                default:
                    throw new Exception("Sección no válida");
            }

            $conn->commit();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);

        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }

    } elseif ($method === 'DELETE') {
        // ELIMINAR ELEMENTOS ESPECÍFICOS
        
        $seccion = isset($_GET['seccion']) ? $_GET['seccion'] : null;
        $usuario_id = isset($_GET['usuario_id']) ? (int)$_GET['usuario_id'] : null;

        if (!$seccion || !$usuario_id) {
            throw new Exception("Sección y usuario_id requeridos");
        }

        switch ($seccion) {
            case 'educacion':
                $educacion_id = isset($_GET['educacion_id']) ? (int)$_GET['educacion_id'] : null;
                if (!$educacion_id) throw new Exception("ID de educación requerido");
                
                $query = "DELETE e FROM educacion e 
                          INNER JOIN perfil_infob p ON e.perfil_id = p.id 
                          WHERE e.id = ? AND p.usuario_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("ii", $educacion_id, $usuario_id);
                $success = $stmt->execute() && $stmt->affected_rows > 0;
                $stmt->close();
                break;

            case 'habilidad':
                $habilidad = isset($_GET['habilidad']) ? trim($_GET['habilidad']) : '';
                $tipo = isset($_GET['tipo']) ? trim($_GET['tipo']) : '';
                
                if (!$habilidad || !$tipo) throw new Exception("Habilidad y tipo requeridos");
                if (!in_array($tipo, ['blanda', 'tecnica'])) throw new Exception("Tipo debe ser 'blanda' o 'tecnica'");
                
                $tabla = ($tipo === 'blanda') ? 'habilidades' : 'habilidades_tecnicas';
                $query = "DELETE h FROM {$tabla} h 
                          INNER JOIN perfil_infob p ON h.perfil_id = p.id 
                          WHERE h.habilidad = ? AND p.usuario_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("si", $habilidad, $usuario_id);
                $success = $stmt->execute() && $stmt->affected_rows > 0;
                $stmt->close();
                break;

            case 'reconocimiento':
                $reconocimiento_id = isset($_GET['reconocimiento_id']) ? (int)$_GET['reconocimiento_id'] : null;
                if (!$reconocimiento_id) throw new Exception("ID de reconocimiento requerido");
                
                $query = "DELETE r FROM reconocimientos r 
                          INNER JOIN perfil_infob p ON r.perfil_id = p.id 
                          WHERE r.id = ? AND p.usuario_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("ii", $reconocimiento_id, $usuario_id);
                $success = $stmt->execute() && $stmt->affected_rows > 0;
                $stmt->close();
                break;

            default:
                throw new Exception("Sección de eliminación no válida");
        }

        if ($success) {
            echo json_encode(['success' => true, 'message' => 'Elemento eliminado correctamente']);
        } else {
            echo json_encode(['success' => false, 'message' => 'No se encontró el elemento o no tienes permisos']);
        }

    } else {
        throw new Exception("Método no permitido");
    }

} catch (Exception $e) {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->rollback();
    }
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}

// ==================== FUNCIONES DE GUARDADO ====================

function guardarInfoBasica($conn, $contentType) {
    if (strpos($contentType, 'multipart/form-data') !== false) {
        $usuario_id = isset($_POST['usuario_id']) ? (int)$_POST['usuario_id'] : null;
        $perfil_id = isset($_POST['perfil_id']) ? (int)$_POST['perfil_id'] : null;
        $nombre = trim($_POST['nombre'] ?? '');
        $apellido = trim($_POST['apellido'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $codigo_pais = trim($_POST['codigo_pais'] ?? '+52');
        $telefono = trim($_POST['telefono'] ?? '');
        $idiomas = trim($_POST['idiomas'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
    } else {
        $input = json_decode(file_get_contents('php://input'), true);
        $usuario_id = isset($input['usuario_id']) ? (int)$input['usuario_id'] : null;
        $perfil_id = isset($input['perfil_id']) ? (int)$input['perfil_id'] : null;
        $nombre = trim($input['nombre'] ?? '');
        $apellido = trim($input['apellido'] ?? '');
        $email = trim($input['email'] ?? '');
        $codigo_pais = trim($input['codigo_pais'] ?? '+52');
        $telefono = trim($input['telefono'] ?? '');
        $idiomas = trim($input['idiomas'] ?? '');
        $descripcion = trim($input['descripcion'] ?? '');
    }

    if (!$usuario_id) throw new Exception("ID de usuario requerido");
    if (empty($nombre) || empty($apellido)) throw new Exception("Nombre y apellido son obligatorios");
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception("Email no válido");

    // Procesar archivos si existen
    $uploadDir = 'uploads/';
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $fotoNombre = null;
    $cvNombre = null;

    if (!empty($_FILES['foto']['name'])) {
        $foto = $_FILES['foto'];
        if ($foto['error'] === UPLOAD_ERR_OK) {
            $extension = strtolower(pathinfo($foto['name'], PATHINFO_EXTENSION));
            if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
                $fotoNombre = 'foto_' . $usuario_id . '_' . time() . '.' . $extension;
                if (!move_uploaded_file($foto['tmp_name'], $uploadDir . $fotoNombre)) {
                    throw new Exception("Error al subir la foto");
                }
            } else {
                throw new Exception("Formato de foto no válido");
            }
        }
    }

    if (!empty($_FILES['cv']['name'])) {
        $cv = $_FILES['cv'];
        if ($cv['error'] === UPLOAD_ERR_OK) {
            $extension = strtolower(pathinfo($cv['name'], PATHINFO_EXTENSION));
            if (in_array($extension, ['pdf', 'doc', 'docx'])) {
                $cvNombre = 'cv_' . $usuario_id . '_' . time() . '.' . $extension;
                if (!move_uploaded_file($cv['tmp_name'], $uploadDir . $cvNombre)) {
                    throw new Exception("Error al subir el CV");
                }
            } else {
                throw new Exception("Formato de CV no válido");
            }
        }
    }

    // Obtener o crear perfil
    if (!$perfil_id) {
        $perfil_id = obtenerOCrearPerfil($conn, $usuario_id);
    }

    // Actualizar información
    $query = "UPDATE perfil_infob SET 
              nombre = ?, apellido = ?, email = ?, codigo_pais = ?, 
              telefono = ?, idiomas = ?, descripcion = ?";
    $params = [$nombre, $apellido, $email, $codigo_pais, $telefono, $idiomas, $descripcion];
    $types = "sssssss";

    if ($fotoNombre) {
        $query .= ", foto = ?";
        $params[] = $fotoNombre;
        $types .= "s";
    }
    if ($cvNombre) {
        $query .= ", cv = ?";
        $params[] = $cvNombre;
        $types .= "s";
    }

    $query .= " WHERE id = ?";
    $params[] = $perfil_id;
    $types .= "i";

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    
    if (!$stmt->execute()) {
        throw new Exception("Error al actualizar información: " . $stmt->error);
    }
    $stmt->close();

    return [
        'success' => true,
        'message' => 'Información guardada correctamente',
        'perfil_id' => $perfil_id
    ];
}

function guardarEducacion($conn) {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $usuario_id = isset($input['usuario_id']) ? (int)$input['usuario_id'] : null;
    $educaciones = isset($input['educacion']) ? $input['educacion'] : [];

    if (!$usuario_id) throw new Exception("ID de usuario requerido");
    if (empty($educaciones)) throw new Exception("Datos de educación requeridos");

    $perfil_id = obtenerOCrearPerfil($conn, $usuario_id);

    // Obtener IDs existentes
    $query_existing = "SELECT id FROM educacion WHERE perfil_id = ?";
    $stmt_existing = $conn->prepare($query_existing);
    $stmt_existing->bind_param("i", $perfil_id);
    $stmt_existing->execute();
    $result_existing = $stmt_existing->get_result();
    $existing_ids = [];
    while ($row = $result_existing->fetch_assoc()) {
        $existing_ids[] = $row['id'];
    }
    $stmt_existing->close();

    $submitted_ids = [];

    foreach ($educaciones as $educacion) {
        $id = isset($educacion['id']) ? (int)$educacion['id'] : 0;
        $titulo = trim($educacion['titulo'] ?? '');
        $nivel = trim($educacion['nivel'] ?? '');
        $fecha_desde = trim($educacion['fechaInicio'] ?? '');
        $fecha_hasta = trim($educacion['fechaFin'] ?? '');
        $estudia_actualmente = isset($educacion['estudiaActualmente']) ? (bool)$educacion['estudiaActualmente'] : false;

        if (empty($titulo) || empty($nivel)) continue;

        $fecha_desde_converted = convertirFecha($fecha_desde);
        $fecha_hasta_converted = (!$estudia_actualmente && $fecha_hasta) ? convertirFecha($fecha_hasta) : null;

        if ($id > 0) {
            // Actualizar
            $query = "UPDATE educacion SET titulo = ?, nivel = ?, fecha_desde = ?, fecha_hasta = ?, estudia_actualmente = ? WHERE id = ? AND perfil_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sssssii", $titulo, $nivel, $fecha_desde_converted, $fecha_hasta_converted, $estudia_actualmente, $id, $perfil_id);
            $stmt->execute();
            $submitted_ids[] = $id;
            $stmt->close();
        } else {
            // Insertar
            $query = "INSERT INTO educacion (perfil_id, titulo, nivel, fecha_desde, fecha_hasta, estudia_actualmente) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("isssss", $perfil_id, $titulo, $nivel, $fecha_desde_converted, $fecha_hasta_converted, $estudia_actualmente);
            $stmt->execute();
            $submitted_ids[] = $conn->insert_id;
            $stmt->close();
        }
    }

    // Eliminar registros no enviados
    $ids_to_delete = array_diff($existing_ids, $submitted_ids);
    if (!empty($ids_to_delete)) {
        $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));
        $query_delete = "DELETE FROM educacion WHERE id IN ($placeholders) AND perfil_id = ?";
        $stmt_delete = $conn->prepare($query_delete);
        $params = array_merge($ids_to_delete, [$perfil_id]);
        $types = str_repeat('i', count($ids_to_delete)) . 'i';
        $stmt_delete->bind_param($types, ...$params);
        $stmt_delete->execute();
        $stmt_delete->close();
    }

    return ['success' => true, 'message' => 'Educación guardada correctamente'];
}

function guardarHabilidades($conn) {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $usuario_id = isset($input['usuario_id']) ? (int)$input['usuario_id'] : null;
    $habilidades_blandas = isset($input['habilidades_blandas']) ? $input['habilidades_blandas'] : [];
    $habilidades_tecnicas = isset($input['habilidades_tecnicas']) ? $input['habilidades_tecnicas'] : [];

    if (!$usuario_id) throw new Exception("ID de usuario requerido");
    if (count($habilidades_blandas) > 5) throw new Exception("Máximo 5 habilidades blandas permitidas");
    if (count($habilidades_tecnicas) > 10) throw new Exception("Máximo 10 habilidades técnicas permitidas");

    $perfil_id = obtenerOCrearPerfil($conn, $usuario_id);

    // Limpiar habilidades blandas existentes
    $query_delete_blandas = "DELETE FROM habilidades WHERE perfil_id = ?";
    $stmt_delete_blandas = $conn->prepare($query_delete_blandas);
    $stmt_delete_blandas->bind_param("i", $perfil_id);
    $stmt_delete_blandas->execute();
    $stmt_delete_blandas->close();

    // Insertar nuevas habilidades blandas
    if (!empty($habilidades_blandas)) {
        $query_insert_blandas = "INSERT INTO habilidades (perfil_id, habilidad) VALUES (?, ?)";
        $stmt_insert_blandas = $conn->prepare($query_insert_blandas);
        
        foreach ($habilidades_blandas as $habilidad) {
            $habilidad = trim($habilidad);
            if (!empty($habilidad)) {
                $stmt_insert_blandas->bind_param("is", $perfil_id, $habilidad);
                $stmt_insert_blandas->execute();
            }
        }
        $stmt_insert_blandas->close();
    }

    // Limpiar habilidades técnicas existentes
    $query_delete_tecnicas = "DELETE FROM habilidades_tecnicas WHERE perfil_id = ?";
    $stmt_delete_tecnicas = $conn->prepare($query_delete_tecnicas);
    $stmt_delete_tecnicas->bind_param("i", $perfil_id);
    $stmt_delete_tecnicas->execute();
    $stmt_delete_tecnicas->close();

    // Insertar nuevas habilidades técnicas
    if (!empty($habilidades_tecnicas)) {
        $query_insert_tecnicas = "INSERT INTO habilidades_tecnicas (perfil_id, habilidad) VALUES (?, ?)";
        $stmt_insert_tecnicas = $conn->prepare($query_insert_tecnicas);
        
        foreach ($habilidades_tecnicas as $habilidad) {
            $habilidad = trim($habilidad);
            if (!empty($habilidad)) {
                $stmt_insert_tecnicas->bind_param("is", $perfil_id, $habilidad);
                $stmt_insert_tecnicas->execute();
            }
        }
        $stmt_insert_tecnicas->close();
    }

    return ['success' => true, 'message' => 'Habilidades guardadas correctamente'];
}

function guardarReconocimientos($conn) {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $usuario_id = isset($input['usuario_id']) ? (int)$input['usuario_id'] : null;
    $reconocimientos = isset($input['reconocimientos']) ? $input['reconocimientos'] : [];

    if (!$usuario_id) throw new Exception("ID de usuario requerido");
    if (empty($reconocimientos)) throw new Exception("Datos de reconocimientos requeridos");

    $perfil_id = obtenerOCrearPerfil($conn, $usuario_id);

    // Obtener IDs existentes
    $query_existing = "SELECT id FROM reconocimientos WHERE perfil_id = ?";
    $stmt_existing = $conn->prepare($query_existing);
    $stmt_existing->bind_param("i", $perfil_id);
    $stmt_existing->execute();
    $result_existing = $stmt_existing->get_result();
    $existing_ids = [];
    while ($row = $result_existing->fetch_assoc()) {
        $existing_ids[] = $row['id'];
    }
    $stmt_existing->close();

    $submitted_ids = [];

    foreach ($reconocimientos as $reconocimiento) {
        $id = isset($reconocimiento['id']) ? (int)$reconocimiento['id'] : 0;
        $titulo = trim($reconocimiento['titulo'] ?? '');
        $fecha_otorgamiento = trim($reconocimiento['fecha'] ?? '');
        $descripcion = trim($reconocimiento['descripcion'] ?? '');

        if (empty($titulo)) continue;

        $fecha_otorgamiento_converted = !empty($fecha_otorgamiento) ? convertirFecha($fecha_otorgamiento) : null;
        $descripcion = !empty($descripcion) ? $descripcion : null;

        if ($id > 0) {
            // Actualizar
            $query = "UPDATE reconocimientos SET titulo = ?, fecha_otorgamiento = ?, descripcion = ? WHERE id = ? AND perfil_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sssii", $titulo, $fecha_otorgamiento_converted, $descripcion, $id, $perfil_id);
            $stmt->execute();
            $submitted_ids[] = $id;
            $stmt->close();
        } else {
            // Insertar
            $query = "INSERT INTO reconocimientos (perfil_id, titulo, fecha_otorgamiento, descripcion) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("isss", $perfil_id, $titulo, $fecha_otorgamiento_converted, $descripcion);
            $stmt->execute();
            $submitted_ids[] = $conn->insert_id;
            $stmt->close();
        }
    }

    // Eliminar registros no enviados
    $ids_to_delete = array_diff($existing_ids, $submitted_ids);
    if (!empty($ids_to_delete)) {
        $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));
        $query_delete = "DELETE FROM reconocimientos WHERE id IN ($placeholders) AND perfil_id = ?";
        $stmt_delete = $conn->prepare($query_delete);
        $params = array_merge($ids_to_delete, [$perfil_id]);
        $types = str_repeat('i', count($ids_to_delete)) . 'i';
        $stmt_delete->bind_param($types, ...$params);
        $stmt_delete->execute();
        $stmt_delete->close();
    }

    return ['success' => true, 'message' => 'Reconocimientos guardados correctamente'];
}
?>