<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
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

// Función para obtener o crear empresa
function obtenerOCrearEmpresa($conn, $usuario_id, $nombre_empresa = null) {
    $conn->begin_transaction();

    try {
        // Verificar si el usuario existe en registro_usuarios
        $sql = "SELECT id FROM registro_usuarios WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $stmt->close();
            throw new Exception("Usuario no encontrado en registro_usuarios");
        }
        $stmt->close();

        // Verificar si ya existe en empresas
        $sql = "SELECT id FROM empresas WHERE usuario_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $empresa = $result->fetch_assoc();
            $stmt->close();
            $conn->commit();
            return $empresa['id'];
        }
        
        $stmt->close();

        // Crear empresa si no existe
        $nombre_empresa = $nombre_empresa ?: 'Mi Empresa';
        $sql = "INSERT INTO empresas (usuario_id, nombre_empresa, email, activo) VALUES (?, ?, '', 1)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("is", $usuario_id, $nombre_empresa);
        if (!$stmt->execute()) {
            throw new Exception("Error al crear empresa: " . $stmt->error);
        }
        $empresa_id = $conn->insert_id;
        $stmt->close();
        $conn->commit();
        return $empresa_id;
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
}

// Función para validar URL
function validarURL($url) {
    if (empty($url)) return true;
    return filter_var($url, FILTER_VALIDATE_URL) !== false;
}

// Función para validar email
function validarEmail($email) {
    if (empty($email)) return false;
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Función para limpiar HTML de descripción
function limpiarHTML($html) {
    if (empty($html)) return '';
    $allowed_tags = '<p><br><strong><b><em><i><u><h1><h2><h3><ul><ol><li>';
    $clean_html = strip_tags($html, $allowed_tags);
    if (strlen($clean_html) > 2000) {
        $clean_html = substr($clean_html, 0, 2000) . '...';
    }
    return $clean_html;
}

// ==================== MANEJO DE MÉTODOS ====================

try {
    if ($method === 'GET') {
        $usuario_id = isset($_GET['usuario_id']) ? intval($_GET['usuario_id']) : null;
        $nombre_empresa = isset($_GET['nombre_empresa']) ? $_GET['nombre_empresa'] : null; // Opcional desde frontend
        $seccion = isset($_GET['seccion']) ? $_GET['seccion'] : 'all';

        if (!$usuario_id) {
            throw new Exception('Usuario ID requerido');
        }

        // Obtener o crear empresa
        $empresa_id = obtenerOCrearEmpresa($conn, $usuario_id, $nombre_empresa);

        // Obtener datos de la empresa
        $sql = "SELECT id, usuario_id, nombre_empresa, categorias, descripcion, pagina_web, 
                telefono, email, anio_fundacion, tamanio_empresa, direccion, ubicacion, 
                x, tiktok, facebook, instagram, logo, imagen_portada, 
                fecha_actualizacion, fecha_creacion, activo
                FROM empresas WHERE id = ? AND activo = 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $empresa_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $empresa = $res->fetch_assoc();
        $stmt->close();

        if (!$empresa) {
            throw new Exception('Empresa no encontrada tras creación');
        }

        // Asegurar valores por defecto
        $empresa = array_merge([
            'logo' => '',
            'categorias' => '',
            'descripcion' => '',
            'pagina_web' => '',
            'telefono' => '',
            'email' => '',
            'anio_fundacion' => null,
            'tamanio_empresa' => '',
            'direccion' => '',
            'ubicacion' => '',
            'x' => '',
            'tiktok' => '',
            'facebook' => '',
            'instagram' => ''
        ], $empresa);

        $response = ['success' => true];

        if ($seccion === 'all' || $seccion === 'informacion') {
            $response['informacion'] = [
                'nombre_empresa' => $empresa['nombre_empresa'],
                'categorias' => $empresa['categorias'],
                'descripcion' => $empresa['descripcion'],
                'email' => $empresa['email'],
                'telefono' => $empresa['telefono'],
                'anio_fundacion' => $empresa['anio_fundacion'],
                'tamanio_empresa' => $empresa['tamanio_empresa'],
                'logo' => $empresa['logo'] ? 'https://yopracticando.com/' . $empresa['logo'] : ''
            ];
        }

        if ($seccion === 'all' || $seccion === 'redes') {
            $response['redes_sociales'] = [
                'pagina_web' => $empresa['pagina_web'],
                'x' => $empresa['x'],
                'tiktok' => $empresa['tiktok'],
                'facebook' => $empresa['facebook'],
                'instagram' => $empresa['instagram']
            ];
        }

        if ($seccion === 'all' || $seccion === 'ubicacion') {
            $response['ubicacion'] = [
                'direccion' => $empresa['direccion'],
                'ubicacion' => $empresa['ubicacion']
            ];
        }

        if ($seccion === 'all') {
            $response['empresa'] = $empresa;
        }

        echo json_encode($response, JSON_UNESCAPED_UNICODE);

    } elseif ($method === 'POST') {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $accion = null;
        $usuario_id = null;
        $nombre_empresa = null;

        if (strpos($contentType, 'multipart/form-data') !== false) {
            $accion = $_POST['accion'] ?? 'actualizarDatos';
            $usuario_id = $_POST['usuario_id'] ?? null;
            $nombre_empresa = $_POST['nombre_empresa'] ?? null; // Opcional desde frontend
            $datos = $_POST;
        } elseif (strpos($contentType, 'application/x-www-form-urlencoded') !== false) {
            $accion = $_POST['accion'] ?? 'obtenerDatos';
            $usuario_id = $_POST['usuario_id'] ?? null;
            $nombre_empresa = $_POST['nombre_empresa'] ?? null; // Opcional desde frontend
            $datos = $_POST;
        } else {
            $input = json_decode(file_get_contents('php://input'), true);
            $accion = $input['accion'] ?? 'actualizarDatos';
            $usuario_id = $input['usuario_id'] ?? null;
            $nombre_empresa = $input['nombre_empresa'] ?? null; // Opcional desde frontend
            $datos = $input;
        }

        if (!$usuario_id) {
            throw new Exception('Usuario ID requerido');
        }

        $conn->begin_transaction();

        try {
            switch ($accion) {
                case 'obtenerDatos':
                    $empresa_id = obtenerOCrearEmpresa($conn, $usuario_id, $nombre_empresa);
                    $sql = "SELECT id, usuario_id, nombre_empresa, categorias, descripcion, pagina_web, 
                            telefono, email, anio_fundacion, tamanio_empresa, direccion, ubicacion, 
                            x, tiktok, facebook, instagram, logo, imagen_portada, 
                            fecha_actualizacion, fecha_creacion, activo
                            FROM empresas WHERE id = ? AND activo = 1";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("i", $empresa_id);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $empresa = $res->fetch_assoc();
                    $stmt->close();

                    if (!$empresa) {
                        throw new Exception('Empresa no encontrada tras creación');
                    }

                    echo json_encode(['success' => true, 'empresa' => $empresa]);
                    break;

                case 'actualizarDatos':
                    $result = actualizarDatosEmpresa($conn, $usuario_id, $datos);
                    break;

                case 'subirLogo':
                    $result = subirLogo($conn, $usuario_id);
                    break;

                case 'eliminarLogo':
                    $result = eliminarLogo($conn, $usuario_id);
                    break;

                default:
                    throw new Exception("Acción no válida: $accion");
            }

            if ($accion !== 'obtenerDatos') {
                $conn->commit();
                echo json_encode($result, JSON_UNESCAPED_UNICODE);
            }

        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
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

// ==================== FUNCIONES DE PROCESAMIENTO ====================

function actualizarDatosEmpresa($conn, $usuario_id, $datos) {
    $empresa_id = obtenerOCrearEmpresa($conn, $usuario_id);

    $campos_permitidos = [
        'nombre_empresa', 'categorias', 'descripcion', 'pagina_web',
        'telefono', 'email', 'anio_fundacion', 'tamanio_empresa',
        'ubicacion', 'direccion', 'x', 'tiktok', 'facebook', 'instagram'
    ];

    $sets = [];
    $valores = [];
    $tipos = '';

    foreach ($campos_permitidos as $campo) {
        if (isset($datos[$campo])) {
            $valor = $datos[$campo];

            switch ($campo) {
                case 'email':
                    if (!empty($valor) && !validarEmail($valor)) {
                        throw new Exception("Email no válido");
                    }
                    break;
                case 'pagina_web':
                case 'x':
                case 'tiktok':
                case 'facebook':
                case 'instagram':
                    if (!validarURL($valor)) {
                        throw new Exception("URL no válida para $campo");
                    }
                    break;
                case 'descripcion':
                    $valor = limpiarHTML($valor);
                    break;
                case 'anio_fundacion':
                    if (!empty($valor)) {
                        $año_actual = date('Y');
                        if (!is_numeric($valor) || $valor < 1800 || $valor > $año_actual) {
                            throw new Exception("Año de fundación no válido");
                        }
                    }
                    break;
                case 'telefono':
                    $valor = preg_replace('/[^\d+]/', '', $valor);
                    break;
            }

            $sets[] = "$campo = ?";
            $valores[] = $valor;
            $tipos .= 's';
        }
    }

    if (empty($sets)) {
        throw new Exception("No hay datos para actualizar");
    }

    $sets[] = "fecha_actualizacion = NOW()";

    $sql = "UPDATE empresas SET " . implode(", ", $sets) . " WHERE usuario_id = ?";
    $valores[] = $usuario_id;
    $tipos .= 'i';

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Error en la preparación de la consulta: " . $conn->error);
    }

    $stmt->bind_param($tipos, ...$valores);
    
    if (!$stmt->execute()) {
        throw new Exception("Error al actualizar datos: " . $stmt->error);
    }

    $filas_afectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filas_afectadas === 0) {
        throw new Exception("No se actualizó ningún registro");
    }

    return [
        'success' => true,
        'message' => 'Datos actualizados correctamente',
        'empresa_id' => $empresa_id
    ];
}

function subirLogo($conn, $usuario_id) {
    if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Error al recibir el archivo de logo");
    }

    $archivo = $_FILES['logo'];

    $tipos_permitidos = ['image/jpeg', 'image/png', 'image/svg+xml'];
    $tipo_archivo = mime_content_type($archivo['tmp_name']);
    
    if (!in_array($tipo_archivo, $tipos_permitidos)) {
        throw new Exception("Formato de imagen no válido. Use JPG, PNG o SVG");
    }

    if ($archivo['size'] > 1024 * 1024) {
        throw new Exception("El archivo es demasiado grande. Máximo 1MB");
    }

    $carpeta_destino = $_SERVER['DOCUMENT_ROOT'] . '/logoyportada/';
    if (!file_exists($carpeta_destino)) {
        if (!mkdir($carpeta_destino, 0755, true)) {
            throw new Exception("No se pudo crear el directorio de destino");
        }
    }

    $stmt = $conn->prepare("SELECT logo FROM empresas WHERE usuario_id = ?");
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $logo_anterior = '';
    if ($row = $result->fetch_assoc()) {
        $logo_anterior = $row['logo'] ?? '';
    }
    $stmt->close();

    if ($logo_anterior && file_exists($_SERVER['DOCUMENT_ROOT'] . '/' . $logo_anterior)) {
        unlink($_SERVER['DOCUMENT_ROOT'] . '/' . $logo_anterior);
    }

    $extension_map = [
        'image/jpeg' => '.jpg',
        'image/png' => '.png',
        'image/svg+xml' => '.svg'
    ];
    $extension = $extension_map[$tipo_archivo];
    $nombre_archivo = 'logo_' . $usuario_id . '_' . uniqid() . $extension;
    $ruta_relativa = 'logoyportada/' . $nombre_archivo;
    $ruta_absoluta = $carpeta_destino . $nombre_archivo;

    if (!move_uploaded_file($archivo['tmp_name'], $ruta_absoluta)) {
        throw new Exception("Error al guardar el archivo");
    }

    $stmt = $conn->prepare("UPDATE empresas SET logo = ?, fecha_actualizacion = NOW() WHERE usuario_id = ?");
    $stmt->bind_param("si", $ruta_relativa, $usuario_id);
    
    if (!$stmt->execute()) {
        unlink($ruta_absoluta);
        throw new Exception("Error al actualizar la base de datos: " . $stmt->error);
    }
    
    $stmt->close();

    return [
        'success' => true,
        'message' => 'Logo subido correctamente',
        'logo' => 'https://yopracticando.com/' . $ruta_relativa
    ];
}

function eliminarLogo($conn, $usuario_id) {
    $stmt = $conn->prepare("SELECT logo FROM empresas WHERE usuario_id = ?");
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $logo = '';
    if ($row = $result->fetch_assoc()) {
        $logo = $row['logo'] ?? '';
    }
    $stmt->close();

    if ($logo && file_exists($_SERVER['DOCUMENT_ROOT'] . '/' . $logo)) {
        if (!unlink($_SERVER['DOCUMENT_ROOT'] . '/' . $logo)) {
            error_log("No se pudo eliminar el archivo de logo: $logo");
        }
    }

    $stmt = $conn->prepare("UPDATE empresas SET logo = NULL, fecha_actualizacion = NOW() WHERE usuario_id = ?");
    $stmt->bind_param("i", $usuario_id);
    
    if (!$stmt->execute()) {
        throw new Exception("Error al actualizar la base de datos: " . $stmt->error);
    }
    
    $filas_afectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filas_afectadas === 0) {
        throw new Exception("No se encontró empresa para actualizar");
    }

    return [
        'success' => true,
        'message' => 'Logo eliminado correctamente'
    ];
}
?>