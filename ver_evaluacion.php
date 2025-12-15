<?php
session_start();

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login_y_registro.php");
    exit;
}

require_once 'functions.php';

// Verificar que se recibió el ID de la evaluación
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['error_message'] = "ID de evaluación no válido";
    header("Location: mis_evaluaciones.php");
    exit;
}

$evaluacion_id = (int)$_GET['id'];
$usuario_id = (int)$_SESSION['usuario_id'];
$conexion = conectarDB();

// Obtener el ID de la empresa
$query_empresa = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
$stmt_empresa->bind_param("i", $usuario_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
$empresa = $result_empresa->fetch_assoc();
$empresa_id = $empresa ? $empresa['id'] : 0;
$stmt_empresa->close();

// Obtener datos de la evaluación
$query_evaluacion = "
    SELECT 
        e.*,
        v.titulo as vacante_titulo,
        COUNT(DISTINCT pe.id) as total_preguntas,
        COUNT(DISTINCT re.id) as total_completadas
    FROM evaluaciones e
    LEFT JOIN vacantes v ON e.vacante_id = v.id
    LEFT JOIN preguntas_evaluacion pe ON e.id = pe.evaluacion_id
    LEFT JOIN resultados_evaluaciones re ON e.id = re.evaluacion_id
    WHERE e.id = ? AND (e.empresa_id = ? OR e.empresa_id = 1)
    GROUP BY e.id
";

$stmt_eval = $conexion->prepare($query_evaluacion);
$stmt_eval->bind_param("ii", $evaluacion_id, $empresa_id);
$stmt_eval->execute();
$result_eval = $stmt_eval->get_result();

if ($result_eval->num_rows === 0) {
    $_SESSION['error_message'] = "Evaluación no encontrada";
    header("Location: mis_evaluaciones.php");
    exit;
}

$evaluacion = $result_eval->fetch_assoc();
$stmt_eval->close();

// Obtener preguntas de la evaluación
$preguntas = [];
$query_preguntas = "
    SELECT 
        pe.*
    FROM preguntas_evaluacion pe
    WHERE pe.evaluacion_id = ?
    ORDER BY pe.orden ASC
";

$stmt_preguntas = $conexion->prepare($query_preguntas);
$stmt_preguntas->bind_param("i", $evaluacion_id);
$stmt_preguntas->execute();
$result_preguntas = $stmt_preguntas->get_result();

while ($row = $result_preguntas->fetch_assoc()) {
    // Si es pregunta de opción múltiple, obtener las opciones
    if ($row['tipo'] === 'multiple') {
        $query_opciones = "
            SELECT * FROM opciones_respuesta 
            WHERE pregunta_id = ? 
            ORDER BY orden ASC
        ";
        $stmt_opciones = $conexion->prepare($query_opciones);
        $stmt_opciones->bind_param("i", $row['id']);
        $stmt_opciones->execute();
        $result_opciones = $stmt_opciones->get_result();
        
        $row['opciones'] = [];
        while ($opcion = $result_opciones->fetch_assoc()) {
            $row['opciones'][] = $opcion;
        }
        $stmt_opciones->close();
    }
    
    $preguntas[] = $row;
}
$stmt_preguntas->close();

$conexion->close();

// Mapeo de tipos de evaluación
$tipos_evaluacion_map = [
    'confianza' => 'Evaluación de Confianza',
    'psicometrico' => 'Evaluación Psicométrica',
    'personalizado' => 'Evaluación Personalizada'
];

// Función para formatear fechas
function formatearFechaEspanol($fecha) {
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Fecha no disponible';
    }
    
    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Fecha no disponible';
    }
    
    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ver Evaluación - <?php echo htmlspecialchars($evaluacion['titulo']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="./Logooo Yp.png" type="image/png">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include './userbar.php'; ?>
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

        .sidebar:hover + .contenedor-principal {
            left: 250px;
        }

        .contenido {
            max-width: 1200px;
            margin: 0 auto;
        }

        /* Header */
        .header-evaluacion {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 20px rgba(37, 99, 235, 0.3);
            color: white;
        }

        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }

        .btn-volver {
            background-color: rgba(255, 255, 255, 0.2);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            font-size: 0.9rem;
        }

        .btn-volver:hover {
            background-color: rgba(255, 255, 255, 0.3);
            transform: translateX(-5px);
        }

        .titulo-evaluacion {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .tipo-badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            background-color: rgba(255, 255, 255, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .header-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .stat-item {
            text-align: center;
            padding: 15px;
            background-color: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .stat-numero {
            font-size: 2rem;
            font-weight: 700;
            display: block;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 0.85rem;
            opacity: 0.9;
        }

        /* Cards */
        .card {
            background-color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .card-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #1e40af;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-title i {
            color: #2563eb;
        }

        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .info-item {
            padding: 15px;
            background-color: #f8fafc;
            border-radius: 10px;
            border-left: 4px solid #2563eb;
        }

        .info-label {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .info-value {
            font-size: 1rem;
            color: #1e293b;
            font-weight: 600;
        }

        /* Estado Badge */
        .estado-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .estado-activa {
            background-color: #d1fae5;
            color: #065f46;
        }

        .estado-inactiva {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .estado-borrador {
            background-color: #e0e7ff;
            color: #3730a3;
        }

        /* Preguntas */
        .preguntas-lista {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .pregunta-card {
            background-color: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e0e7ff;
            transition: all 0.3s;
        }

        .pregunta-card:hover {
            box-shadow: 0 5px 15px rgba(37, 99, 235, 0.1);
            border-color: #2563eb;
        }

        .pregunta-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .pregunta-numero {
            background-color: #2563eb;
            color: white;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .pregunta-tipo {
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            background-color: #dbeafe;
            color: #1e40af;
        }

        .pregunta-texto {
            font-size: 1.05rem;
            color: #1e293b;
            font-weight: 500;
            margin-bottom: 15px;
            line-height: 1.6;
        }

        .opciones-lista {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .opcion-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            background-color: white;
            border-radius: 8px;
            border: 1.5px solid #e0e7ff;
            transition: all 0.3s;
        }

        .opcion-item:hover {
            border-color: #2563eb;
        }

        .opcion-item.correcta {
            background-color: #d1fae5;
            border-color: #10b981;
        }

        .opcion-letra {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background-color: #e0e7ff;
            color: #3730a3;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.9rem;
            flex-shrink: 0;
        }

        .opcion-item.correcta .opcion-letra {
            background-color: #10b981;
            color: white;
        }

        .opcion-texto {
            flex: 1;
            color: #334155;
            font-size: 0.95rem;
        }

        .opcion-item.correcta .opcion-texto {
            font-weight: 600;
            color: #065f46;
        }

        .icono-correcta {
            color: #10b981;
            font-size: 1.2rem;
        }

        /* Respuesta abierta */
        .respuesta-abierta-info {
            padding: 15px;
            background-color: #eff6ff;
            border-radius: 8px;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.9rem;
        }

        /* Acciones */
        .acciones-container {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
        }

        .btn-accion {
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: none;
        }

        .btn-editar {
            background-color: #2563eb;
            color: white;
        }

        .btn-editar:hover {
            background-color: #1d4ed8;
            transform: translateY(-2px);
        }

        .btn-duplicar {
            background-color: #8b5cf6;
            color: white;
        }

        .btn-duplicar:hover {
            background-color: #7c3aed;
            transform: translateY(-2px);
        }

        .btn-eliminar {
            background-color: #dc2626;
            color: white;
        }

        .btn-eliminar:hover {
            background-color: #b91c1c;
            transform: translateY(-2px);
        }

        /* Mensaje vacío */
        .mensaje-vacio {
            text-align: center;
            padding: 60px 20px;
            color: #94a3b8;
        }

        .mensaje-vacio i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .mensaje-vacio h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0;
                padding: 15px;
            }

            .header-evaluacion {
                padding: 20px;
            }

            .titulo-evaluacion {
                font-size: 1.5rem;
            }

            .header-stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .acciones-container {
                flex-direction: column;
            }

            .btn-accion {
                width: 100%;
                justify-content: center;
            }

            .pregunta-header {
                flex-direction: column;
                gap: 10px;
            }
        }

        /* Animaciones */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .card, .pregunta-card {
            animation: fadeIn 0.5s ease-out;
        }

        /* Tooltip */
        .tooltip {
            position: relative;
            display: inline-block;
        }

        .tooltip .tooltiptext {
            visibility: hidden;
            width: 200px;
            background-color: #1e293b;
            color: white;
            text-align: center;
            border-radius: 6px;
            padding: 8px;
            position: absolute;
            z-index: 1;
            bottom: 125%;
            left: 50%;
            margin-left: -100px;
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 0.85rem;
        }

        .tooltip:hover .tooltiptext {
            visibility: visible;
            opacity: 1;
        }
    </style>
</head>
<body>
    <?php include './sidebar.php'; ?>

    <div class="contenedor-principal">
        <div class="contenido">
            <!-- Header de la evaluación -->
            <div class="header-evaluacion">
                <div class="header-top">
                    <div>
                        <a href="mis_evaluaciones.php" class="btn-volver">
                            <i class="fas fa-arrow-left"></i>
                            Volver a Mis Evaluaciones
                        </a>
                    </div>
                </div>

                <h1 class="titulo-evaluacion"><?php echo htmlspecialchars($evaluacion['titulo']); ?></h1>
                
                <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
                    <span class="tipo-badge">
                        <i class="fas <?php 
                            echo $evaluacion['tipo_evaluacion'] === 'confianza' ? 'fa-shield-alt' : 
                                ($evaluacion['tipo_evaluacion'] === 'psicometrico' ? 'fa-brain' : 'fa-edit'); 
                        ?>"></i>
                        <?php echo htmlspecialchars($tipos_evaluacion_map[$evaluacion['tipo_evaluacion']] ?? $evaluacion['tipo_evaluacion']); ?>
                    </span>
                    
                    <span class="estado-badge estado-<?php echo $evaluacion['estado']; ?>">
                        <?php echo ucfirst($evaluacion['estado']); ?>
                    </span>
                </div>

                <div class="header-stats">
                    <div class="stat-item">
                        <span class="stat-numero"><?php echo $evaluacion['total_preguntas']; ?></span>
                        <span class="stat-label">Preguntas</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-numero"><?php echo $evaluacion['total_completadas']; ?></span>
                        <span class="stat-label">Completadas</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-numero"><?php echo $evaluacion['duracion_minutos'] ?: '∞'; ?></span>
                        <span class="stat-label">Minutos</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-numero"><?php echo formatearFechaEspanol($evaluacion['fecha_creacion']); ?></span>
                        <span class="stat-label">Fecha de creación</span>
                    </div>
                </div>
            </div>

            <!-- Información general -->
            <div class="card">
                <h2 class="card-title">
                    <i class="fas fa-info-circle"></i>
                    Información General
                </h2>
                
                <div class="info-grid">
                    <?php if (!empty($evaluacion['descripcion'])): ?>
                    <div class="info-item" style="grid-column: 1 / -1;">
                        <div class="info-label">Descripción</div>
                        <div class="info-value"><?php echo nl2br(htmlspecialchars($evaluacion['descripcion'])); ?></div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($evaluacion['vacante_titulo'])): ?>
                    <div class="info-item">
                        <div class="info-label">Asociada a vacante</div>
                        <div class="info-value">
                            <i class="fas fa-briefcase" style="color: #2563eb;"></i>
                            <?php echo htmlspecialchars($evaluacion['vacante_titulo']); ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="info-item">
                        <div class="info-label">Tipo de preguntas</div>
                        <div class="info-value">
                            <?php 
                            echo $evaluacion['tipo_preguntas'] === 'multiple' ? 'Opción múltiple' : 
                                ($evaluacion['tipo_preguntas'] === 'abiertas' ? 'Preguntas abiertas' : 'Mixtas'); 
                            ?>
                        </div>
                    </div>

                    <?php if ($evaluacion['empresa_id'] == 1): ?>
                    <div class="info-item">
                        <div class="info-label">Plantilla</div>
                        <div class="info-value">
                            <i class="fas fa-star" style="color: #f59e0b;"></i>
                            Plantilla predefinida
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Preguntas -->
            <div class="card">
                <h2 class="card-title">
                    <i class="fas fa-list-ol"></i>
                    Preguntas de la Evaluación
                </h2>

                <?php if (count($preguntas) > 0): ?>
                    <div class="preguntas-lista">
                        <?php foreach ($preguntas as $index => $pregunta): ?>
                            <div class="pregunta-card">
                                <div class="pregunta-header">
                                    <div style="display: flex; align-items: center; gap: 15px;">
                                        <span class="pregunta-numero"><?php echo $index + 1; ?></span>
                                        <span class="pregunta-tipo">
                                            <?php echo $pregunta['tipo'] === 'multiple' ? 'Opción múltiple' : 'Pregunta abierta'; ?>
                                        </span>
                                    </div>
                                    <?php if ($pregunta['puntos']): ?>
                                    <div class="tooltip">
                                        <span style="color: #2563eb; font-weight: 600;">
                                            <i class="fas fa-star"></i> <?php echo $pregunta['puntos']; ?> pts
                                        </span>
                                        <span class="tooltiptext">Puntos asignados a esta pregunta</span>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <div class="pregunta-texto">
                                    <?php echo htmlspecialchars($pregunta['pregunta']); ?>
                                </div>

                                <?php if ($pregunta['tipo'] === 'multiple' && !empty($pregunta['opciones'])): ?>
                                    <div class="opciones-lista">
                                        <?php 
                                        $letras = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
                                        foreach ($pregunta['opciones'] as $idx => $opcion): 
                                        ?>
                                            <div class="opcion-item <?php echo $opcion['es_correcta'] ? 'correcta' : ''; ?>">
                                                <span class="opcion-letra"><?php echo $letras[$idx]; ?></span>
                                                <span class="opcion-texto"><?php echo htmlspecialchars($opcion['opcion']); ?></span>
                                                <?php if ($evaluacion['tipo_evaluacion'] === 'confianza' && isset($opcion['valor_puntuacion'])): ?>
                                                    <span style="background-color: #e0e7ff; color: #3730a3; padding: 4px 10px; border-radius: 15px; font-size: 0.85rem; font-weight: 600; margin-left: auto;">
                                                        Valor: <?php echo (int)$opcion['valor_puntuacion']; ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($opcion['es_correcta']): ?>
                                                    <i class="fas fa-check-circle icono-correcta"></i>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="respuesta-abierta-info">
                                        <i class="fas fa-pen"></i>
                                        <span>El candidato responderá esta pregunta de forma abierta</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="mensaje-vacio">
                        <i class="fas fa-question-circle"></i>
                        <h3>No hay preguntas en esta evaluación</h3>
                        <p>Esta evaluación aún no tiene preguntas configuradas</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Acciones -->
            <div class="acciones-container">
                <a href="editar_evaluacion.php?id=<?php echo $evaluacion['id']; ?>" class="btn-accion btn-editar">
                    <i class="fas fa-edit"></i>
                    Editar Evaluación
                </a>
                <button onclick="eliminarEvaluacion(<?php echo $evaluacion['id']; ?>)" class="btn-accion btn-eliminar">
                    <i class="fas fa-trash"></i>
                    Eliminar
                </button>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            // Sidebar behavior
            const isMobile = window.innerWidth <= 768;
            const isPinned = localStorage.getItem('sidebarPinned') === 'true';
            
            if (isPinned && !isMobile) {
                $('.contenedor-principal').css('left', '250px');
            }

            $('.sidebar').hover(
                function() {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function() {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );
        });

        function duplicarEvaluacion(id) {
            Swal.fire({
                title: '¿Duplicar evaluación?',
                text: 'Se creará una copia de esta evaluación',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, duplicar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#2563eb',
                cancelButtonColor: '#6b7280'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Aquí iría tu llamada AJAX para eliminar
                    $.ajax({
                        url: 'eliminar_evaluacion.php',
                        type: 'POST',
                        data: { id: id },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: '¡Eliminada!',
                                    text: 'La evaluación ha sido eliminada.',
                                    timer: 1500,
                                    showConfirmButton: false
                                }).then(() => {
                                    window.location.href = 'mis_evaluaciones.php';
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error',
                                    text: response.message || 'No se pudo eliminar la evaluación',
                                    confirmButtonColor: '#2563eb'
                                });
                            }
                        },
                        error: function() {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'Ocurrió un error al intentar eliminar la evaluación',
                                confirmButtonColor: '#2563eb'
                            });
                        }
                    });
                }
            });
        }

        // Animaciones al hacer scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver(function(entries) {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, observerOptions);

        document.querySelectorAll('.pregunta-card').forEach(card => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(20px)';
            card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
            observer.observe(card);
        });
    </script>
</body>
</html>