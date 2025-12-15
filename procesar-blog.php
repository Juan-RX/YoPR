<?php
session_start();

// Verificar si el usuario ha iniciado sesión como blogger, admin o manager
$tipo_usuario = '';
$usuario_id = null;

if (isset($_SESSION['blogger_id'])) {
    $tipo_usuario = 'blogger';
    $usuario_id = $_SESSION['blogger_id'];
} elseif (isset($_SESSION['admin_id'])) {
    $tipo_usuario = 'admin';
    $usuario_id = $_SESSION['admin_id'];
} elseif (isset($_SESSION['manager_id'])) {
    $tipo_usuario = 'manager';
    $usuario_id = $_SESSION['manager_id'];
} else {
    $_SESSION['error_message'] = "Debes iniciar sesión para crear artículos.";
    header("Location: login-blogger.php");
    exit;
}

// Verificar que la solicitud sea POST
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    $_SESSION['error_message'] = "Método de solicitud no válido.";
    header("Location: crear-blog.php");
    exit;
}

require_once 'functions.php';

// Establecer zona horaria
date_default_timezone_set('America/Mexico_City');

// Función para limpiar y validar HTML
function limpiarHTML($html) {
    $etiquetas_permitidas = '<p><br><strong><b><em><i><u><h1><h2><h3><ul><ol><li><a><img><blockquote>';
    $html_limpio = strip_tags($html, $etiquetas_permitidas);
    $html_limpio = preg_replace('/(<[^>]+)\s+(on\w+|javascript:|data:)[^>]*>/i', '$1>', $html_limpio);
    return trim($html_limpio);
}

// Función para procesar imagen
function procesarImagen($archivo, $directorio = 'uploads/blogs/') {
    if (!file_exists($directorio)) {
        mkdir($directorio, 0777, true);
    }
    
    $tipos_permitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!in_array($archivo['type'], $tipos_permitidos)) {
        return ['error' => 'Tipo de archivo no permitido. Solo se permiten JPG, PNG, GIF y WebP.'];
    }
    
    if ($archivo['size'] > 5 * 1024 * 1024) {
        return ['error' => 'El archivo es demasiado grande. Máximo 5MB permitido.'];
    }
    
    $extension = pathinfo($archivo['name'], PATHINFO_EXTENSION);
    $nombre_archivo = uniqid() . '_' . time() . '.' . strtolower($extension);
    $ruta_completa = $directorio . $nombre_archivo;
    
    if (move_uploaded_file($archivo['tmp_name'], $ruta_completa)) {
        return ['success' => true, 'ruta' => $ruta_completa, 'nombre' => $nombre_archivo];
    } else {
        return ['error' => 'Error al subir el archivo.'];
    }
}

// Obtener datos del formulario
$titulo = trim($_POST['titulo'] ?? '');
$categoria = trim($_POST['categoria'] ?? '');
$contenido = $_POST['contenido'] ?? '';
$etiquetas_json = $_POST['tags'] ?? '[]';
$accion = $_POST['accion'] ?? 'borrador'; // 'borrador', 'publicar' o 'programado'
$fecha_publicacion_programada = trim($_POST['fecha_publicacion_programada'] ?? '');

// Debug
error_log("=== PROCESAMIENTO BLOG ===");
error_log("Tipo usuario: " . $tipo_usuario);
error_log("Usuario ID: " . $usuario_id);
error_log("Título: " . $titulo);
error_log("Categoría: " . $categoria);
error_log("Acción: " . $accion);
error_log("Fecha programada: " . $fecha_publicacion_programada);
error_log("Contenido length: " . strlen($contenido));
error_log("Etiquetas JSON: " . $etiquetas_json);

// Validaciones básicas
$errores = [];

if (empty($titulo)) {
    $errores[] = "El título es obligatorio.";
} elseif (strlen($titulo) > 200) {
    $errores[] = "El título no puede tener más de 200 caracteres.";
}

if (empty($categoria)) {
    $errores[] = "La categoría es obligatoria.";
}

// Limpiar contenido HTML
$contenido_limpio = limpiarHTML($contenido);

// Validar contenido para publicación o programación
if ($accion === 'publicar' || $accion === 'programado') {
    if (empty($contenido_limpio) || strlen(strip_tags($contenido_limpio)) < 100) {
        $errores[] = "El contenido debe tener al menos 100 caracteres para ser publicado.";
    }
    
    if (!isset($_FILES['cover_image']) || $_FILES['cover_image']['error'] !== UPLOAD_ERR_OK) {
        $errores[] = "La imagen de portada es obligatoria para publicar.";
    }
}

// Validar fecha programada si aplica
if ($accion === 'programado') {
    if (empty($fecha_publicacion_programada)) {
        $errores[] = "Debes especificar una fecha de publicación para programar el artículo.";
    } else {
        $fecha_programada_timestamp = strtotime($fecha_publicacion_programada);
        $fecha_actual_timestamp = time();
        
        if ($fecha_programada_timestamp === false || $fecha_programada_timestamp <= $fecha_actual_timestamp) {
            $errores[] = "La fecha de publicación programada debe ser futura.";
        }
    }
}

// Procesar etiquetas
$etiquetas = [];
try {
    $etiquetas_raw = json_decode($etiquetas_json, true);
    if (is_array($etiquetas_raw)) {
        foreach ($etiquetas_raw as $etiqueta) {
            $etiqueta_limpia = preg_replace('/[^a-zA-Z0-9áéíóúñÁÉÍÓÚÑ\s]/', '', trim($etiqueta));
            if (!empty($etiqueta_limpia) && strlen($etiqueta_limpia) <= 30) {
                $etiquetas[] = strtolower($etiqueta_limpia);
            }
        }
        $etiquetas = array_slice(array_unique($etiquetas), 0, 10);
    }
} catch (Exception $e) {
    $etiquetas = [];
    error_log("Error al procesar etiquetas: " . $e->getMessage());
}

// Procesar imagen de portada
$imagen_portada = '';
if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
    $resultado_imagen = procesarImagen($_FILES['cover_image']);
    if (isset($resultado_imagen['error'])) {
        $errores[] = $resultado_imagen['error'];
    } else {
        $imagen_portada = $resultado_imagen['ruta'];
    }
}

// Si hay errores, regresar al formulario
if (!empty($errores)) {
    $_SESSION['error_message'] = implode(' ', $errores);
    error_log("Errores encontrados: " . implode(' ', $errores));
    header("Location: crear-blog.php");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_message'] = "Error de conexión a la base de datos.";
    error_log("Error de conexión a la base de datos");
    header("Location: crear-blog.php");
    exit;
}

try {
    $conexion->begin_transaction();
    
    // Determinar blogger_id según tipo de usuario
    $blogger_id = null;
    
    if ($tipo_usuario === 'blogger') {
        // Los bloggers usan su propio ID
        $blogger_id = $usuario_id;
    } else {
        // Admin y Manager usan el blogger ID 1 (blogger del sistema)
        // Este es el "Equipo de YoPracticando" que ya existe en tu BD
        $blogger_id = 1;
        
        error_log("Admin/Manager creando blog bajo blogger_id: $blogger_id");
    }
    
    if (!$blogger_id) {
        throw new Exception("No se pudo determinar el ID del blogger.");
    }
    
    // Determinar estado y fechas según la acción
    $estado = '';
    $fecha_publicacion = null;
    $fecha_creacion = date('Y-m-d H:i:s');
    
    switch ($accion) {
        case 'publicar':
            $estado = 'publicado';
            $fecha_publicacion = $fecha_creacion;
            break;
        case 'programado':
            $estado = 'programado';
            $fecha_publicacion = $fecha_publicacion_programada;
            break;
        case 'borrador':
        default:
            $estado = 'borrador';
            $fecha_publicacion = null;
            break;
    }
    
    // Generar slug único
    $slug_base = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $titulo)));
    $slug = substr($slug_base, 0, 100);
    
    $contador = 1;
    $slug_original = $slug;
    while (true) {
        $query_slug = "SELECT id FROM blogs WHERE slug = ?";
        $stmt_slug = $conexion->prepare($query_slug);
        $stmt_slug->bind_param("s", $slug);
        $stmt_slug->execute();
        $resultado_slug = $stmt_slug->get_result();
        
        if ($resultado_slug->num_rows === 0) {
            break;
        }
        
        $slug = $slug_original . '-' . $contador;
        $contador++;
        $stmt_slug->close();
    }
    
    // Calcular tiempo de lectura
    $palabras = str_word_count(strip_tags($contenido_limpio));
    $tiempo_lectura = max(1, ceil($palabras / 200));
    
    // Insertar el blog
    $query_blog = "INSERT INTO blogs (
        blogger_id, titulo, slug, contenido, categoria, imagen_portada, estado, 
        fecha_publicacion, fecha_creacion, fecha_actualizacion, tiempo_lectura, visualizaciones
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)";
    
    $stmt_blog = $conexion->prepare($query_blog);
    if (!$stmt_blog) {
        throw new Exception("Error al preparar la consulta del blog: " . $conexion->error);
    }
    
    $stmt_blog->bind_param("isssssssssi", 
        $blogger_id,
        $titulo,
        $slug,
        $contenido_limpio,
        $categoria,
        $imagen_portada,
        $estado,
        $fecha_publicacion,
        $fecha_creacion,
        $fecha_creacion,
        $tiempo_lectura
    );
    
    if (!$stmt_blog->execute()) {
        throw new Exception("Error al insertar el blog: " . $stmt_blog->error);
    }
    
    $blog_id = $conexion->insert_id;
    $stmt_blog->close();
    
    error_log("Blog insertado con ID: " . $blog_id . ", Estado: " . $estado . ", Blogger ID: " . $blogger_id);
    
    // Insertar etiquetas
    if (!empty($etiquetas)) {
        $query_etiqueta = "INSERT INTO blog_etiquetas (blog_id, etiqueta) VALUES (?, ?)";
        $stmt_etiqueta = $conexion->prepare($query_etiqueta);
        
        if (!$stmt_etiqueta) {
            throw new Exception("Error al preparar la consulta de etiquetas: " . $conexion->error);
        }
        
        foreach ($etiquetas as $etiqueta) {
            $stmt_etiqueta->bind_param("is", $blog_id, $etiqueta);
            if (!$stmt_etiqueta->execute()) {
                throw new Exception("Error al insertar etiqueta: " . $stmt_etiqueta->error);
            }
        }
        $stmt_etiqueta->close();
        error_log("Etiquetas insertadas: " . implode(', ', $etiquetas));
    }
    
    // Actualizar estadísticas del blogger
    $query_stats = "UPDATE bloggers SET 
                    total_blogs = (SELECT COUNT(*) FROM blogs WHERE blogger_id = ? AND estado = 'publicado'),
                    ultimo_blog = NOW()
                    WHERE id = ?";
    $stmt_stats = $conexion->prepare($query_stats);
    if ($stmt_stats) {
        $stmt_stats->bind_param("ii", $blogger_id, $blogger_id);
        $stmt_stats->execute();
        $stmt_stats->close();
    }
    
    $conexion->commit();
    
    // Mensajes de éxito según la acción
    if ($accion === 'publicar') {
        $_SESSION['success_message'] = "¡Artículo publicado exitosamente! Ya está visible para todos los usuarios.";
    } elseif ($accion === 'programado') {
        $fecha_formateada = date('d/m/Y H:i', strtotime($fecha_publicacion));
        $_SESSION['success_message'] = "¡Artículo programado exitosamente! Se publicará automáticamente el " . $fecha_formateada;
    } else {
        $_SESSION['success_message'] = "Borrador guardado correctamente. Puedes editarlo y publicarlo cuando estés listo.";
    }
    
    error_log("Blog creado exitosamente: ID $blog_id, Estado: $estado, Tipo usuario: $tipo_usuario");
    
} catch (Exception $e) {
    $conexion->rollback();
    
    if (!empty($imagen_portada) && file_exists($imagen_portada)) {
        unlink($imagen_portada);
    }
    
    $_SESSION['error_message'] = "Error al guardar el artículo: " . $e->getMessage();
    error_log("Error al crear blog: " . $e->getMessage());
    
    $conexion->close();
    header("Location: crear-blog.php");
    exit;
}

$conexion->close();

// Redirigir según el estado
if ($accion === 'publicar') {
    header("Location: blog.php?mensaje=publicado");
} else {
    header("Location: mis-blogs.php");
}
exit;
?>