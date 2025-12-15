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
    $_SESSION['error_message'] = "Debes iniciar sesión para editar artículos.";
    header("Location: login-blogger.php");
    exit;
}

// Verificar que la solicitud sea POST
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    $_SESSION['error_message'] = "Método de solicitud no válido.";
    header("Location: mis-blogs.php");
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
$blog_id = isset($_POST['blog_id']) ? (int)$_POST['blog_id'] : 0;
$titulo = trim($_POST['titulo'] ?? '');
$categoria = trim($_POST['categoria'] ?? '');
$contenido = $_POST['contenido'] ?? '';
$etiquetas_json = $_POST['tags'] ?? '[]';
$accion = $_POST['accion'] ?? 'actualizar'; // 'actualizar', 'publicar', 'despublicar', 'programado'
$fecha_publicacion_programada = trim($_POST['fecha_publicacion_programada'] ?? '');

// Validar blog_id
if (!$blog_id) {
    $_SESSION['error_message'] = "ID de blog no válido.";
    header("Location: mis-blogs.php");
    exit;
}

// Debug
error_log("=== EDITANDO BLOG ===");
error_log("Blog ID: $blog_id");
error_log("Tipo usuario: " . $tipo_usuario);
error_log("Usuario ID: " . $usuario_id);
error_log("Título: $titulo");
error_log("Acción: $accion");
error_log("Fecha programada: " . $fecha_publicacion_programada);

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_message'] = "Error de conexión a la base de datos.";
    header("Location: blogger-editar-blog.php?id=$blog_id");
    exit;
}

// Verificar permisos según el tipo de usuario
if ($tipo_usuario === 'blogger') {
    // Bloggers solo pueden editar sus propios blogs
    $query_verificar = "SELECT b.id, b.estado, b.imagen_portada, b.blogger_id 
                        FROM blogs b 
                        INNER JOIN bloggers bl ON b.blogger_id = bl.id
                        WHERE b.id = ? AND bl.usuario_id = ? AND bl.tipo_usuario = 'blogger'";
    $stmt_verificar = $conexion->prepare($query_verificar);
    $stmt_verificar->bind_param("ii", $blog_id, $usuario_id);
} else {
    // Admin y Manager pueden editar cualquier blog
    $query_verificar = "SELECT id, estado, imagen_portada, blogger_id FROM blogs WHERE id = ?";
    $stmt_verificar = $conexion->prepare($query_verificar);
    $stmt_verificar->bind_param("i", $blog_id);
}

$stmt_verificar->execute();
$resultado_verificar = $stmt_verificar->get_result();

if ($resultado_verificar->num_rows === 0) {
    $_SESSION['error_message'] = "Blog no encontrado o no tienes permiso para editarlo.";
    $conexion->close();
    header("Location: mis-blogs.php");
    exit;
}

$blog_actual = $resultado_verificar->fetch_assoc();
$stmt_verificar->close();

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

// Procesar imagen de portada (solo si se sube una nueva)
$imagen_portada = $blog_actual['imagen_portada']; // Mantener la actual por defecto
$imagen_anterior = $blog_actual['imagen_portada']; // Guardar para eliminar si es necesario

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
    $conexion->close();
    header("Location: blogger-editar-blog.php?id=$blog_id");
    exit;
}

try {
    // Comenzar transacción
    $conexion->begin_transaction();
    
    $blogger_id = $blog_actual['blogger_id'];
    
    // Determinar estado y fecha de publicación según la acción
    $nuevo_estado = $blog_actual['estado'];
    $fecha_publicacion = null;
    
    if ($accion === 'publicar') {
        $nuevo_estado = 'publicado';
        // Si era borrador o programado, usar fecha actual. Si ya estaba publicado, mantener la original
        if ($blog_actual['estado'] !== 'publicado') {
            $fecha_publicacion = date('Y-m-d H:i:s');
        }
    } elseif ($accion === 'programado') {
        $nuevo_estado = 'programado';
        $fecha_publicacion = $fecha_publicacion_programada;
    } elseif ($accion === 'despublicar') {
        $nuevo_estado = 'borrador';
        $fecha_publicacion = null;
    } elseif ($accion === 'actualizar') {
        // Mantener el estado actual
        $nuevo_estado = $blog_actual['estado'];
        // Si está publicado, mantener su fecha de publicación
    }
    
    $fecha_actualizacion = date('Y-m-d H:i:s');
    
    // Calcular tiempo de lectura estimado
    $palabras = str_word_count(strip_tags($contenido_limpio));
    $tiempo_lectura = max(1, ceil($palabras / 200));
    
    // Construir query según si cambia el estado
    if ($nuevo_estado === 'publicado' && $blog_actual['estado'] !== 'publicado') {
        // Si se está publicando por primera vez, actualizar fecha_publicacion
        $query_blog = "UPDATE blogs SET 
                       titulo = ?, 
                       contenido = ?, 
                       categoria = ?, 
                       imagen_portada = ?, 
                       estado = ?, 
                       fecha_publicacion = ?,
                       fecha_actualizacion = ?, 
                       tiempo_lectura = ?
                       WHERE id = ?";
        
        $stmt_blog = $conexion->prepare($query_blog);
        if (!$stmt_blog) {
            throw new Exception("Error al preparar la consulta: " . $conexion->error);
        }
        
        $stmt_blog->bind_param("sssssssii", 
            $titulo,
            $contenido_limpio,
            $categoria,
            $imagen_portada,
            $nuevo_estado,
            $fecha_publicacion,
            $fecha_actualizacion,
            $tiempo_lectura,
            $blog_id
        );
    } elseif ($nuevo_estado === 'borrador') {
        // Si se despublica, eliminar fecha_publicacion
        $query_blog = "UPDATE blogs SET 
                       titulo = ?, 
                       contenido = ?, 
                       categoria = ?, 
                       imagen_portada = ?, 
                       estado = ?, 
                       fecha_publicacion = NULL,
                       fecha_actualizacion = ?, 
                       tiempo_lectura = ?
                       WHERE id = ?";
        
        $stmt_blog = $conexion->prepare($query_blog);
        if (!$stmt_blog) {
            throw new Exception("Error al preparar la consulta: " . $conexion->error);
        }
        
        $stmt_blog->bind_param("ssssssii", 
            $titulo,
            $contenido_limpio,
            $categoria,
            $imagen_portada,
            $nuevo_estado,
            $fecha_actualizacion,
            $tiempo_lectura,
            $blog_id
        );
    } elseif ($nuevo_estado === 'programado') {
        // Si se programa, establecer fecha_publicacion programada
        $query_blog = "UPDATE blogs SET 
                       titulo = ?, 
                       contenido = ?, 
                       categoria = ?, 
                       imagen_portada = ?, 
                       estado = ?, 
                       fecha_publicacion = ?,
                       fecha_actualizacion = ?, 
                       tiempo_lectura = ?
                       WHERE id = ?";
        
        $stmt_blog = $conexion->prepare($query_blog);
        if (!$stmt_blog) {
            throw new Exception("Error al preparar la consulta: " . $conexion->error);
        }
        
        $stmt_blog->bind_param("sssssssii", 
            $titulo,
            $contenido_limpio,
            $categoria,
            $imagen_portada,
            $nuevo_estado,
            $fecha_publicacion,
            $fecha_actualizacion,
            $tiempo_lectura,
            $blog_id
        );
    } else {
        // Actualización normal sin cambiar fecha_publicacion
        $query_blog = "UPDATE blogs SET 
                       titulo = ?, 
                       contenido = ?, 
                       categoria = ?, 
                       imagen_portada = ?, 
                       fecha_actualizacion = ?, 
                       tiempo_lectura = ?
                       WHERE id = ?";
        
        $stmt_blog = $conexion->prepare($query_blog);
        if (!$stmt_blog) {
            throw new Exception("Error al preparar la consulta: " . $conexion->error);
        }
        
        $stmt_blog->bind_param("sssssii", 
            $titulo,
            $contenido_limpio,
            $categoria,
            $imagen_portada,
            $fecha_actualizacion,
            $tiempo_lectura,
            $blog_id
        );
    }
    
    if (!$stmt_blog->execute()) {
        throw new Exception("Error al actualizar el blog: " . $stmt_blog->error);
    }
    
    $stmt_blog->close();
    
    error_log("Blog actualizado con ID: $blog_id por usuario tipo: $tipo_usuario");
    
    // Eliminar imagen anterior si se subió una nueva
    if ($imagen_portada !== $imagen_anterior && !empty($imagen_anterior) && file_exists($imagen_anterior)) {
        unlink($imagen_anterior);
        error_log("Imagen anterior eliminada: $imagen_anterior");
    }
    
    // Actualizar etiquetas
    // Primero eliminar todas las etiquetas existentes
    $query_delete_tags = "DELETE FROM blog_etiquetas WHERE blog_id = ?";
    $stmt_delete_tags = $conexion->prepare($query_delete_tags);
    if ($stmt_delete_tags) {
        $stmt_delete_tags->bind_param("i", $blog_id);
        $stmt_delete_tags->execute();
        $stmt_delete_tags->close();
    }
    
    // Insertar nuevas etiquetas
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
        error_log("Etiquetas actualizadas: " . implode(', ', $etiquetas));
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
    
    // Confirmar transacción
    $conexion->commit();
    
    // Mensaje de éxito según la acción
    if ($accion === 'publicar') {
        $_SESSION['success_message'] = "¡Artículo publicado exitosamente! Ya está visible para todos los usuarios.";
    } elseif ($accion === 'programado') {
        $fecha_formateada = date('d/m/Y H:i', strtotime($fecha_publicacion));
        $_SESSION['success_message'] = "¡Artículo programado exitosamente! Se publicará automáticamente el " . $fecha_formateada;
    } elseif ($accion === 'despublicar') {
        $_SESSION['success_message'] = "Artículo despublicado correctamente. Ahora está en estado de borrador.";
    } else {
        $_SESSION['success_message'] = "Artículo actualizado correctamente.";
    }
    
    error_log("Blog editado exitosamente: ID $blog_id, Acción: $accion, Estado: $nuevo_estado, Usuario: $tipo_usuario");
    
} catch (Exception $e) {
    // Revertir transacción en caso de error
    $conexion->rollback();
    
    // Eliminar nueva imagen subida si hay error
    if ($imagen_portada !== $imagen_anterior && !empty($imagen_portada) && file_exists($imagen_portada)) {
        unlink($imagen_portada);
    }
    
    $_SESSION['error_message'] = "Error al actualizar el artículo: " . $e->getMessage();
    error_log("Error al editar blog: " . $e->getMessage());
    
    $conexion->close();
    header("Location: blogger-editar-blog.php?id=$blog_id");
    exit;
}

$conexion->close();

// Redirigir según la acción
if ($accion === 'publicar' || ($accion === 'actualizar' && $nuevo_estado === 'publicado')) {
    // Si está publicado, redirigir a mis blogs con mensaje de éxito
    header("Location: mis-blogs.php");
} else {
    // Si es borrador o programado, redirigir a mis blogs
    header("Location: mis-blogs.php");
}
exit;
?>