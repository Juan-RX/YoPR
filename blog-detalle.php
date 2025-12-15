<?php
session_start();
include './navbar.php';
require_once 'functions.php';

// Obtener el slug del artículo
$slug = $_GET['slug'] ?? '';
$blog_id = $_GET['id'] ?? '';

if (empty($slug) && empty($blog_id)) {
    header("Location: blog.php");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener el artículo específico
$blog = null;
$autor = null;
$etiquetas = [];
$blogs_relacionados = [];

if (!empty($slug)) {
    // Buscar por slug
    $query = "SELECT b.*, bg.nombre, bg.apellido, bg.email, bg.bio, bg.foto_perfil 
              FROM blogs b 
              JOIN bloggers bg ON b.blogger_id = bg.id 
              WHERE b.slug = ? AND b.estado = 'publicado'";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("s", $slug);
} else {
    // Buscar por ID
    $query = "SELECT b.*, bg.nombre, bg.apellido, bg.email, bg.bio, bg.foto_perfil 
              FROM blogs b 
              JOIN bloggers bg ON b.blogger_id = bg.id 
              WHERE b.id = ? AND b.estado = 'publicado'";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $blog_id);
}

if ($stmt && $stmt->execute()) {
    $resultado = $stmt->get_result();
    if ($row = $resultado->fetch_assoc()) {
        $blog = $row;
        $autor = [
            'nombre' => trim($row['nombre'] . ' ' . $row['apellido']),
            'email' => $row['email'],
            'bio' => $row['bio'],
            'foto' => $row['foto_perfil'] ?? 'https://ui-avatars.com/api/?name=' . urlencode($row['nombre'] . ' ' . $row['apellido']) . '&background=0066ff&color=fff&size=100'
        ];
    }
    $stmt->close();
}

if (!$blog) {
    header("Location: blog.php");
    exit;
}

// Incrementar visualizaciones
$update_views = "UPDATE blogs SET visualizaciones = visualizaciones + 1 WHERE id = ?";
$stmt_views = $conexion->prepare($update_views);
$stmt_views->bind_param("i", $blog['id']);
$stmt_views->execute();
$stmt_views->close();

// Obtener etiquetas del blog
$query_etiquetas = "SELECT etiqueta FROM blog_etiquetas WHERE blog_id = ?";
$stmt_etiquetas = $conexion->prepare($query_etiquetas);
$stmt_etiquetas->bind_param("i", $blog['id']);
$stmt_etiquetas->execute();
$result_etiquetas = $stmt_etiquetas->get_result();
while ($row = $result_etiquetas->fetch_assoc()) {
    $etiquetas[] = $row['etiqueta'];
}
$stmt_etiquetas->close();

// Obtener blogs relacionados (misma categoría, excluyendo el actual)
$query_relacionados = "SELECT b.id, b.titulo, b.slug, b.imagen_portada, b.fecha_publicacion, b.tiempo_lectura, b.visualizaciones,
                       bg.nombre, bg.apellido
                       FROM blogs b 
                       JOIN bloggers bg ON b.blogger_id = bg.id 
                       WHERE b.categoria = ? AND b.id != ? AND b.estado = 'publicado' 
                       ORDER BY b.fecha_publicacion DESC 
                       LIMIT 3";
$stmt_relacionados = $conexion->prepare($query_relacionados);
$stmt_relacionados->bind_param("si", $blog['categoria'], $blog['id']);
$stmt_relacionados->execute();
$result_relacionados = $stmt_relacionados->get_result();
while ($row = $result_relacionados->fetch_assoc()) {
    $blogs_relacionados[] = [
        'id' => $row['id'],
        'titulo' => $row['titulo'],
        'slug' => $row['slug'],
        'imagen' => $row['imagen_portada'] ?? 'https://images.pexels.com/photos/3184465/pexels-photo-3184465.jpeg?auto=compress&cs=tinysrgb&w=800',
        'fecha' => $row['fecha_publicacion'],
        'autor' => trim($row['nombre'] . ' ' . $row['apellido']),
        'tiempo_lectura' => $row['tiempo_lectura'],
        'visualizaciones' => $row['visualizaciones']
    ];
}
$stmt_relacionados->close();

$conexion->close();

// Función para formatear fecha
function formatearFecha($fecha) {
    $meses = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
        5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
        9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'
    ];
    
    $fecha_obj = new DateTime($fecha);
    $dia = $fecha_obj->format('j');
    $mes = $meses[(int)$fecha_obj->format('n')];
    $año = $fecha_obj->format('Y');
    
    return "$dia de $mes de $año";
}

// Función para tiempo relativo
function tiempoRelativo($fecha) {
    $fecha_obj = new DateTime($fecha);
    $ahora = new DateTime();
    $diferencia = $ahora->diff($fecha_obj);
    
    if ($diferencia->days == 0) {
        if ($diferencia->h > 0) {
            return "Hace " . $diferencia->h . " hora" . ($diferencia->h > 1 ? "s" : "");
        } elseif ($diferencia->i > 0) {
            return "Hace " . $diferencia->i . " minuto" . ($diferencia->i > 1 ? "s" : "");
        } else {
            return "Hace un momento";
        }
    } elseif ($diferencia->days == 1) {
        return "Ayer";
    } elseif ($diferencia->days < 7) {
        return "Hace " . $diferencia->days . " días";
    } elseif ($diferencia->days < 30) {
        $semanas = floor($diferencia->days / 7);
        return "Hace " . $semanas . " semana" . ($semanas > 1 ? "s" : "");
    } else {
        $meses = floor($diferencia->days / 30);
        return "Hace " . $meses . " mes" . ($meses > 1 ? "es" : "");
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($blog['titulo']); ?> - YoPracticando</title>
    
    <!-- Meta tags para SEO -->
    <meta name="description" content="<?php echo htmlspecialchars(substr(strip_tags($blog['contenido']), 0, 160)); ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars(implode(', ', $etiquetas)); ?>">
    <meta name="author" content="<?php echo htmlspecialchars($autor['nombre']); ?>">
    
    <!-- Open Graph para redes sociales -->
    <meta property="og:title" content="<?php echo htmlspecialchars($blog['titulo']); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars(substr(strip_tags($blog['contenido']), 0, 160)); ?>">
    <meta property="og:image" content="<?php echo htmlspecialchars($blog['imagen_portada']); ?>">
    <meta property="og:url" content="<?php echo "http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']; ?>">
    <meta property="og:type" content="article">
    
    <!-- Twitter Cards -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($blog['titulo']); ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars(substr(strip_tags($blog['contenido']), 0, 160)); ?>">
    <meta name="twitter:image" content="<?php echo htmlspecialchars($blog['imagen_portada']); ?>">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif;
        }

        body {
            background-color: #f8fafc;
            color: #2d3748;
            line-height: 1.7;
        }

        /* Ocultar ventanas emergentes */
        .modal, .popup, .overlay, .sidebar-modal, .navbar-modal {
            display: none !important;
        }

        .navbar-overlay, .nav-modal, .mobile-nav-overlay {
            display: none !important;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        /* Breadcrumb */
        .breadcrumb {
            background: white;
            padding: 1rem 0;
            border-bottom: 1px solid #e2e8f0;
            margin-bottom: 2rem;
        }

        .breadcrumb-nav {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            color: #64748b;
        }

        .breadcrumb-nav a {
            color: #3b82f6;
            text-decoration: none;
            transition: color 0.2s;
        }

        .breadcrumb-nav a:hover {
            color: #1d4ed8;
        }

        .breadcrumb-separator {
            color: #cbd5e1;
        }

        /* Article Header */
        .article-header {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 3rem;
        }

        .article-image {
            width: 100%;
            height: 400px;
            object-fit: cover;
            border-radius: 20px 20px 0 0;
        }

        .article-header-content {
            padding: 2.5rem;
        }

        .article-category {
            display: inline-block;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 1rem;
        }

        .article-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: #1a202c;
            line-height: 1.2;
            margin-bottom: 1.5rem;
        }

        .article-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            padding: 1.5rem 0;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
        }

        .author-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .author-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #e2e8f0;
        }

        .author-details h4 {
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 0.25rem;
        }

        .author-details span {
            font-size: 0.875rem;
            color: #64748b;
        }

        .article-stats {
            display: flex;
            align-items: center;
            gap: 2rem;
            color: #64748b;
            font-size: 0.875rem;
        }

        .stat-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .article-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 1.5rem;
        }

        .tag {
            background: #f1f5f9;
            color: #475569;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.875rem;
            text-decoration: none;
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
        }

        .tag:hover {
            background: #3b82f6;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(59, 130, 246, 0.3);
        }

        /* Main Content Layout */
        .main-content {
            display: block;
            margin-bottom: 4rem;
        }

        .article-content {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            position: relative;
            word-wrap: break-word;
            word-break: break-word;
            overflow-wrap: break-word;
            max-width: 100%;
            overflow-x: hidden;
        }

        .article-content h1,
        .article-content h2,
        .article-content h3,
        .article-content h4 {
            color: #1a202c;
            font-weight: 600;
            margin: 2rem 0 1rem 0;
            line-height: 1.3;
        }

        .article-content h1 {
            font-size: 2rem;
            border-bottom: 3px solid #3b82f6;
            padding-bottom: 0.5rem;
        }

        .article-content h2 {
            font-size: 1.75rem;
            color: #2563eb;
        }

        .article-content h3 {
            font-size: 1.5rem;
            color: #3730a3;
        }

        .article-content p {
            margin-bottom: 1.5rem;
            font-size: 1.1rem;
            line-height: 1.8;
            color: #374151;
        }

        .article-content ul,
        .article-content ol {
            margin: 1.5rem 0;
            padding-left: 2rem;
        }

        .article-content li {
            margin-bottom: 0.75rem;
            color: #374151;
            line-height: 1.7;
        }

        .article-content blockquote {
            border-left: 4px solid #3b82f6;
            background: #f8fafc;
            padding: 1.5rem 2rem;
            margin: 2rem 0;
            border-radius: 0 10px 10px 0;
            font-style: italic;
            color: #4a5568;
        }

        .article-content img {
            max-width: 100%;
            height: auto;
            border-radius: 15px;
            margin: 2rem 0;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .article-content a {
            color: #3b82f6;
            text-decoration: none;
            border-bottom: 1px solid #3b82f6;
            transition: all 0.3s ease;
        }

        .article-content a:hover {
            color: #1d4ed8;
            border-bottom-color: #1d4ed8;
        }

        /* Sidebar */
        .sidebar {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-top: 3rem;
        }

        .sidebar-widget {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.05);
        }

        /* Alinear la primera widget del sidebar con el contenido del artículo */
        .sidebar .sidebar-widget:first-child {
            margin-top: 0;
        }

        .widget-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #e2e8f0;
        }

        /* Botones de compartir */
        .share-buttons {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .share-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
            font-size: 1.1rem;
        }

        .share-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .share-facebook {
            background: #4267B2;
        }

        .share-twitter {
            background: #1DA1F2;
        }

        .share-linkedin {
            background: #0077B5;
        }

        .share-whatsapp {
            background: #25D366;
        }

        .share-copy {
            background: #6366f1;
        }

        /* Sección principal de compartir */
        .share-article-section {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 50%, #1e40af 100%);
            border-radius: 20px;
            padding: 2.5rem;
            margin: 3rem 0;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .share-article-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255,255,255,0.15) 0%, rgba(255,255,255,0.05) 50%, transparent 100%);
            pointer-events: none;
        }

        .share-section-title {
            color: white;
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 2rem;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .share-section-title i {
            margin-right: 0.75rem;
            font-size: 1.25rem;
        }

        .share-buttons-main {
            display: flex;
            justify-content: center;
            gap: 1rem;
            flex-wrap: wrap;
            position: relative;
            z-index: 2;
        }

        .share-btn-large {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            padding: 1rem 1.5rem;
            border-radius: 15px;
            color: white;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            min-width: 130px;
            backdrop-filter: blur(10px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .share-btn-large:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
            color: white;
        }

        .share-btn-large i {
            font-size: 1.1rem;
        }

        .share-btn-large.share-facebook {
            background: rgba(66, 103, 178, 0.9);
        }

        .share-btn-large.share-facebook:hover {
            background: rgba(66, 103, 178, 1);
        }

        .share-btn-large.share-twitter {
            background: rgba(29, 161, 242, 0.9);
        }

        .share-btn-large.share-twitter:hover {
            background: rgba(29, 161, 242, 1);
        }

        .share-btn-large.share-linkedin {
            background: rgba(0, 119, 181, 0.9);
        }

        .share-btn-large.share-linkedin:hover {
            background: rgba(0, 119, 181, 1);
        }

        .share-btn-large.share-whatsapp {
            background: rgba(37, 211, 102, 0.9);
        }

        .share-btn-large.share-whatsapp:hover {
            background: rgba(37, 211, 102, 1);
        }

        .share-btn-large.share-copy {
            background: rgba(99, 102, 241, 0.9);
        }

        .share-btn-large.share-copy:hover {
            background: rgba(99, 102, 241, 1);
        }

        /* Artículos relacionados */
        .related-articles {
            background: #f8fafc;
            border-radius: 20px;
            padding: 3rem;
            margin-top: 4rem;
        }

        .related-title {
            font-size: 2rem;
            font-weight: 700;
            color: #1a202c;
            text-align: center;
            margin-bottom: 2.5rem;
        }

        .related-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
        }

        .related-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            text-decoration: none;
            color: inherit;
        }

        .related-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        .related-image {
            width: 100%;
            height: 180px;
            object-fit: cover;
        }

        .related-content {
            padding: 1.5rem;
        }

        .related-card-title {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 0.75rem;
            line-height: 1.4;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .related-card-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.875rem;
            color: #64748b;
        }

        /* Navegación de artículos */
        .article-navigation {
            display: flex;
            justify-content: space-between;
            gap: 2rem;
            margin: 3rem 0;
        }

        .nav-article {
            flex: 1;
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            text-decoration: none;
            color: inherit;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
        }

        .nav-article:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            border-color: #3b82f6;
        }

        .nav-label {
            font-size: 0.875rem;
            color: #64748b;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .nav-title {
            font-weight: 600;
            color: #1a202c;
            line-height: 1.4;
        }

        /* Progress bar */
        .progress-bar {
            position: fixed;
            top: 0;
            left: 0;
            width: 0%;
            height: 4px;
            background: linear-gradient(90deg, #3b82f6, #1d4ed8);
            z-index: 1000;
            transition: width 0.3s ease;
        }

        /* Floating action buttons */
        .floating-actions {
            position: fixed;
            right: 2rem;
            bottom: 2rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            z-index: 100;
        }

        .floating-btn {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #3b82f6;
            color: white;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 5px 15px rgba(59, 130, 246, 0.4);
            transition: all 0.3s ease;
            font-size: 1.1rem;
        }

        .floating-btn:hover {
            background: #1d4ed8;
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.5);
        }

        .scroll-top {
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .scroll-top.visible {
            opacity: 1;
            visibility: visible;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .sidebar {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .article-title {
                font-size: 2rem;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }

            .article-header-content {
                padding: 1.5rem;
            }

            .article-title {
                font-size: 1.75rem;
            }

            .article-content {
                padding: 2rem 1.5rem;
            }

            .article-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .article-stats {
                flex-wrap: wrap;
                gap: 1rem;
            }

            .related-grid {
                grid-template-columns: 1fr;
            }

            .article-navigation {
                flex-direction: column;
            }

            .floating-actions {
                right: 1rem;
                bottom: 1rem;
            }

            .share-article-section {
                padding: 2rem 1.5rem;
                margin: 2rem 0;
            }

            .share-section-title {
                font-size: 1.25rem;
                margin-bottom: 1.5rem;
            }

            .share-buttons-main {
                gap: 0.75rem;
            }

            .share-btn-large {
                padding: 0.75rem 1rem;
                min-width: auto;
                font-size: 0.85rem;
            }

            .share-btn-large span {
                display: none;
            }

            .share-btn-large {
                width: 50px;
                height: 50px;
                border-radius: 50%;
                padding: 0;
                min-width: 50px;
            }
        }

        /* Animaciones */
        .fade-in {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.8s ease, transform 0.8s ease;
        }

        .fade-in.visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* Estilos para código */
        .article-content pre {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 1.5rem;
            overflow-x: auto;
            margin: 2rem 0;
        }

        .article-content code {
            background: #f1f5f9;
            padding: 0.25rem 0.5rem;
            border-radius: 5px;
            font-family: 'Courier New', monospace;
            font-size: 0.9rem;
        }

        .article-content pre code {
            background: none;
            padding: 0;
        }

        /* Comprehensive text overflow prevention */
        .article-content *,
        .article-content p,
        .article-content div,
        .article-content span,
        .article-content li,
        .article-content td,
        .article-content th {
            word-wrap: break-word !important;
            word-break: break-word !important;
            overflow-wrap: break-word !important;
            max-width: 100% !important;
        }

        /* Specific handling for very long words */
        .article-content {
            hyphens: auto;
            -webkit-hyphens: auto;
            -moz-hyphens: auto;
            -ms-hyphens: auto;
        }
    </style>
</head>

<body>
    <!-- Progress bar -->
    <div class="progress-bar" id="progressBar"></div>

    <!-- Breadcrumb -->
    <nav class="breadcrumb">
        <div class="container">
            <div class="breadcrumb-nav">
                <a href="index.php">Inicio</a>
                <span class="breadcrumb-separator"><i class="fas fa-chevron-right"></i></span>
                <a href="blog.php">Blog</a>
                <span class="breadcrumb-separator"><i class="fas fa-chevron-right"></i></span>
                <a href="blog.php?categoria=<?php echo strtolower(str_replace(' ', '-', $blog['categoria'])); ?>"><?php echo htmlspecialchars($blog['categoria']); ?></a>
                <span class="breadcrumb-separator"><i class="fas fa-chevron-right"></i></span>
                <span><?php echo htmlspecialchars($blog['titulo']); ?></span>
            </div>
        </div>
    </nav>

    <!-- Article Header -->
    <div class="container">
        <article class="article-header fade-in">
            <img src="<?php echo htmlspecialchars($blog['imagen_portada']); ?>" alt="<?php echo htmlspecialchars($blog['titulo']); ?>" class="article-image">
            
            <div class="article-header-content">
                <span class="article-category"><?php echo htmlspecialchars($blog['categoria']); ?></span>
                
                <h1 class="article-title"><?php echo htmlspecialchars($blog['titulo']); ?></h1>
                
                <div class="article-meta">
                    <div class="author-info">
                        <img src="<?php echo htmlspecialchars($autor['foto']); ?>" alt="<?php echo htmlspecialchars($autor['nombre']); ?>" class="author-avatar">
                        <div class="author-details">
                            <h4><?php echo htmlspecialchars($autor['nombre']); ?></h4>
                            <span><?php echo tiempoRelativo($blog['fecha_publicacion']); ?> • <?php echo formatearFecha($blog['fecha_publicacion']); ?></span>
                        </div>
                    </div>
                    
                    <div class="article-stats">
                        <div class="stat-item">
                            <i class="fas fa-clock"></i>
                            <span><?php echo $blog['tiempo_lectura']; ?> min de lectura</span>
                        </div>
                        <div class="stat-item">
                            <i class="fas fa-eye"></i>
                            <span><?php echo number_format($blog['visualizaciones']); ?> vistas</span>
                        </div>
                        <div class="stat-item">
                            <i class="fas fa-calendar"></i>
                            <span><?php echo date('d/m/Y', strtotime($blog['fecha_publicacion'])); ?></span>
                        </div>
                    </div>
                </div>

                <?php if (!empty($etiquetas)): ?>
                <div class="article-tags">
                    <?php foreach ($etiquetas as $etiqueta): ?>
                        <a href="blog.php?etiqueta=<?php echo urlencode($etiqueta); ?>" class="tag">#<?php echo htmlspecialchars($etiqueta); ?></a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </article>
    </div>

    <!-- Main Content -->
    <div class="container">
        <div class="main-content">
            <!-- Article Content -->
            <div class="article-content fade-in">
                <?php echo $blog['contenido']; ?>
            </div>

            <!-- Compartir artículo -->
            <div class="share-article-section fade-in">
                <h3 class="share-section-title">
                    <i class="fas fa-share-alt"></i>
                    ¿Te gustó este artículo? ¡Compártelo!
                </h3>
                <div class="share-buttons-main">
                    <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode("http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>" 
                       target="_blank" class="share-btn-large share-facebook" title="Compartir en Facebook">
                        <i class="fab fa-facebook-f"></i>
                        <span>Facebook</span>
                    </a>
                    <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode("http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>&text=<?php echo urlencode($blog['titulo']); ?>" 
                       target="_blank" class="share-btn-large share-twitter" title="Compartir en Twitter">
                        <i class="fab fa-twitter"></i>
                        <span>Twitter</span>
                    </a>
                    <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo urlencode("http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>" 
                       target="_blank" class="share-btn-large share-linkedin" title="Compartir en LinkedIn">
                        <i class="fab fa-linkedin-in"></i>
                        <span>LinkedIn</span>
                    </a>
                    <a href="https://wa.me/?text=<?php echo urlencode($blog['titulo'] . " - " . "http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>" 
                       target="_blank" class="share-btn-large share-whatsapp" title="Compartir en WhatsApp">
                        <i class="fab fa-whatsapp"></i>
                        <span>WhatsApp</span>
                    </a>
                    <button onclick="copyToClipboard()" class="share-btn-large share-copy" title="Copiar enlace">
                        <i class="fas fa-link"></i>
                        <span>Copiar enlace</span>
                    </button>
                </div>
            </div>

            <!-- Sidebar -->
            <aside class="sidebar">
                <!-- Compartir artículo -->
                <div class="sidebar-widget fade-in">
                    <h3 class="widget-title">
                        <i class="fas fa-share-alt"></i>
                        Compartir artículo
                    </h3>
                    <div class="share-buttons">
                        <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode("http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>" 
                           target="_blank" class="share-btn share-facebook" title="Compartir en Facebook">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                        <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode("http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>&text=<?php echo urlencode($blog['titulo']); ?>" 
                           target="_blank" class="share-btn share-twitter" title="Compartir en Twitter">
                            <i class="fab fa-twitter"></i>
                        </a>
                        <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo urlencode("http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>" 
                           target="_blank" class="share-btn share-linkedin" title="Compartir en LinkedIn">
                            <i class="fab fa-linkedin-in"></i>
                        </a>
                        <a href="https://wa.me/?text=<?php echo urlencode($blog['titulo'] . " - " . "http://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>" 
                           target="_blank" class="share-btn share-whatsapp" title="Compartir en WhatsApp">
                            <i class="fab fa-whatsapp"></i>
                        </a>
                        <button onclick="copyToClipboard()" class="share-btn share-copy" title="Copiar enlace">
                            <i class="fas fa-link"></i>
                        </button>
                    </div>
                </div>

                <!-- Información del autor -->
                <div class="sidebar-widget fade-in">
                    <h3 class="widget-title">
                        <i class="fas fa-user"></i>
                        Sobre el autor
                    </h3>
                    <div class="author-card">
                        <img src="<?php echo htmlspecialchars($autor['foto']); ?>" alt="<?php echo htmlspecialchars($autor['nombre']); ?>" class="author-avatar" style="width: 80px; height: 80px; margin-bottom: 1rem;">
                        <h4 style="margin-bottom: 0.5rem; color: #1a202c;"><?php echo htmlspecialchars($autor['nombre']); ?></h4>
                        <?php if (!empty($autor['bio'])): ?>
                            <p style="color: #64748b; font-size: 0.9rem; line-height: 1.6;"><?php echo htmlspecialchars($autor['bio']); ?></p>
                        <?php else: ?>
                            <p style="color: #64748b; font-size: 0.9rem; line-height: 1.6;">Escritor apasionado por compartir conocimiento y experiencias que inspiren el crecimiento profesional.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>
        </div>
    </div>

    <!-- Artículos relacionados -->
    <?php if (!empty($blogs_relacionados)): ?>
    <section class="related-articles fade-in">
        <div class="container">
            <h2 class="related-title">Artículos relacionados</h2>
            <div class="related-grid">
                <?php foreach ($blogs_relacionados as $relacionado): ?>
                    <a href="blog-detalle.php?slug=<?php echo urlencode($relacionado['slug']); ?>" class="related-card">
                        <img src="<?php echo htmlspecialchars($relacionado['imagen']); ?>" alt="<?php echo htmlspecialchars($relacionado['titulo']); ?>" class="related-image">
                        <div class="related-content">
                            <h3 class="related-card-title"><?php echo htmlspecialchars($relacionado['titulo']); ?></h3>
                            <div class="related-card-meta">
                                <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($relacionado['autor']); ?></span>
                                <span><i class="fas fa-clock"></i> <?php echo $relacionado['tiempo_lectura']; ?> min</span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Floating actions -->
    <div class="floating-actions">
        <button class="floating-btn scroll-top" id="scrollTop" title="Ir arriba">
            <i class="fas fa-arrow-up"></i>
        </button>
        <button class="floating-btn" onclick="window.print()" title="Imprimir artículo">
            <i class="fas fa-print"></i>
        </button>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ocultar ventanas emergentes
            const modals = document.querySelectorAll('.modal, .popup, .overlay, .sidebar-modal, .navbar-modal, .navbar-overlay, .nav-modal, .mobile-nav-overlay');
            modals.forEach(modal => {
                modal.style.display = 'none';
                modal.classList.remove('show', 'active', 'open');
            });

            // Inicializar animaciones
            initAnimations();

            // Progress bar
            updateProgressBar();
            window.addEventListener('scroll', updateProgressBar);

            // Scroll to top
            const scrollTopBtn = document.getElementById('scrollTop');
            window.addEventListener('scroll', function() {
                if (window.pageYOffset > 300) {
                    scrollTopBtn.classList.add('visible');
                } else {
                    scrollTopBtn.classList.remove('visible');
                }
            });

            scrollTopBtn.addEventListener('click', function() {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        function updateProgressBar() {
            const scrollTop = window.pageYOffset;
            const docHeight = document.documentElement.scrollHeight - window.innerHeight;
            const scrollPercent = (scrollTop / docHeight) * 100;
            document.getElementById('progressBar').style.width = scrollPercent + '%';
        }

        function initAnimations() {
            const animatedElements = document.querySelectorAll('.fade-in');
            
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                    }
                });
            }, { threshold: 0.1 });

            animatedElements.forEach(el => observer.observe(el));
        }

        function copyToClipboard() {
            const url = window.location.href;
            navigator.clipboard.writeText(url).then(() => {
                // Cambiar el icono temporalmente para dar feedback en todos los botones de copiar
                const buttons = document.querySelectorAll('.share-copy i');
                const buttonTexts = document.querySelectorAll('.share-copy span');
                
                buttons.forEach(btn => {
                    const originalClass = btn.className;
                    btn.className = 'fas fa-check';
                    
                    setTimeout(() => {
                        btn.className = originalClass;
                    }, 2000);
                });
                
                buttonTexts.forEach(text => {
                    if (text) {
                        const originalText = text.textContent;
                        text.textContent = '¡Copiado!';
                        
                        setTimeout(() => {
                            text.textContent = originalText;
                        }, 2000);
                    }
                });
            }).catch(() => {
                // Fallback para navegadores que no soportan clipboard API
                const textArea = document.createElement('textarea');
                textArea.value = url;
                document.body.appendChild(textArea);
                textArea.select();
                document.execCommand('copy');
                document.body.removeChild(textArea);
            });
        }
    </script>

    <?php include './footer.php'; ?>
</body>

</html>