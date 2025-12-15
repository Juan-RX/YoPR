<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ⚠️ ADVERTENCIA DE SEGURIDAD: Este código permite que cualquier usuario se convierta en administrador.
// Deberías implementar una autenticación real en lugar de esta asignación automática.
if (!isset($_SESSION['admin_id'])) {
    $_SESSION['admin_id'] = 1;
    $_SESSION['nombre_usuario'] = 'Administrador';
    $_SESSION['tipo_usuario'] = 'admin';
}

require_once 'functions.php';

// Obtener conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener todos los alumnos que tienen CV
$query = "SELECT ru.id as usuario_id, ru.email as email_registro, ru.fecha_registro, ru.verificado,
                 pi.id as perfil_id, pi.nombre, pi.apellido, pi.email, pi.telefono, pi.codigo_pais,
                 pi.universidad, pi.carrera, pi.cv, pi.foto, pi.descripcion,
                 (SELECT GROUP_CONCAT(habilidad SEPARATOR ', ') FROM habilidades WHERE perfil_id = pi.id) as habilidades,
                 (SELECT GROUP_CONCAT(habilidad SEPARATOR ', ') FROM habilidades_tecnicas WHERE perfil_id = pi.id) as habilidades_tecnicas,
                 (SELECT COUNT(*) FROM postulaciones WHERE perfil_id = pi.id) as total_postulaciones
          FROM registro_usuarios ru
          INNER JOIN perfil_infob pi ON ru.id = pi.usuario_id
          WHERE ru.tipo_usuario = 'alumno' AND pi.cv IS NOT NULL AND pi.cv != ''
          ORDER BY ru.fecha_registro DESC";

$result = $conexion->query($query);

// Mapeo de IDs de universidad a nombres completos
$universidades = [
    'UNISON' => 'Universidad de Sonora (UNISON)',
    'ITH' => 'Instituto Tecnológico de Hermosillo (ITH)',
    'UTH' => 'Universidad Tecnológica de Hermosillo (UTH)',
    'UVM' => 'Universidad del Valle de México (UVM)',
    'TecMilenio' => 'TecMilenio',
    'UDS' => 'Universidad Durango Santander (UDS)',
    'ITESM' => 'Tecnológico de Monterrey (ITESM)',
    'Vizcaya' => 'Universidad Vizcaya de las Américas',
    'CEUNO' => 'CEUNO Universidad',
    'UNIDEP' => 'UNIDEP',
    'UES' => 'Universidad Estatal de Sonora (UES)',
    'UNILIDER' => 'UNILIDER',
    'UNID' => 'UNID'
];

function formatearFechaEspanol($fecha) {
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'No disponible';
    }
    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'No disponible';
    }
    $meses_es = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    $mes_num = (int)$fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CV's de Alumnos | Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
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

        .sidebar.pinned ~ .contenedor-principal {
            left: 250px;
        }

        .sidebar:hover ~ .contenedor-principal {
            left: 250px;
        }

        .header {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            max-width: 1400px;
            margin-left: auto;
            margin-right: auto;
        }

        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.5rem;
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
        }

        .subtitulo {
            color: #6b7280;
            font-size: 0.95rem;
            margin-top: 5px;
        }

        .estadisticas {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
            max-width: 1400px;
            margin-left: auto;
            margin-right: auto;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .stat-icon.blue {
            background: #dbeafe;
            color: #2563eb;
        }

        .stat-icon.green {
            background: #d1fae5;
            color: #059669;
        }

        .stat-icon.purple {
            background: #e9d5ff;
            color: #9333ea;
        }

        .stat-info h3 {
            font-size: 1.8rem;
            color: #1f2937;
            font-weight: 700;
        }

        .stat-info p {
            font-size: 0.875rem;
            color: #6b7280;
        }

        .controles {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            max-width: 1400px;
            margin-left: auto;
            margin-right: auto;
        }

        .controles-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 15px;
            align-items: end;
        }

        .control-grupo {
            display: flex;
            flex-direction: column;
        }

        .control-label {
            font-size: 0.875rem;
            color: #6b7280;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .control-input {
            padding: 10px 15px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            font-size: 0.95rem;
            outline: none;
            transition: all 0.3s ease;
        }

        .control-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .tabla-contenedor {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            max-width: 1400px;
            margin-left: auto;
            margin-right: auto;
            overflow-x: auto;
        }

        .tabla-alumnos {
            width: 100%;
            border-collapse: collapse;
        }

        .tabla-alumnos thead {
            border-bottom: 2px solid #f3f4f6;
        }

        .tabla-alumnos th {
            padding: 15px;
            text-align: left;
            font-size: 0.75rem;
            font-weight: 600;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            white-space: nowrap;
        }

        .tabla-alumnos td {
            padding: 20px 15px;
            border-bottom: 1px solid #f3f4f6;
            color: #374151;
            font-size: 0.875rem;
        }

        .tabla-alumnos tbody tr {
            transition: background-color 0.2s;
        }

        .tabla-alumnos tbody tr:hover {
            background-color: #f9fafb;
        }

        .alumno-nombre {
            font-weight: 600;
            color: #1f2937;
        }

        .alumno-email {
            font-size: 0.8rem;
            color: #6b7280;
            margin-top: 3px;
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

        .menu-item.ver-perfil {
            color: #059669;
        }

        .menu-item.ver-perfil i {
            color: #059669;
        }

        .sin-datos {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
        }

        .sin-datos i {
            font-size: 4rem;
            color: #d1d5db;
            margin-bottom: 20px;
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

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 10px;
            }

            .estadisticas {
                grid-template-columns: 1fr;
            }

            .tabla-contenedor {
                padding: 15px;
                overflow-x: auto;
            }

            .header {
                padding: 15px;
            }

            .titulo {
                font-size: 1.4rem;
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
    <?php include './sidebar-admin.php'; ?>

    <div class="contenedor-principal">
        <div class="header">
            <div class="header-top">
                <div>
                    <h1 class="titulo">CV's de Alumnos</h1>
                    <p class="subtitulo">Gestiona y envía los currículums de los alumnos a las empresas</p>
                </div>
            </div>
        </div>

        <!-- Estadísticas -->
        <div class="estadisticas">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="fas fa-file-alt"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $result->num_rows; ?></h3>
                    <p>Total CV's</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="fas fa-user-check"></i>
                </div>
                <div class="stat-info">
                    <h3>
                        <?php
                        $result->data_seek(0);
                        $verificados = 0;
                        while($row = $result->fetch_assoc()) {
                            if($row['verificado'] == 1) $verificados++;
                        }
                        echo $verificados;
                        ?>
                    </h3>
                    <p>Perfiles Verificados</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon purple">
                    <i class="fas fa-paper-plane"></i>
                </div>
                <div class="stat-info">
                    <h3>
                        <?php
                        $result->data_seek(0);
                        $total_postulaciones = 0;
                        while($row = $result->fetch_assoc()) {
                            $total_postulaciones += $row['total_postulaciones'];
                        }
                        echo $total_postulaciones;
                        ?>
                    </h3>
                    <p>Total Postulaciones</p>
                </div>
            </div>
        </div>

        <!-- Controles -->
        <div class="controles">
            <div class="controles-grid">
                <div class="control-grupo">
                    <label class="control-label">Buscar alumno</label>
                    <input type="text" id="buscar-alumno" class="control-input" placeholder="Buscar por nombre o email...">
                </div>
            </div>
        </div>

        <!-- Tabla -->
        <div class="tabla-contenedor">
            <?php if($result->num_rows > 0): ?>
                <table class="tabla-alumnos" id="tablaAlumnos">
                    <thead>
                        <tr>
                            <th>ALUMNO</th>
                            <th>CV</th>
                            <th style="text-align: right;">ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $result->data_seek(0);
                        while($alumno = $result->fetch_assoc()):
                        ?>
                            <tr class="alumno-row" 
                                data-nombre="<?php echo htmlspecialchars(strtolower($alumno['nombre'] . ' ' . $alumno['apellido'])); ?>"
                                data-email="<?php echo htmlspecialchars(strtolower($alumno['email'])); ?>"
                                data-perfil-id="<?php echo $alumno['perfil_id']; ?>">
                                <td>
                                    <div class="alumno-nombre">
                                        <?php echo htmlspecialchars(($alumno['nombre'] ?? 'Sin nombre') . ' ' . ($alumno['apellido'] ?? '')); ?>
                                    </div>
                                    <div class="alumno-email">
                                        <?php echo htmlspecialchars($alumno['email'] ?? $alumno['email_registro']); ?>
                                    </div>
                                </td>
                                <td>
                                    <a href="cv_y_fotos/<?php echo htmlspecialchars($alumno['cv']); ?>" target="_blank" style="color: #2563eb; text-decoration: none;">
                                        <i class="fas fa-file-pdf"></i> Ver CV
                                    </a>
                                </td>
                                <td style="text-align: right;">
                                    <div class="menu-tres-puntos">
                                        <button class="boton-tres-puntos">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <div class="menu-dropdown">
                                            <div class="menu-item ver-perfil" data-usuario-id="<?php echo $alumno['usuario_id']; ?>">
                                                <i class="fas fa-user"></i>
                                                <span>Ver Perfil</span>
                                            </div>
                                            <div class="menu-item enviar-cv" 
                                                 data-perfil-id="<?php echo $alumno['perfil_id']; ?>"
                                                 data-nombre="<?php echo htmlspecialchars(($alumno['nombre'] ?? '') . ' ' . ($alumno['apellido'] ?? '')); ?>">
                                                <i class="fas fa-paper-plane"></i>
                                                <span>Enviar CV a empresa</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="sin-datos">
                    <i class="fas fa-file-alt"></i>
                    <h3>No hay CV's disponibles</h3>
                    <p>Cuando los alumnos suban sus currículums, aparecerán aquí.</p>
                </div>
            <?php endif; ?>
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
                <input type="text" id="buscarEmpresa" class="buscar-empresa" placeholder="Buscar empresa por nombre...">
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
        $(document).ready(function() {
            let perfilIdSeleccionado = null;
            let vacantIdSeleccionado = null;
            let empresaSeleccionada = null;
            let nombreCandidato = '';

            // Abrir/cerrar menú de tres puntos
            $('.boton-tres-puntos').on('click', function(e) {
                e.stopPropagation();
                const menu = $(this).siblings('.menu-dropdown');
                $('.menu-dropdown').not(menu).removeClass('activo');
                menu.toggleClass('activo');
            });

            // Cerrar menú al hacer click fuera
            $(document).on('click', function(e) {
                if (!$(e.target).closest('.menu-tres-puntos').length) {
                    $('.menu-dropdown').removeClass('activo');
                }
            });

            // Click en "Ver Perfil"
            $('.ver-perfil').on('click', function() {
                const usuarioId = $(this).data('usuario-id');
                window.location.href = `perfil_alumno.php?usuario_id=${usuarioId}`;
            });

            // Click en "Enviar CV a empresa"
            $('.enviar-cv').on('click', function() {
                perfilIdSeleccionado = $(this).data('perfil-id');
                nombreCandidato = $(this).data('nombre');
                $('.menu-dropdown').removeClass('activo');
                abrirModal();
            });

            function abrirModal() {
                $('#modalEnviarCV').addClass('activo');
                cargarEmpresas();
            }

            window.cerrarModal = function() {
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
                    success: function(data) {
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
                    error: function() {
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
                empresas.forEach(function(empresa) {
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

                    empresa.vacantes.forEach(function(vacante) {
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
                $('.empresa-item').on('click', function() {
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
                $('.vacante-option').on('click', function(e) {
                    e.stopPropagation();
                    $('.vacante-option').removeClass('seleccionada');
                    $(this).addClass('seleccionada');
                    vacantIdSeleccionado = $(this).data('vacante-id');
                    empresaSeleccionada = $(this).closest('.vacantes-empresa').data('empresa-id');
                    $('#btnEnviarCV').prop('disabled', false);
                });
            }

            // Buscar empresas
            $('#buscarEmpresa').on('keyup', function() {
                const busqueda = $(this).val().toLowerCase();
                $('.empresa-item').each(function() {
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
            $('#btnEnviarCV').on('click', function() {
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
                    success: function(response) {
                        if (response.success) {
                            alert('CV enviado exitosamente como sugerencia de YoPracticando');
                            cerrarModal();
                        } else {
                            alert('Error: ' + (response.message || 'No se pudo enviar el CV'));
                            $('#btnEnviarCV').prop('disabled', false).text('Enviar CV');
                        }
                    },
                    error: function() {
                        alert('Error al enviar la solicitud');
                        $('#btnEnviarCV').prop('disabled', false).text('Enviar CV');
                    }
                });
            });

            // Filtrado en tiempo real
            function filtrarAlumnos() {
                const busqueda = $('#buscar-alumno').val().toLowerCase();

                $('.alumno-row').each(function() {
                    const nombre = $(this).data('nombre');
                    const email = $(this).data('email');
                    
                    let mostrar = true;

                    // Filtro de búsqueda
                    if(busqueda && !nombre.includes(busqueda) && !email.includes(busqueda)) {
                        mostrar = false;
                    }

                    $(this).toggle(mostrar);
                });
            }

            $('#buscar-alumno').on('keyup', filtrarAlumnos);
        });
    </script>
</body>
</html>
<?php
$conexion->close();
?>