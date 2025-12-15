<?php
// dashboard.php

// 1) Errores (solo en desarrollo)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 2) Sesión
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// 3) Cargar funciones
if (!file_exists('functions.php')) {
    // No matamos el layout; mostramos estado después
    $empresa_no_encontrada = true;
} else {
    require_once 'functions.php';
}

// 4) Guard de autenticación (empresa)
if (!isset($_SESSION['tipo_usuario']) || $_SESSION['tipo_usuario'] !== 'empresa' || !isset($_SESSION['email'])) {
    header("Location: login_y_registro.php?error=no_autenticado");
    exit();
}

// 5) Valores por defecto para poder renderizar layout aunque falte empresa
$empresa_no_encontrada = $empresa_no_encontrada ?? false;
$empresa_id = null;
$nombre_empresa = null;

// 6) Si hay funciones, intenta resolver empresa por email
if (!$empresa_no_encontrada && function_exists('conectarDB')) {
    $companyEmail = $_SESSION['email'];
    $conexion = conectarDB();

    if ($conexion) {
        $stmt = $conexion->prepare("SELECT id, nombre_empresa FROM empresas WHERE email = ?");
        if ($stmt) {
            $stmt->bind_param("s", $companyEmail);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows > 0) {
                $empresa_info = $result->fetch_assoc();
                $empresa_id = (int)$empresa_info['id'];
                $nombre_empresa = $empresa_info['nombre_empresa'] ?? '';
            } else {
                // Empresa no existe -> mostrar layout con estado vacío
                $empresa_no_encontrada = true;
            }
            $stmt->close();
        } else {
            // Error preparando query -> mostrar layout con estado de error
            $empresa_no_encontrada = true;
        }
    } else {
        // Sin conexión -> mostrar layout con estado de error
        $empresa_no_encontrada = true;
    }
}

// 7) Si no hay empresa, inicializa métricas vacías para que el HTML no truene
$vacantes_activas = 0;
$total_aplicantes = 0;
$total_postulaciones = 0;
$tasa_conversion = 0;
$cambio_tipo = 'neutral';
$cambio_aplicantes = 0;
$vacantes_destacadas = [];
$top_carreras = [];
$top_universidades = [];
$labels_grafico = ['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'];
$valores_grafico = [0,0,0,0,0,0,0];

// --- Variables para el header (plan/contador/botón)
$plan_actual = 'basico';
$limite_por_plan = ['basico'=>2, 'profesional'=>5, 'empresarial'=>9999]; // ajusta si difiere
$limite_vacantes = $limite_por_plan[$plan_actual];
$vacantes_contadas = 0; // usaremos las activas
$puede_crear = true;

// 8) Solo calcular métricas si SI existe empresa
if (!$empresa_no_encontrada && $empresa_id) {
    
    // --- CONSULTA A: Total de vacantes (Cualquier estado) para el Header y Límite ---
    $stmt = $conexion->prepare("SELECT COUNT(*) as total FROM vacantes WHERE empresa_id = ?");
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $vacantes_totales = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    // --- CONSULTA B: Solo vacantes ACTIVAS (Para la tarjeta de estadísticas "Vacantes Activas") ---
    $stmt = $conexion->prepare("
        SELECT COUNT(*) as total
        FROM vacantes 
        WHERE empresa_id = ? AND estado = 'activa' AND fecha_expiracion >= CURDATE()
    ");
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $vacantes_activas = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    // === Plan actual desde membresías ===
    $stmt = $conexion->prepare("
        SELECT LOWER(plan) AS plan
        FROM membresias
        WHERE user_id = ? AND status = 'active'
        ORDER BY current_period_end DESC
        LIMIT 1
    ");
    $stmt->bind_param('i', $_SESSION['usuario_id']);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $p = $row['plan'] ?? 'basico';
            if (isset($limite_por_plan[$p])) {
                $plan_actual = $p;
            }
        }
    }
    $stmt->close();

    // --- CÁLCULO DEL LÍMITE Y BOTÓN DE CREAR ---
    $limite_vacantes  = $limite_por_plan[$plan_actual];
    // USAMOS EL TOTAL (INCLUYENDO PAUSADAS/EXPIRADAS) PARA EL LÍMITE
    $vacantes_contadas = $vacantes_totales; 
    $puede_crear       = ($vacantes_contadas < $limite_vacantes);

    // --- Aplicantes únicos y postulaciones
    $stmt = $conexion->prepare("
        SELECT COUNT(DISTINCT p.perfil_id) as total_aplicantes,
               COUNT(*) as total_postulaciones
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
    ");
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $total_aplicantes = (int)$r['total_aplicantes'];
    $total_postulaciones = (int)$r['total_postulaciones'];
    $stmt->close();

    // Tasa basada en vacantes activas para ser más realista
    $tasa_conversion = $vacantes_activas > 0 ? round(($total_aplicantes / $vacantes_activas), 1) : 0;

    // --- Cambio mes a mes
    $stmt = $conexion->prepare("
        SELECT COUNT(*) as total
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
          AND MONTH(p.fecha_postulacion) = MONTH(CURDATE())
          AND YEAR(p.fecha_postulacion) = YEAR(CURDATE())
    ");
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $aplicantes_mes_actual = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    $stmt = $conexion->prepare("
        SELECT COUNT(*) as total
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
          AND MONTH(p.fecha_postulacion) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
          AND YEAR(p.fecha_postulacion) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    ");
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $aplicantes_mes_anterior = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    $cambio_tipo = 'neutral';
    $cambio_aplicantes = 0;
    if ($aplicantes_mes_anterior > 0) {
        $cambio_porcentual = (($aplicantes_mes_actual - $aplicantes_mes_anterior) / $aplicantes_mes_anterior) * 100;
        $cambio_aplicantes = abs(round($cambio_porcentual, 1));
        $cambio_tipo = $cambio_porcentual >= 0 ? 'positive' : 'negative';
    } elseif ($aplicantes_mes_actual > 0) {
        $cambio_tipo = 'positive';
        $cambio_aplicantes = 100;
    }

    // --- Vacantes destacadas (MODIFICADO: Muestra TODAS, no solo activas)
    $total_for_percentage = max($total_postulaciones, 1);
    $stmt = $conexion->prepare("
        SELECT v.id, v.titulo, v.modalidad, v.carrera, v.estado, v.fecha_expiracion,
               COUNT(p.id) as total_candidatos,
               ROUND((COUNT(p.id) * 100.0 / NULLIF(?, 0)), 1) as porcentaje_conversion
        FROM vacantes v
        LEFT JOIN postulaciones p ON v.id = p.vacante_id
        WHERE v.empresa_id = ?
        /* Se eliminaron los filtros de estado para que aparezcan todas en la lista */
        GROUP BY v.id, v.titulo, v.modalidad, v.carrera, v.estado, v.fecha_expiracion
        ORDER BY total_candidatos DESC
        LIMIT 6
    ");
    $stmt->bind_param("ii", $total_for_percentage, $empresa_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $vacantes_destacadas[] = $row; }
    $stmt->close();

    // --- Top carreras
    $stmt = $conexion->prepare("
        SELECT pi.carrera,
               COUNT(DISTINCT p.perfil_id) as candidatos_unicos,
               COUNT(p.id) as total_postulaciones,
               ROUND((COUNT(p.id) * 100.0 / NULLIF(?, 0)), 1) as porcentaje
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
        WHERE v.empresa_id = ?
          AND pi.carrera IS NOT NULL AND pi.carrera != ''
        GROUP BY pi.carrera
        ORDER BY total_postulaciones DESC, candidatos_unicos DESC
        LIMIT 5
    ");
    $stmt->bind_param("ii", $total_for_percentage, $empresa_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $top_carreras[] = $row; }
    $stmt->close();

    // --- Top universidades
    $stmt = $conexion->prepare("
        SELECT pi.universidad,
               COUNT(DISTINCT p.perfil_id) as candidatos_unicos,
               COUNT(p.id) as total_postulaciones,
               ROUND((COUNT(p.id) * 100.0 / NULLIF(?, 0)), 1) as porcentaje
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
        WHERE v.empresa_id = ?
          AND pi.universidad IS NOT NULL AND pi.universidad != ''
        GROUP BY pi.universidad
        ORDER BY total_postulaciones DESC, candidatos_unicos DESC
        LIMIT 5
    ");
    $stmt->bind_param("ii", $total_for_percentage, $empresa_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $top_universidades[] = $row; }
    $stmt->close();

    // --- Gráfico últimos 7 días
    $stmt = $conexion->prepare("
        SELECT DATE(p.fecha_postulacion) as fecha, COUNT(*) as total
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
          AND p.fecha_postulacion >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DATE(p.fecha_postulacion)
        ORDER BY fecha ASC
    ");
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $datos_grafico = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $dias_semana = ['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'];
    $labels_grafico = [];
    $valores_grafico = [];
    for ($i = 6; $i >= 0; $i--) {
        $fecha = date('Y-m-d', strtotime("-$i days"));
        $labels_grafico[] = $dias_semana[date('w', strtotime($fecha))];
        $match = array_values(array_filter($datos_grafico, fn($d) => $d['fecha'] === $fecha));
        $valores_grafico[] = $match ? (int)$match[0]['total'] : 0;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - YoPracticando</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
    <link rel="stylesheet" href="./assets/css/empresa/dashboard.css"/>
    <style>
    .page-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: #fff;
        padding: 20px 24px;
        border-radius: 16px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, .05);
        margin: 20px 16px 24px;
    }

    .container,
    .main,
    .main-content,
    .content {
        margin-top: 0 !important;
        padding-top: 0 !important;
    }

    .page-header__left {
        display: flex;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
    }

    .page-title {
        font-size: 28px;
        line-height: 1.1;
        font-weight: 700;
        color: #1f4ed8;
        margin: 0;
    }

    .plan-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: .3px;
        padding: 8px 14px;
        border-radius: 999px;
        background: linear-gradient(180deg, #e9f0ff, #dfe8ff);
        color: #1f4ed8;
        border: 1px solid #d7e1ff;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .plan-badge::before {
        content: "";
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #3b82f6;
        display: inline-block;
    }

    .plan-empresarial {
        color: #0b7a53;
    }

    .plan-empresarial::before {
        background: #10b981;
    }

    .quota {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
        color: #6b7280;
    }

    .quota .fa-lock {
        font-size: 14px;
        color: #9ca3af;
    }

    .btn-create {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        background: #2563eb;
        color: #fff;
        font-weight: 600;
        padding: 12px 18px;
        border-radius: 12px;
        box-shadow: 0 8px 20px rgba(37, 99, 235, .25);
        text-decoration: none;
        transition: transform .12s ease, box-shadow .12s ease;
    }

    .btn-create:hover {
        transform: translateY(-1px);
        box-shadow: 0 10px 24px rgba(37, 99, 235, .3);
    }

    .btn-create.is-disabled {
        opacity: .55;
        pointer-events: none;
        filter: grayscale(10%);
    }

    .vacancy-logo i {
        color: #ffffff !important;
    }

    .list-item-icon i.fa-graduation-cap {
        color: #ffffff !important;
    }

    .vacancy-header {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 16px;
    }

    .vacancy-info {
        flex: 1;
        min-width: 0;
    }

    .vacancy-title {
        font-weight: 600;
        font-size: 1rem;
        color: #1f2937;
        line-height: 1.3;
        height: 2.6em;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        white-space: normal;
        margin-bottom: 4px;
    }

    .vacancy-company {
        font-size: 0.85rem;
        color: #6b7280;
        line-height: 1.3;
        height: 2.6em;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        word-wrap: break-word;
    }
</style>
</head>
<body>
    <?php include './userbar.php'; ?>
    <?php include './sidebar.php'; ?>
    

    <div class="container">
        <?php if ($empresa_no_encontrada): ?>
            <div class="page-header">
              <div class="page-header__left">
                <h1 class="page-title">Dashboard de Empresa</h1>
                <span class="plan-badge">SIN EMPRESA</span>
                <span class="quota"><i class="fa-solid fa-lock"></i> 0 / 0 vacantes</span>
              </div>
              <a href="crear-vacante.php" class="btn-create is-disabled" aria-disabled="true" tabindex="-1">
                <i class="fa-solid fa-plus"></i> Crear vacante
              </a>
            </div>

            <div class="list-section">
                <div class="empty-state">
                    <i class="fas fa-building"></i>
                    <p>Empresa no encontrada</p>
                    <small>
                        Verifica que el correo de tu sesión coincide con el de la tabla <strong>empresas.email</strong>.<br>
                        Si ya existe, asegúrate de que esté correctamente vinculado a tu usuario.
                    </small>
                    <div style="margin-top:16px;">
                        <a class="btn-primary" href="mi-empresa.php">Crear/Editar mi Empresa</a>
                        <a class="btn-secondary" href="cerrar_sesion.php" style="margin-left:8px;">Cerrar sesión</a>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- ====== HEADER tipo captura ====== -->
            <div class="page-header">
              <div class="page-header__left">
                <h1 class="page-title">Mis vacantes</h1>

                <span class="plan-badge plan-<?= htmlspecialchars($plan_actual) ?>">
                  PLAN <?= strtoupper(htmlspecialchars($plan_actual)) ?>
                </span>

                <span class="quota">
                  <i class="fa-solid fa-lock"></i>
                  <?= number_format($vacantes_contadas) ?> /
                  <?= ($limite_vacantes >= 9999 ? '∞' : number_format($limite_vacantes)) ?> vacantes
                </span>
              </div>

              <a
                href="crear-vacante.php"
                class="btn-create <?= $puede_crear ? '' : 'is-disabled' ?>"
                <?= $puede_crear ? '' : 'aria-disabled="true" tabindex="-1"' ?>
              >
                <i class="fa-solid fa-plus"></i> Crear vacante
              </a>
            </div>

            <!-- ====== TARJETAS DE MÉTRICAS ====== -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-header">
                        <span class="stat-title">Vacantes Activas</span>
                        <div class="stat-icon bg-orange"><i class="fas fa-briefcase"></i></div>
                    </div>
                    <div class="stat-value"><?php echo number_format($vacantes_activas); ?></div>
                    <div class="stat-change neutral"><i class="fas fa-info-circle"></i> Vacantes publicadas actualmente</div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span class="stat-title">Total de Aplicantes</span>
                        <div class="stat-icon bg-purple"><i class="fas fa-users"></i></div>
                    </div>
                    <div class="stat-value"><?php echo number_format($total_aplicantes); ?></div>
                    <div class="stat-change <?php echo $cambio_tipo; ?>">
                        <?php if ($cambio_tipo === 'positive'): ?>
                            <i class="fas fa-arrow-up"></i> <?php echo $cambio_aplicantes; ?>% desde el mes pasado
                        <?php elseif ($cambio_tipo === 'negative'): ?>
                            <i class="fas fa-arrow-down"></i> <?php echo $cambio_aplicantes; ?>% desde el mes pasado
                        <?php else: ?>
                            <i class="fas fa-minus"></i> Sin cambios este mes
                        <?php endif; ?>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span class="stat-title">Total de Postulaciones</span>
                        <div class="stat-icon bg-blue"><i class="fas fa-file-alt"></i></div>
                    </div>
                    <div class="stat-value"><?php echo number_format($total_postulaciones); ?></div>
                    <div class="stat-change neutral"><i class="fas fa-info-circle"></i> Aplicaciones recibidas</div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <span class="stat-title">Promedio por Vacante</span>
                        <div class="stat-icon bg-green"><i class="fas fa-chart-line"></i></div>
                    </div>
                    <div class="stat-value"><?php echo $tasa_conversion; ?></div>
                    <div class="stat-change neutral"><i class="fas fa-calculator"></i> Aplicantes por vacante</div>
                </div>
            </div>

            <div class="chart-container">
                <div class="chart-header">
                    <div class="chart-title">Aplicantes de la Última Semana</div>
                </div>
                <div class="chart-content">
                    <canvas id="viewsChart"></canvas>
                </div>
            </div>

            <?php if (count($vacantes_destacadas) > 0): ?>
                <div class="vacancies-container">
                    <?php foreach ($vacantes_destacadas as $vacante):
                        $modalidad = str_replace('_', ' ', ucwords(strtolower($vacante['modalidad'] ?? 'No especificado')));
                    ?>
                    <div class="vacancy-card">
                        <div class="vacancy-header">
                            <div class="vacancy-logo bg-blue"><i class="fas fa-briefcase"></i></div>
                            <div class="vacancy-info">
                                <div class="vacancy-title">
                                    <?php echo htmlspecialchars($vacante['titulo']); ?>
                                    <?php if($vacante['estado'] != 'activa' || strtotime($vacante['fecha_expiracion']) < time()): ?>
                                        <span style="font-size: 0.7em; color: #dc2626;">(Inactiva)</span>
                                    <?php endif; ?>
                                </div>
                                <div class="vacancy-company">
                                    <?php echo htmlspecialchars($modalidad); ?> • 
                                    <?php echo htmlspecialchars($vacante['carrera'] ?? 'Todas las carreras'); ?>
                                </div>
                            </div>
                        </div>
                        <div class="vacancy-stats">
                            <div class="vacancy-stat">
                                <div class="vacancy-stat-value"><?php echo number_format($vacante['total_candidatos']); ?></div>
                                <div class="vacancy-stat-label">Candidatos</div>
                            </div>
                            <div class="vacancy-stat">
                                <div class="vacancy-stat-value"><?php echo $vacante['porcentaje_conversion'] ?? '0'; ?>%</div>
                                <div class="vacancy-stat-label">Del Total</div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="list-section">
                    <div class="empty-state">
                        <i class="fas fa-briefcase"></i>
                        <p>No hay vacantes con candidatos aún</p>
                        <small>Publica vacantes para empezar a recibir aplicantes</small>
                    </div>
                </div>
            <?php endif; ?>

            <div class="analytics-section">
                <?php if (count($top_universidades) > 0): ?>
                    <div class="list-section">
                        <div class="list-header">
                            <div class="list-title">Universidades</div>
                            <div class="list-subtitle">Las instituciones con más aplicantes</div>
                        </div>
                        <div class="list-content">
                            <?php 
                            $colores = ['indigo', 'orange', 'green', 'red', 'blue'];
                            foreach ($top_universidades as $index => $universidad): 
                                $color = $colores[$index % count($colores)];
                                $porcentaje = $universidad['porcentaje'] ?? 0;
                            ?>
                            <div class="list-item">
                                <div class="list-item-info">
                                    <div class="list-item-icon bg-<?php echo $color; ?>"><i class="fas fa-university"></i></div>
                                    <div class="list-item-text">
                                        <div class="list-item-title"><?php echo htmlspecialchars($universidad['universidad']); ?></div>
                                        <div class="list-item-subtitle"><?php echo $universidad['candidatos_unicos']; ?> candidato(s) único(s)</div>
                                        <div class="progress-bar"><div class="progress-value bg-<?php echo $color; ?>" style="width: <?php echo min($porcentaje, 100); ?>%;"></div></div>
                                    </div>
                                </div>
                                <div class="list-item-value"><?php echo $universidad['total_postulaciones']; ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="list-section">
                        <div class="list-header">
                            <div class="list-title">Universidades</div>
                            <div class="list-subtitle">Las instituciones con más aplicantes</div>
                        </div>
                        <div class="empty-state">
                            <i class="fas fa-university"></i>
                            <p>Sin datos de universidades</p>
                            <small>Los datos aparecerán cuando recibas aplicantes</small>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (count($top_carreras) > 0): ?>
                    <div class="list-section">
                        <div class="list-header">
                            <div class="list-title">Carreras</div>
                            <div class="list-subtitle">Las formaciones más solicitadas</div>
                        </div>
                        <div class="list-content">
                            <?php 
                            $colores = ['purple', 'pink', 'teal', 'indigo', 'orange'];
                            foreach ($top_carreras as $index => $carrera): 
                                $color = $colores[$index % count($colores)];
                                $porcentaje = $carrera['porcentaje'] ?? 0;
                            ?>
                            <div class="list-item">
                                <div class="list-item-info">
                                    <div class="list-item-icon bg-<?php echo $color; ?>"><i class="fas fa-graduation-cap"></i></div>
                                    <div class="list-item-text">
                                        <div class="list-item-title"><?php echo htmlspecialchars($carrera['carrera']); ?></div>
                                        <div class="list-item-subtitle"><?php echo $carrera['candidatos_unicos']; ?> candidato(s) único(s)</div>
                                        <div class="progress-bar"><div class="progress-value bg-<?php echo $color; ?>" style="width: <?php echo min($porcentaje, 100); ?>%;"></div></div>
                                    </div>
                                </div>
                                <div class="list-item-value"><?php echo $carrera['total_postulaciones']; ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="list-section">
                        <div class="list-header">
                            <div class="list-title">Carreras</div>
                            <div class="list-subtitle">Las formaciones más solicitadas</div>
                        </div>
                        <div class="empty-state">
                            <i class="fas fa-graduation-cap"></i>
                            <p>Sin datos de carreras</p>
                            <small>Los datos aparecerán cuando recibas aplicantes</small>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Empuja el body según estado de sidebar
        (function () {
            const sidebar = document.querySelector('.sidebar');
            if (!sidebar) return;
            const updateBody = () => {
                const expanded = sidebar.classList.contains('expanded') || sidebar.matches(':hover');
                const pinned   = sidebar.classList.contains('pinned');
                document.body.classList.toggle('sidebar-expanded', expanded || pinned);
                document.body.classList.toggle('sidebar-pinned', pinned);
            };
            const obs = new MutationObserver(updateBody);
            obs.observe(sidebar, { attributes: true });
            sidebar.addEventListener('mouseenter', updateBody);
            sidebar.addEventListener('mouseleave', updateBody);
            updateBody();
        })();

        // Gráfico (solo si hay canvas presente)
        (function () {
            const el = document.getElementById('viewsChart');
            if (!el) return;
            const labels = <?php echo json_encode($labels_grafico); ?>;
            const data = <?php echo json_encode($valores_grafico); ?>;
            new Chart(el, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: 'Aplicantes',
                        data,
                        fill: true,
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        borderColor: '#3b82f6',
                        tension: 0.4,
                        pointBackgroundColor: '#3b82f6',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 7
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: 'rgba(17, 24, 39, 0.9)',
                            padding: 12,
                            titleColor: '#fff',
                            bodyColor: '#e5e7eb',
                            titleFont: { size: 14, weight: 'bold', family: "'Poppins', sans-serif" },
                            bodyFont: { size: 13, family: "'Poppins', sans-serif" },
                            caretSize: 6,
                            cornerRadius: 8,
                            displayColors: false,
                            callbacks: { label: (ctx) => 'Aplicantes: ' + ctx.parsed.y }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { stepSize: 1, font: { family: "'Poppins', sans-serif", size: 12 }, color: '#6b7280' },
                            grid: { color: 'rgba(243, 244, 246, 1)', drawBorder: false }
                        },
                        x: {
                            grid: { display: false, drawBorder: false },
                            ticks: { font: { family: "'Poppins', sans-serif", size: 12 }, color: '#6b7280' }
                        }
                    }
                }
            });
        })();
    </script>
</body>
</html>
