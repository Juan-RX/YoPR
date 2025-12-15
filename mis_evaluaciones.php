<?php
session_start();

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login_y_registro.php");
    exit;
}

require_once 'functions.php';

// Función para formatear fechas en español
function formatearFechaEspanol($fecha)
{
    error_log("Fecha recibida para formatear: " . print_r($fecha, true));

    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        error_log("Fecha inválida detectada: " . $fecha);
        return 'Fecha no disponible';
    }

    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        error_log("No se pudo crear el objeto DateTime para la fecha: " . $fecha);
        return 'Fecha no disponible';
    }

    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    $fecha_formateada = $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
    error_log("Fecha formateada: " . $fecha_formateada);
    return $fecha_formateada;
}

// Obtener mensajes de éxito o error de la sesión
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : null;
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Conectar a la base de datos y obtener evaluaciones reales
$usuario_id = (int)$_SESSION['usuario_id'];
$conexion = conectarDB();

// Obtener el plan actual del usuario desde membresias
$user_plan = 'basico';
$query_plan = "SELECT plan FROM membresias WHERE user_id = ? AND status = 'active' ORDER BY current_period_end DESC LIMIT 1";
$stmt_plan = $conexion->prepare($query_plan);
$stmt_plan->bind_param("i", $usuario_id);
$stmt_plan->execute();
$resultado_plan = $stmt_plan->get_result();

if ($resultado_plan->num_rows > 0) {
    $datos_plan = $resultado_plan->fetch_assoc();
    $user_plan = $datos_plan['plan'] ?? 'basico';
} else {
    // Si no hay plan activo, verificar si hay un plan en empresas como fallback
    $query_fallback = "SELECT plan FROM empresas WHERE usuario_id = ?";
    $stmt_fallback = $conexion->prepare($query_fallback);
    $stmt_fallback->bind_param("i", $usuario_id);
    $stmt_fallback->execute();
    $resultado_fallback = $stmt_fallback->get_result();
    
    if ($resultado_fallback->num_rows > 0) {
        $datos_fallback = $resultado_fallback->fetch_assoc();
        $user_plan = $datos_fallback['plan'] ?? 'gratis';
    }
    $stmt_fallback->close();
}
$stmt_plan->close();

// Definir beneficios por plan
$all_benefits = [
    'basico' => [
        'plan_name' => 'Plan Básico',
        'plan_color' => '#9333ea',
        'benefits' => [
            'Acceso a 50 ofertas laborales',
            'Perfil de empresa estándar',
            'Alertas básicas de candidatos',
            'Soporte básico vía email',
            'Publicación de hasta 10 vacantes'
        ]
    ],
    'profesional' => [
        'plan_name' => 'Plan Profesional',
        'plan_color' => '#2563eb',
        'benefits' => [
            'Acceso a más de 100 ofertas laborales premium',
            'Perfil de empresa destacado en búsquedas',
            'Alertas instantáneas de nuevos candidatos',
            'Estadísticas detalladas de tus vacantes',
            'Soporte prioritario vía email',
            'Filtros avanzados para candidatos',
            'Publicación ilimitada de vacantes',
            'Dashboard con analytics en tiempo real'
        ]
    ],
    'empresarial' => [
        'plan_name' => 'Plan Corporativo',
        'plan_color' => '#1d4ed8',
        'benefits' => [
            'Acceso ilimitado a toda la base de candidatos',
            'Herramientas de reclutamiento avanzadas',
            'Gestión completa de candidatos con CRM',
            'Analytics y reportes detallados',
            'Soporte prioritario 24/7',
            'API de integración con sistemas HR',
            'Experiencia de marca personalizada',
            'Múltiples usuarios para tu equipo',
            'Exportación de datos en múltiples formatos',
            'Consultoría especializada en reclutamiento'
        ]
    ]
];

$plan_benefits = $all_benefits[$user_plan] ?? $all_benefits['basico'] ?? [];
if (!isset($plan_benefits['benefits'])) {
    $plan_benefits['benefits'] = [];
}

// Obtener el ID de la empresa
$query_empresa = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
$stmt_empresa->bind_param("i", $usuario_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
$empresa = $result_empresa->fetch_assoc();
$empresa_id = $empresa ? $empresa['id'] : 0;
$stmt_empresa->close();

// Obtener evaluaciones de la empresa
$evaluaciones = [];
$query_evaluaciones = "
    SELECT 
        e.id,
        e.titulo,
        e.descripcion,
        e.tipo_evaluacion,
        e.tipo_preguntas,
        e.estado,
        e.fecha_creacion,
        e.duracion_minutos,
        e.vacante_id,
        v.titulo as vacante_titulo,
        COUNT(DISTINCT pe.id) as total_preguntas,
        COUNT(DISTINCT re.id) as total_completadas
    FROM evaluaciones e
    LEFT JOIN vacantes v ON e.vacante_id = v.id
    LEFT JOIN preguntas_evaluacion pe ON e.id = pe.evaluacion_id
    LEFT JOIN resultados_evaluaciones re ON e.id = re.evaluacion_id
    WHERE e.empresa_id = ? OR (e.empresa_id = 1 AND e.tipo_evaluacion IN ('confianza', 'psicometrico'))
    GROUP BY e.id
    ORDER BY e.fecha_creacion DESC
";

$stmt_evaluaciones = $conexion->prepare($query_evaluaciones);
$stmt_evaluaciones->bind_param("i", $empresa_id);
$stmt_evaluaciones->execute();
$result_evaluaciones = $stmt_evaluaciones->get_result();

while ($row = $result_evaluaciones->fetch_assoc()) {
    $evaluaciones[] = $row;
}
$stmt_evaluaciones->close();

// Calcular estadísticas
$total_evaluaciones = count($evaluaciones);
$evaluaciones_activas = 0;
$evaluaciones_pausadas = 0;
$evaluaciones_inactivas = 0;
$total_completadas = 0;

foreach ($evaluaciones as $eval) {
    if ($eval['estado'] === 'activa') $evaluaciones_activas++;
    if ($eval['estado'] === 'inactiva') $evaluaciones_inactivas++;
    if ($eval['estado'] === 'borrador') $evaluaciones_pausadas++;
    $total_completadas += $eval['total_completadas'];
}

$conexion->close();

// Mapeo de tipos de evaluación a nombres legibles
$tipos_evaluacion_map = [
    'confianza' => 'Confianza',
    'psicometrico' => 'Psicométrica',
    'personalizado' => 'Personalizada'
];

$datos_completos = true;
$puede_crear_evaluacion = true;
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Evaluaciones</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="icon" href="./Logooo Yp.png" type="image/png">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include './userbar.php'; ?>
    <style>
    /* === RESET & BASE === */
    * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
    body { background-color: #f0f5ff; }
    
    /* === LAYOUT PRINCIPAL === */
    .contenedor-principal {
        position: absolute;
        left: 70px;
        right: 0;
        min-height: 100vh;
        padding: 20px 30px; /* Más padding lateral */
        transition: left 0.3s ease-in-out;
    }
    .sidebar:hover + .contenedor-principal { left: 250px; }
    .contenido { max-width: 1100px; margin: 0 auto; }

    /* === HEADER DE SECCIÓN (El problema principal) === */
    .header-seccion {
        background-color: #ffffff;
        border-radius: 16px;
        padding: 24px;
        margin-bottom: 25px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
        display: flex;
        justify-content: space-between;
        align-items: flex-start; /* Mejor alineación cuando hay textos largos */
        gap: 20px;
        flex-wrap: wrap; /* Permite que baje si no cabe */
    }

    .header-content {
        flex: 1;
        min-width: 280px; /* Evita que se aplaste demasiado */
    }

    .titulo {
        color: #1e293b;
        font-weight: 700;
        font-size: 1.75rem;
        margin-bottom: 12px;
        line-height: 1.2;
    }

    /* === INFO DEL PLAN === */
    .plan-info {
        display: flex;
        align-items: center;
        flex-wrap: wrap; /* Clave para evitar desbordes */
        gap: 15px;
    }

    .plan-badge {
        padding: 6px 12px;
        border-radius: 8px; /* Un poco más cuadrado se ve más moderno */
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        display: inline-flex;
        align-items: center;
        white-space: nowrap;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .plan-features {
        display: flex;
        gap: 15px;
        font-size: 13px;
        color: #64748b;
        flex-wrap: wrap;
    }

    .plan-feature {
        display: flex;
        align-items: center;
        gap: 6px;
        background: #f8fafc; /* Fondo sutil para destacar cada beneficio */
        padding: 4px 10px;
        border-radius: 6px;
        border: 1px solid #e2e8f0;
    }

    .plan-feature i { color: #2563eb; font-size: 11px; }

    /* === BOTÓN PRINCIPAL === */
    .btn-accion {
        background-color: #2563eb;
        color: white;
        padding: 12px 24px;
        border-radius: 10px;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-weight: 600;
        font-size: 14px;
        transition: all 0.2s;
        border: none;
        cursor: pointer;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        white-space: nowrap;
        height: fit-content; /* Evita que se estire */
    }
    .btn-accion:hover {
        background-color: #1d4ed8;
        transform: translateY(-2px);
        box-shadow: 0 6px 15px rgba(37, 99, 235, 0.3);
    }

    /* === ESTADÍSTICAS === */
    .estadisticas-row {
        display: grid; /* Grid es mejor que flex aquí */
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
        margin-bottom: 25px;
    }

    .stat-card {
        background: white;
        border-radius: 16px;
        padding: 20px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
        border: 1px solid #f1f5f9;
    }
    .stat-numero { font-size: 2rem; font-weight: 700; color: #2563eb; margin-bottom: 4px; line-height: 1; }
    .stat-texto { font-size: 0.9rem; color: #64748b; font-weight: 500; }

    /* === TABLA Y LISTA === */
    .contenedor-evaluaciones {
        background-color: #ffffff;
        border-radius: 16px;
        padding: 25px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
    }

    .barra-herramientas {
        display: flex;
        justify-content: space-between;
        gap: 15px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }

    .busqueda-contenedor { position: relative; flex: 1; min-width: 250px; }
    .busqueda-contenedor i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #94a3b8; }
    .buscar-evaluacion {
        width: 100%;
        padding: 12px 12px 12px 40px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        font-size: 14px;
        outline: none;
        transition: border-color 0.2s;
    }
    .buscar-evaluacion:focus { border-color: #2563eb; }

    .filtros { display: flex; gap: 10px; flex-wrap: wrap; }
    .filtro-select {
        padding: 10px 30px 10px 15px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        font-size: 14px;
        background-color: #fff;
        cursor: pointer;
        color: #475569;
    }

    /* Tabla Desktop */
    .tabla-desktop { width: 100%; border-collapse: separate; border-spacing: 0; }
    .tabla-desktop th { 
        padding: 16px; text-align: left; font-weight: 600; color: #475569; font-size: 13px; 
        text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #f1f5f9;
    }
    .tabla-desktop td { padding: 16px; border-bottom: 1px solid #f1f5f9; font-size: 14px; color: #1e293b; }
    .tabla-desktop tbody tr:last-child td { border-bottom: none; }

    /* Badges de Estado */
    .estado-badge, .tipo-badge { padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; }
    .estado-activa { background-color: #dcfce7; color: #166534; }
    .estado-borrador { background-color: #fef9c3; color: #854d0e; }
    .estado-inactiva { background-color: #fee2e2; color: #991b1b; }
    .tipo-badge { background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }

    /* Botones de acción tabla */
    .acciones-celda { position: relative; text-align: right; }
    .btn-acciones { background: transparent; border: none; color: #94a3b8; cursor: pointer; padding: 8px; font-size: 16px; }
    .btn-acciones:hover { color: #2563eb; background: #eff6ff; border-radius: 50%; }
    .menu-acciones {
        position: absolute; right: 0; top: 100%; background: white;
        border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        border: 1px solid #f1f5f9; width: 160px; z-index: 10;
        opacity: 0; visibility: hidden; transform: translateY(-10px); transition: all 0.2s;
    }
    .menu-acciones.activo { opacity: 1; visibility: visible; transform: translateY(0); }
    .menu-acciones a { display: block; padding: 10px 15px; color: #475569; text-decoration: none; font-size: 13px; display: flex; align-items: center; gap: 10px; }
    .menu-acciones a:hover { background-color: #f8fafc; color: #2563eb; }

    /* Mensaje Vacío */
    .mensaje-vacio { padding: 80px 20px; text-align: center; color: #94a3b8; }
    .mensaje-vacio i { font-size: 48px; margin-bottom: 16px; color: #cbd5e1; }
    
    /* === MOVIL (AQUÍ ESTÁ EL ARREGLO) === */
    .tarjetas-mobile { display: none; }

    @media (max-width: 768px) {
        .contenedor-principal { left: 0; padding: 15px; width: 100%; }

        /* Arreglo del Header */
        .header-seccion {
            flex-direction: column; /* Apila verticalmente */
            align-items: stretch; /* Ocupa todo el ancho */
            gap: 20px;
            padding: 20px;
        }
        
        .plan-info {
            flex-direction: column; /* Apila Badge y Características */
            align-items: flex-start;
            gap: 12px;
        }

        .plan-features {
            flex-direction: column; /* Lista de beneficios uno bajo otro */
            align-items: flex-start;
            width: 100%;
            gap: 8px;
        }
        
        .plan-feature {
            width: 100%; /* Beneficio ocupa ancho completo */
            background: #f1f5f9;
        }

        .btn-accion {
            width: 100%; /* Botón ancho completo */
            justify-content: center;
        }

        /* Ajustes de Tabla y Filtros */
        .tabla-desktop { display: none; }
        .tarjetas-mobile { display: block; }
        
        .tarjeta-evaluacion {
            background: white; border-radius: 12px; padding: 16px;
            margin-bottom: 12px; border: 1px solid #e2e8f0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.03);
        }
        .tarjeta-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px; }
        .tarjeta-titulo { font-weight: 700; font-size: 15px; color: #1e293b; margin-bottom: 4px; }
        
        .tarjeta-info { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; border-top: 1px solid #f1f5f9; padding-top: 12px; }
        .tarjeta-dato strong { font-size: 11px; text-transform: uppercase; color: #64748b; display: block; margin-bottom: 2px; }
        .tarjeta-dato { font-size: 13px; font-weight: 500; color: #334155; }

        .filtros { flex-direction: column; }
        .filtro-select { width: 100%; }
    }
</style>
</head>

<body>
    <?php include './sidebar.php'; ?>

    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <div>
                    <h1 class="titulo">Mis Evaluaciones</h1>
                    <div class="plan-info">
                        <span class="plan-badge plan-<?php echo strtolower($user_plan); ?>" style="background-color: <?php echo $plan_benefits['plan_color'] ?? '#9333ea'; ?>; color: white;">
                            <?php echo $plan_benefits['plan_name'] ?? 'Plan Básico'; ?>
                        </span>
                        <div class="plan-features">
                            <?php 
                            $feature_count = 0;
                            foreach ($plan_benefits['benefits'] as $benefit): 
                                if ($feature_count >= 2) break; // Mostrar solo 2 features
                                $feature_count++;
                            ?>
                                <div class="plan-feature">
                                    <i class="fas fa-check"></i>
                                    <span><?php echo htmlspecialchars($benefit); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <a href="crear_vacantes.php" class="btn-accion">
                    <i class="fas fa-plus"></i> Nueva Evaluación
                </a>
            </div>

            <div class="estadisticas-row">
                <div class="stat-card">
                    <div class="stat-numero"><?php echo $total_evaluaciones; ?></div>
                    <div class="stat-texto">Total de evaluaciones</div>
                </div>
                <div class="stat-card">
                    <div class="stat-numero"><?php echo $evaluaciones_activas; ?></div>
                    <div class="stat-texto">Activas</div>
                </div>
                <div class="stat-card">
                    <div class="stat-numero"><?php echo $evaluaciones_pausadas; ?></div>
                    <div class="stat-texto">En borrador</div>
                </div>
                <div class="stat-card">
                    <div class="stat-numero"><?php echo $total_completadas; ?></div>
                    <div class="stat-texto">Completadas</div>
                </div>
            </div>

            <div class="contenedor-evaluaciones">
                <div class="barra-herramientas">
                    <div class="busqueda-contenedor">
                        <i class="fas fa-search"></i>
                        <input type="text" id="buscar-evaluacion" class="buscar-evaluacion"
                            placeholder="Buscar evaluaciones...">
                    </div>
                    <div class="filtros">
                        <select id="estado-filtro" class="filtro-select">
                            <option value="todos">Todos los estados</option>
                            <option value="activa">Activas</option>
                            <option value="borrador">Borradores</option>
                            <option value="inactiva">Inactivas</option>
                        </select>
                        <select id="tipo-filtro" class="filtro-select">
                            <option value="todos">Todos los tipos</option>
                            <option value="confianza">Confianza</option>
                            <option value="psicometrico">Psicométrica</option>
                            <option value="personalizado">Personalizada</option>
                        </select>
                        <select id="ordenar-por" class="filtro-select">
                            <option value="reciente">Más recientes</option>
                            <option value="antiguo">Más antiguas</option>
                            <option value="nombre">Por nombre</option>
                        </select>
                    </div>
                </div>

                <!-- Vista de escritorio -->
                <div class="tabla-desktop">
                    <?php if (count($evaluaciones) > 0): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Título</th>
                                    <th>Tipo</th>
                                    <th>Estado</th>
                                    <th>Preguntas</th>
                                    <th>Completadas</th>
                                    <th>Fecha de creación</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($evaluaciones as $eval): ?>
                                    <tr class="evaluacion-item" data-estado="<?php echo htmlspecialchars($eval['estado']); ?>"
                                        data-tipo="<?php echo htmlspecialchars($eval['tipo_evaluacion']); ?>">
                                        <td><strong><?php echo htmlspecialchars($eval['titulo']); ?></strong></td>
                                        <td>
                                            <span class="tipo-badge">
                                                <?php echo htmlspecialchars($tipos_evaluacion_map[$eval['tipo_evaluacion']] ?? $eval['tipo_evaluacion']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="estado-badge estado-<?php echo $eval['estado']; ?>">
                                                <?php echo ucfirst($eval['estado']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo $eval['total_preguntas']; ?></td>
                                        <td><?php echo $eval['total_completadas']; ?></td>
                                        <td><?php echo formatearFechaEspanol($eval['fecha_creacion']); ?></td>
                                        <td class="acciones-celda">
                                            <button class="btn-acciones" onclick="toggleMenu(this)">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <div class="menu-acciones">
                                                <a href="ver_evaluacion.php?id=<?php echo $eval['id']; ?>">
                                                    <i class="fas fa-eye"></i> Ver detalles
                                                </a>
                                                <a href="editar_evaluacion.php?id=<?php echo $eval['id']; ?>">
                                                    <i class="fas fa-edit"></i> Editar
                                                </a>
                                                <a href="#" onclick="eliminarEvaluacion(<?php echo $eval['id']; ?>)">
                                                    <i class="fas fa-trash"></i> Eliminar
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="mensaje-vacio">
                            <i class="fas fa-clipboard-list"></i>
                            <h3>No tienes evaluaciones aún</h3>
                            <p>Crea tu primera evaluación para comenzar</p>
                            <a href="crear_vacantes.php" class="btn-accion">
                                <i class="fas fa-plus"></i> Crear Evaluación
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Vista móvil -->
                <div class="tarjetas-mobile">
                    <?php if (count($evaluaciones) > 0): ?>
                        <?php foreach ($evaluaciones as $eval): ?>
                            <div class="tarjeta-evaluacion evaluacion-item"
                                 data-estado="<?php echo htmlspecialchars($eval['estado']); ?>"
                                 data-tipo="<?php echo htmlspecialchars($eval['tipo_evaluacion']); ?>">
                                <div class="tarjeta-header">
                                    <div>
                                        <div class="tarjeta-titulo"><?php echo htmlspecialchars($eval['titulo']); ?></div>
                                        <span class="tipo-badge">
                                            <?php echo htmlspecialchars($tipos_evaluacion_map[$eval['tipo_evaluacion']] ?? $eval['tipo_evaluacion']); ?>
                                        </span>
                                    </div>
                                    <span class="estado-badge estado-<?php echo $eval['estado']; ?>">
                                        <?php echo ucfirst($eval['estado']); ?>
                                    </span>
                                </div>
                                <div class="tarjeta-info">
                                    <div class="tarjeta-dato">
                                        <strong>Preguntas</strong>
                                        <?php echo $eval['total_preguntas']; ?>
                                    </div>
                                    <div class="tarjeta-dato">
                                        <strong>Completadas</strong>
                                        <?php echo $eval['total_completadas']; ?>
                                    </div>
                                    <div class="tarjeta-dato">
                                        <strong>Creación</strong>
                                        <?php echo formatearFechaEspanol($eval['fecha_creacion']); ?>
                                    </div>
                                </div>
                                <div style="margin-top: 15px; display: flex; gap: 10px;">
                                    <a href="ver_evaluacion.php?id=<?php echo $eval['id']; ?>" class="btn-accion" style="flex: 1; justify-content: center;">
                                        Ver
                                    </a>
                                    <a href="editar_evaluacion.php?id=<?php echo $eval['id']; ?>" class="btn-accion" style="flex: 1; justify-content: center;">
                                        Editar
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="mensaje-vacio">
                            <i class="fas fa-clipboard-list"></i>
                            <h3>No tienes evaluaciones aún</h3>
                            <p>Crea tu primera evaluación para comenzar</p>
                            <a href="crear_vacantes.php" class="btn-accion">
                                <i class="fas fa-plus"></i> Crear Evaluación
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        function toggleMenu(button) {
            const menu = button.nextElementSibling;
            const allMenus = document.querySelectorAll('.menu-acciones');
            
            allMenus.forEach(m => {
                if (m !== menu) {
                    m.classList.remove('activo');
                }
            });
            
            menu.classList.toggle('activo');
        }

        // Cerrar menús al hacer clic fuera
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.acciones-celda')) {
                document.querySelectorAll('.menu-acciones').forEach(menu => {
                    menu.classList.remove('activo');
                });
            }
        });

        function eliminarEvaluacion(id) {
            event.preventDefault();
            Swal.fire({
                title: '¿Estás seguro?',
                text: '¿Deseas eliminar esta evaluación?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#6b7280'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Mostrar loader
                    Swal.fire({
                        title: 'Eliminando...',
                        text: 'Por favor espera',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    // Realizar petición AJAX
                    const formData = new FormData();
                    formData.append('evaluacion_id', id);
                    formData.append('accion', 'eliminar');

                    fetch('procesar_accion_evaluacion.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: '¡Eliminada!',
                                text: data.message || 'La evaluación ha sido eliminada.',
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: data.message || 'No se pudo eliminar la evaluación.'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Hubo un problema al eliminar la evaluación.'
                        });
                    });
                }
            });
        }

        // Filtros
        $('#estado-filtro, #tipo-filtro, #ordenar-por').on('change', filtrarEvaluaciones);
        $('#buscar-evaluacion').on('keyup', filtrarEvaluaciones);

        function filtrarEvaluaciones() {
            const estado = $('#estado-filtro').val();
            const tipo = $('#tipo-filtro').val();
            const busqueda = ($('#buscar-evaluacion').val() || '').toLowerCase();

            $('.evaluacion-item').each(function() {
                const $this = $(this);
                const titulo = $this.find('td:first, .tarjeta-titulo').text().toLowerCase();
                const estadoEval = $this.data('estado');
                const tipoEval = $this.data('tipo');
                let mostrar = true;

                if (estado !== 'todos' && estadoEval !== estado) mostrar = false;
                if (tipo !== 'todos' && tipoEval !== tipo) mostrar = false;
                if (busqueda && !titulo.includes(busqueda)) mostrar = false;

                $this.toggle(mostrar);
            });
        }

        // Layout responsive
        function adjustLayout() {
            const w = window.innerWidth;
            if (w <= 768) { 
                $('.tabla-desktop').hide(); 
                $('.tarjetas-mobile').show(); 
            } else { 
                $('.tabla-desktop').show(); 
                $('.tarjetas-mobile').hide(); 
            }
        }
        adjustLayout();
        $(window).on('resize', adjustLayout);
    </script>
</body>

</html>