<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Configurar sesión de admin
$_SESSION['admin_id'] = 1; // o el ID del admin logueado
$_SESSION['nombre_usuario'] = 'Administrador'; // o el nombre real del admin
$_SESSION['tipo_usuario'] = 'admin';

// Verificar si es administrador (puedes agregar tu lógica de autenticación aquí)
// if (!isset($_SESSION['admin_id'])) {
//     header("Location: login-admin.php");
//     exit;
// }

require_once 'functions.php';

// Obtener el ID de la empresa desde la URL
$empresa_id = isset($_GET['empresa_id']) ? (int)$_GET['empresa_id'] : 0;

if ($empresa_id <= 0) {
    header("Location: panel-admin.php");
    exit;
}

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener información de la empresa
$query = "SELECT nombre_empresa, categorias, email, usuario_id FROM empresas WHERE id = ? AND activo = 1";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $empresa_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $conexion->close();
    header("Location: panel-admin.php");
    exit;
}

$empresa = $result->fetch_assoc();
$empresa_usuario_id = $empresa['usuario_id'];
$stmt->close();

// Función para formatear fechas en español
function formatearFechaEspanol($fecha)
{
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Fecha no disponible';
    }

    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Fecha no disponible';
    }

    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    $fecha_formateada = $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
    return $fecha_formateada;
}

// Obtener las vacantes de la empresa con el número de candidatos
$query = "SELECT 
    v.id,
    v.titulo,
    v.categoria,
    v.tipo,
    v.ciudad,
    v.modalidad,
    v.fecha_publicacion,
    v.fecha_expiracion,
    v.estado,
    COUNT(p.id) as num_candidatos,
    CASE 
        WHEN v.fecha_expiracion >= CURDATE() AND v.estado = 'activa' THEN 'Activo' 
        WHEN v.estado = 'pausada' THEN 'Pausada'
        WHEN v.estado = 'desactivada' THEN 'Desactivada'
        ELSE 'Expirada' 
    END as estado_mostrar
FROM vacantes v
LEFT JOIN postulaciones p ON v.id = p.vacante_id
WHERE v.empresa_id = ?
GROUP BY v.id, v.titulo, v.categoria, v.tipo, v.ciudad, v.modalidad, v.fecha_publicacion, v.fecha_expiracion, v.estado
ORDER BY v.fecha_publicacion DESC";

$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $empresa_id);
$stmt->execute();
$vacantes = $stmt->get_result();
$stmt->close();

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vacantes - <?php echo htmlspecialchars($empresa['nombre_empresa']); ?> | Admin</title>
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
            padding: 0;
            width: auto;
        }

        .sidebar.pinned ~ .contenedor-principal {
            left: 250px;
        }

        .sidebar:hover ~ .contenedor-principal {
            left: 250px;
        }

        .contenido {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        .header-seccion {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            max-width: 1200px;
            margin-left: auto;
            margin-right: auto;
            position: relative;
        }

        .breadcrumb {
            font-size: 0.875rem;
            color: #6b7280;
            margin-bottom: 1rem;
        }

        .breadcrumb a {
            color: #2563eb;
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .breadcrumb-separator {
            margin: 0 0.5rem;
            color: #9ca3af;
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            padding-right: 200px;
        }

        .controles-superior {
            position: absolute;
            top: 20px;
            right: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .empresa-info {
            color: #6b7280;
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }

        .filtros-contenedor,
        .contenedor-tabla {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 25px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            max-width: 1200px;
            margin-left: auto;
            margin-right: auto;
        }

        .filtros-contenedor:hover,
        .contenedor-tabla:hover {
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

        .estado-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .estado-activo {
            background: #dcfce7;
            color: #166534;
        }

        .estado-expirado {
            background: #fee2e2;
            color: #991b1b;
        }

        .estado-pausada {
            background: #fef3c7;
            color: #92400e;
        }

        .estado-desactivada {
            background: #e5e7eb;
            color: #4b5563;
        }

        .numero-resaltado {
            background: #eff6ff;
            color: #2563eb;
            padding: 0.125rem 0.375rem;
            border-radius: 0.375rem;
            font-weight: 600;
        }

        .vacante-info {
            display: flex;
            flex-direction: column;
        }

        .vacante-titulo {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 0.25rem;
        }

        .vacante-detalles {
            font-size: 0.8rem;
            color: #6b7280;
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .vacante-detalle {
            background: #f3f4f6;
            padding: 0.125rem 0.375rem;
            border-radius: 0.25rem;
        }

        .no-vacantes {
            text-align: center;
            padding: 3rem;
            color: #6b7280;
        }

        .no-vacantes i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.3;
        }

        .btn-volver {
            background: #6b7280;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.25s;
        }

        .btn-volver:hover {
            background: #4b5563;
            transform: translateY(-1px);
        }

        /* Estilos para menú de acciones */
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
        }

        .accion-item:hover {
            background-color: #f8fafc;
        }

        .accion-item i {
            width: 16px;
        }

        .accion-item.disabled {
            color: #9ca3af;
            cursor: not-allowed;
            opacity: 0.5;
        }

        .accion-item.disabled:hover {
            background-color: transparent;
            color: #9ca3af;
        }

        .accion-editar:hover {
            color: #2563eb;
        }

        .accion-pausar:hover {
            color: #f59e0b;
        }

        .accion-desactivar:hover {
            color: #6b7280;
        }

        .accion-activar:hover {
            color: #166534;
        }

        .accion-renovar:hover {
            color: #10b981;
        }

        .accion-eliminar:hover {
            color: #dc2626;
        }

        .divider {
            height: 1px;
            background-color: #e0e7ff;
            margin: 0.25rem 0;
        }

        .accion-ver:not(.disabled):hover {
            color: #3b82f6;
        }

        .accion-copiar:hover {
            color: #8b5cf6;
        }

        /* Animaciones */
        @keyframes explode {
            0% {
                opacity: 1;
                transform: scale(1);
            }
            50% {
                opacity: 0.5;
                transform: scale(1.1);
            }
            100% {
                opacity: 0;
                transform: scale(1.2);
            }
        }

        .explode-animation {
            animation: explode 0.5s ease-in-out forwards;
        }

        @keyframes zoomGlow {
            0% {
                transform: scale(1);
                box-shadow: 0 0 0 rgba(37, 99, 235, 0);
            }
            50% {
                transform: scale(1.05);
                box-shadow: 0 0 15px rgba(37, 99, 235, 0.5);
            }
            100% {
                transform: scale(1);
                box-shadow: 0 0 0 rgba(37, 99, 235, 0);
            }
        }

        .zoom-glow-animation {
            animation: zoomGlow 0.6s ease-in-out;
        }

        @keyframes blinkColor {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.3;
            }
        }

        .blink-color-animation {
            animation: blinkColor 0.8s ease-in-out;
        }

        /* Mobile styles */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 0;
                width: 100%;
            }

            .contenido {
                padding: 15px 10px;
            }

            .header-seccion {
                padding: 15px 15px 20px 15px;
                margin-bottom: 15px;
                border-radius: 10px;
            }

            .breadcrumb {
                margin-bottom: 0.75rem;
                font-size: 0.8rem;
            }

            .titulo {
                font-size: 1.3rem;
                padding-right: 0;
                margin-bottom: 0.75rem;
                line-height: 1.3;
            }

            .controles-superior {
                position: static;
                display: flex;
                flex-direction: row;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                margin-bottom: 15px;
                padding-top: 10px;
                border-top: 1px solid #e0e7ff;
            }

            .btn-volver {
                padding: 8px 12px;
                font-size: 13px;
                border-radius: 6px;
            }

            .empresa-info {
                margin-top: 0;
                font-size: 0.8rem;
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

            .tarjeta-vacante {
                background: white;
                border-radius: 10px;
                border: 1px solid #e0e7ff;
                padding: 15px;
                margin-bottom: 15px;
                position: relative;
            }

            .tarjeta-titulo {
                font-weight: 600;
                font-size: 1rem;
                margin-bottom: 5px;
                padding-right: 30px;
            }

            .tarjeta-detalles {
                font-size: 0.8rem;
                color: #6b7280;
                margin-bottom: 10px;
                display: flex;
                gap: 0.5rem;
                flex-wrap: wrap;
            }

            .tarjeta-info {
                display: grid;
                grid-template-columns: auto auto auto;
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
            }

            .tarjeta-valor {
                font-size: 0.875rem;
            }

            .vacante-detalles {
                flex-direction: column;
                gap: 0.25rem;
            }

            .tarjeta-acciones {
                position: absolute;
                top: 15px;
                right: 15px;
            }

            .menu-acciones {
                min-width: 180px;
                right: -10px;
            }
        }

        @media (max-width: 480px) {
            .contenedor-principal {
                padding: 0;
            }

            .contenido {
                padding: 10px 8px;
            }

            .header-seccion {
                padding: 12px;
            }

            .titulo {
                font-size: 1.2rem;
            }

            .controles-superior {
                flex-direction: column;
                align-items: stretch;
                gap: 8px;
            }

            .btn-volver {
                padding: 10px 12px;
                font-size: 12px;
                justify-content: center;
            }

            .tarjeta-info {
                grid-template-columns: auto auto;
            }
        }

        /* Desktop styles - asegurar que se muestren correctamente */
        @media (min-width: 769px) {
            .tabla-desktop {
                display: block !important;
            }

            .tarjetas-mobile {
                display: none !important;
            }
        }
    </style>
</head>

<body>
    <!-- Incluir el sidebar de admin -->
    <?php include 'sidebar-admin.php'; ?>
    
    <!-- Incluir el userbar de admin -->
    <?php include 'userbar-admin.php'; ?>

    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <div class="breadcrumb">
                    <a href="panel-admin.php">
                        <i class="fas fa-shield-halved"></i> Panel de Administración
                    </a>
                    <span class="breadcrumb-separator">›</span>
                    <span>Vacantes de Empresa</span>
                </div>

                <h1 class="titulo">
                    <i class="fas fa-briefcase"></i>
                    Vacantes - <?php echo htmlspecialchars($empresa['nombre_empresa']); ?>
                </h1>
                
                <?php if (!empty($empresa['categorias'])): ?>
                <div class="empresa-info">
                    <i class="fas fa-tag"></i> <?php echo htmlspecialchars($empresa['categorias']); ?>
                </div>
                <?php endif; ?>

                <div class="controles-superior">
                    <a href="panel-admin.php" class="btn-volver">
                        <i class="fas fa-arrow-left"></i> Volver al Panel
                    </a>
                </div>
            </div>

            <div class="filtros-contenedor">
                <div class="filtros-superior">
                    <div class="grupo-filtro">
                        <select class="select-filtro" id="estado-filtro">
                            <option value="todos">Todos los estados</option>
                            <option value="activas">Activas</option>
                            <option value="pausadas">Pausadas</option>
                            <option value="expiradas">Expiradas</option>
                            <option value="desactivadas">Desactivadas</option>
                        </select>
                        <div class="busqueda">
                            <i class="fas fa-search text-gray-400"></i>
                            <input type="text" placeholder="Buscar vacante" id="buscar-vacante" />
                        </div>
                    </div>
                    <div class="grupo-filtro">
                        <span>Ordenar por</span>
                        <select class="select-filtro" id="ordenar-por">
                            <option value="reciente">Más reciente</option>
                            <option value="antiguo">Más antiguo</option>
                            <option value="candidatos">Más candidatos</option>
                            <option value="titulo">Título A-Z</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="contenedor-tabla tabla-desktop">
                <?php if ($vacantes && $vacantes->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>VACANTE</th>
                            <th>CANDIDATOS</th>
                            <th>ESTADO</th>
                            <th>PUBLICADA</th>
                            <th>EXPIRA</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($vacante = $vacantes->fetch_assoc()): ?>
                        <tr class="vacante-item" 
                            data-vacante-id="<?php echo $vacante['id']; ?>"
                            data-titulo="<?php echo strtolower(htmlspecialchars($vacante['titulo'])); ?>"
                            data-estado="<?php echo strtolower($vacante['estado_mostrar']); ?>"
                            data-candidatos="<?php echo $vacante['num_candidatos']; ?>"
                            data-fecha="<?php echo $vacante['fecha_publicacion']; ?>">
                            <td>
                                <div class="vacante-info">
                                    <div class="vacante-titulo"><?php echo htmlspecialchars($vacante['titulo']); ?></div>
                                    <div class="vacante-detalles">
                                        <span class="vacante-detalle"><?php echo htmlspecialchars($vacante['categoria']); ?></span>
                                        <span class="vacante-detalle"><?php echo htmlspecialchars($vacante['tipo']); ?></span>
                                        <span class="vacante-detalle"><?php echo htmlspecialchars($vacante['ciudad']); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($vacante['num_candidatos'] > 0): ?>
                                <a href="admin-candidatos-vacantes.php?vacante_id=<?php echo $vacante['id']; ?>">
                                    <span class="numero-resaltado">
                                        <?php echo $vacante['num_candidatos']; ?> 
                                        candidato<?php echo $vacante['num_candidatos'] != 1 ? 's' : ''; ?>
                                    </span>
                                </a>
                                <?php else: ?>
                                <span style="color: #6b7280;">0 candidatos</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $claseEstado = '';
                                switch ($vacante['estado_mostrar']) {
                                    case 'Activo':
                                        $claseEstado = 'estado-activo';
                                        break;
                                    case 'Pausada':
                                        $claseEstado = 'estado-pausada';
                                        break;
                                    case 'Desactivada':
                                        $claseEstado = 'estado-desactivada';
                                        break;
                                    default:
                                        $claseEstado = 'estado-expirado';
                                }
                                ?>
                                <span class="estado-badge <?php echo $claseEstado; ?>">
                                    <?php echo htmlspecialchars($vacante['estado_mostrar']); ?>
                                </span>
                            </td>
                            <td><?php echo formatearFechaEspanol($vacante['fecha_publicacion']); ?></td>
                            <td><?php echo formatearFechaEspanol($vacante['fecha_expiracion']); ?></td>
                            <td>
                                <div class="acciones-contenedor">
                                    <button type="button" class="btn-acciones">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <div class="menu-acciones" data-vacante-id="<?php echo htmlspecialchars($vacante['id']); ?>">
                                        <div class="accion-item accion-ver <?php echo ($vacante['estado_mostrar'] == 'Expirada' || $vacante['estado_mostrar'] == 'Desactivada') ? 'disabled' : ''; ?>">
                                            <i class="fas fa-eye"></i>
                                            <span>Ver vacante</span>
                                        </div>
                                        <div class="accion-item accion-copiar">
                                            <i class="fas fa-copy"></i>
                                            <span>Copiar Link</span>
                                        </div>
                                        <div class="divider"></div>
                                        <div class="accion-item accion-editar">
                                            <i class="fas fa-edit"></i>
                                            <span>Editar</span>
                                        </div>
                                        <?php if ($vacante['estado_mostrar'] == 'Activo'): ?>
                                            <div class="accion-item accion-pausar" data-action="pausar">
                                                <i class="fas fa-pause"></i>
                                                <span>Pausar</span>
                                            </div>
                                        <?php elseif ($vacante['estado_mostrar'] == 'Pausada'): ?>
                                            <div class="accion-item accion-pausar" data-action="reanudar">
                                                <i class="fas fa-play"></i>
                                                <span>Reanudar</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($vacante['estado_mostrar'] == 'Expirada'): ?>
                                            <div class="accion-item accion-renovar" data-action="renovar">
                                                <i class="fas fa-redo"></i>
                                                <span>Renovar (30 días)</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($vacante['estado_mostrar'] != 'Expirada'): ?>
                                        <div class="divider"></div>
                                        <?php if ($vacante['estado_mostrar'] == 'Desactivada'): ?>
                                            <div class="accion-item accion-activar" data-action="activar">
                                                <i class="fas fa-check-circle"></i>
                                                <span>Activar</span>
                                            </div>
                                        <?php else: ?>
                                            <div class="accion-item accion-desactivar" data-action="desactivar">
                                                <i class="fas fa-ban"></i>
                                                <span>Desactivar</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                        <div class="divider"></div>
                                        <div class="accion-item accion-eliminar" data-action="eliminar">
                                            <i class="fas fa-trash-alt"></i>
                                            <span>Eliminar</span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="no-vacantes">
                    <i class="fas fa-briefcase"></i>
                    <h3>No hay vacantes registradas</h3>
                    <p>Esta empresa aún no ha publicado ninguna vacante.</p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Versión móvil -->
            <div class="tarjetas-mobile">
                <?php 
                if ($vacantes && $vacantes->num_rows > 0):
                    $vacantes->data_seek(0); // Reset el cursor para la versión móvil
                    while ($vacante = $vacantes->fetch_assoc()): 
                        $claseEstado = '';
                        switch ($vacante['estado_mostrar']) {
                            case 'Activo':
                                $claseEstado = 'estado-activo';
                                break;
                            case 'Pausada':
                                $claseEstado = 'estado-pausada';
                                break;
                            case 'Desactivada':
                                $claseEstado = 'estado-desactivada';
                                break;
                            default:
                                $claseEstado = 'estado-expirado';
                        }
                ?>
                <div class="tarjeta-vacante vacante-item" 
                     data-vacante-id="<?php echo $vacante['id']; ?>"
                     data-titulo="<?php echo strtolower(htmlspecialchars($vacante['titulo'])); ?>"
                     data-estado="<?php echo strtolower($vacante['estado_mostrar']); ?>"
                     data-candidatos="<?php echo $vacante['num_candidatos']; ?>"
                     data-fecha="<?php echo $vacante['fecha_publicacion']; ?>">
                    <div class="tarjeta-titulo"><?php echo htmlspecialchars($vacante['titulo']); ?></div>
                    <div class="tarjeta-detalles">
                        <span class="vacante-detalle"><?php echo htmlspecialchars($vacante['categoria']); ?></span>
                        <span class="vacante-detalle"><?php echo htmlspecialchars($vacante['tipo']); ?></span>
                        <span class="vacante-detalle"><?php echo htmlspecialchars($vacante['ciudad']); ?></span>
                    </div>
                    <div class="tarjeta-info">
                        <div class="tarjeta-info-item">
                            <div class="tarjeta-label">CANDIDATOS</div>
                            <div class="tarjeta-valor">
                                <?php if ($vacante['num_candidatos'] > 0): ?>
                                <a href="admin-candidatos-vacantes.php?vacante_id=<?php echo $vacante['id']; ?>">
                                    <span class="numero-resaltado">
                                        <?php echo $vacante['num_candidatos']; ?> 
                                        candidato<?php echo $vacante['num_candidatos'] != 1 ? 's' : ''; ?>
                                    </span>
                                </a>
                                <?php else: ?>
                                <span style="color: #6b7280;">0 candidatos</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="tarjeta-info-item">
                            <div class="tarjeta-label">ESTADO</div>
                            <div class="tarjeta-valor">
                                <span class="estado-badge <?php echo $claseEstado; ?>">
                                    <?php echo htmlspecialchars($vacante['estado_mostrar']); ?>
                                </span>
                            </div>
                        </div>
                        <div class="tarjeta-info-item">
                            <div class="tarjeta-label">PUBLICADA</div>
                            <div class="tarjeta-valor">
                                <?php echo formatearFechaEspanol($vacante['fecha_publicacion']); ?>
                            </div>
                        </div>
                    </div>
                    <div class="tarjeta-acciones">
                        <div class="acciones-contenedor">
                            <button type="button" class="btn-acciones">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <div class="menu-acciones" data-vacante-id="<?php echo htmlspecialchars($vacante['id']); ?>">
                                <div class="accion-item accion-ver <?php echo ($vacante['estado_mostrar'] == 'Expirada' || $vacante['estado_mostrar'] == 'Desactivada') ? 'disabled' : ''; ?>">
                                    <i class="fas fa-eye"></i>
                                    <span>Ver vacante</span>
                                </div>
                                <div class="accion-item accion-copiar">
                                    <i class="fas fa-copy"></i>
                                    <span>Copiar Link</span>
                                </div>
                                <div class="divider"></div>
                                <div class="accion-item accion-editar">
                                    <i class="fas fa-edit"></i>
                                    <span>Editar</span>
                                </div>
                                <?php if ($vacante['estado_mostrar'] == 'Activo'): ?>
                                    <div class="accion-item accion-pausar" data-action="pausar">
                                        <i class="fas fa-pause"></i>
                                        <span>Pausar</span>
                                    </div>
                                <?php elseif ($vacante['estado_mostrar'] == 'Pausada'): ?>
                                    <div class="accion-item accion-pausar" data-action="reanudar">
                                        <i class="fas fa-play"></i>
                                        <span>Reanudar</span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($vacante['estado_mostrar'] == 'Expirada'): ?>
                                    <div class="accion-item accion-renovar" data-action="renovar">
                                        <i class="fas fa-redo"></i>
                                        <span>Renovar (30 días)</span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($vacante['estado_mostrar'] != 'Expirada'): ?>
                                <div class="divider"></div>
                                <?php if ($vacante['estado_mostrar'] == 'Desactivada'): ?>
                                    <div class="accion-item accion-activar" data-action="activar">
                                        <i class="fas fa-check-circle"></i>
                                        <span>Activar</span>
                                    </div>
                                <?php else: ?>
                                    <div class="accion-item accion-desactivar" data-action="desactivar">
                                        <i class="fas fa-ban"></i>
                                        <span>Desactivar</span>
                                    </div>
                                <?php endif; ?>
                                <?php endif; ?>
                                <div class="divider"></div>
                                <div class="accion-item accion-eliminar" data-action="eliminar">
                                    <i class="fas fa-trash-alt"></i>
                                    <span>Eliminar</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php 
                    endwhile; 
                else: 
                ?>
                <div class="no-vacantes">
                    <i class="fas fa-briefcase"></i>
                    <h3>No hay vacantes registradas</h3>
                    <p>Esta empresa aún no ha publicado ninguna vacante.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const empresaUsuarioId = <?php echo $empresa_usuario_id; ?>;

            // Toggle menú de acciones
            $(document).on('click touchstart', '.btn-acciones', function (e) {
                e.stopPropagation();
                e.preventDefault();
                $('.menu-acciones').not($(this).next('.menu-acciones')).removeClass('activo');
                $(this).next('.menu-acciones').toggleClass('activo');
            });

            $(document).on('click', function () {
                $('.menu-acciones').removeClass('activo');
            });

            $('.menu-acciones').on('click', function (e) {
                e.stopPropagation();
            });

            // Ver vacante
            $('.menu-acciones').on('click touchstart', '.accion-ver:not(.disabled)', function(e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                window.location.href = `detalles_vacante.php?id=${vacanteId}`;
            });

            // Copiar link
            $('.menu-acciones').on('click touchstart', '.accion-copiar', function(e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                const url = `${window.location.origin}/detalles_vacante.php?id=${vacanteId}`;
                
                const el = document.createElement('textarea');
                el.value = url;
                document.body.appendChild(el);
                el.select();
                document.execCommand('copy');
                document.body.removeChild(el);
                
                Swal.fire({
                    icon: 'success',
                    title: 'Link copiado',
                    text: 'El enlace ha sido copiado al portapapeles',
                    timer: 1500,
                    showConfirmButton: false
                });
            });

            // Editar vacante
            $('.menu-acciones').on('click touchstart', '.accion-editar', function (e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                const $row = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
                $row.addClass('zoom-glow-animation');
                setTimeout(() => {
                    window.location.href = `editar_vacante.php?id=${vacanteId}`;
                }, 600);
            });

            // Pausar/Reanudar vacante
            $('.menu-acciones').on('click touchstart', '.accion-pausar', function (e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                const accion = $(this).data('action');
                const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
                const actionText = accion === 'pausar' ? 'pausar' : 'reanudar';
                
                Swal.fire({
                    title: `¿Estás seguro de que deseas ${actionText} esta vacante?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sí',
                    cancelButtonText: 'No'
                }).then((result) => {
                    if (result.isConfirmed) {
                        realizarAccion(vacanteId, accion, $elemento, empresaUsuarioId);
                    }
                });
            });

            // Renovar vacante
            $('.menu-acciones').on('click touchstart', '.accion-renovar', function (e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                const accion = $(this).data('action');
                const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
                
                Swal.fire({
                    title: '¿Renovar esta vacante por 30 días más?',
                    text: 'La vacante se reactivará y estará disponible por 30 días adicionales.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, renovar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        realizarAccion(vacanteId, accion, $elemento, empresaUsuarioId);
                    }
                });
            });

            // Desactivar vacante
            $('.menu-acciones').on('click touchstart', '.accion-desactivar', function (e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                const accion = $(this).data('action');
                const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
                
                Swal.fire({
                    title: '¿Estás seguro de que deseas desactivar esta vacante?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sí',
                    cancelButtonText: 'No'
                }).then((result) => {
                    if (result.isConfirmed) {
                        realizarAccion(vacanteId, accion, $elemento, empresaUsuarioId);
                    }
                });
            });

            // Activar vacante
            $('.menu-acciones').on('click touchstart', '.accion-activar', function (e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                const accion = $(this).data('action');
                const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
                
                Swal.fire({
                    title: '¿Estás seguro de que deseas activar esta vacante?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sí',
                    cancelButtonText: 'No'
                }).then((result) => {
                    if (result.isConfirmed) {
                        realizarAccion(vacanteId, accion, $elemento, empresaUsuarioId);
                    }
                });
            });

            // Eliminar vacante
            $('.menu-acciones').on('click touchstart', '.accion-eliminar', function (e) {
                e.preventDefault();
                const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
                const accion = $(this).data('action');
                const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
                
                Swal.fire({
                    title: '¿Estás seguro de que deseas eliminar esta vacante?',
                    text: 'Esta acción no se puede deshacer y eliminará todas las postulaciones asociadas.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#dc2626'
                }).then((result) => {
                    if (result.isConfirmed) {
                        realizarAccion(vacanteId, accion, $elemento, empresaUsuarioId);
                    }
                });
            });

            function realizarAccion(vacanteId, accion, $elemento, usuarioId) {
                Swal.fire({
                    title: 'Procesando...',
                    text: 'Por favor, espera.',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                $.post('procesar_accion_vacante_admin.php', { 
                    vacante_id: vacanteId, 
                    accion: accion,
                    empresa_usuario_id: usuarioId 
                }, function (response) {
                    Swal.close();

                    if (typeof response !== 'object' || response === null) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Respuesta inválida del servidor.',
                            confirmButtonText: 'Entendido'
                        });
                        return;
                    }

                    if (response.success) {
                        if (accion === 'eliminar') {
                            $elemento.addClass('explode-animation');
                            setTimeout(() => {
                                $elemento.remove();
                                
                                if ($('.vacante-item').length === 0) {
                                    $('.contenedor-tabla').html(`
                                        <div class="no-vacantes">
                                            <i class="fas fa-briefcase"></i>
                                            <h3>No hay vacantes registradas</h3>
                                            <p>Esta empresa aún no ha publicado ninguna vacante.</p>
                                        </div>
                                    `);
                                }
                            }, 500);
                        } else {
                            const $badge = $elemento.find('.estado-badge');
                            const $menu = $elemento.find('.menu-acciones');
                            let newClass = '';
                            let newText = '';

                            switch (accion) {
                                case 'pausar':
                                    newClass = 'estado-pausada';
                                    newText = 'Pausada';
                                    $menu.find('.accion-pausar').replaceWith(
                                        '<div class="accion-item accion-pausar" data-action="reanudar">' +
                                        '<i class="fas fa-play"></i>' +
                                        '<span>Reanudar</span>' +
                                        '</div>'
                                    );
                                    break;
                                case 'reanudar':
                                    newClass = 'estado-activo';
                                    newText = 'Activo';
                                    $menu.find('.accion-pausar').replaceWith(
                                        '<div class="accion-item accion-pausar" data-action="pausar">' +
                                        '<i class="fas fa-pause"></i>' +
                                        '<span>Pausar</span>' +
                                        '</div>'
                                    );
                                    $menu.find('.accion-ver').removeClass('disabled');
                                    break;
                                case 'renovar':
                                    newClass = 'estado-activo';
                                    newText = 'Activo';
                                    let menuHTML = 
                                        '<div class="accion-item accion-ver">' +
                                        '<i class="fas fa-eye"></i>' +
                                        '<span>Ver vacante</span>' +
                                        '</div>' +
                                        '<div class="accion-item accion-copiar">' +
                                        '<i class="fas fa-copy"></i>' +
                                        '<span>Copiar Link</span>' +
                                        '</div>' +
                                        '<div class="divider"></div>' +
                                        '<div class="accion-item accion-editar">' +
                                        '<i class="fas fa-edit"></i>' +
                                        '<span>Editar</span>' +
                                        '</div>' +
                                        '<div class="accion-item accion-pausar" data-action="pausar">' +
                                        '<i class="fas fa-pause"></i>' +
                                        '<span>Pausar</span>' +
                                        '</div>' +
                                        '<div class="divider"></div>' +
                                        '<div class="accion-item accion-desactivar" data-action="desactivar">' +
                                        '<i class="fas fa-ban"></i>' +
                                        '<span>Desactivar</span>' +
                                        '</div>' +
                                        '<div class="divider"></div>' +
                                        '<div class="accion-item accion-eliminar" data-action="eliminar">' +
                                        '<i class="fas fa-trash-alt"></i>' +
                                        '<span>Eliminar</span>' +
                                        '</div>';
                                    $menu.html(menuHTML);
                                    break;
                                case 'desactivar':
                                    newClass = 'estado-desactivada';
                                    newText = 'Desactivada';
                                    $menu.find('.accion-desactivar').replaceWith(
                                        '<div class="accion-item accion-activar" data-action="activar">' +
                                        '<i class="fas fa-check-circle"></i>' +
                                        '<span>Activar</span>' +
                                        '</div>'
                                    );
                                    $menu.find('.accion-pausar').remove();
                                    $menu.find('.accion-ver').addClass('disabled');
                                    break;
                                case 'activar':
                                    newClass = 'estado-activo';
                                    newText = 'Activo';
                                    $menu.find('.accion-activar').replaceWith(
                                        '<div class="accion-item accion-desactivar" data-action="desactivar">' +
                                        '<i class="fas fa-ban"></i>' +
                                        '<span>Desactivar</span>' +
                                        '</div>'
                                    );
                                    $menu.find('.divider').first().after(
                                        '<div class="accion-item accion-pausar" data-action="pausar">' +
                                        '<i class="fas fa-pause"></i>' +
                                        '<span>Pausar</span>' +
                                        '</div>'
                                    );
                                    $menu.find('.accion-ver').removeClass('disabled');
                                    break;
                            }

                            $badge.removeClass('estado-activo estado-pausada estado-desactivada estado-expirado')
                                .addClass(newClass)
                                .text(newText)
                                .addClass('blink-color-animation');
                        }

                        Swal.fire({
                            icon: 'success',
                            title: 'Éxito',
                            text: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        });

                        if (accion === 'renovar') {
                            setTimeout(() => {
                                location.reload();
                            }, 1500);
                        }
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: response.message || 'No se pudo realizar la acción.',
                            confirmButtonText: 'Entendido'
                        });
                    }
                }, 'json').fail(function (jqXHR, textStatus, errorThrown) {
                    Swal.close();
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Error en la solicitud al servidor.',
                        confirmButtonText: 'Entendido'
                    });
                });
            }

            // Filtrado y búsqueda
            const estadoFiltro = document.getElementById('estado-filtro');
            const ordenarPor = document.getElementById('ordenar-por');
            const buscarVacante = document.getElementById('buscar-vacante');

            if (estadoFiltro) {
                estadoFiltro.addEventListener('change', filtrarVacantes);
            }

            if (ordenarPor) {
                ordenarPor.addEventListener('change', filtrarVacantes);
            }

            if (buscarVacante) {
                buscarVacante.addEventListener('keyup', filtrarVacantes);
            }

            function filtrarVacantes() {
                const estado = estadoFiltro ? estadoFiltro.value : 'todos';
                const ordenar = ordenarPor ? ordenarPor.value : 'reciente';
                const busqueda = buscarVacante ? buscarVacante.value.toLowerCase() : '';

                const vacantes = document.querySelectorAll('.vacante-item');
                let vacantesVisibles = [];

                vacantes.forEach(function(vacante) {
                    const titulo = vacante.getAttribute('data-titulo') || '';
                    const estadoVacante = vacante.getAttribute('data-estado') || '';

                    let mostrar = true;

                    // Filtrar por búsqueda
                    if (busqueda && !titulo.includes(busqueda)) {
                        mostrar = false;
                    }

                    // Filtrar por estado
                    if (estado !== 'todos') {
                        const estadoFiltro = estado === 'activas' ? 'activo' :
                            estado === 'pausadas' ? 'pausada' :
                                estado === 'expiradas' ? 'expirada' :
                                    estado === 'desactivadas' ? 'desactivada' : '';
                        if (!estadoVacante.includes(estadoFiltro)) {
                            mostrar = false;
                        }
                    }

                    if (mostrar) {
                        vacante.style.display = '';
                        vacantesVisibles.push(vacante);
                    } else {
                        vacante.style.display = 'none';
                    }
                });

                // Ordenar vacantes visibles
                if (ordenar !== 'reciente') {
                    vacantesVisibles.sort(function(a, b) {
                        switch(ordenar) {
                            case 'antiguo':
                                const fechaA = new Date(a.getAttribute('data-fecha'));
                                const fechaB = new Date(b.getAttribute('data-fecha'));
                                return fechaA - fechaB;
                            case 'candidatos':
                                const candidatosA = parseInt(a.getAttribute('data-candidatos')) || 0;
                                const candidatosB = parseInt(b.getAttribute('data-candidatos')) || 0;
                                return candidatosB - candidatosA;
                            case 'titulo':
                                const tituloA = a.getAttribute('data-titulo') || '';
                                const tituloB = b.getAttribute('data-titulo') || '';
                                return tituloA.localeCompare(tituloB);
                            default:
                                return 0;
                        }
                    });

                    // Reordenar en el DOM
                    const tablaBody = document.querySelector('.tabla-desktop tbody');
                    const tarjetasMobile = document.querySelector('.tarjetas-mobile');
                    
                    if (tablaBody) {
                        vacantesVisibles.forEach(function(vacante) {
                            if (vacante.tagName === 'TR') {
                                tablaBody.appendChild(vacante);
                            }
                        });
                    }
                    
                    if (tarjetasMobile) {
                        vacantesVisibles.forEach(function(vacante) {
                            if (vacante.classList.contains('tarjeta-vacante')) {
                                tarjetasMobile.appendChild(vacante);
                            }
                        });
                    }
                }

                // Mostrar mensaje si no hay resultados
                if (vacantesVisibles.length === 0) {
                    const tablaBody = document.querySelector('.tabla-desktop tbody');
                    const tarjetasMobile = document.querySelector('.tarjetas-mobile');
                    
                    if (tablaBody) {
                        tablaBody.innerHTML = `
                            <tr><td colspan="6" style="text-align: center; padding: 2rem;">
                                No se encontraron vacantes que coincidan con los filtros.
                            </td></tr>
                        `;
                    }
                    
                    if (tarjetasMobile) {
                        tarjetasMobile.innerHTML = `
                            <div style="text-align: center; padding: 2rem;">
                                No se encontraron vacantes que coincidan con los filtros.
                            </div>
                        `;
                    }
                }
            }

            function adjustLayout() {
                const windowWidth = window.innerWidth;
                const tablaDesktop = document.querySelector('.tabla-desktop');
                const tarjetasMobile = document.querySelector('.tarjetas-mobile');
                
                if (windowWidth <= 768) {
                    if (tablaDesktop) tablaDesktop.style.display = 'none';
                    if (tarjetasMobile) tarjetasMobile.style.display = 'block';
                } else {
                    if (tablaDesktop) tablaDesktop.style.display = 'block';
                    if (tarjetasMobile) tarjetasMobile.style.display = 'none';
                }
            }

            adjustLayout();
            window.addEventListener('resize', adjustLayout);
        });
    </script>
</body>

</html>