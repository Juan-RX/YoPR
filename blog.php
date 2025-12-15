<?php
session_start();
include './navbar_blog.php';

// Conectar a la base de datos y obtener blogs reales
require_once 'functions.php';
$conexion = conectarDB();

// Obtener parámetros de filtros
$categoria_filtro = $_GET['categoria'] ?? 'todas';
$busqueda = $_GET['busqueda'] ?? '';
$etiqueta_filtro = $_GET['etiqueta'] ?? '';
$orden = $_GET['orden'] ?? 'reciente';

// Construir la consulta base
$where_conditions = [];
$params = [];
$param_types = '';

// Consulta base con JOIN a bloggers y etiquetas
$query_base = "
    SELECT DISTINCT
        b.id,
        b.titulo,
        b.contenido,
        b.categoria,
        b.imagen_portada,
        b.tiempo_lectura,
        b.visualizaciones,
        b.fecha_publicacion,
        b.slug,
        bg.nombre as autor_nombre,
        bg.apellido as autor_apellido,
        GROUP_CONCAT(DISTINCT be.etiqueta SEPARATOR ',') as etiquetas
    FROM blogs b
    JOIN bloggers bg ON b.blogger_id = bg.id
    LEFT JOIN blog_etiquetas be ON b.id = be.blog_id
    WHERE b.estado = 'publicado'
";

// Filtro por categoría
if ($categoria_filtro !== 'todas' && !empty($categoria_filtro)) {
    $where_conditions[] = "b.categoria = ?";
    $params[] = str_replace('-', ' ', ucwords($categoria_filtro));
    $param_types .= 's';
}

// Filtro por búsqueda
if (!empty($busqueda)) {
    if (strpos($busqueda, '#') === 0) {
        // Búsqueda por etiqueta
        $etiqueta_busqueda = substr($busqueda, 1);
        $where_conditions[] = "be.etiqueta LIKE ?";
        $params[] = "%$etiqueta_busqueda%";
        $param_types .= 's';
    } else {
        // Búsqueda por título o contenido
        $where_conditions[] = "(b.titulo LIKE ? OR b.contenido LIKE ?)";
        $search_term = "%$busqueda%";
        $params[] = $search_term;
        $params[] = $search_term;
        $param_types .= 'ss';
    }
}

// Filtro por etiqueta específica
if (!empty($etiqueta_filtro)) {
    $where_conditions[] = "be.etiqueta = ?";
    $params[] = $etiqueta_filtro;
    $param_types .= 's';
}

// Agregar condiciones WHERE
if (!empty($where_conditions)) {
    $query_base .= " AND " . implode(" AND ", $where_conditions);
}

// Agrupar por blog
$query_base .= " GROUP BY b.id";

// Ordenamiento
switch ($orden) {
    case 'popular':
        $query_base .= " ORDER BY b.visualizaciones DESC, b.fecha_publicacion DESC";
        break;
    case 'alphabetical':
        $query_base .= " ORDER BY b.titulo ASC";
        break;
    case 'antiguo':
        $query_base .= " ORDER BY b.fecha_publicacion ASC";
        break;
    default: // reciente
        $query_base .= " ORDER BY b.fecha_publicacion DESC";
        break;
}

// Límite para paginación (mostramos 12 por página)
$query_base .= " LIMIT 12";

// Ejecutar consulta
$blogs = [];
if ($conexion) {
    $stmt = $conexion->prepare($query_base);
    if ($stmt && !empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    
    if ($stmt && $stmt->execute()) {
        $resultado = $stmt->get_result();
        while ($row = $resultado->fetch_assoc()) {
            // Procesar etiquetas
            $etiquetas_array = [];
            if (!empty($row['etiquetas'])) {
                $etiquetas_array = explode(',', $row['etiquetas']);
                $etiquetas_array = array_map('trim', $etiquetas_array);
                $etiquetas_array = array_unique($etiquetas_array);
            }
            
            // Generar descripción desde el contenido
            $descripcion = strip_tags($row['contenido']);
            $descripcion = substr($descripcion, 0, 200) . '...';
            
            // Formatear fecha
            $fecha_publicacion = new DateTime($row['fecha_publicacion']);
            
            $blog = [
                'id' => $row['id'],
                'titulo' => $row['titulo'],
                'descripcion' => $descripcion,
                'autor' => trim($row['autor_nombre'] . ' ' . $row['autor_apellido']),
                'fecha' => $row['fecha_publicacion'],
                'categoria' => $row['categoria'],
                'etiquetas' => $etiquetas_array,
                'imagen' => !empty($row['imagen_portada']) ? $row['imagen_portada'] : 'https://images.pexels.com/photos/3184465/pexels-photo-3184465.jpeg?auto=compress&cs=tinysrgb&w=800',
                'tiempo_lectura' => $row['tiempo_lectura'] ?? 5,
                'vistas' => $row['visualizaciones'] ?? 0,
                'slug' => $row['slug']
            ];
            
            $blogs[] = $blog;
        }
        $stmt->close();
    }
}

// Obtener categorías únicas de la base de datos
$categorias = ['Todas'];
if ($conexion) {
    $query_cats = "SELECT DISTINCT categoria FROM blogs WHERE estado = 'publicado' ORDER BY categoria";
    $result_cats = $conexion->query($query_cats);
    if ($result_cats) {
        while ($row = $result_cats->fetch_assoc()) {
            $categorias[] = $row['categoria'];
        }
    }
}

// Obtener etiquetas populares
$etiquetas_populares = [];
if ($conexion) {
    $query_tags = "
        SELECT be.etiqueta, COUNT(*) as uso_count 
        FROM blog_etiquetas be 
        JOIN blogs b ON be.blog_id = b.id 
        WHERE b.estado = 'publicado' 
        GROUP BY be.etiqueta 
        ORDER BY uso_count DESC, be.etiqueta ASC 
        LIMIT 15
    ";
    $result_tags = $conexion->query($query_tags);
    if ($result_tags) {
        while ($row = $result_tags->fetch_assoc()) {
            $etiquetas_populares[] = $row['etiqueta'];
        }
    }
}

// Obtener blog destacado (el más reciente o más visto)
$blog_destacado = null;
if (!empty($blogs)) {
    $blog_destacado = $blogs[0]; // El primero según el ordenamiento actual
}

// Cerrar conexión
if ($conexion) {
    $conexion->close();
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blog - YoPracticando</title>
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
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: #f5f7ff;
            color: #333;
            overflow-x: hidden;
        }

        /* Ocultar ventanas emergentes o modales del navbar */
        .modal, .popup, .overlay, .sidebar-modal, .navbar-modal {
            display: none !important;
        }

        /* Ocultar específicamente elementos que podrían ser la ventana emergente */
        .navbar-overlay, .nav-modal, .mobile-nav-overlay {
            display: none !important;
        }

        /* Prevenir que elementos con z-index altos interfieran */
        .container, .main-content, .hero-section {
            position: relative;
            z-index: 1;
        }

        /* Asegurar que el body no tenga overflow hidden que pueda causar modales */
        body.modal-open, body.nav-open {
            overflow: auto !important;
        }

        .section {
            padding: 1rem 0;
            position: relative;
            overflow: hidden;
        }

        .section-blue {
            background-color: #ebf3ff;
            position: relative;
        }

        .section-blue::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: radial-gradient(circle at 20% 30%, rgba(74, 144, 255, 0.1) 0%, transparent 80%);
            z-index: 0;
        }

        .section-white {
            background-color: #ffffff;
        }

        .container {
            max-width: 1300px;
            margin: 0 auto;
            padding: 0 2rem;
            width: 100%;
            position: relative;
            z-index: 1;
        }

        /* Hero Section */
        .hero-section {
            padding-top: 3rem;
            padding-bottom: 4rem;
            background-image: linear-gradient(135deg, #f5f7ff 0%, #e1e9ff 100%);
            position: relative;
        }

        .hero-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image:
                radial-gradient(circle at 10% 20%, rgba(74, 144, 255, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 90% 80%, rgba(74, 144, 255, 0.15) 0%, transparent 40%);
            z-index: 0;
        }

        .hero-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .hero-title {
            font-size: 3.5rem;
            font-weight: 700;
            color: #2a2a5a;
            margin-bottom: 1rem;
            text-align: center;
            position: relative;
            line-height: 1.2;
        }

        .hero-title::after {
            content: "";
            position: absolute;
            bottom: -15px;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 5px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            border-radius: 3px;
        }

        .subtitle {
            font-size: 1.25rem;
            color: #555;
            margin-bottom: 3rem;
            text-align: center;
            margin-top: 1.5rem;
        }

        /* Search Section */
        .search-wrapper {
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
            margin-bottom: 2rem;
        }

        .search-section {
            display: flex;
            width: 100%;
            gap: 1rem;
            margin-top: 2rem;
            background: white;
            padding: 0.75rem;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0, 102, 255, 0.1);
        }

        .search-input {
            flex: 2;
            position: relative;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            overflow: hidden;
            background-color: #f5f7ff;
            transition: all 0.3s ease;
        }

        .search-input:focus-within {
            box-shadow: 0 4px 10px rgba(0, 102, 255, 0.1);
            border-color: #0066ff;
            background-color: white;
        }

        .search-icon {
            position: absolute;
            left: 1.25rem;
            top: 50%;
            transform: translateY(-50%);
            color: #0066ff;
            font-size: 1rem;
        }

        .search-input input {
            width: 100%;
            padding: 1.1rem 1rem 1.1rem 3.5rem;
            border: none;
            outline: none;
            font-size: 1rem;
            background: transparent;
        }

        .filter-dropdown {
            flex: 1;
            position: relative;
        }

        .filter-dropdown select {
            width: 100%;
            padding: 1.1rem 2.5rem 1.1rem 1.25rem;
            appearance: none;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            outline: none;
            background-color: #f5f7ff;
            font-size: 1rem;
            color: #4b5563;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .filter-dropdown select:focus {
            box-shadow: 0 4px 10px rgba(0, 102, 255, 0.1);
            border-color: #0066ff;
            background-color: white;
        }

        .dropdown-icon {
            position: absolute;
            right: 1.25rem;
            top: 50%;
            transform: translateY(-50%);
            pointer-events: none;
            color: #6b7280;
        }

        .search-button {
            background: linear-gradient(90deg, #0066ff, #0052cc);
            color: white;
            border: none;
            border-radius: 12px;
            padding: 1rem 1.5rem;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 120px;
        }

        .search-button:hover {
            background: linear-gradient(90deg, #0052cc, #004099);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 102, 255, 0.25);
        }

        /* Main Content Layout */
        .main-content {
            display: flex;
            gap: 2.5rem;
            max-width: 1300px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        .content-area {
            flex: 2;
        }

        .sidebar {
            flex: 0 0 300px;
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
            height: fit-content;
            position: sticky;
            top: 2rem;
        }

        /* Sidebar Styles */
        .sidebar-section {
            margin-bottom: 2.5rem;
        }

        .sidebar-section:last-child {
            margin-bottom: 0;
        }

        .sidebar-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e0e7ff;
        }

        .category-list {
            list-style: none;
        }

        .category-item {
            margin-bottom: 0.75rem;
        }

        .category-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem 1rem;
            background-color: #f5f7ff;
            border-radius: 10px;
            text-decoration: none;
            color: #4b5563;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .category-link:hover,
        .category-link.active {
            background-color: #0066ff;
            color: white;
            transform: translateX(5px);
        }

        .category-count {
            background-color: #e0e7ff;
            color: #0066ff;
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-weight: 600;
        }

        .category-link:hover .category-count,
        .category-link.active .category-count {
            background-color: rgba(255, 255, 255, 0.2);
            color: white;
        }

        .tags-container {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .tag {
            background-color: #f0f5ff;
            color: #0066ff;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 500;
            transition: all 0.3s ease;
            border: 1px solid #e0e7ff;
            /* Truncar etiquetas largas */
            max-width: 120px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .tag:hover,
        .tag.active {
            background-color: #0066ff;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0, 102, 255, 0.2);
        }

        /* Blog Cards */
        .blogs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .blog-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
            transition: all 0.4s ease;
            border: 1px solid rgba(0, 102, 255, 0.1);
            cursor: pointer;
        }

        .blog-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
        }

        .blog-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            transition: transform 0.4s ease;
        }

        .blog-card:hover .blog-image {
            transform: scale(1.05);
        }

        .blog-content {
            padding: 1.5rem;
        }

        .blog-meta {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
            font-size: 0.875rem;
        }

        .blog-category {
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.75rem;
        }

        .blog-date {
            color: #6b7280;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .blog-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 0.75rem;
            line-height: 1.4;
            transition: color 0.3s ease;
            /* CORRECCIÓN: Truncar título a 2 líneas máximo */
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
            word-wrap: break-word;
            word-break: break-word;
            min-height: 2.8em; /* Altura mínima para mantener consistencia */
        }

        .blog-card:hover .blog-title {
            color: #0066ff;
        }

        .blog-description {
            color: #6b7280;
            line-height: 1.6;
            margin-bottom: 1rem;
            font-size: 0.95rem;
            /* CORRECCIÓN: Truncar descripción a 3 líneas máximo */
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
            word-wrap: break-word;
            word-break: break-word;
            min-height: 4.8em; /* Altura mínima para mantener consistencia */
        }

        .blog-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 1rem;
            border-top: 1px solid #f0f5ff;
        }

        .blog-author {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #4b5563;
            font-size: 0.875rem;
        }

        .blog-stats {
            display: flex;
            align-items: center;
            gap: 1rem;
            color: #6b7280;
            font-size: 0.875rem;
        }

        .stat-item {
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .blog-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 1rem;
            overflow: hidden; /* CORRECCIÓN: Evitar desbordamiento */
        }

        .blog-tag {
            background-color: #f0f5ff;
            color: #0066ff;
            padding: 0.25rem 0.5rem;
            border-radius: 15px;
            font-size: 0.75rem;
            text-decoration: none;
            transition: all 0.3s ease;
            /* CORRECCIÓN: Truncar etiquetas largas */
            max-width: 120px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            word-break: break-all;
        }

        .blog-tag:hover {
            background-color: #0066ff;
            color: white;
        }

        /* CORRECCIÓN: Limitar etiquetas visibles en las cards */
        .blog-tags .blog-tag:nth-child(n+5) {
            display: none;
        }

        /* Results Header */
        .results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding: 1.5rem 2rem;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .results-count {
            color: #6b7280;
            font-size: 0.95rem;
        }

        .sort-dropdown {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .sort-dropdown select {
            padding: 0.5rem 1rem;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background-color: white;
            font-size: 0.9rem;
            cursor: pointer;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            margin-top: 3rem;
        }

        .pagination-btn {
            padding: 0.75rem 1rem;
            border: 1px solid #e5e7eb;
            background: white;
            color: #4b5563;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .pagination-btn:hover,
        .pagination-btn.active {
            background: #0066ff;
            color: white;
            border-color: #0066ff;
        }

        .pagination-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* No Results */
        .no-results {
            text-align: center;
            padding: 4rem 2rem;
            background: white;
            border-radius: 20px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
        }

        .no-results-icon {
            font-size: 4rem;
            color: #e0e7ff;
            margin-bottom: 1rem;
        }

        .no-results-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 0.5rem;
        }

        .no-results-text {
            color: #6b7280;
            margin-bottom: 2rem;
        }

        .clear-filters-btn {
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .clear-filters-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 102, 255, 0.25);
        }

        /* Featured Blog */
        .featured-blog {
            background: linear-gradient(135deg, #0066ff, #00c6ff);
            color: white;
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 3rem;
            position: relative;
            overflow: hidden;
        }

        .featured-blog::before {
            content: "";
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            z-index: 1;
        }

        .featured-content {
            position: relative;
            z-index: 2;
        }

        .featured-badge {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
            display: inline-block;
            margin-bottom: 1rem;
        }

        .featured-title {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 1rem;
            line-height: 1.3;
            /* CORRECCIÓN: Truncar título a 2 líneas máximo */
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .featured-description {
            font-size: 1.1rem;
            line-height: 1.6;
            margin-bottom: 1.5rem;
            opacity: 0.9;
            /* CORRECCIÓN: Truncar descripción a 3 líneas máximo */
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
            word-wrap: break-word;
            word-break: break-word;
        }

        .featured-btn {
            background: white;
            color: #0066ff;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .featured-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .main-content {
                flex-direction: column;
            }

            .sidebar {
                order: -1;
                flex: none;
                position: static;
            }

            .blogs-grid {
                grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            }
        }

        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.5rem;
            }

            .search-section {
                flex-direction: column;
            }

            .blogs-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .results-header {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }

            .container {
                padding: 0 1rem;
            }

            .main-content {
                padding: 0 1rem;
            }

            .sidebar {
                padding: 1.5rem;
            }

            /* CORRECCIÓN: Ajustes móviles para truncado */
            .blog-title {
                font-size: 1.1rem;
                min-height: 2.4em;
            }

            .blog-description {
                font-size: 0.9rem;
                min-height: 4.2em;
            }

            .featured-title {
                font-size: 1.5rem;
            }

            .featured-description {
                font-size: 1rem;
            }
        }

        /* Animaciones */
        .fade-in {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.8s ease-out, transform 0.8s ease-out;
        }

        .fade-in.visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* Loading states */
        .loading {
            text-align: center;
            padding: 2rem;
            color: #6b7280;
        }

        .loading-spinner {
            display: inline-block;
            width: 2rem;
            height: 2rem;
            border: 3px solid #f3f4f6;
            border-top: 3px solid #0066ff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>

<body>
    <!-- Hero Section -->
    <section class="hero-section">
        <div class="hero-bg"></div>
        <div class="container hero-container">
            <h1 class="hero-title fade-in">Blog de Carrera</h1>
            <div class="subtitle fade-in">Descubre consejos, tendencias y recursos para impulsar tu desarrollo profesional</div>

            <div class="search-wrapper">
                <form method="GET" action="blog.php" class="search-section fade-in">
                    <div class="search-input">
                        <span class="search-icon">
                            <i class="fas fa-search"></i>
                        </span>
                        <input type="text" name="busqueda" value="<?php echo htmlspecialchars($busqueda); ?>" placeholder="Buscar artículos...">
                    </div>

                    <div class="filter-dropdown">
                        <select name="categoria" onchange="this.form.submit()">
                            <?php foreach ($categorias as $categoria): ?>
                                <option value="<?php echo strtolower(str_replace(' ', '-', $categoria)); ?>" 
                                        <?php echo ($categoria_filtro === strtolower(str_replace(' ', '-', $categoria))) ? 'selected' : ''; ?>>
                                    <?php echo $categoria; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="dropdown-icon">
                            <i class="fas fa-chevron-down"></i>
                        </span>
                    </div>

                    <div class="filter-dropdown">
                        <select name="orden" onchange="this.form.submit()">
                            <option value="reciente" <?php echo ($orden === 'reciente') ? 'selected' : ''; ?>>Más recientes</option>
                            <option value="popular" <?php echo ($orden === 'popular') ? 'selected' : ''; ?>>Más populares</option>
                            <option value="alphabetical" <?php echo ($orden === 'alphabetical') ? 'selected' : ''; ?>>A-Z</option>
                        </select>
                        <span class="dropdown-icon">
                            <i class="fas fa-sort"></i>
                        </span>
                    </div>

                    <button type="submit" class="search-button">
                        <i class="fas fa-search"></i>
                    </button>
                </form>
            </div>
        </div>
    </section>

    <section class="section section-white">
        <div class="main-content">
            <!-- Sidebar -->
            <aside class="sidebar">
                <!-- Categorías -->
                <div class="sidebar-section">
                    <h3 class="sidebar-title">Categorías</h3>
                    <ul class="category-list">
                        <?php foreach ($categorias as $index => $categoria): ?>
                            <li class="category-item">
                                <a href="?categoria=<?php echo urlencode(strtolower(str_replace(' ', '-', $categoria))); ?>&busqueda=<?php echo urlencode($busqueda); ?>&orden=<?php echo urlencode($orden); ?>" 
                                   class="category-link <?php echo ($categoria_filtro === strtolower(str_replace(' ', '-', $categoria)) || ($categoria === 'Todas' && $categoria_filtro === 'todas')) ? 'active' : ''; ?>">
                                    <span><?php echo $categoria; ?></span>
                                    <span class="category-count">
                                        <?php 
                                        if ($categoria === 'Todas') {
                                            echo count($blogs);
                                        } else {
                                            // Contar blogs de esta categoría
                                            $count = 0;
                                            foreach ($blogs as $blog) {
                                                if ($blog['categoria'] === $categoria) $count++;
                                            }
                                            echo $count;
                                        }
                                        ?>
                                    </span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- Etiquetas Populares -->
                <div class="sidebar-section">
                    <h3 class="sidebar-title">Etiquetas Populares</h3>
                    <div class="tags-container">
                        <?php foreach ($etiquetas_populares as $etiqueta): ?>
                            <a href="?etiqueta=<?php echo urlencode($etiqueta); ?>&busqueda=<?php echo urlencode($busqueda); ?>&categoria=<?php echo urlencode($categoria_filtro); ?>&orden=<?php echo urlencode($orden); ?>" 
                               class="tag <?php echo ($etiqueta_filtro === $etiqueta) ? 'active' : ''; ?>">#<?php echo htmlspecialchars($etiqueta); ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Artículos Recientes -->
                <div class="sidebar-section">
                    <h3 class="sidebar-title">Artículos Recientes</h3>
                    <div class="recent-posts">
                        <?php 
                        $blogs_recientes = array_slice($blogs, 0, 3);
                        foreach ($blogs_recientes as $blog): 
                        ?>
                            <div style="margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #f0f5ff;">
                                <h4 style="font-size: 0.9rem; line-height: 1.4; margin-bottom: 0.5rem;">
                                    <a href="blog-detalle.php?slug=<?php echo urlencode($blog['slug']); ?>" 
                                       style="color: #2a2a5a; text-decoration: none;"><?php echo htmlspecialchars($blog['titulo']); ?></a>
                                </h4>
                                <div style="font-size: 0.8rem; color: #6b7280;">
                                    <i class="fas fa-calendar-alt"></i> <?php echo date('d M Y', strtotime($blog['fecha'])); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php if (empty($blogs_recientes)): ?>
                            <p style="color: #6b7280; font-size: 0.9rem; text-align: center;">
                                No hay artículos publicados aún.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>

            <!-- Content Area -->
            <div class="content-area">
                <!-- Featured Blog -->
                <?php if ($blog_destacado): ?>
                <div class="featured-blog fade-in">
                    <div class="featured-content">
                        <span class="featured-badge">
                            <i class="fas fa-star"></i> Artículo Destacado
                        </span>
                        <h2 class="featured-title"><?php echo htmlspecialchars($blog_destacado['titulo']); ?></h2>
                        <p class="featured-description"><?php echo htmlspecialchars($blog_destacado['descripcion']); ?></p>
                        <a href="blog-detalle.php?slug=<?php echo urlencode($blog_destacado['slug']); ?>" class="featured-btn">Leer artículo completo</a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Results Header -->
                <div class="results-header fade-in">
                    <div class="results-count">
                        Mostrando <span id="resultsCount"><?php echo count($blogs); ?></span> artículos
                        <?php if (!empty($busqueda)): ?>
                            para "<?php echo htmlspecialchars($busqueda); ?>"
                        <?php endif; ?>
                        <?php if ($categoria_filtro !== 'todas'): ?>
                            en <?php echo htmlspecialchars(str_replace('-', ' ', ucwords($categoria_filtro))); ?>
                        <?php endif; ?>
                    </div>
                    <div class="sort-dropdown">
                        <?php if (!empty($busqueda) || $categoria_filtro !== 'todas' || !empty($etiqueta_filtro)): ?>
                            <a href="blog.php" style="color: #2563eb; text-decoration: none; margin-right: 1rem;">
                                <i class="fas fa-times"></i> Limpiar filtros
                            </a>
                        <?php endif; ?>
                        <label for="sortOrder">Ordenar por:</label>
                        <select id="sortOrder" onchange="updateSort(this.value)">
                            <option value="reciente" <?php echo ($orden === 'reciente') ? 'selected' : ''; ?>>Fecha (Más reciente)</option>
                            <option value="antiguo" <?php echo ($orden === 'antiguo') ? 'selected' : ''; ?>>Fecha (Más antiguo)</option>
                            <option value="popular" <?php echo ($orden === 'popular') ? 'selected' : ''; ?>>Popularidad</option>
                            <option value="alphabetical" <?php echo ($orden === 'alphabetical') ? 'selected' : ''; ?>>Título A-Z</option>
                        </select>
                    </div>
                </div>

                <!-- Blogs Grid -->
                <?php if (!empty($blogs)): ?>
                <div class="blogs-grid" id="blogsContainer">
                    <?php foreach ($blogs as $blog): ?>
                        <article class="blog-card fade-in" onclick="window.location.href='blog-detalle.php?slug=<?php echo urlencode($blog['slug']); ?>'">
                            <img src="<?php echo htmlspecialchars($blog['imagen']); ?>" alt="<?php echo htmlspecialchars($blog['titulo']); ?>" class="blog-image">
                            
                            <div class="blog-content">
                                <div class="blog-meta">
                                    <span class="blog-category"><?php echo htmlspecialchars($blog['categoria']); ?></span>
                                    <span class="blog-date">
                                        <i class="fas fa-calendar-alt"></i>
                                        <?php echo date('d M Y', strtotime($blog['fecha'])); ?>
                                    </span>
                                </div>

                                <h2 class="blog-title"><?php echo htmlspecialchars($blog['titulo']); ?></h2>
                                <p class="blog-description"><?php echo htmlspecialchars($blog['descripcion']); ?></p>

                                <?php if (!empty($blog['etiquetas'])): ?>
                                <div class="blog-tags">
                                    <?php foreach (array_slice($blog['etiquetas'], 0, 4) as $etiqueta): ?>
                                        <a href="?etiqueta=<?php echo urlencode($etiqueta); ?>" class="blog-tag" onclick="event.stopPropagation();">#<?php echo htmlspecialchars($etiqueta); ?></a>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>

                                <div class="blog-footer">
                                    <div class="blog-author">
                                        <i class="fas fa-user-circle"></i>
                                        <span><?php echo htmlspecialchars($blog['autor']); ?></span>
                                    </div>
                                    <div class="blog-stats">
                                        <div class="stat-item">
                                            <i class="fas fa-clock"></i>
                                            <span><?php echo $blog['tiempo_lectura']; ?> min</span>
                                        </div>
                                        <div class="stat-item">
                                            <i class="fas fa-eye"></i>
                                            <span><?php echo number_format($blog['vistas']); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <!-- No Results -->
                <div class="no-results" id="noResults">
                    <i class="fas fa-search no-results-icon"></i>
                    <h3 class="no-results-title">No se encontraron artículos</h3>
                    <p class="no-results-text">
                        <?php if (!empty($busqueda) || $categoria_filtro !== 'todas' || !empty($etiqueta_filtro)): ?>
                            No hay artículos que coincidan con tus criterios de búsqueda.
                        <?php else: ?>
                            Aún no hay artículos publicados en el blog.
                        <?php endif; ?>
                    </p>
                    <?php if (!empty($busqueda) || $categoria_filtro !== 'todas' || !empty($etiqueta_filtro)): ?>
                        <a href="blog.php" class="clear-filters-btn">Limpiar filtros</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Pagination -->
                <?php if (count($blogs) >= 12): ?>
                <div class="pagination fade-in">
                    <a href="#" class="pagination-btn" data-page="prev">
                        <i class="fas fa-chevron-left"></i> Anterior
                    </a>
                    <a href="#" class="pagination-btn active" data-page="1">1</a>
                    <a href="#" class="pagination-btn" data-page="2">2</a>
                    <a href="#" class="pagination-btn" data-page="3">3</a>
                    <a href="#" class="pagination-btn" data-page="next">
                        Siguiente <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ocultar cualquier ventana emergente que pueda estar abierta
            const modals = document.querySelectorAll('.modal, .popup, .overlay, .sidebar-modal, .navbar-modal, .navbar-overlay, .nav-modal, .mobile-nav-overlay');
            modals.forEach(modal => {
                modal.style.display = 'none';
                modal.classList.remove('show', 'active', 'open');
            });

            // Cerrar cualquier menú móvil que pueda estar abierto
            const mobileMenus = document.querySelectorAll('[class*="mobile"], [class*="nav-open"], [class*="menu-open"]');
            mobileMenus.forEach(menu => {
                menu.classList.remove('active', 'open', 'show');
            });

            // Inicializar animaciones
            initAnimations();

            // Manejar cambio de ordenamiento
            window.updateSort = function(newOrder) {
                const url = new URL(window.location);
                url.searchParams.set('orden', newOrder);
                window.location.href = url.toString();
            };
        });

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

        // Paginación simulada
        document.querySelectorAll('.pagination-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                document.querySelectorAll('.pagination-btn').forEach(b => b.classList.remove('active'));
                if (!isNaN(this.dataset.page)) {
                    this.classList.add('active');
                }
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });
    </script>

    <?php include './footer.php'; ?>
</body>

</html>