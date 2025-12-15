<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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
    // Si no hay sesión, redirigir al login correspondiente
    header("Location: lo.php");
    exit;
}

// Incluir los componentes según el tipo de usuario
if ($tipo_usuario === 'blogger') {
    include './userbar-blogger.php';
    include './sidebar-blogger.php';
} elseif ($tipo_usuario === 'admin') {
    include './sidebar-admin.php';
} elseif ($tipo_usuario === 'manager') {
    include './manager-sidebar.php';
}

require_once 'functions.php';

// Función para formatear fechas en español
function formatearFechaEspanol($fecha)
{
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Sin fecha';
    }

    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Sin fecha';
    }

    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
}

// Función para calcular tiempo relativo
function tiempoRelativo($fecha) {
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Sin fecha';
    }
    
    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Sin fecha';
    }
    
    $ahora = new DateTime();
    $diferencia = $ahora->diff($fecha_dt);
    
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
    } elseif ($diferencia->days < 365) {
        $meses = floor($diferencia->days / 30);
        return "Hace " . $meses . " mes" . ($meses > 1 ? "es" : "");
    } else {
        $años = floor($diferencia->days / 365);
        return "Hace " . $años . " año" . ($años > 1 ? "s" : "");
    }
}

// Obtener mensajes de éxito o error de la sesión
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : null;
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener parámetros de filtro y búsqueda
$estado_filtro = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
$busqueda = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';
$orden = isset($_GET['orden']) ? $_GET['orden'] : 'reciente';

// Construir consulta SQL según el tipo de usuario
$where_conditions = [];
$params = [];
$param_types = "";

// Si es blogger, solo mostrar sus blogs
// Si es admin o manager, mostrar todos los blogs
if ($tipo_usuario === 'blogger') {
    $where_conditions[] = "b.blogger_id = ?";
    $params[] = $usuario_id;
    $param_types .= "i";
}

// Filtro por estado
if ($estado_filtro !== 'todos') {
    switch ($estado_filtro) {
        case 'publicados':
            $where_conditions[] = "b.estado = 'publicado'";
            break;
        case 'borradores':
            $where_conditions[] = "b.estado = 'borrador'";
            break;
        case 'archivados':
            $where_conditions[] = "b.estado = 'archivado'";
            break;
    }
}

// Filtro de búsqueda
if (!empty($busqueda)) {
    $where_conditions[] = "(b.titulo LIKE ? OR b.contenido LIKE ? OR b.categoria LIKE ?)";
    $busqueda_param = "%" . $busqueda . "%";
    $params = array_merge($params, [$busqueda_param, $busqueda_param, $busqueda_param]);
    $param_types .= "sss";
}

// Orden
$order_by = "b.fecha_creacion DESC"; // Por defecto más reciente
if ($orden === 'antiguo') {
    $order_by = "b.fecha_creacion ASC";
}

// Construir WHERE clause
$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Consulta principal
$sql = "SELECT 
    b.id,
    b.blogger_id,
    b.titulo,
    b.slug,
    b.categoria,
    b.estado,
    b.fecha_publicacion,
    b.fecha_creacion,
    b.fecha_actualizacion,
    b.visualizaciones,
    b.tiempo_lectura,
    b.imagen_portada,
    GROUP_CONCAT(be.etiqueta SEPARATOR ', ') as etiquetas,
    CONCAT(ru.nombre, ' ', ru.apellido) as autor_nombre
FROM blogs b
LEFT JOIN blog_etiquetas be ON b.id = be.blog_id
LEFT JOIN registro_usuarios ru ON b.blogger_id = ru.id
$where_clause
GROUP BY b.id
ORDER BY " . $order_by;

$stmt = $conexion->prepare($sql);
if (!$stmt) {
    error_log("Error al preparar consulta: " . $conexion->error);
    $blogs = [];
} else {
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    
    $stmt->execute();
    $resultado = $stmt->get_result();
    $blogs = $resultado->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Obtener estadísticas generales
if ($tipo_usuario === 'blogger') {
    $stats_sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN estado = 'publicado' THEN 1 ELSE 0 END) as publicados,
        SUM(CASE WHEN estado = 'borrador' THEN 1 ELSE 0 END) as borradores,
        SUM(CASE WHEN estado = 'archivado' THEN 1 ELSE 0 END) as archivados,
        COALESCE(SUM(visualizaciones), 0) as total_visualizaciones
    FROM blogs WHERE blogger_id = ?";
    
    $stmt_stats = $conexion->prepare($stats_sql);
    $stmt_stats->bind_param("i", $usuario_id);
} else {
    // Para admin y manager, mostrar estadísticas globales
    $stats_sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN estado = 'publicado' THEN 1 ELSE 0 END) as publicados,
        SUM(CASE WHEN estado = 'borrador' THEN 1 ELSE 0 END) as borradores,
        SUM(CASE WHEN estado = 'archivado' THEN 1 ELSE 0 END) as archivados,
        COALESCE(SUM(visualizaciones), 0) as total_visualizaciones
    FROM blogs";
    
    $stmt_stats = $conexion->prepare($stats_sql);
}

$stmt_stats->execute();
$stats = $stmt_stats->get_result()->fetch_assoc();
$stmt_stats->close();

$conexion->close();

// Asegurar que las estadísticas no sean null
$stats['total'] = (int)($stats['total'] ?? 0);
$stats['publicados'] = (int)($stats['publicados'] ?? 0);
$stats['borradores'] = (int)($stats['borradores'] ?? 0);
$stats['archivados'] = (int)($stats['archivados'] ?? 0);
$stats['total_visualizaciones'] = (int)($stats['total_visualizaciones'] ?? 0);

$datos_completos = true;
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis blogs - <?php echo ucfirst($tipo_usuario); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background-color: #f0f5ff;
        }

        .contenedor-principal {
            position: absolute;
            left: 70px;
            right: 0;
            transition: left 0.3s ease-in-out;
            min-height: 100vh;
            padding: 20px;
            width: auto;
        }

        .sidebar:hover+.contenedor-principal {
            left: 250px;
        }

        .contenido {
            max-width: 1000px;
            margin: 0 auto;
        }

        .header-seccion {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
        }

        .subtitulo {
            color: #6b7280;
            font-size: 0.9rem;
            margin-top: 0.25rem;
        }

        .stats-summary {
            display: flex;
            gap: 2rem;
            font-size: 0.875rem;
            color: #6b7280;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            display: block;
            font-size: 1.25rem;
            font-weight: 600;
            color: #2563eb;
        }

        .filtros-contenedor,
        .contenedor-tabla,
        .alerta {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 25px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }

        .filtros-contenedor:hover,
        .contenedor-tabla:hover,
        .alerta:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        .filtros-superior {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .grupo-filtro {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .select-filtro {
            padding: 12px 15px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.25s;
            background-color: #f8fafc;
            color: #000000;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23000000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 16px;
            padding-right: 40px;
            appearance: none;
        }

        .select-filtro:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .busqueda {
            display: flex;
            align-items: center;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            padding: 0 15px;
            background-color: #f8fafc;
            transition: all 0.25s;
        }

        .busqueda:focus-within {
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .busqueda input {
            border: none;
            outline: none;
            padding: 12px 15px 12px 0.5rem;
            font-size: 14px;
            background-color: transparent;
            width: 200px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 1rem;
            font-size: 0.9rem;
            font-weight: 600;
            color: #000000;
            background: #f8fafc;
            border-bottom: 2px solid #e0e7ff;
        }

        td {
            padding: 1rem;
            font-size: 0.9rem;
            color: #000000;
            border-bottom: 1px solid #e0e7ff;
            vertical-align: top;
        }

        td a {
            color: #2563eb;
            text-decoration: none;
            transition: color 0.2s;
        }

        td a:hover {
            color: #1d4ed8;
            text-decoration: underline;
        }

        .titulo-blog {
            font-weight: 600;
            max-width: 250px;
        }

        .titulo-blog a {
            color: #1f2937;
            text-decoration: none;
        }

        .titulo-blog a:hover {
            color: #2563eb;
        }

        .autor-nombre {
            font-size: 0.75rem;
            color: #6b7280;
            margin-top: 0.25rem;
        }

        .categoria-badge {
            background-color: #e0e7ff;
            color: #3730a3;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .etiquetas-lista {
            font-size: 0.75rem;
            color: #6b7280;
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .boton-crear {
            background: #2563eb;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.25s;
            box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
        }

        .boton-crear:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 6px 10px rgba(37, 99, 235, 0.4);
        }

        .estado-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .estado-publicado {
            background: #dcfce7;
            color: #166534;
        }

        .estado-borrador {
            background: #fef3c7;
            color: #92400e;
        }

        .estado-archivado {
            background: #e5e7eb;
            color: #4b5563;
        }

        .visualizaciones {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            color: #6b7280;
            font-size: 0.875rem;
        }

        .tiempo-lectura {
            color: #6b7280;
            font-size: 0.75rem;
        }

        .acciones-contenedor {
            position: relative;
            display: inline-block;
        }

        .btn-acciones {
            background: none;
            border: none;
            cursor: pointer;
            color: #6b7280;
            font-size: 1.25rem;
            padding: 0.25rem;
            border-radius: 0.25rem;
            transition: background-color 0.2s;
        }

        .btn-acciones:hover {
            background-color: #e0e7ff;
            color: #2563eb;
        }

        .menu-acciones {
            position: absolute;
            right: 0;
            top: 100%;
            z-index: 10;
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            min-width: 160px;
            display: none;
            overflow: hidden;
            border: 1.5px solid #e0e7ff;
        }

        .menu-acciones.activo {
            display: block;
        }

        .accion-item {
            padding: 0.75rem 1rem;
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #000000;
            cursor: pointer;
            transition: background-color 0.2s, color 0.2s;
            text-decoration: none;
        }

        .accion-item:hover {
            background-color: #f8fafc;
        }

        .accion-item i {
            width: 16px;
        }

        .accion-editar:hover {
            color: #2563eb;
        }

        .accion-eliminar:hover {
            color: #dc2626;
        }

        .accion-ver:hover {
            color: #3b82f6;
        }

        .divider {
            height: 1px;
            background-color: #e0e7ff;
            margin: 0.25rem 0;
        }

        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            color: #6b7280;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #d1d5db;
        }

        .empty-state h3 {
            font-size: 1.25rem;
            margin-bottom: 0.5rem;
            color: #374151;
        }

        .empty-state p {
            margin-bottom: 1.5rem;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 15px 10px;
                width: 100%;
            }

            .header-seccion {
                padding: 15px;
                margin-bottom: 15px;
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .titulo {
                font-size: 1.4rem;
            }

            .stats-summary {
                gap: 1rem;
                flex-wrap: wrap;
            }

            .boton-crear {
                width: 100%;
                justify-content: center;
                padding: 10px;
            }

            .filtros-contenedor,
            .contenedor-tabla {
                padding: 15px;
                margin-bottom: 15px;
                border-radius: 10px;
            }

            .filtros-contenedor:hover,
            .contenedor-tabla:hover {
                transform: none;
            }

            .filtros-superior {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .grupo-filtro {
                width: 100%;
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }

            .select-filtro,
            .busqueda {
                width: 100%;
            }

            .busqueda input {
                width: 100%;
            }

            .tabla-desktop {
                display: none;
            }

            .tarjetas-mobile {
                display: block;
            }

            .tarjeta-blog {
                background: white;
                border-radius: 10px;
                border: 1px solid #e0e7ff;
                padding: 15px;
                margin-bottom: 15px;
                position: relative;
                transition: transform 0.2s, box-shadow 0.2s;
            }

            .tarjeta-blog:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            }

            .tarjeta-header {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                margin-bottom: 10px;
            }

            .tarjeta-titulo {
                font-weight: 600;
                font-size: 1rem;
                margin-bottom: 5px;
                color: #1f2937;
                flex: 1;
                padding-right: 10px;
            }

            .tarjeta-titulo a {
                color: inherit;
                text-decoration: none;
            }

            .tarjeta-titulo a:hover {
                color: #2563eb;
            }

            .tarjeta-estado {
                flex-shrink: 0;
            }

            .tarjeta-info {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 10px;
                margin-bottom: 15px;
            }

            .tarjeta-info-item {
                display: flex;
                flex-direction: column;
            }

            .tarjeta-label {
                font-size: 0.75rem;
                color: #6b7280;
                margin-bottom: 3px;
                text-transform: uppercase;
                font-weight: 500;
            }

            .tarjeta-valor {
                font-size: 0.875rem;
            }

            .tarjeta-acciones {
                position: absolute;
                top: 15px;
                right: 15px;
            }

            .empty-state {
                padding: 2rem 1rem;
            }

            .empty-state i {
                font-size: 2rem;
            }
        }

        .tabla-desktop {
            display: block;
        }

        .tarjetas-mobile {
            display: none;
        }

        @media (max-width: 768px) {
            .tabla-desktop {
                display: none;
            }

            .tarjetas-mobile {
                display: block;
            }
        }
    </style>
</head>

<body>
    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <div>
                    <h1 class="titulo">
                        <?php 
                        if ($tipo_usuario === 'blogger') {
                            echo 'Mis blogs';
                        } else {
                            echo 'Gestión de Blogs';
                        }
                        ?>
                    </h1>
                    <?php if ($tipo_usuario !== 'blogger'): ?>
                        <p class="subtitulo">Panel de administración - Todos los artículos</p>
                    <?php endif; ?>
                    <div class="stats-summary">
                        <div class="stat-item">
                            <span class="stat-number"><?php echo $stats['total']; ?></span>
                            <span>Total</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number"><?php echo $stats['publicados']; ?></span>
                            <span>Publicados</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number"><?php echo $stats['borradores']; ?></span>
                            <span>Borradores</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number"><?php echo number_format($stats['total_visualizaciones']); ?></span>
                            <span>Vistas</span>
                        </div>
                    </div>
                </div>
                <a href="crear-blog.php" class="boton-crear">
                    <i class="fas fa-plus"></i> Crear artículo
                </a>
            </div>

            <div class="filtros-contenedor">
                <form method="GET" action="">
                    <div class="filtros-superior">
                        <div class="grupo-filtro">
                            <select class="select-filtro" name="estado" id="estado-filtro" onchange="this.form.submit()">
                                <option value="todos" <?php echo $estado_filtro === 'todos' ? 'selected' : ''; ?>>Todos los estados</option>
                                <option value="publicados" <?php echo $estado_filtro === 'publicados' ? 'selected' : ''; ?>>Publicados</option>
                                <option value="borradores" <?php echo $estado_filtro === 'borradores' ? 'selected' : ''; ?>>Borradores</option>
                                <option value="archivados" <?php echo $estado_filtro === 'archivados' ? 'selected' : ''; ?>>Archivados</option>
                            </select>
                            <div class="busqueda">
                                <i class="fas fa-search" style="color: #9ca3af;"></i>
                                <input type="text" name="busqueda" placeholder="Buscar artículo" value="<?php echo htmlspecialchars($busqueda); ?>" />
                            </div>
                        </div>
                        <div class="grupo-filtro">
                            <span>Ordenar por</span>
                            <select class="select-filtro" name="orden" id="ordenar-por" onchange="this.form.submit()">
                                <option value="reciente" <?php echo $orden === 'reciente' ? 'selected' : ''; ?>>Más reciente</option>
                                <option value="antiguo" <?php echo $orden === 'antiguo' ? 'selected' : ''; ?>>Más antiguo</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Versión Desktop -->
            <div class="contenedor-tabla tabla-desktop">
                <?php if (empty($blogs)): ?>
                    <div class="empty-state">
                        <i class="fas fa-file-alt"></i>
                        <h3>No hay artículos <?php echo $tipo_usuario === 'blogger' ? 'aún' : 'registrados'; ?></h3>
                        <p><?php echo $tipo_usuario === 'blogger' ? 'Comienza a escribir y comparte tu conocimiento con la comunidad' : 'Los artículos aparecerán aquí cuando los bloggers los creen'; ?></p>
                        <?php if ($tipo_usuario === 'blogger'): ?>
                            <a href="crear-blog.php" class="boton-crear">
                                <i class="fas fa-plus"></i> Crear mi primer artículo
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>TÍTULO</th>
                                <?php if ($tipo_usuario !== 'blogger'): ?>
                                    <th>AUTOR</th>
                                <?php endif; ?>
                                <th>CATEGORÍA</th>
                                <th>ESTADO</th>
                                <th>VISUALIZACIONES</th>
                                <th>PUBLICADO</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($blogs as $blog): ?>
                                <tr>
                                    <td>
                                        <div class="titulo-blog">
                                            <a href="blog-detalle.php?id=<?php echo $blog['id']; ?>" title="<?php echo htmlspecialchars($blog['titulo']); ?>">
                                                <?php echo htmlspecialchars($blog['titulo']); ?>
                                            </a>
                                            <?php if (!empty($blog['etiquetas'])): ?>
                                                <div class="etiquetas-lista" title="<?php echo htmlspecialchars($blog['etiquetas']); ?>">
                                                    #<?php echo str_replace(', ', ' #', htmlspecialchars($blog['etiquetas'])); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <?php if ($tipo_usuario !== 'blogger'): ?>
                                        <td>
                                            <div class="autor-nombre">
                                                <i class="fas fa-user"></i>
                                                <?php echo htmlspecialchars($blog['autor_nombre'] ?? 'Sin autor'); ?>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="categoria-badge"><?php echo htmlspecialchars($blog['categoria']); ?></span>
                                    </td>
                                    <td>
                                        <span class="estado-badge estado-<?php echo $blog['estado']; ?>">
                                            <?php echo ucfirst($blog['estado']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="visualizaciones">
                                            <i class="fas fa-eye"></i>
                                            <?php echo number_format((int)($blog['visualizaciones'] ?? 0)); ?>
                                        </div>
                                        <div class="tiempo-lectura">
                                            <i class="fas fa-clock"></i>
                                            <?php echo (int)($blog['tiempo_lectura'] ?? 0); ?> min
                                        </div>
                                    </td>
                                    <td>
                                        <?php 
                                        if ($blog['estado'] === 'publicado' && $blog['fecha_publicacion']) {
                                            echo formatearFechaEspanol($blog['fecha_publicacion']);
                                        } else {
                                            echo '<span style="color: #6b7280;">Sin publicar</span>';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <div class="acciones-contenedor">
                                            <button class="btn-acciones">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <div class="menu-acciones">
                                                <a href="blog-detalle.php?id=<?php echo $blog['id']; ?>" class="accion-item accion-ver">
                                                    <i class="fas fa-eye"></i>
                                                    Ver
                                                </a>
                                                <?php if ($tipo_usuario === 'blogger' || $tipo_usuario === 'admin' || $tipo_usuario === 'manager'): ?>
                                        <a href="blogger-editar-blog.php?id=<?php echo $blog['id']; ?>" class="accion-item accion-editar">
                                            <i class="fas fa-edit"></i>
                                            Editar
                                        </a>
                                        <div class="divider"></div>
                                        <a href="#" class="accion-item accion-eliminar" onclick="eliminarBlog(<?php echo $blog['id']; ?>); return false;">
                                            <i class="fas fa-trash"></i>
                                            Eliminar
                                        </a>
                                    <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Versión Mobile -->
            <div class="tarjetas-mobile">
                <?php if (empty($blogs)): ?>
                    <div class="empty-state">
                        <i class="fas fa-file-alt"></i>
                        <h3>No hay artículos <?php echo $tipo_usuario === 'blogger' ? 'aún' : 'registrados'; ?></h3>
                        <p><?php echo $tipo_usuario === 'blogger' ? 'Comienza a escribir y comparte tu conocimiento con la comunidad' : 'Los artículos aparecerán aquí cuando los bloggers los creen'; ?></p>
                        <?php if ($tipo_usuario === 'blogger'): ?>
                            <a href="crear-blog.php" class="boton-crear">
                                <i class="fas fa-plus"></i> Crear mi primer artículo
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($blogs as $blog): ?>
                        <div class="tarjeta-blog">
                            <div class="tarjeta-header">
                                <div class="tarjeta-titulo">
                                    <a href="blog-detalle.php?id=<?php echo $blog['id']; ?>">
                                        <?php echo htmlspecialchars($blog['titulo']); ?>
                                    </a>
                                    <?php if ($tipo_usuario !== 'blogger'): ?>
                                        <div class="autor-nombre" style="margin-top: 5px;">
                                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($blog['autor_nombre'] ?? 'Sin autor'); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="tarjeta-estado">
                                    <span class="estado-badge estado-<?php echo $blog['estado']; ?>">
                                        <?php echo ucfirst($blog['estado']); ?>
                                    </span>
                                </div>
                            </div>

                            <div class="tarjeta-info">
                                <div class="tarjeta-info-item">
                                    <span class="tarjeta-label">Categoría</span>
                                    <span class="tarjeta-valor"><?php echo htmlspecialchars($blog['categoria']); ?></span>
                                </div>
                                <div class="tarjeta-info-item">
                                    <span class="tarjeta-label">Visualizaciones</span>
                                    <span class="tarjeta-valor">
                                        <i class="fas fa-eye"></i> <?php echo number_format((int)($blog['visualizaciones'] ?? 0)); ?>
                                    </span>
                                </div>
                                <div class="tarjeta-info-item">
                                    <span class="tarjeta-label">Publicado</span>
                                    <span class="tarjeta-valor">
                                        <?php 
                                        if ($blog['estado'] === 'publicado' && $blog['fecha_publicacion']) {
                                            echo tiempoRelativo($blog['fecha_publicacion']);
                                        } else {
                                            echo 'Sin publicar';
                                        }
                                        ?>
                                    </span>
                                </div>
                                <div class="tarjeta-info-item">
                                    <span class="tarjeta-label">Lectura</span>
                                    <span class="tarjeta-valor">
                                        <i class="fas fa-clock"></i> <?php echo (int)($blog['tiempo_lectura'] ?? 0); ?> min
                                    </span>
                                </div>
                            </div>

                            <?php if (!empty($blog['etiquetas'])): ?>
                                <div class="etiquetas-lista" style="margin-top: 10px;">
                                    #<?php echo str_replace(', ', ' #', htmlspecialchars($blog['etiquetas'])); ?>
                                </div>
                            <?php endif; ?>

                            <div class="tarjeta-acciones">
                                <button class="btn-acciones">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <div class="menu-acciones">
                                    <a href="blog-detalle.php?id=<?php echo $blog['id']; ?>" class="accion-item accion-ver">
                                        <i class="fas fa-eye"></i>
                                        Ver
                                    </a>
                                    <?php if ($tipo_usuario === 'blogger' || $tipo_usuario === 'admin'): ?>
                                        <a href="blogger-editar-blog.php?id=<?php echo $blog['id']; ?>" class="accion-item accion-editar">
                                            <i class="fas fa-edit"></i>
                                            Editar
                                        </a>
                                        <div class="divider"></div>
                                        <a href="#" class="accion-item accion-eliminar" onclick="eliminarBlog(<?php echo $blog['id']; ?>); return false;">
                                            <i class="fas fa-trash"></i>
                                            Eliminar
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function () {
            console.log("mis-blogs.php: jQuery y documento listos");

            if (typeof Swal !== 'undefined') {
                <?php if ($success_message): ?>
                    console.log("Mostrando mensaje de éxito...");
                    Swal.fire({
                        icon: 'success',
                        title: '¡Éxito!',
                        text: '<?php echo addslashes($success_message); ?>',
                        showConfirmButton: false,
                        timer: 3000
                    });
                <?php elseif ($error_message): ?>
                    console.log("Mostrando mensaje de error...");
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: '<?php echo addslashes($error_message); ?>',
                        confirmButtonText: 'Entendido'
                    });
                <?php endif; ?>
            } else {
                console.error("SweetAlert2 no está cargado correctamente.");
            }

            const isMobile = window.innerWidth <= 768;
            console.log("Modo móvil:", isMobile);

            <?php if ($tipo_usuario === 'blogger'): ?>
            const isPinned = localStorage.getItem('sidebarBloggerPinned') === 'true';
            if (isPinned && !isMobile) {
                $('.contenedor-principal').css('left', '250px');
            }

            $(document).on('click', '#pinSidebar', function () {
                if (isMobile) return;
                const newPinnedState = $('#sidebar').hasClass('pinned');
                if (newPinnedState) {
                    $('.contenedor-principal').css('left', '250px');
                } else {
                    $('.contenedor-principal').css('left', '70px');
                }
            });

            $('.sidebar').hover(
                function () {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function () {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );
            <?php endif; ?>

            $(document).on('click touchstart', '.btn-acciones', function (e) {
                e.stopPropagation();
                e.preventDefault();
                console.log("Clic o toque en btn-acciones detectado");
                $('.menu-acciones').not($(this).next('.menu-acciones')).removeClass('activo');
                $(this).next('.menu-acciones').toggleClass('activo');
            });

            $(document).on('click', function () {
                $('.menu-acciones').removeClass('activo');
            });

            $('.menu-acciones').on('click', function (e) {
                e.stopPropagation();
            });

            function adjustLayout() {
                const windowWidth = window.innerWidth;
                if (windowWidth <= 768) {
                    $('.tabla-desktop').hide();
                    $('.tarjetas-mobile').show();
                } else {
                    $('.tabla-desktop').show();
                    $('.tarjetas-mobile').hide();
                }
            }

            adjustLayout();
            $(window).on('resize', adjustLayout);
        });

        function eliminarBlog(blogId) {
            Swal.fire({
                title: '¿Estás seguro?',
                text: 'Esta acción no se puede deshacer. El artículo será eliminado permanentemente.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'acciones-blog.php?accion=eliminar&id=' + blogId;
                }
            });
        }
    </script>
</body>

</html>