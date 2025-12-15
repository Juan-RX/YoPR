<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Configurar sesión de admin
$_SESSION['admin_id'] = 1;
$_SESSION['nombre_usuario'] = 'Administrador';
$_SESSION['tipo_usuario'] = 'admin';

require_once 'functions.php';

$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener estadísticas generales
$stats = [];

$query = "SELECT COUNT(*) as total FROM empresas WHERE activo = 1";
$result = $conexion->query($query);
$stats['empresas'] = $result->fetch_assoc()['total'];

$query = "SELECT COUNT(*) as total FROM vacantes";
$result = $conexion->query($query);
$stats['vacantes_total'] = $result->fetch_assoc()['total'];

$query = "SELECT COUNT(*) as total FROM vacantes WHERE estado = 'activa'";
$result = $conexion->query($query);
$stats['vacantes_activas'] = $result->fetch_assoc()['total'];

$query = "SELECT COUNT(DISTINCT perfil_id) as total FROM postulaciones";
$result = $conexion->query($query);
$stats['candidatos'] = $result->fetch_assoc()['total'];

// Obtener lista de empresas con estadísticas
$query = "SELECT 
    e.id,
    e.usuario_id,
    e.nombre_empresa,
    e.categorias,
    e.email,
    e.fecha_creacion,
    COUNT(DISTINCT v.id) as total_vacantes,
    COUNT(DISTINCT CASE WHEN v.estado = 'activa' THEN v.id END) as vacantes_activas,
    COUNT(DISTINCT p.perfil_id) as total_candidatos
FROM empresas e
LEFT JOIN vacantes v ON e.id = v.empresa_id
LEFT JOIN postulaciones p ON v.id = p.vacante_id
WHERE e.activo = 1
GROUP BY e.id, e.usuario_id, e.nombre_empresa, e.categorias, e.email, e.fecha_creacion
ORDER BY e.nombre_empresa ASC";

$empresas = $conexion->query($query);

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administración - YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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
            position: relative;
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

        .estadisticas-rapidas {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }

        .tarjeta-estadistica {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .tarjeta-estadistica:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        .estadistica-numero {
            font-size: 2rem;
            font-weight: 700;
            color: #2563eb;
            margin-bottom: 0.5rem;
        }

        .estadistica-label {
            color: #6b7280;
            font-size: 0.875rem;
            font-weight: 500;
        }

        .estadistica-icono {
            font-size: 2.5rem;
            opacity: 0.1;
            float: right;
            margin-top: -60px;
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

        .numero-resaltado {
            background: #eff6ff;
            color: #2563eb;
            padding: 0.125rem 0.375rem;
            border-radius: 0.375rem;
            font-weight: 600;
        }

        .empresa-info {
            display: flex;
            flex-direction: column;
        }

        .empresa-nombre {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 0.25rem;
            color: #2563eb;
            text-decoration: none;
            transition: color 0.2s;
            cursor: pointer;
        }

        .empresa-nombre:hover {
            color: #1d4ed8;
            text-decoration: underline;
        }

        .empresa-categoria {
            font-size: 0.8rem;
            color: #6b7280;
        }

        .no-empresas {
            text-align: center;
            padding: 3rem;
            color: #6b7280;
        }

        .no-empresas i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.3;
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
            min-width: 200px;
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

        .accion-cambiar-password:hover {
            color: #2563eb;
        }

        .accion-eliminar-cuenta:hover {
            color: #dc2626;
        }

        .divider {
            height: 1px;
            background-color: #e0e7ff;
            margin: 0.25rem 0;
        }

        /* Estilos personalizados para SweetAlert2 con animaciones elegantes */
        .swal2-popup {
            border-radius: 20px !important;
            padding: 2rem !important;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25) !important;
            animation: modalSlideIn 0.4s cubic-bezier(0.34, 1.56, 0.64, 1) !important;
            position: relative;
            overflow: hidden;
        }

        .swal2-popup::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 3px;
            background: linear-gradient(90deg, transparent, #3b82f6, transparent);
            animation: shimmerTop 3s infinite;
        }

        @keyframes shimmerTop {
            0% { left: -100%; }
            100% { left: 100%; }
        }

        @keyframes modalSlideIn {
            0% {
                opacity: 0;
                transform: translateY(-50px) scale(0.9);
            }
            60% {
                transform: translateY(5px) scale(1.01);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .swal2-title {
            font-size: 1.75rem !important;
            font-weight: 700 !important;
            color: #1e293b !important;
            padding: 0.5rem 0 1rem !important;
            animation: titleFadeIn 0.5s ease-out 0.2s backwards !important;
        }

        @keyframes titleFadeIn {
            0% {
                opacity: 0;
                transform: translateY(-10px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .swal2-html-container {
            color: #475569 !important;
            font-size: 1rem !important;
            line-height: 1.6 !important;
            animation: contentFadeIn 0.5s ease-out 0.3s backwards !important;
        }

        @keyframes contentFadeIn {
            0% {
                opacity: 0;
                transform: translateY(10px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .swal2-input {
            border: 2px solid #e0e7ff !important;
            border-radius: 12px !important;
            padding: 0.875rem 1rem !important;
            font-size: 0.95rem !important;
            transition: all 0.3s ease !important;
            background: #f8fafc !important;
            animation: inputSlideIn 0.4s ease-out backwards !important;
        }

        .swal2-input:nth-of-type(1) {
            animation-delay: 0.4s !important;
        }

        .swal2-input:nth-of-type(2) {
            animation-delay: 0.5s !important;
        }

        @keyframes inputSlideIn {
            0% {
                opacity: 0;
                transform: translateX(-20px);
            }
            100% {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .swal2-input:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15) !important;
            background: #ffffff !important;
            outline: none !important;
        }

        .swal2-actions {
            gap: 1rem !important;
            margin-top: 1.5rem !important;
            animation: buttonsFadeIn 0.5s ease-out 0.6s backwards !important;
        }

        @keyframes buttonsFadeIn {
            0% {
                opacity: 0;
                transform: translateY(10px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .swal2-confirm,
        .swal2-cancel {
            padding: 0.75rem 2rem !important;
            border-radius: 12px !important;
            font-weight: 600 !important;
            font-size: 0.95rem !important;
            transition: all 0.3s ease !important;
            border: none !important;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1) !important;
        }

        .swal2-confirm:hover {
            transform: translateY(-2px) !important;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.15) !important;
        }

        .swal2-cancel:hover {
            transform: translateY(-2px) !important;
            background-color: #94a3b8 !important;
        }

        .swal2-icon {
            animation: iconBounce 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) 0.2s backwards !important;
        }

        @keyframes iconBounce {
            0% {
                opacity: 0;
                transform: scale(0) rotate(-45deg);
            }
            60% {
                transform: scale(1.1) rotate(5deg);
            }
            100% {
                opacity: 1;
                transform: scale(1) rotate(0);
            }
        }

        .swal2-icon.swal2-warning {
            border-color: #f59e0b !important;
            color: #f59e0b !important;
        }

        .swal2-icon.swal2-success {
            border-color: #10b981 !important;
        }

        .swal2-icon.swal2-error {
            border-color: #ef4444 !important;
        }

        /* Loading animation mejorado */
        .swal2-loader {
            animation: loaderSpin 1s linear infinite !important;
        }

        @keyframes loaderSpin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Backdrop con efecto de desenfoque */
        .swal2-backdrop-show {
            animation: backdropFadeIn 0.3s ease-out !important;
            backdrop-filter: blur(4px) !important;
        }

        @keyframes backdropFadeIn {
            0% {
                opacity: 0;
            }
            100% {
                opacity: 1;
            }
        }

        /* Efecto de partículas en el modal (opcional) */
        .swal2-popup::after {
            content: '';
            position: absolute;
            width: 200%;
            height: 200%;
            top: -50%;
            left: -50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.03) 0%, transparent 70%);
            animation: rotateGlow 15s linear infinite;
            pointer-events: none;
        }

        @keyframes rotateGlow {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Validación de errores con animación */
        .swal2-validation-message {
            background: #fee2e2 !important;
            color: #dc2626 !important;
            border-radius: 8px !important;
            padding: 0.5rem 1rem !important;
            animation: errorShake 0.5s ease-in-out !important;
        }

        @keyframes errorShake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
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

            .estadisticas-rapidas {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
                margin-bottom: 15px;
            }

            .tarjeta-estadistica {
                padding: 15px;
            }

            .estadistica-numero {
                font-size: 1.5rem;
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

            .tarjeta-empresa {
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
                color: #2563eb;
                padding-right: 35px;
            }

            .tarjeta-categoria {
                font-size: 0.8rem;
                color: #6b7280;
                margin-bottom: 10px;
            }

            .tarjeta-info {
                display: grid;
                grid-template-columns: auto auto;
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

            .tarjeta-acciones {
                position: absolute;
                top: 15px;
                right: 15px;
            }

            .menu-acciones {
                min-width: 180px;
            }

            .swal2-popup {
                width: 90% !important;
                padding: 1.5rem !important;
            }
        }

        @media (max-width: 480px) {
            .estadisticas-rapidas {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <?php include 'sidebar-admin.php'; ?>
    <?php include 'userbar-admin.php'; ?>

    <div class="contenedor-principal">
        <div class="contenido">
            <div class="estadisticas-rapidas">
                <div class="tarjeta-estadistica">
                    <div class="estadistica-numero"><?php echo $stats['empresas']; ?></div>
                    <div class="estadistica-label">Empresas Registradas</div>
                    <i class="fas fa-building estadistica-icono"></i>
                </div>
                <div class="tarjeta-estadistica">
                    <div class="estadistica-numero"><?php echo $stats['vacantes_total']; ?></div>
                    <div class="estadistica-label">Vacantes Totales</div>
                    <i class="fas fa-briefcase estadistica-icono"></i>
                </div>
                <div class="tarjeta-estadistica">
                    <div class="estadistica-numero"><?php echo $stats['vacantes_activas']; ?></div>
                    <div class="estadistica-label">Vacantes Activas</div>
                    <i class="fas fa-chart-line estadistica-icono"></i>
                </div>
                <div class="tarjeta-estadistica">
                    <div class="estadistica-numero"><?php echo $stats['candidatos']; ?></div>
                    <div class="estadistica-label">Candidatos Únicos</div>
                    <i class="fas fa-users estadistica-icono"></i>
                </div>
            </div>

            <div class="filtros-contenedor">
                <div class="filtros-superior">
                    <div class="grupo-filtro">
                        <select class="select-filtro" id="estado-filtro">
                            <option value="todos">Todas las empresas</option>
                            <option value="con-vacantes">Con vacantes</option>
                            <option value="sin-vacantes">Sin vacantes</option>
                            <option value="con-candidatos">Con candidatos</option>
                        </select>
                        <div class="busqueda">
                            <i class="fas fa-search text-gray-400"></i>
                            <input type="text" placeholder="Buscar empresa" id="buscar-empresa" />
                        </div>
                    </div>
                    <div class="grupo-filtro">
                        <span>Ordenar por</span>
                        <select class="select-filtro" id="ordenar-por">
                            <option value="nombre">Nombre</option>
                            <option value="vacantes">Más vacantes</option>
                            <option value="candidatos">Más candidatos</option>
                            <option value="reciente">Más reciente</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="contenedor-tabla tabla-desktop">
                <?php if ($empresas && $empresas->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>EMPRESA</th>
                            <th>VACANTES</th>
                            <th>CANDIDATOS</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($empresa = $empresas->fetch_assoc()): ?>
                        <tr class="empresa-item" 
                            data-empresa-id="<?php echo $empresa['id']; ?>"
                            data-usuario-id="<?php echo $empresa['usuario_id']; ?>"
                            data-nombre="<?php echo strtolower(htmlspecialchars($empresa['nombre_empresa'])); ?>"
                            data-vacantes="<?php echo $empresa['total_vacantes']; ?>"
                            data-candidatos="<?php echo $empresa['total_candidatos']; ?>"
                            data-fecha="<?php echo $empresa['fecha_creacion']; ?>">
                            <td>
                                <div class="empresa-info">
                                    <a href="admin_detalles_empresa.php?id=<?php echo $empresa['id']; ?>" class="empresa-nombre">
                                        <?php echo htmlspecialchars($empresa['nombre_empresa']); ?>
                                    </a>
                                    <?php if (!empty($empresa['categorias'])): ?>
                                    <div class="empresa-categoria"><?php echo htmlspecialchars($empresa['categorias']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($empresa['total_vacantes'] > 0): ?>
                                <a href="admin-vacantes.php?empresa_id=<?php echo $empresa['id']; ?>">
                                    <span class="numero-resaltado"><?php echo $empresa['total_vacantes']; ?> vacante<?php echo $empresa['total_vacantes'] != 1 ? 's' : ''; ?></span>
                                </a>
                                <?php else: ?>
                                <span style="color: #6b7280;">0 vacantes</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($empresa['total_candidatos'] > 0): ?>
                                <span class="numero-resaltado"><?php echo $empresa['total_candidatos']; ?> candidato<?php echo $empresa['total_candidatos'] != 1 ? 's' : ''; ?></span>
                                <?php else: ?>
                                <span style="color: #6b7280;">0 candidatos</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="acciones-contenedor">
                                    <button type="button" class="btn-acciones">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <div class="menu-acciones" 
                                         data-empresa-id="<?php echo $empresa['id']; ?>"
                                         data-usuario-id="<?php echo $empresa['usuario_id']; ?>"
                                         data-empresa-nombre="<?php echo htmlspecialchars($empresa['nombre_empresa']); ?>">
                                        <div class="accion-item accion-cambiar-password">
                                            <i class="fas fa-key"></i>
                                            <span>Cambiar contraseña</span>
                                        </div>
                                        <div class="divider"></div>
                                        <div class="accion-item accion-eliminar-cuenta">
                                            <i class="fas fa-trash-alt"></i>
                                            <span>Eliminar cuenta</span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="no-empresas">
                    <i class="fas fa-building"></i>
                    <h3>No hay empresas registradas</h3>
                    <p>Aún no se han registrado empresas en la plataforma.</p>
                </div>
                <?php endif; ?>
            </div>

            <div class="tarjetas-mobile">
                <?php 
                if ($empresas && $empresas->num_rows > 0):
                    $empresas->data_seek(0);
                    while ($empresa = $empresas->fetch_assoc()): 
                ?>
                <div class="tarjeta-empresa empresa-item" 
                     data-empresa-id="<?php echo $empresa['id']; ?>"
                     data-usuario-id="<?php echo $empresa['usuario_id']; ?>"
                     data-nombre="<?php echo strtolower(htmlspecialchars($empresa['nombre_empresa'])); ?>"
                     data-vacantes="<?php echo $empresa['total_vacantes']; ?>"
                     data-candidatos="<?php echo $empresa['total_candidatos']; ?>"
                     data-fecha="<?php echo $empresa['fecha_creacion']; ?>">
                    <a href="admin_detalles_empresa.php?id=<?php echo $empresa['id']; ?>" style="text-decoration: none; color: inherit; display: block;">
                        <div class="tarjeta-titulo"><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></div>
                        <?php if (!empty($empresa['categorias'])): ?>
                        <div class="tarjeta-categoria"><?php echo htmlspecialchars($empresa['categorias']); ?></div>
                        <?php endif; ?>
                        <div class="tarjeta-info">
                            <div class="tarjeta-info-item">
                                <div class="tarjeta-label">VACANTES</div>
                                <div class="tarjeta-valor">
                                    <?php if ($empresa['total_vacantes'] > 0): ?>
                                    <span class="numero-resaltado"><?php echo $empresa['total_vacantes']; ?> vacante<?php echo $empresa['total_vacantes'] != 1 ? 's' : ''; ?></span>
                                    <?php else: ?>
                                    <span style="color: #6b7280;">0 vacantes</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="tarjeta-info-item">
                                <div class="tarjeta-label">CANDIDATOS</div>
                                <div class="tarjeta-valor">
                                    <?php if ($empresa['total_candidatos'] > 0): ?>
                                    <span class="numero-resaltado"><?php echo $empresa['total_candidatos']; ?> candidato<?php echo $empresa['total_candidatos'] != 1 ? 's' : ''; ?></span>
                                    <?php else: ?>
                                    <span style="color: #6b7280;">0 candidatos</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </a>
                    <div class="tarjeta-acciones">
                        <div class="acciones-contenedor">
                            <button type="button" class="btn-acciones" onclick="event.stopPropagation();">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <div class="menu-acciones" 
                                 data-empresa-id="<?php echo $empresa['id']; ?>"
                                 data-usuario-id="<?php echo $empresa['usuario_id']; ?>"
                                 data-empresa-nombre="<?php echo htmlspecialchars($empresa['nombre_empresa']); ?>">
                                <div class="accion-item accion-cambiar-password">
                                    <i class="fas fa-key"></i>
                                    <span>Cambiar contraseña</span>
                                </div>
                                <div class="divider"></div>
                                <div class="accion-item accion-eliminar-cuenta">
                                    <i class="fas fa-trash-alt"></i>
                                    <span>Eliminar cuenta</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php 
                    endwhile; 
                else: 
                ?>
                <div class="no-empresas">
                    <i class="fas fa-building"></i>
                    <h3>No hay empresas registradas</h3>
                    <p>Aún no se han registrado empresas en la plataforma.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const estadoFiltro = document.getElementById('estado-filtro');
            const ordenarPor = document.getElementById('ordenar-por');
            const buscarEmpresa = document.getElementById('buscar-empresa');

            if (estadoFiltro) {
                estadoFiltro.addEventListener('change', filtrarEmpresas);
            }

            if (ordenarPor) {
                ordenarPor.addEventListener('change', filtrarEmpresas);
            }

            if (buscarEmpresa) {
                buscarEmpresa.addEventListener('keyup', filtrarEmpresas);
            }

            function filtrarEmpresas() {
                const estado = estadoFiltro ? estadoFiltro.value : 'todos';
                const ordenar = ordenarPor ? ordenarPor.value : 'nombre';
                const busqueda = buscarEmpresa ? buscarEmpresa.value.toLowerCase() : '';

                const empresas = document.querySelectorAll('.empresa-item');
                let empresasVisibles = [];

                empresas.forEach(function(empresa) {
                    const nombre = empresa.getAttribute('data-nombre') || '';
                    const vacantes = parseInt(empresa.getAttribute('data-vacantes')) || 0;
                    const candidatos = parseInt(empresa.getAttribute('data-candidatos')) || 0;

                    let mostrar = true;

                    if (busqueda && !nombre.includes(busqueda)) {
                        mostrar = false;
                    }

                    if (estado !== 'todos') {
                        switch(estado) {
                            case 'con-vacantes':
                                if (vacantes === 0) mostrar = false;
                                break;
                            case 'sin-vacantes':
                                if (vacantes > 0) mostrar = false;
                                break;
                            case 'con-candidatos':
                                if (candidatos === 0) mostrar = false;
                                break;
                        }
                    }

                    if (mostrar) {
                        empresa.style.display = '';
                        empresasVisibles.push(empresa);
                    } else {
                        empresa.style.display = 'none';
                    }
                });

                if (ordenar !== 'nombre') {
                    empresasVisibles.sort(function(a, b) {
                        const aVal = parseInt(a.getAttribute('data-' + ordenar)) || 0;
                        const bVal = parseInt(b.getAttribute('data-' + ordenar)) || 0;
                        
                        if (ordenar === 'reciente') {
                            const aFecha = new Date(a.getAttribute('data-fecha'));
                            const bFecha = new Date(b.getAttribute('data-fecha'));
                            return bFecha - aFecha;
                        }
                        
                        return bVal - aVal;
                    });

                    const tablaBody = document.querySelector('.tabla-desktop tbody');
                    const tarjetasMobile = document.querySelector('.tarjetas-mobile');
                    
                    if (tablaBody) {
                        empresasVisibles.forEach(function(empresa) {
                            if (empresa.tagName === 'TR') {
                                tablaBody.appendChild(empresa);
                            }
                        });
                    }
                    
                    if (tarjetasMobile) {
                        empresasVisibles.forEach(function(empresa) {
                            if (empresa.classList.contains('tarjeta-empresa')) {
                                tarjetasMobile.appendChild(empresa);
                            }
                        });
                    }
                }

                if (empresasVisibles.length === 0) {
                    const tablaBody = document.querySelector('.tabla-desktop tbody');
                    const tarjetasMobile = document.querySelector('.tarjetas-mobile');
                    
                    if (tablaBody) {
                        tablaBody.innerHTML = `
                            <tr><td colspan="4" style="text-align: center; padding: 2rem;">
                                No se encontraron empresas que coincidan con los filtros.
                            </td></tr>
                        `;
                    }
                    
                    if (tarjetasMobile) {
                        tarjetasMobile.innerHTML = `
                            <div style="text-align: center; padding: 2rem;">
                                No se encontraron empresas que coincidan con los filtros.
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

            // Manejo del menú de acciones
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

            // Acción de cambiar contraseña con animaciones mejoradas
            $('.menu-acciones').on('click', '.accion-cambiar-password', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const usuarioId = $(this).closest('.menu-acciones').data('usuario-id');
                const empresaNombre = $(this).closest('.menu-acciones').data('empresa-nombre');

                Swal.fire({
                    title: '🔐 Cambiar Contraseña',
                    html: `
                        <p style="margin-bottom: 1.5rem; color: #475569; font-size: 1rem;">
                            Cambiar contraseña para: <strong style="color: #1e293b;">${empresaNombre}</strong>
                        </p>
                        <input type="password" id="nueva-password" class="swal2-input" placeholder="Nueva contraseña" style="margin-bottom: 1rem;">
                        <input type="password" id="confirmar-password" class="swal2-input" placeholder="Confirmar contraseña">
                    `,
                    showCancelButton: true,
                    confirmButtonText: '<i class="fas fa-check-circle"></i> Cambiar Contraseña',
                    cancelButtonText: '<i class="fas fa-times-circle"></i> Cancelar',
                    confirmButtonColor: '#2563eb',
                    cancelButtonColor: '#6b7280',
                    customClass: {
                        confirmButton: 'swal2-confirm',
                        cancelButton: 'swal2-cancel'
                    },
                    preConfirm: () => {
                        const nuevaPassword = document.getElementById('nueva-password').value;
                        const confirmarPassword = document.getElementById('confirmar-password').value;

                        if (!nuevaPassword || !confirmarPassword) {
                            Swal.showValidationMessage('⚠️ Ambos campos son obligatorios');
                            return false;
                        }

                        if (nuevaPassword.length < 6) {
                            Swal.showValidationMessage('⚠️ La contraseña debe tener al menos 6 caracteres');
                            return false;
                        }

                        if (nuevaPassword !== confirmarPassword) {
                            Swal.showValidationMessage('⚠️ Las contraseñas no coinciden');
                            return false;
                        }

                        return { nuevaPassword: nuevaPassword };
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        Swal.fire({
                            title: 'Procesando...',
                            html: '<i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: #3b82f6;"></i><br><br>Por favor, espera.',
                            allowOutsideClick: false,
                            showConfirmButton: false,
                            customClass: {
                                popup: 'swal2-popup'
                            }
                        });

                        $.post('admin_change_password.php', {
                            usuario_id: usuarioId,
                            nueva_password: result.value.nuevaPassword
                        }, function (response) {
                            if (response.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: '✅ ¡Contraseña Cambiada!',
                                    text: response.message,
                                    confirmButtonColor: '#10b981',
                                    confirmButtonText: '<i class="fas fa-check"></i> Entendido',
                                    timer: 3000,
                                    timerProgressBar: true
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: '❌ Error',
                                    text: response.message || 'No se pudo cambiar la contraseña',
                                    confirmButtonColor: '#ef4444',
                                    confirmButtonText: '<i class="fas fa-times"></i> Cerrar'
                                });
                            }
                        }, 'json').fail(function () {
                            Swal.fire({
                                icon: 'error',
                                title: '❌ Error del Servidor',
                                text: 'Error en la solicitud al servidor',
                                confirmButtonColor: '#ef4444',
                                confirmButtonText: '<i class="fas fa-times"></i> Cerrar'
                            });
                        });
                    }
                });
            });

            // Acción de eliminar cuenta con animaciones mejoradas
            $('.menu-acciones').on('click touchstart', '.accion-eliminar-cuenta', function (e) {
                e.preventDefault();
                const usuarioId = $(this).closest('.menu-acciones').data('usuario-id');
                const empresaNombre = $(this).closest('.menu-acciones').data('empresa-nombre');
                const $elemento = $(`.empresa-item[data-usuario-id="${usuarioId}"]`);

                Swal.fire({
                    title: '⚠️ ¿Eliminar Cuenta?',
                    html: `
                        <p style="font-size: 1.1rem; margin-bottom: 1rem; color: #475569;">
                            ¿Estás seguro de que deseas eliminar la cuenta de:
                        </p>
                        <p style="font-size: 1.25rem; font-weight: 600; color: #1e293b; margin-bottom: 1rem;">
                            ${empresaNombre}
                        </p>
                        <div style="background: #fee2e2; border-left: 4px solid #dc2626; padding: 1rem; border-radius: 8px; margin-top: 1rem;">
                            <p style="color: #dc2626; font-size: 0.95rem; margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Esta acción no se puede deshacer</strong>
                            </p>
                            <p style="color: #991b1b; font-size: 0.85rem; margin-top: 0.5rem; margin-bottom: 0;">
                                Se eliminarán todos los datos asociados a esta cuenta.
                            </p>
                        </div>
                    `,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: '<i class="fas fa-trash-alt"></i> Sí, Eliminar',
                    cancelButtonText: '<i class="fas fa-ban"></i> Cancelar',
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#6b7280',
                    reverseButtons: true,
                    customClass: {
                        confirmButton: 'swal2-confirm',
                        cancelButton: 'swal2-cancel'
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        Swal.fire({
                            title: 'Eliminando...',
                            html: '<i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: #dc2626;"></i><br><br>Por favor, espera.',
                            allowOutsideClick: false,
                            showConfirmButton: false,
                            customClass: {
                                popup: 'swal2-popup'
                            }
                        });

                        $.post('admin_delete_account.php', {
                            usuario_id: usuarioId
                        }, function (response) {
                            if (response.success) {
                                $elemento.fadeOut(400, function() {
                                    $(this).remove();
                                    
                                    if ($('.empresa-item:visible').length === 0) {
                                        location.reload();
                                    }
                                });

                                Swal.fire({
                                    icon: 'success',
                                    title: '✅ ¡Cuenta Eliminada!',
                                    text: response.message,
                                    confirmButtonColor: '#10b981',
                                    confirmButtonText: '<i class="fas fa-check"></i> Entendido',
                                    timer: 3000,
                                    timerProgressBar: true
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: '❌ Error',
                                    text: response.message || 'No se pudo eliminar la cuenta',
                                    confirmButtonColor: '#ef4444',
                                    confirmButtonText: '<i class="fas fa-times"></i> Cerrar'
                                });
                            }
                        }, 'json').fail(function () {
                            Swal.fire({
                                icon: 'error',
                                title: '❌ Error del Servidor',
                                text: 'Error en la solicitud al servidor',
                                confirmButtonColor: '#ef4444',
                                confirmButtonText: '<i class="fas fa-times"></i> Cerrar'
                            });
                        });
                    }
                });
            });
        });
    </script>
</body>

</html>