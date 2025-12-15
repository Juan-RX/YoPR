<?php
session_start();

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

require_once 'functions.php';

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Estadísticas generales
$query_total = "SELECT COUNT(*) as total FROM empresas";
$resultado_total = $conexion->query($query_total);
$total_empresas = $resultado_total->fetch_assoc()['total'];

// Empresas registradas hoy
$query_hoy = "SELECT COUNT(*) as total FROM empresas WHERE DATE(fecha_creacion) = CURDATE()";
$resultado_hoy = $conexion->query($query_hoy);
$empresas_hoy = $resultado_hoy->fetch_assoc()['total'];

// Empresas registradas esta semana
$query_semana = "SELECT COUNT(*) as total FROM empresas WHERE YEARWEEK(fecha_creacion, 1) = YEARWEEK(CURDATE(), 1)";
$resultado_semana = $conexion->query($query_semana);
$empresas_semana = $resultado_semana->fetch_assoc()['total'];

// Empresas registradas este mes
$query_mes = "SELECT COUNT(*) as total FROM empresas WHERE MONTH(fecha_creacion) = MONTH(CURDATE()) AND YEAR(fecha_creacion) = YEAR(CURDATE())";
$resultado_mes = $conexion->query($query_mes);
$empresas_mes = $resultado_mes->fetch_assoc()['total'];

// Empresas registradas últimos 30 días
$query_30dias = "SELECT COUNT(*) as total FROM empresas WHERE fecha_creacion >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
$resultado_30dias = $conexion->query($query_30dias);
$empresas_30dias = $resultado_30dias->fetch_assoc()['total'];

// Empresas por categoría
$query_categorias = "SELECT categorias, COUNT(*) as total FROM empresas WHERE categorias IS NOT NULL AND categorias != '' GROUP BY categorias ORDER BY total DESC LIMIT 10";
$resultado_categorias = $conexion->query($query_categorias);
$categorias_data = [];
while ($row = $resultado_categorias->fetch_assoc()) {
    $categorias_data[] = $row;
}

// Empresas por tamaño
$query_tamanio = "SELECT tamanio_empresa, COUNT(*) as total FROM empresas WHERE tamanio_empresa IS NOT NULL AND tamanio_empresa != '' GROUP BY tamanio_empresa ORDER BY total DESC";
$resultado_tamanio = $conexion->query($query_tamanio);
$tamanio_data = [];
while ($row = $resultado_tamanio->fetch_assoc()) {
    $tamanio_data[] = $row;
}

// Empresas registradas por mes (últimos 6 meses)
$query_meses = "SELECT DATE_FORMAT(fecha_creacion, '%Y-%m') as mes, COUNT(*) as total 
                FROM empresas 
                WHERE fecha_creacion >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY mes 
                ORDER BY mes ASC";
$resultado_meses = $conexion->query($query_meses);
$meses_data = [];
while ($row = $resultado_meses->fetch_assoc()) {
    $meses_data[] = $row;
}

// Últimas empresas registradas
$query_ultimas = "SELECT e.id, e.nombre_empresa, e.categorias, e.logo, e.fecha_creacion, 
                  ru.nombre, ru.apellido
                  FROM empresas e 
                  LEFT JOIN registro_usuarios ru ON e.usuario_id = ru.id
                  ORDER BY e.fecha_creacion DESC 
                  LIMIT 5";
$resultado_ultimas = $conexion->query($query_ultimas);
$ultimas_empresas = [];
while ($row = $resultado_ultimas->fetch_assoc()) {
    $ultimas_empresas[] = $row;
}

$conexion->close();

// Función para formatear fechas
function formatearFecha($fecha) {
    if (empty($fecha)) return 'N/A';
    $meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    $fecha_dt = date_create($fecha);
    $mes = (int)$fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses[$mes] . ' ' . $fecha_dt->format('Y');
}

// Función para tiempo relativo
function tiempoRelativo($fecha) {
    if (empty($fecha)) return 'N/A';
    $ahora = new DateTime();
    $fecha_dt = new DateTime($fecha);
    $diff = $ahora->diff($fecha_dt);
    
    if ($diff->days == 0) {
        if ($diff->h == 0) {
            return $diff->i == 0 ? 'Hace un momento' : "Hace {$diff->i} min";
        }
        return "Hace {$diff->h}h";
    } elseif ($diff->days == 1) {
        return 'Ayer';
    } elseif ($diff->days < 7) {
        return "Hace {$diff->days} días";
    } else {
        return formatearFecha($fecha);
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Control - Manager</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: #f5f7fa;
            min-height: 100vh;
        }

        .contenedor-principal {
            position: absolute;
            left: 70px;
            right: 0;
            transition: left 0.3s ease-in-out;
            min-height: 100vh;
            padding: 2rem;
        }

        .header-panel {
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1.5rem;
        }

        .titulo-panel {
            font-size: 2rem;
            font-weight: 700;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.5rem;
        }

        .titulo-panel i {
            color: #2563eb;
        }

        .subtitulo-panel {
            color: #6b7280;
            font-size: 1rem;
        }

        .botones-exportar {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .btn-exportar {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .btn-pdf {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: white;
        }

        .btn-pdf:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }

        .btn-excel {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            color: white;
        }

        .btn-excel:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }

        /* Tarjetas de estadísticas */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border-left: 4px solid;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
        }

        .stat-card.primary { border-color: #2563eb; }
        .stat-card.success { border-color: #10b981; }
        .stat-card.warning { border-color: #f59e0b; }
        .stat-card.info { border-color: #06b6d4; }
        .stat-card.purple { border-color: #8b5cf6; }

        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .stat-card.primary .stat-icon {
            background: rgba(37, 99, 235, 0.1);
            color: #2563eb;
        }

        .stat-card.success .stat-icon {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .stat-card.warning .stat-icon {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
        }

        .stat-card.info .stat-icon {
            background: rgba(6, 182, 212, 0.1);
            color: #06b6d4;
        }

        .stat-card.purple .stat-icon {
            background: rgba(139, 92, 246, 0.1);
            color: #8b5cf6;
        }

        .stat-title {
            font-size: 0.875rem;
            color: #6b7280;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #1a202c;
        }

        /* Sección de gráficas */
        .charts-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .chart-card {
            background: white;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .chart-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .chart-title i {
            color: #2563eb;
        }

        /* Tabla de últimas empresas */
        .recent-section {
            background: white;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .recent-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .recent-title i {
            color: #2563eb;
        }

        .empresa-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-bottom: 1px solid #f3f4f6;
            transition: background 0.2s;
        }

        .empresa-item:last-child {
            border-bottom: none;
        }

        .empresa-item:hover {
            background: #f9fafb;
        }

        .empresa-logo {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            object-fit: cover;
            border: 2px solid #e5e7eb;
        }

        .empresa-logo-placeholder {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1.25rem;
        }

        .empresa-info {
            flex: 1;
        }

        .empresa-nombre {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 0.25rem;
        }

        .empresa-categoria {
            font-size: 0.875rem;
            color: #6b7280;
        }

        .empresa-fecha {
            font-size: 0.875rem;
            color: #9ca3af;
        }

        .btn-ver-mas {
            margin-top: 1rem;
            text-align: center;
        }

        .btn-ver-mas a {
            color: #2563eb;
            text-decoration: none;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: gap 0.2s;
        }

        .btn-ver-mas a:hover {
            gap: 0.75rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0;
                padding: 1rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .charts-section {
                grid-template-columns: 1fr;
            }

            .stat-value {
                font-size: 1.5rem;
            }

            .titulo-panel {
                font-size: 1.5rem;
            }

            .header-panel {
                flex-direction: column;
                align-items: flex-start;
            }

            .botones-exportar {
                width: 100%;
            }

            .btn-exportar {
                flex: 1;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <?php include './manager-sidebar.php'; ?>

    <div class="contenedor-principal">
        <div class="header-panel">
            <div>
                <h1 class="titulo-panel">
                    <i class="fas fa-chart-line"></i>
                    Panel de Control
                </h1>
                <p class="subtitulo-panel">Vista general de las estadísticas del sistema</p>
            </div>
            <div class="botones-exportar">
                <button onclick="exportarPDF()" class="btn-exportar btn-pdf">
                    <i class="fas fa-file-pdf"></i>
                    Exportar PDF
                </button>
                <button onclick="exportarExcel()" class="btn-exportar btn-excel">
                    <i class="fas fa-file-excel"></i>
                    Exportar Excel
                </button>
            </div>
        </div>

        <!-- Tarjetas de estadísticas -->
        <div class="stats-grid">
            <div class="stat-card primary">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-building"></i>
                    </div>
                </div>
                <div class="stat-title">Total de Empresas</div>
                <div class="stat-value"><?php echo number_format($total_empresas); ?></div>
            </div>

            <div class="stat-card success">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                </div>
                <div class="stat-title">Hoy</div>
                <div class="stat-value"><?php echo number_format($empresas_hoy); ?></div>
            </div>

            <div class="stat-card warning">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-calendar-week"></i>
                    </div>
                </div>
                <div class="stat-title">Esta Semana</div>
                <div class="stat-value"><?php echo number_format($empresas_semana); ?></div>
            </div>

            <div class="stat-card info">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                </div>
                <div class="stat-title">Este Mes</div>
                <div class="stat-value"><?php echo number_format($empresas_mes); ?></div>
            </div>

            <div class="stat-card purple">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-calendar"></i>
                    </div>
                </div>
                <div class="stat-title">Últimos 30 Días</div>
                <div class="stat-value"><?php echo number_format($empresas_30dias); ?></div>
            </div>
        </div>

        <!-- Gráficas -->
        <div class="charts-section">
            <div class="chart-card">
                <h3 class="chart-title">
                    <i class="fas fa-chart-bar"></i>
                    Empresas por Categoría
                </h3>
                <canvas id="categoriasChart"></canvas>
            </div>

            <div class="chart-card">
                <h3 class="chart-title">
                    <i class="fas fa-chart-pie"></i>
                    Empresas por Tamaño
                </h3>
                <canvas id="tamanioChart"></canvas>
            </div>
        </div>

        <div class="chart-card" style="margin-bottom: 2rem;">
            <h3 class="chart-title">
                <i class="fas fa-chart-line"></i>
                Registros por Mes (Últimos 6 Meses)
            </h3>
            <canvas id="mesesChart"></canvas>
        </div>

        <!-- Últimas empresas registradas -->
        <div class="recent-section">
            <h3 class="recent-title">
                <i class="fas fa-clock"></i>
                Últimas Empresas Registradas
            </h3>
            <?php if (count($ultimas_empresas) > 0): ?>
                <?php foreach ($ultimas_empresas as $empresa): ?>
                    <div class="empresa-item">
                        <?php if (!empty($empresa['logo']) && file_exists($empresa['logo'])): ?>
                            <img src="<?php echo htmlspecialchars($empresa['logo']); ?>" alt="Logo" class="empresa-logo">
                        <?php else: ?>
                            <div class="empresa-logo-placeholder">
                                <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 1)); ?>
                            </div>
                        <?php endif; ?>
                        <div class="empresa-info">
                            <div class="empresa-nombre"><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></div>
                            <div class="empresa-categoria"><?php echo htmlspecialchars($empresa['categorias'] ?? 'Sin categoría'); ?></div>
                        </div>
                        <div class="empresa-fecha"><?php echo tiempoRelativo($empresa['fecha_creacion']); ?></div>
                    </div>
                <?php endforeach; ?>
                <div class="btn-ver-mas">
                    <a href="manager-listado-empresas.php">
                        Ver todas las empresas
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
            <?php else: ?>
                <p style="text-align: center; color: #6b7280; padding: 2rem;">No hay empresas registradas aún.</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Datos para las gráficas
        const categoriasData = <?php echo json_encode($categorias_data); ?>;
        const tamanioData = <?php echo json_encode($tamanio_data); ?>;
        const mesesData = <?php echo json_encode($meses_data); ?>;

        // Gráfica de Categorías
        const ctxCategorias = document.getElementById('categoriasChart').getContext('2d');
        new Chart(ctxCategorias, {
            type: 'bar',
            data: {
                labels: categoriasData.map(item => {
                    const label = item.categorias;
                    return label.length > 30 ? label.substring(0, 30) + '...' : label;
                }),
                datasets: [{
                    label: 'Empresas',
                    data: categoriasData.map(item => item.total),
                    backgroundColor: '#2563eb',
                    borderRadius: 8,
                    barThickness: 40
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            title: function(context) {
                                return categoriasData[context[0].dataIndex].categorias;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        // Gráfica de Tamaño
        const ctxTamanio = document.getElementById('tamanioChart').getContext('2d');
        new Chart(ctxTamanio, {
            type: 'doughnut',
            data: {
                labels: tamanioData.map(item => item.tamanio_empresa),
                datasets: [{
                    data: tamanioData.map(item => item.total),
                    backgroundColor: [
                        '#2563eb',
                        '#10b981',
                        '#f59e0b',
                        '#ef4444',
                        '#8b5cf6'
                    ],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            font: {
                                size: 12
                            }
                        }
                    }
                }
            }
        });

        // Gráfica de Meses
        const mesesLabels = mesesData.map(item => {
            const [year, month] = item.mes.split('-');
            const meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
            return meses[parseInt(month) - 1] + ' ' + year;
        });

        const ctxMeses = document.getElementById('mesesChart').getContext('2d');
        new Chart(ctxMeses, {
            type: 'line',
            data: {
                labels: mesesLabels,
                datasets: [{
                    label: 'Empresas Registradas',
                    data: mesesData.map(item => item.total),
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.1)',
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#2563eb',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        // Funciones de exportación
        function exportarPDF() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF('p', 'mm', 'a4');
            
            // Título
            doc.setFontSize(20);
            doc.setTextColor(37, 99, 235);
            doc.text('Panel de Estadísticas - Manager', 105, 20, { align: 'center' });
            
            doc.setFontSize(10);
            doc.setTextColor(100);
            doc.text('Generado el: ' + new Date().toLocaleDateString('es-MX', { 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            }), 105, 28, { align: 'center' });
            
            // Estadísticas generales
            doc.setFontSize(14);
            doc.setTextColor(0);
            doc.text('Estadísticas Generales', 20, 40);
            
            doc.setFontSize(10);
            let y = 50;
            const stats = [
                { label: 'Total de Empresas', value: '<?php echo number_format($total_empresas); ?>' },
                { label: 'Registradas Hoy', value: '<?php echo number_format($empresas_hoy); ?>' },
                { label: 'Esta Semana', value: '<?php echo number_format($empresas_semana); ?>' },
                { label: 'Este Mes', value: '<?php echo number_format($empresas_mes); ?>' },
                { label: 'Últimos 30 Días', value: '<?php echo number_format($empresas_30dias); ?>' }
            ];
            
            stats.forEach(stat => {
                doc.setTextColor(100);
                doc.text(stat.label + ':', 25, y);
                doc.setTextColor(37, 99, 235);
                doc.setFont(undefined, 'bold');
                doc.text(stat.value, 80, y);
                doc.setFont(undefined, 'normal');
                y += 8;
            });
            
            // Empresas por categoría
            y += 10;
            doc.setFontSize(14);
            doc.setTextColor(0);
            doc.text('Top 10 Categorías', 20, y);
            y += 10;
            
            doc.setFontSize(9);
            categoriasData.slice(0, 10).forEach((item, index) => {
                if (y > 260) {
                    doc.addPage();
                    y = 20;
                }
                doc.setTextColor(100);
                const categoria = item.categorias.length > 35 ? item.categorias.substring(0, 35) + '...' : item.categorias;
                doc.text((index + 1) + '. ' + categoria, 25, y);
                doc.setTextColor(37, 99, 235);
                doc.text(item.total.toString(), 170, y);
                y += 7;
            });
            
            // Empresas por tamaño
            if (y > 200) {
                doc.addPage();
                y = 20;
            } else {
                y += 10;
            }
            
            doc.setFontSize(14);
            doc.setTextColor(0);
            doc.text('Distribución por Tamaño', 20, y);
            y += 10;
            
            doc.setFontSize(10);
            tamanioData.forEach(item => {
                doc.setTextColor(100);
                doc.text(item.tamanio_empresa + ':', 25, y);
                doc.setTextColor(37, 99, 235);
                doc.text(item.total.toString(), 170, y);
                y += 8;
            });
            
            // Guardar PDF
            doc.save('estadisticas-manager-' + new Date().getTime() + '.pdf');
        }
        
        function exportarExcel() {
            const wb = XLSX.utils.book_new();
            
            // Hoja 1: Estadísticas generales
            const wsData1 = [
                ['PANEL DE ESTADÍSTICAS - MANAGER'],
                ['Generado el: ' + new Date().toLocaleDateString('es-MX', { 
                    year: 'numeric', 
                    month: 'long', 
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                })],
                [],
                ['ESTADÍSTICAS GENERALES'],
                ['Concepto', 'Cantidad'],
                ['Total de Empresas', <?php echo $total_empresas; ?>],
                ['Registradas Hoy', <?php echo $empresas_hoy; ?>],
                ['Esta Semana', <?php echo $empresas_semana; ?>],
                ['Este Mes', <?php echo $empresas_mes; ?>],
                ['Últimos 30 Días', <?php echo $empresas_30dias; ?>]
            ];
            const ws1 = XLSX.utils.aoa_to_sheet(wsData1);
            
            // Ajustar ancho de columnas
            ws1['!cols'] = [{ wch: 25 }, { wch: 15 }];
            
            XLSX.utils.book_append_sheet(wb, ws1, 'Estadísticas Generales');
            
            // Hoja 2: Empresas por categoría
            const wsData2 = [
                ['EMPRESAS POR CATEGORÍA'],
                [],
                ['Categoría', 'Cantidad']
            ];
            categoriasData.forEach(item => {
                wsData2.push([item.categorias, item.total]);
            });
            const ws2 = XLSX.utils.aoa_to_sheet(wsData2);
            ws2['!cols'] = [{ wch: 45 }, { wch: 12 }];
            XLSX.utils.book_append_sheet(wb, ws2, 'Por Categoría');
            
            // Hoja 3: Empresas por tamaño
            const wsData3 = [
                ['EMPRESAS POR TAMAÑO'],
                [],
                ['Tamaño', 'Cantidad']
            ];
            tamanioData.forEach(item => {
                wsData3.push([item.tamanio_empresa, item.total]);
            });
            const ws3 = XLSX.utils.aoa_to_sheet(wsData3);
            ws3['!cols'] = [{ wch: 30 }, { wch: 12 }];
            XLSX.utils.book_append_sheet(wb, ws3, 'Por Tamaño');
            
            // Hoja 4: Registros por mes
            const wsData4 = [
                ['REGISTROS POR MES (ÚLTIMOS 6 MESES)'],
                [],
                ['Mes', 'Cantidad']
            ];
            mesesData.forEach(item => {
                const [year, month] = item.mes.split('-');
                const meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
                const mesNombre = meses[parseInt(month) - 1] + ' ' + year;
                wsData4.push([mesNombre, item.total]);
            });
            const ws4 = XLSX.utils.aoa_to_sheet(wsData4);
            ws4['!cols'] = [{ wch: 20 }, { wch: 12 }];
            XLSX.utils.book_append_sheet(wb, ws4, 'Por Mes');
            
            // Guardar archivo
            XLSX.writeFile(wb, 'estadisticas-manager-' + new Date().getTime() + '.xlsx');
        }
    </script>
</body>
</html>