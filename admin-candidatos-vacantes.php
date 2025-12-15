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

// Verificar si se proporcionó un vacante_id válido
if (!isset($_GET['vacante_id']) || !is_numeric($_GET['vacante_id'])) {
    header("Location: panel-admin.php");
    exit;
}

$vacante_id = (int) $_GET['vacante_id'];

// Obtener conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener información de la vacante y la empresa
$query = "SELECT v.id, v.titulo, v.categoria, v.tipo, v.ciudad, v.modalidad, v.fecha_publicacion, v.fecha_expiracion, v.estado,
                 e.nombre_empresa, e.categorias as empresa_categoria
          FROM vacantes v
          INNER JOIN empresas e ON v.empresa_id = e.id
          WHERE v.id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (verificar vacante): " . $conexion->error);
}
$stmt->bind_param("i", $vacante_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (verificar vacante): " . $stmt->error);
}
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    header("Location: panel-admin.php");
    exit;
}
$vacante = $result->fetch_assoc();
$titulo_vacante = $vacante['titulo'];
$nombre_empresa = $vacante['nombre_empresa'];
$empresa_id = null;

// Obtener empresa_id para el botón de volver
$query_empresa = "SELECT empresa_id FROM vacantes WHERE id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
$stmt_empresa->bind_param("i", $vacante_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
if ($result_empresa->num_rows > 0) {
    $empresa_data = $result_empresa->fetch_assoc();
    $empresa_id = $empresa_data['empresa_id'];
}
$stmt_empresa->close();
$stmt->close();

// Obtener las postulaciones para la vacante
$query = "SELECT p.perfil_id, pi.nombre, pi.apellido, pi.email, pi.telefono, pi.universidad, pi.carrera, 
                 p.fecha_postulacion, pi.cv, p.estado, p.id as postulacion_id, pi.usuario_id
          FROM postulaciones p
          INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
          WHERE p.vacante_id = ?
          ORDER BY p.fecha_postulacion DESC";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (postulaciones): " . $conexion->error);
}
$stmt->bind_param("i", $vacante_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (postulaciones): " . $stmt->error);
}
$postulaciones = $stmt->get_result();
$stmt->close();

// Función para formatear fecha con mes en español
function formatearFechaEspanol($fecha)
{
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Fecha no disponible';
    }

    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Fecha no disponible';
    }

    $meses_es = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    $mes_num = (int) $fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Candidatos - <?php echo htmlspecialchars($titulo_vacante); ?> | Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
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

        .contenedor {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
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

        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .header-info {
            flex: 1;
            padding-right: 120px;
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }

        .subtitulo {
            color: #6b7280;
            font-size: 0.95rem;
        }

        .boton-volver {
            position: absolute;
            top: 20px;
            right: 30px;
            padding: 10px 20px;
            background-color: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .boton-volver:hover {
            background-color: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(37, 99, 235, 0.2);
        }

        .filtros-contenedor {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .filtros-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 15px;
            align-items: end;
        }

        .filtro-grupo {
            display: flex;
            flex-direction: column;
        }

        .filtro-label {
            font-size: 0.875rem;
            color: #6b7280;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .filtro-input,
        .filtro-select {
            padding: 10px 15px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            font-size: 0.95rem;
            outline: none;
            transition: all 0.3s ease;
        }

        .filtro-input:focus,
        .filtro-select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .tabla-contenedor {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .tabla-desktop {
            width: 100%;
            border-collapse: collapse;
        }

        .tabla-desktop thead {
            border-bottom: 2px solid #f3f4f6;
        }

        .tabla-desktop th {
            padding: 15px;
            text-align: left;
            font-size: 0.875rem;
            font-weight: 600;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .tabla-desktop td {
            padding: 20px 15px;
            border-bottom: 1px solid #f3f4f6;
            color: #374151;
            font-size: 0.95rem;
        }

        .candidato-nombre {
            font-weight: 600;
            color: #1f2937;
        }

        .candidato-detalles {
            font-size: 0.85rem;
            color: #6b7280;
            margin-top: 3px;
        }

        .estado-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .estado-pendiente {
            background-color: #fef3c7;
            color: #92400e;
        }

        .estado-leido {
            background-color: #dbeafe;
            color: #1e40af;
        }

        .estado-aceptado {
            background-color: #d1fae5;
            color: #065f46;
        }

        .estado-rechazado {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .menu-tres-puntos {
            position: relative;
            display: inline-block;
        }

        .boton-tres-puntos {
            background: none;
            border: none;
            color: #6b7280;
            cursor: pointer;
            padding: 8px 12px;
            border-radius: 6px;
            transition: all 0.2s ease;
            font-size: 1.2rem;
        }

        .boton-tres-puntos:hover {
            background-color: #f3f4f6;
            color: #2563eb;
        }

        .menu-dropdown {
            display: none;
            position: absolute;
            right: 0;
            top: 100%;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            min-width: 200px;
            z-index: 1000;
            overflow: hidden;
            margin-top: 5px;
        }

        .menu-dropdown.activo {
            display: block;
            animation: fadeIn 0.2s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .menu-item {
            padding: 12px 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s ease;
            color: #374151;
            font-size: 0.95rem;
        }

        .menu-item:hover {
            background-color: #f3f4f6;
        }

        .menu-item i {
            width: 20px;
            color: #6b7280;
        }

        .menu-item.enviar-cv {
            color: #2563eb;
        }

        .menu-item.enviar-cv i {
            color: #2563eb;
        }

        .tarjetas-mobile {
            display: none;
        }

        .tarjeta-postulacion {
            background-color: #ffffff;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        .tarjeta-nombre {
            font-weight: 600;
            color: #1f2937;
            font-size: 1.1rem;
            margin-bottom: 10px;
        }

        .tarjeta-detalles {
            display: flex;
            flex-direction: column;
            gap: 5px;
            margin-bottom: 15px;
        }

        .candidato-detalle {
            font-size: 0.85rem;
            color: #6b7280;
        }

        .tarjeta-info {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 15px;
        }

        .tarjeta-info-item {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .tarjeta-label {
            font-size: 0.75rem;
            color: #6b7280;
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.05em;
        }

        .tarjeta-valor {
            font-size: 0.9rem;
            color: #374151;
        }

        .tarjeta-valor a {
            color: #2563eb;
            text-decoration: none;
        }

        .tarjeta-valor a:hover {
            text-decoration: underline;
        }

        .sin-postulaciones {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
        }

        .sin-postulaciones i {
            font-size: 4rem;
            color: #d1d5db;
            margin-bottom: 20px;
        }

        .sin-postulaciones h3 {
            color: #374151;
            margin-bottom: 10px;
            font-size: 1.3rem;
        }

        /* Modal Estilos */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }

        .modal.activo {
            display: flex;
        }

        .modal-contenido {
            background-color: white;
            border-radius: 15px;
            width: 90%;
            max-width: 700px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: scale(0.9);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        .modal-header {
            padding: 25px 30px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-titulo {
            font-size: 1.5rem;
            font-weight: 600;
            color: #1f2937;
        }

        .modal-cerrar {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #6b7280;
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .modal-cerrar:hover {
            background-color: #f3f4f6;
            color: #374151;
        }

        .modal-body {
            padding: 30px;
        }

        .buscar-empresa {
            width: 100%;
            padding: 12px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 0.95rem;
            margin-bottom: 20px;
            outline: none;
            transition: all 0.3s ease;
        }

        .buscar-empresa:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .lista-empresas {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 400px;
            overflow-y: auto;
        }

        .empresa-item {
            padding: 15px 20px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .empresa-item:hover {
            border-color: #2563eb;
            background-color: #eff6ff;
        }

        .empresa-item.seleccionada {
            border-color: #2563eb;
            background-color: #dbeafe;
        }

        .empresa-info-item {
            flex: 1;
        }

        .empresa-nombre {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 5px;
        }

        .empresa-categoria {
            font-size: 0.85rem;
            color: #6b7280;
        }

        .vacantes-empresa {
            display: none;
            padding: 10px 0 0 20px;
            border-left: 2px solid #e5e7eb;
            margin-top: 10px;
        }

        .vacantes-empresa.activo {
            display: block;
        }

        .vacante-option {
            padding: 10px 15px;
            margin-bottom: 8px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            cursor: pointer;
            transition: all 0.2s ease;
            background-color: #f9fafb;
        }

        .vacante-option:hover {
            background-color: #eff6ff;
            border-color: #2563eb;
        }

        .vacante-option.seleccionada {
            background-color: #dbeafe;
            border-color: #2563eb;
        }

        .vacante-titulo {
            font-weight: 500;
            color: #374151;
            margin-bottom: 3px;
        }

        .vacante-detalles {
            font-size: 0.8rem;
            color: #6b7280;
        }

        .modal-footer {
            padding: 20px 30px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: flex-end;
            gap: 15px;
        }

        .boton-modal {
            padding: 12px 30px;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
        }

        .boton-cancelar {
            background-color: #f3f4f6;
            color: #374151;
        }

        .boton-cancelar:hover {
            background-color: #e5e7eb;
        }

        .boton-enviar {
            background-color: #2563eb;
            color: white;
        }

        .boton-enviar:hover {
            background-color: #1d4ed8;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }

        .boton-enviar:disabled {
            background-color: #9ca3af;
            cursor: not-allowed;
            box-shadow: none;
        }

        .sin-empresas {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
        }

        .sin-empresas i {
            font-size: 3rem;
            color: #d1d5db;
            margin-bottom: 15px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0;
                padding: 10px;
            }

            .filtros-grid {
                grid-template-columns: 1fr;
            }

            .tabla-desktop {
                display: none;
            }

            .tarjetas-mobile {
                display: block;
            }

            .header-info {
                padding-right: 0;
            }

            .boton-volver {
                position: static;
                margin-top: 15px;
                width: 100%;
                justify-content: center;
            }

            .modal-contenido {
                width: 95%;
                max-height: 90vh;
            }

            .modal-header,
            .modal-body,
            .modal-footer {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
     <?php include 'sidebar-admin.php'; ?>
    

    <?php include 'userbar-admin.php'; ?>

    

    <div class="contenedor-principal">
        <div class="contenedor">
            <div class="header">
                <div class="breadcrumb">
                    <a href="panel-admin.php">Panel Admin</a>
                    <span class="breadcrumb-separator">/</span>
                    <a href="admin-vacantes.php?empresa_id=<?php echo $empresa_id; ?>">Vacantes</a>
                    <span class="breadcrumb-separator">/</span>
                    <span>Candidatos</span>
                </div>
                <div class="header-top">
                    <div class="header-info">
                        <h1 class="titulo"><?php echo htmlspecialchars($titulo_vacante); ?></h1>
                        <p class="subtitulo">
                            <i class="fas fa-building"></i> <?php echo htmlspecialchars($nombre_empresa); ?>
                        </p>
                    </div>
                    <a href="admin-vacantes.php?empresa_id=<?php echo $empresa_id; ?>" class="boton-volver">
                        <i class="fas fa-arrow-left"></i> Volver
                    </a>
                </div>
            </div>

            <div class="filtros-contenedor">
                <div class="filtros-grid">
                    <div class="filtro-grupo">
                        <label class="filtro-label">Buscar candidato</label>
                        <input type="text" id="buscar-candidato" class="filtro-input"
                            placeholder="Buscar por nombre...">
                    </div>
                    <div class="filtro-grupo">
                        <label class="filtro-label">Filtrar por estado</label>
                        <select id="estado-filtro" class="filtro-select">
                            <option value="todos">Todos los estados</option>
                            <option value="pendiente">Pendiente</option>
                            <option value="leida">Leído</option>
                            <option value="aceptada">Aceptado</option>
                            <option value="rechazada">Rechazado</option>
                        </select>
                    </div>
                    <div class="filtro-grupo">
                        <label class="filtro-label">Ordenar por</label>
                        <select id="ordenar-por" class="filtro-select">
                            <option value="reciente">Más reciente</option>
                            <option value="antiguo">Más antiguo</option>
                            <option value="nombre">Nombre A-Z</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="tabla-contenedor">
                <!-- Vista Desktop -->
                <table class="tabla-desktop">
                    <thead>
                        <tr>
                            <th>CANDIDATO</th>
                            <th>ESTADO</th>
                            <th>CV</th>
                            <th>PERFIL</th>
                            <th>FECHA</th>
                            <th style="text-align: right;">ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($postulaciones->num_rows > 0):
                            $postulaciones->data_seek(0);
                            while ($postulacion = $postulaciones->fetch_assoc()):
                                $claseEstado = '';
                                $estado_mostrar = $postulacion['estado'] ?? 'pendiente';
                                switch ($estado_mostrar) {
                                    case 'pendiente':
                                        $estado_mostrar = 'Pendiente';
                                        $claseEstado = 'estado-pendiente';
                                        break;
                                    case 'leida':
                                        $estado_mostrar = 'Leído';
                                        $claseEstado = 'estado-leido';
                                        break;
                                    case 'aceptada':
                                        $estado_mostrar = 'Aceptado';
                                        $claseEstado = 'estado-aceptado';
                                        break;
                                    case 'rechazada':
                                        $estado_mostrar = 'Rechazado';
                                        $claseEstado = 'estado-rechazado';
                                        break;
                                    default:
                                        $estado_mostrar = 'Pendiente';
                                        $claseEstado = 'estado-pendiente';
                                }
                                ?>
                                <tr class="candidato-item" data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>"
                                    data-perfil-id="<?php echo $postulacion['perfil_id']; ?>">
                                    <td>
                                        <div class="candidato-nombre">
                                            <?php echo htmlspecialchars(($postulacion['nombre'] ?? '') . ' ' . ($postulacion['apellido'] ?? '')); ?>
                                        </div>
                                        <div class="candidato-detalles">
                                            <?php if (!empty($postulacion['email'])): ?>
                                                <?php echo htmlspecialchars($postulacion['email']); ?><br>
                                            <?php endif; ?>
                                            <?php if (!empty($postulacion['universidad'])): ?>
                                                <?php echo htmlspecialchars($postulacion['universidad']); ?>
                                            <?php endif; ?>
                                            <?php if (!empty($postulacion['carrera'])): ?>
                                                - <?php echo htmlspecialchars($postulacion['carrera']); ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="estado-badge <?php echo $claseEstado; ?>">
                                            <?php echo htmlspecialchars($estado_mostrar); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($postulacion['cv'])): ?>
                                            <a href="cv_y_fotos/<?php echo htmlspecialchars($postulacion['cv']); ?>"
                                                target="_blank">Ver CV</a>
                                        <?php else: ?>
                                            No disponible
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="perfil_alumno.php?usuario_id=<?php echo $postulacion['usuario_id']; ?>">Ver
                                            Perfil</a>
                                    </td>
                                    <td>
                                        <?php echo formatearFechaEspanol($postulacion['fecha_postulacion']); ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="menu-tres-puntos">
                                            <button class="boton-tres-puntos">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <div class="menu-dropdown">
                                                <div class="menu-item enviar-cv" data-perfil-id="<?php echo $postulacion['perfil_id']; ?>"
                                                    data-nombre="<?php echo htmlspecialchars(($postulacion['nombre'] ?? '') . ' ' . ($postulacion['apellido'] ?? '')); ?>">
                                                    <i class="fas fa-paper-plane"></i>
                                                    <span>Enviar CV a empresa</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                            endwhile;
                        else:
                            ?>
                            <tr>
                                <td colspan="6">
                                    <div class="sin-postulaciones">
                                        <i class="fas fa-users"></i>
                                        <h3>No hay candidatos aún</h3>
                                        <p>Esta vacante aún no ha recibido postulaciones.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- Vista Mobile -->
                <div class="tarjetas-mobile">
                    <?php
                    if ($postulaciones->num_rows > 0):
                        $postulaciones->data_seek(0);
                        while ($postulacion = $postulaciones->fetch_assoc()):
                            $claseEstado = '';
                            $estado_mostrar = $postulacion['estado'] ?? 'pendiente';
                            switch ($estado_mostrar) {
                                case 'pendiente':
                                    $estado_mostrar = 'Pendiente';
                                    $claseEstado = 'estado-pendiente';
                                    break;
                                case 'leida':
                                    $estado_mostrar = 'Leído';
                                    $claseEstado = 'estado-leido';
                                    break;
                                case 'aceptada':
                                    $estado_mostrar = 'Aceptado';
                                    $claseEstado = 'estado-aceptado';
                                    break;
                                case 'rechazada':
                                    $estado_mostrar = 'Rechazado';
                                    $claseEstado = 'estado-rechazado';
                                    break;
                                default:
                                    $estado_mostrar = 'Pendiente';
                                    $claseEstado = 'estado-pendiente';
                            }
                            ?>
                            <div class="tarjeta-postulacion candidato-item" data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>"
                                data-perfil-id="<?php echo $postulacion['perfil_id']; ?>">
                                <div class="tarjeta-nombre">
                                    <?php echo htmlspecialchars(($postulacion['nombre'] ?? '') . ' ' . ($postulacion['apellido'] ?? '')); ?>
                                </div>
                                <div class="tarjeta-detalles">
                                    <?php if (!empty($postulacion['email'])): ?>
                                        <span class="candidato-detalle"><?php echo htmlspecialchars($postulacion['email']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($postulacion['universidad'])): ?>
                                        <span class="candidato-detalle"><?php echo htmlspecialchars($postulacion['universidad']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($postulacion['carrera'])): ?>
                                        <span class="candidato-detalle"><?php echo htmlspecialchars($postulacion['carrera']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="tarjeta-info">
                                    <div class="tarjeta-info-item">
                                        <div class="tarjeta-label">ESTADO</div>
                                        <div class="tarjeta-valor">
                                            <span class="estado-badge <?php echo $claseEstado; ?>">
                                                <?php echo htmlspecialchars($estado_mostrar); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="tarjeta-info-item">
                                        <div class="tarjeta-label">CV</div>
                                        <div class="tarjeta-valor">
                                            <?php if (!empty($postulacion['cv'])): ?>
                                                <a href="cv_y_fotos/<?php echo htmlspecialchars($postulacion['cv']); ?>"
                                                    target="_blank">Ver CV</a>
                                            <?php else: ?>
                                                No disponible
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="tarjeta-info-item">
                                        <div class="tarjeta-label">PERFIL</div>
                                        <div class="tarjeta-valor">
                                            <a href="perfil_alumno.php?usuario_id=<?php echo $postulacion['usuario_id']; ?>">Ver
                                                Perfil</a>
                                        </div>
                                    </div>
                                    <div class="tarjeta-info-item">
                                        <div class="tarjeta-label">FECHA</div>
                                        <div class="tarjeta-valor">
                                            <?php echo formatearFechaEspanol($postulacion['fecha_postulacion']); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="menu-tres-puntos" style="text-align: right; margin-top: 10px;">
                                    <button class="boton-tres-puntos">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <div class="menu-dropdown">
                                        <div class="menu-item enviar-cv" data-perfil-id="<?php echo $postulacion['perfil_id']; ?>"
                                            data-nombre="<?php echo htmlspecialchars(($postulacion['nombre'] ?? '') . ' ' . ($postulacion['apellido'] ?? '')); ?>">
                                            <i class="fas fa-paper-plane"></i>
                                            <span>Enviar CV a empresa</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php
                        endwhile;
                    else:
                        ?>
                        <div class="sin-postulaciones">
                            <i class="fas fa-users"></i>
                            <h3>No hay candidatos aún</h3>
                            <p>Esta vacante aún no ha recibido postulaciones.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para seleccionar empresa y vacante -->
    <div id="modalEnviarCV" class="modal">
        <div class="modal-contenido">
            <div class="modal-header">
                <h2 class="modal-titulo">Enviar CV a Empresa</h2>
                <button class="modal-cerrar" onclick="cerrarModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <input type="text" id="buscarEmpresa" class="buscar-empresa"
                    placeholder="Buscar empresa por nombre...">
                <div id="listaEmpresas" class="lista-empresas">
                    <!-- Se llenará dinámicamente con JavaScript -->
                </div>
            </div>
            <div class="modal-footer">
                <button class="boton-modal boton-cancelar" onclick="cerrarModal()">Cancelar</button>
                <button class="boton-modal boton-enviar" id="btnEnviarCV" disabled>Enviar CV</button>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function () {
            let perfilIdSeleccionado = null;
            let vacantIdSeleccionado = null;
            let empresaSeleccionada = null;
            let nombreCandidato = '';

            const isMobile = window.innerWidth <= 768;

            // Abrir/cerrar menú de tres puntos
            $('.boton-tres-puntos').on('click', function (e) {
                e.stopPropagation();
                const menu = $(this).siblings('.menu-dropdown');
                $('.menu-dropdown').not(menu).removeClass('activo');
                menu.toggleClass('activo');
            });

            // Cerrar menú al hacer click fuera
            $(document).on('click', function (e) {
                if (!$(e.target).closest('.menu-tres-puntos').length) {
                    $('.menu-dropdown').removeClass('activo');
                }
            });

            // Click en "Enviar CV a empresa"
            $('.enviar-cv').on('click', function () {
                perfilIdSeleccionado = $(this).data('perfil-id');
                nombreCandidato = $(this).data('nombre');
                $('.menu-dropdown').removeClass('activo');
                abrirModal();
            });

            function abrirModal() {
                $('#modalEnviarCV').addClass('activo');
                cargarEmpresas();
            }

            window.cerrarModal = function () {
                $('#modalEnviarCV').removeClass('activo');
                resetearModal();
            }

            function resetearModal() {
                perfilIdSeleccionado = null;
                vacantIdSeleccionado = null;
                empresaSeleccionada = null;
                nombreCandidato = '';
                $('#buscarEmpresa').val('');
                $('#listaEmpresas').html('');
                $('#btnEnviarCV').prop('disabled', true);
            }

            function cargarEmpresas() {
                $.ajax({
                    url: 'admin_obtener_empresas_vacantes.php',
                    type: 'GET',
                    dataType: 'json',
                    success: function (data) {
                        if (data.success && data.empresas.length > 0) {
                            mostrarEmpresas(data.empresas);
                        } else {
                            $('#listaEmpresas').html(`
                                <div class="sin-empresas">
                                    <i class="fas fa-building"></i>
                                    <p>No hay empresas con vacantes disponibles</p>
                                </div>
                            `);
                        }
                    },
                    error: function () {
                        $('#listaEmpresas').html(`
                            <div class="sin-empresas">
                                <i class="fas fa-exclamation-triangle"></i>
                                <p>Error al cargar empresas</p>
                            </div>
                        `);
                    }
                });
            }

            function mostrarEmpresas(empresas) {
                let html = '';
                empresas.forEach(function (empresa) {
                    html += `
                        <div class="empresa-item" data-empresa-id="${empresa.id}">
                            <div class="empresa-info-item">
                                <div class="empresa-nombre">${empresa.nombre_empresa}</div>
                                <div class="empresa-categoria">${empresa.categorias || 'Sin categoría'}</div>
                            </div>
                            <i class="fas fa-chevron-down"></i>
                        </div>
                        <div class="vacantes-empresa" data-empresa-id="${empresa.id}">
                    `;

                    empresa.vacantes.forEach(function (vacante) {
                        html += `
                            <div class="vacante-option" data-vacante-id="${vacante.id}">
                                <div class="vacante-titulo">${vacante.titulo}</div>
                                <div class="vacante-detalles">${vacante.ciudad} • ${vacante.modalidad}</div>
                            </div>
                        `;
                    });

                    html += '</div>';
                });

                $('#listaEmpresas').html(html);
                setupEventosModal();
            }

            function setupEventosModal() {
                // Click en empresa para expandir vacantes
                $('.empresa-item').on('click', function () {
                    const empresaId = $(this).data('empresa-id');
                    const vacantesContainer = $(`.vacantes-empresa[data-empresa-id="${empresaId}"]`);

                    if (vacantesContainer.hasClass('activo')) {
                        vacantesContainer.removeClass('activo');
                        $(this).find('i').removeClass('fa-chevron-up').addClass('fa-chevron-down');
                    } else {
                        $('.vacantes-empresa').removeClass('activo');
                        $('.empresa-item i').removeClass('fa-chevron-up').addClass('fa-chevron-down');
                        vacantesContainer.addClass('activo');
                        $(this).find('i').removeClass('fa-chevron-down').addClass('fa-chevron-up');
                    }
                });

                // Click en vacante
                $('.vacante-option').on('click', function (e) {
                    e.stopPropagation();
                    $('.vacante-option').removeClass('seleccionada');
                    $(this).addClass('seleccionada');
                    vacantIdSeleccionado = $(this).data('vacante-id');
                    empresaSeleccionada = $(this).closest('.vacantes-empresa').data('empresa-id');
                    $('#btnEnviarCV').prop('disabled', false);
                });
            }

            // Buscar empresas
            $('#buscarEmpresa').on('keyup', function () {
                const busqueda = $(this).val().toLowerCase();
                $('.empresa-item').each(function () {
                    const nombre = $(this).find('.empresa-nombre').text().toLowerCase();
                    const empresaId = $(this).data('empresa-id');
                    const vacantesContainer = $(`.vacantes-empresa[data-empresa-id="${empresaId}"]`);

                    if (nombre.includes(busqueda)) {
                        $(this).show();
                        vacantesContainer.show();
                    } else {
                        $(this).hide();
                        vacantesContainer.hide();
                    }
                });
            });

            // Enviar CV
            $('#btnEnviarCV').on('click', function () {
                if (!perfilIdSeleccionado || !vacantIdSeleccionado) {
                    alert('Por favor selecciona una vacante');
                    return;
                }

                $(this).prop('disabled', true).text('Enviando...');

                $.ajax({
                    url: 'admin_enviar_recomendacion.php',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        perfil_id: perfilIdSeleccionado,
                        vacante_id: vacantIdSeleccionado,
                        empresa_id: empresaSeleccionada
                    },
                    success: function (response) {
                        if (response.success) {
                            alert('CV enviado exitosamente como sugerencia de YoPracticando');
                            cerrarModal();
                        } else {
                            alert('Error: ' + (response.message || 'No se pudo enviar el CV'));
                            $('#btnEnviarCV').prop('disabled', false).text('Enviar CV');
                        }
                    },
                    error: function () {
                        alert('Error al enviar la solicitud');
                        $('#btnEnviarCV').prop('disabled', false).text('Enviar CV');
                    }
                });
            });

            // Filtrado y búsqueda
            const estadoFiltro = document.getElementById('estado-filtro');
            const ordenarPor = document.getElementById('ordenar-por');
            const buscarCandidato = document.getElementById('buscar-candidato');

            if (estadoFiltro) {
                estadoFiltro.addEventListener('change', filtrarCandidatos);
            }

            if (ordenarPor) {
                ordenarPor.addEventListener('change', filtrarCandidatos);
            }

            if (buscarCandidato) {
                buscarCandidato.addEventListener('keyup', filtrarCandidatos);
            }

            function filtrarCandidatos() {
                const estado = estadoFiltro ? estadoFiltro.value : 'todos';
                const ordenar = ordenarPor ? ordenarPor.value : 'reciente';
                const busqueda = buscarCandidato ? buscarCandidato.value.toLowerCase() : '';

                const candidatos = document.querySelectorAll('.candidato-item');
                let candidatosVisibles = [];

                candidatos.forEach(function (candidato) {
                    const nombre = (candidato.querySelector('.candidato-nombre') || candidato.querySelector('.tarjeta-nombre')).textContent.toLowerCase();
                    const estadoCandidato = candidato.querySelector('.estado-badge').textContent.toLowerCase().trim();

                    let mostrar = true;

                    // Filtrar por búsqueda
                    if (busqueda && !nombre.includes(busqueda)) {
                        mostrar = false;
                    }

                    // Filtrar por estado
                    if (estado !== 'todos') {
                        const estadoFiltro = estado === 'pendiente' ? 'pendiente' :
                            estado === 'leida' ? 'leído' :
                                estado === 'aceptada' ? 'aceptado' :
                                    estado === 'rechazada' ? 'rechazado' : '';
                        if (!estadoCandidato.includes(estadoFiltro)) {
                            mostrar = false;
                        }
                    }

                    if (mostrar) {
                        candidato.style.display = '';
                        candidatosVisibles.push(candidato);
                    } else {
                        candidato.style.display = 'none';
                    }
                });

                // Mostrar mensaje si no hay resultados
                if (candidatosVisibles.length === 0) {
                    const tablaBody = document.querySelector('.tabla-desktop tbody');
                    const tarjetasMobile = document.querySelector('.tarjetas-mobile');

                    if (tablaBody) {
                        tablaBody.innerHTML = `
                            <tr><td colspan="6" style="text-align: center; padding: 2rem;">
                                No se encontraron candidatos que coincidan con los filtros.
                            </td></tr>
                        `;
                    }

                    if (tarjetasMobile) {
                        tarjetasMobile.innerHTML = `
                            <div style="text-align: center; padding: 2rem;">
                                No se encontraron candidatos que coincidan con los filtros.
                            </div>
                        `;
                    }
                }
            }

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

            $(window).on('resize', function () {
                adjustLayout();
            });
        });
    </script>
</body>

</html>
<?php
$conexion->close();
?>