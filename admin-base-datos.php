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

// Obtener todos los alumnos con su información de perfil
// CORRECCIONES: 
// - Reemplazado `ru.estado` por `ru.verificado`
// - Reemplazado `pi.universidad_id` por `pi.universidad`
$query = "SELECT ru.id as usuario_id, ru.email as email_registro, ru.fecha_registro, ru.verificado,
                 pi.nombre, pi.apellido, pi.email, pi.telefono, pi.codigo_pais, pi.idiomas,
                 pi.universidad, pi.carrera, pi.descripcion, pi.cv, pi.foto,
                 (SELECT GROUP_CONCAT(habilidad SEPARATOR ', ') FROM habilidades WHERE perfil_id = pi.id) as habilidades,
                 (SELECT GROUP_CONCAT(habilidad SEPARATOR ', ') FROM habilidades_tecnicas WHERE perfil_id = pi.id) as habilidades_tecnicas,
                 (SELECT COUNT(*) FROM postulaciones WHERE perfil_id = pi.id) as total_postulaciones
          FROM registro_usuarios ru
          LEFT JOIN perfil_infob pi ON ru.id = pi.usuario_id
          WHERE ru.tipo_usuario = 'alumno'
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
    <title>Base de Datos - Alumnos | Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Librerías para exportar -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.31/jspdf.plugin.autotable.min.js"></script>
    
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
            margin-bottom: 1rem;
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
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
            grid-template-columns: 2fr 1fr 1fr auto;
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

        .control-input, .control-select {
            padding: 10px 15px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            font-size: 0.95rem;
            outline: none;
            transition: all 0.3s ease;
        }

        .control-input:focus, .control-select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .botones-exportar {
            display: flex;
            gap: 10px;
        }

        .btn-exportar {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-excel {
            background: #10b981;
            color: white;
        }

        .btn-excel:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .btn-pdf {
            background: #ef4444;
            color: white;
        }

        .btn-pdf:hover {
            background: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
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
            min-width: 1200px;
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

        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .badge-verificado {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-no-verificado {
            background: #fee2e2;
            color: #991b1b;
        }

        .acciones {
            display: flex;
            gap: 8px;
        }

        .btn-accion {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.85rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-ver {
            background: #dbeafe;
            color: #1e40af;
        }

        .btn-ver:hover {
            background: #bfdbfe;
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

        @media (max-width: 1024px) {
            .controles-grid {
                grid-template-columns: 1fr;
            }

            .botones-exportar {
                justify-content: stretch;
            }

            .btn-exportar {
                flex: 1;
                justify-content: center;
            }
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
        }

        .texto-truncado {
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .tooltip {
            position: relative;
            cursor: help;
        }

        .tooltip:hover::after {
            content: attr(data-tooltip);
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            padding: 8px 12px;
            background: #1f2937;
            color: white;
            border-radius: 6px;
            font-size: 0.75rem;
            white-space: nowrap;
            z-index: 1000;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <?php include './sidebar-admin.php'; ?>

    <div class="contenedor-principal">
        <div class="header">
            <div class="header-top">
                <h1 class="titulo">Base de Datos - Alumnos</h1>
            </div>
        </div>

        <!-- Estadísticas -->
        <div class="estadisticas">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $result->num_rows; ?></h3>
                    <p>Total Alumnos</p>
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
                    <p>Alumnos Verificados</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon purple">
                    <i class="fas fa-file-alt"></i>
                </div>
                <div class="stat-info">
                    <h3>
                        <?php
                        $result->data_seek(0);
                        $con_cv = 0;
                        while($row = $result->fetch_assoc()) {
                            if(!empty($row['cv'])) $con_cv++;
                        }
                        echo $con_cv;
                        ?>
                    </h3>
                    <p>Con CV Cargado</p>
                </div>
            </div>
        </div>

        <!-- Controles -->
        <div class="controles">
            <div class="controles-grid">
                <div class="control-grupo">
                    <label class="control-label">Buscar alumno</label>
                    <input type="text" id="buscar-alumno" class="control-input" placeholder="Buscar por nombre, email, universidad...">
                </div>
                <div class="control-grupo">
                    <label class="control-label">Filtrar por verificación</label>
                    <select id="verificado-filtro" class="control-select">
                        <option value="todos">Todos</option>
                        <option value="1">Verificados</option>
                        <option value="0">No verificados</option>
                    </select>
                </div>
                <div class="control-grupo">
                    <label class="control-label">Filtrar por universidad</label>
                    <select id="universidad-filtro" class="control-select">
                        <option value="todos">Todas</option>
                        <?php foreach($universidades as $id => $nombre): ?>
                            <option value="<?php echo htmlspecialchars($id); ?>"><?php echo htmlspecialchars($nombre); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="botones-exportar">
                    <button class="btn-exportar btn-excel" onclick="exportarExcel()">
                        <i class="fas fa-file-excel"></i>
                        Excel
                    </button>
                    <button class="btn-exportar btn-pdf" onclick="exportarPDF()">
                        <i class="fas fa-file-pdf"></i>
                        PDF
                    </button>
                </div>
            </div>
        </div>

        <!-- Tabla -->
        <div class="tabla-contenedor">
            <?php if($result->num_rows > 0): ?>
                <table class="tabla-alumnos" id="tablaAlumnos">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>ALUMNO</th>
                            <th>TELÉFONO</th>
                            <th>UNIVERSIDAD</th>
                            <th>CARRERA</th>
                            <th>IDIOMAS</th>
                            <th>HABILIDADES</th>
                            <th>POSTULACIONES</th>
                            <th>CV</th>
                            <th>FOTO</th>
                            <th>VERIFICADO</th>
                            <th>REGISTRO</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $result->data_seek(0);
                        while($alumno = $result->fetch_assoc()):
                            $universidad_nombre = isset($universidades[$alumno['universidad']]) ? 
                                                 $universidades[$alumno['universidad']] : 
                                                 ($alumno['universidad'] ?? 'No especificada');
                        ?>
                            <tr class="alumno-row" 
                                data-nombre="<?php echo htmlspecialchars(strtolower($alumno['nombre'] . ' ' . $alumno['apellido'])); ?>"
                                data-email="<?php echo htmlspecialchars(strtolower($alumno['email'])); ?>"
                                data-universidad="<?php echo htmlspecialchars($alumno['universidad']); ?>"
                                data-verificado="<?php echo htmlspecialchars($alumno['verificado']); ?>">
                                <td><?php echo $alumno['usuario_id']; ?></td>
                                <td>
                                    <div class="alumno-nombre">
                                        <?php echo htmlspecialchars(($alumno['nombre'] ?? 'Sin nombre') . ' ' . ($alumno['apellido'] ?? '')); ?>
                                    </div>
                                    <div class="alumno-email">
                                        <?php echo htmlspecialchars($alumno['email'] ?? $alumno['email_registro']); ?>
                                    </div>
                                </td>
                                <td>
                                    <?php 
                                    if(!empty($alumno['telefono'])) {
                                        echo htmlspecialchars(($alumno['codigo_pais'] ?? '') . ' ' . $alumno['telefono']);
                                    } else {
                                        echo '<span style="color: #9ca3af;">No disponible</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <div class="texto-truncado tooltip" data-tooltip="<?php echo htmlspecialchars($universidad_nombre); ?>">
                                        <?php echo htmlspecialchars($universidad_nombre); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="texto-truncado tooltip" data-tooltip="<?php echo htmlspecialchars($alumno['carrera'] ?? 'No especificada'); ?>">
                                        <?php echo htmlspecialchars($alumno['carrera'] ?? 'No especificada'); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="texto-truncado tooltip" data-tooltip="<?php echo htmlspecialchars($alumno['idiomas'] ?? 'No especificados'); ?>">
                                        <?php echo htmlspecialchars($alumno['idiomas'] ?? 'No especificados'); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="texto-truncado tooltip" data-tooltip="<?php echo htmlspecialchars($alumno['habilidades'] ?? 'No especificadas'); ?>">
                                        <?php echo htmlspecialchars($alumno['habilidades'] ?? 'No especificadas'); ?>
                                    </div>
                                </td>
                                <td style="text-align: center;">
                                    <?php echo $alumno['total_postulaciones']; ?>
                                </td>
                                <td>
                                    <?php if(!empty($alumno['cv'])): ?>
                                        <a href="cv_y_fotos/<?php echo htmlspecialchars($alumno['cv']); ?>" target="_blank" class="btn-accion btn-ver">
                                            <i class="fas fa-file-pdf"></i> Ver
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #9ca3af;">No</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($alumno['foto'])): ?>
                                        <a href="cv_y_fotos/<?php echo htmlspecialchars($alumno['foto']); ?>" target="_blank" class="btn-accion btn-ver">
                                            <i class="fas fa-image"></i> Ver
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #9ca3af;">No</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?php echo $alumno['verificado'] == 1 ? 'badge-verificado' : 'badge-no-verificado'; ?>">
                                        <?php echo $alumno['verificado'] == 1 ? 'Verificado' : 'No verificado'; ?>
                                    </span>
                                </td>
                                <td><?php echo formatearFechaEspanol($alumno['fecha_registro']); ?></td>
                                <td>
                                    <div class="acciones">
                                        <a href="perfil_alumno.php?usuario_id=<?php echo $alumno['usuario_id']; ?>" class="btn-accion btn-ver">
                                            <i class="fas fa-eye"></i> Ver
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="sin-datos">
                    <i class="fas fa-users-slash"></i>
                    <h3>No hay alumnos registrados</h3>
                    <p>Cuando los alumnos se registren, aparecerán aquí.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Filtrado en tiempo real
            function filtrarAlumnos() {
                const busqueda = $('#buscar-alumno').val().toLowerCase();
                const verificadoFiltro = $('#verificado-filtro').val();
                const universidadFiltro = $('#universidad-filtro').val();

                $('.alumno-row').each(function() {
                    const nombre = $(this).data('nombre');
                    const email = $(this).data('email');
                    const universidad = $(this).data('universidad');
                    const verificado = $(this).data('verificado').toString();
                    
                    let mostrar = true;

                    // Filtro de búsqueda
                    if(busqueda && !nombre.includes(busqueda) && !email.includes(busqueda)) {
                        mostrar = false;
                    }

                    // Filtro de verificación
                    if(verificadoFiltro !== 'todos' && verificado !== verificadoFiltro) {
                        mostrar = false;
                    }

                    // Filtro de universidad
                    if(universidadFiltro !== 'todos' && universidad !== universidadFiltro) {
                        mostrar = false;
                    }

                    $(this).toggle(mostrar);
                });
            }

            $('#buscar-alumno').on('keyup', filtrarAlumnos);
            $('#verificado-filtro').on('change', filtrarAlumnos);
            $('#universidad-filtro').on('change', filtrarAlumnos);
        });

        function exportarExcel() {
            const tabla = document.getElementById('tablaAlumnos');
            const filas = Array.from(tabla.querySelectorAll('tbody tr:not([style*="display: none"])'));
            
            const datos = [
                ['ID', 'Nombre', 'Email', 'Teléfono', 'Universidad', 'Carrera', 'Idiomas', 'Habilidades', 'Postulaciones', 'CV', 'Foto', 'Verificado', 'Fecha Registro']
            ];

            filas.forEach(fila => {
                const celdas = fila.querySelectorAll('td');
                const verificadoBadge = celdas[10].textContent.trim();
                datos.push([
                    celdas[0].textContent.trim(),
                    celdas[1].querySelector('.alumno-nombre').textContent.trim(),
                    celdas[1].querySelector('.alumno-email').textContent.trim(),
                    celdas[2].textContent.trim(),
                    celdas[3].textContent.trim(),
                    celdas[4].textContent.trim(),
                    celdas[5].textContent.trim(),
                    celdas[6].textContent.trim(),
                    celdas[7].textContent.trim(),
                    celdas[8].textContent.includes('Ver') ? 'Sí' : 'No',
                    celdas[9].textContent.includes('Ver') ? 'Sí' : 'No',
                    verificadoBadge,
                    celdas[11].textContent.trim()
                ]);
            });

            const ws = XLSX.utils.aoa_to_sheet(datos);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Alumnos');
            
            const fecha = new Date().toISOString().split('T')[0];
            XLSX.writeFile(wb, `alumnos_${fecha}.xlsx`);
        }

        function exportarPDF() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF('l', 'mm', 'a4');
            
            const tabla = document.getElementById('tablaAlumnos');
            const filas = Array.from(tabla.querySelectorAll('tbody tr:not([style*="display: none"])'));
            
            const datos = filas.map(fila => {
                const celdas = fila.querySelectorAll('td');
                return [
                    celdas[0].textContent.trim(),
                    celdas[1].querySelector('.alumno-nombre').textContent.trim().substring(0, 25),
                    celdas[2].textContent.trim(),
                    celdas[3].textContent.trim().substring(0, 20),
                    celdas[4].textContent.trim().substring(0, 20),
                    celdas[7].textContent.trim(),
                    celdas[8].textContent.includes('Ver') ? 'Sí' : 'No',
                    celdas[10].textContent.trim().substring(0, 12)
                ];
            });

            doc.setFontSize(18);
            doc.text('Base de Datos - Alumnos', 14, 15);
            
            doc.setFontSize(10);
            doc.text(`Generado: ${new Date().toLocaleDateString('es-MX')}`, 14, 22);

            doc.autoTable({
                startY: 28,
                head: [['ID', 'Nombre', 'Teléfono', 'Universidad', 'Carrera', 'Post.', 'CV', 'Verificado']],
                body: datos,
                styles: { fontSize: 8, cellPadding: 2 },
                headStyles: { fillColor: [37, 99, 235] },
                columnStyles: {
                    0: { cellWidth: 15 },
                    1: { cellWidth: 45 },
                    2: { cellWidth: 30 },
                    3: { cellWidth: 45 },
                    4: { cellWidth: 45 },
                    5: { cellWidth: 15 },
                    6: { cellWidth: 15 },
                    7: { cellWidth: 25 }
                }
            });

            const fecha = new Date().toISOString().split('T')[0];
            doc.save(`alumnos_${fecha}.pdf`);
        }
    </script>
</body>
</html>
<?php
$conexion->close();
?>