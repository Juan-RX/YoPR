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

// Crear tabla de configuración si no existe
$sql_create_table = "CREATE TABLE IF NOT EXISTS configuracion_index (
    id INT PRIMARY KEY AUTO_INCREMENT,
    modo_aleatorio TINYINT(1) DEFAULT 1,
    vacante_1_id INT NULL,
    vacante_2_id INT NULL,
    vacante_3_id INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";
$conexion->query($sql_create_table);

// Insertar configuración por defecto si no existe
$check_config = $conexion->query("SELECT * FROM configuracion_index LIMIT 1");
if ($check_config->num_rows === 0) {
    $conexion->query("INSERT INTO configuracion_index (modo_aleatorio) VALUES (1)");
}

// Obtener configuración actual
$config_query = $conexion->query("SELECT * FROM configuracion_index LIMIT 1");
$config = $config_query->fetch_assoc();

// Obtener todas las vacantes activas para el selector
$vacantes_query = "
    SELECT v.id, v.titulo, e.nombre_empresa, v.ciudad, v.tipo
    FROM vacantes v
    JOIN empresas e ON v.empresa_id = e.id
    WHERE v.estado = 'activa' AND v.fecha_expiracion >= CURDATE()
    ORDER BY v.fecha_publicacion DESC";
$vacantes_result = $conexion->query($vacantes_query);

$vacantes_disponibles = [];
if ($vacantes_result && $vacantes_result->num_rows > 0) {
    while ($row = $vacantes_result->fetch_assoc()) {
        $vacantes_disponibles[] = $row;
    }
}

// Obtener detalles de las vacantes seleccionadas
$vacantes_seleccionadas = [];
for ($i = 1; $i <= 3; $i++) {
    if (!empty($config["vacante_{$i}_id"])) {
        $vacante_id = $config["vacante_{$i}_id"];
        $vacante_query = $conexion->query("
            SELECT v.id, v.titulo, e.nombre_empresa, v.ciudad, v.tipo, e.logo
            FROM vacantes v
            JOIN empresas e ON v.empresa_id = e.id
            WHERE v.id = $vacante_id
        ");
        if ($vacante_query && $vacante_query->num_rows > 0) {
            $vacantes_seleccionadas[$i] = $vacante_query->fetch_assoc();
        }
    }
}

// Manejar actualizaciones AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    if ($_POST['action'] === 'toggle_modo') {
        $nuevo_modo = $_POST['modo_aleatorio'] == '1' ? 1 : 0;
        $update = $conexion->prepare("UPDATE configuracion_index SET modo_aleatorio = ? WHERE id = 1");
        $update->bind_param("i", $nuevo_modo);
        
        if ($update->execute()) {
            echo json_encode(['success' => true, 'modo' => $nuevo_modo]);
        } else {
            echo json_encode(['success' => false, 'error' => $conexion->error]);
        }
        exit;
    }
    
    if ($_POST['action'] === 'actualizar_vacantes') {
        $vacante_1 = !empty($_POST['vacante_1']) ? intval($_POST['vacante_1']) : null;
        $vacante_2 = !empty($_POST['vacante_2']) ? intval($_POST['vacante_2']) : null;
        $vacante_3 = !empty($_POST['vacante_3']) ? intval($_POST['vacante_3']) : null;
        
        $update = $conexion->prepare("UPDATE configuracion_index SET vacante_1_id = ?, vacante_2_id = ?, vacante_3_id = ? WHERE id = 1");
        $update->bind_param("iii", $vacante_1, $vacante_2, $vacante_3);
        
        if ($update->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $conexion->error]);
        }
        exit;
    }
    
    // Nuevo endpoint para obtener detalles de vacante para preview
    if ($_POST['action'] === 'obtener_vacante') {
        $vacante_id = intval($_POST['vacante_id']);
        
        if ($vacante_id > 0) {
            $query = $conexion->prepare("
                SELECT v.id, v.titulo, e.nombre_empresa, v.ciudad, v.tipo, e.logo
                FROM vacantes v
                JOIN empresas e ON v.empresa_id = e.id
                WHERE v.id = ?
            ");
            $query->bind_param("i", $vacante_id);
            $query->execute();
            $result = $query->get_result();
            
            if ($result->num_rows > 0) {
                $vacante = $result->fetch_assoc();
                echo json_encode(['success' => true, 'vacante' => $vacante]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Vacante no encontrada']);
            }
        } else {
            echo json_encode(['success' => true, 'vacante' => null]);
        }
        exit;
    }
}

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración | Admin</title>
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
        }

        .config-card {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 25px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .config-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
        }

        .config-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #e0e7ff;
        }

        .config-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #2a2a5a;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .config-description {
            color: #6b7280;
            font-size: 0.95rem;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background: #f8fafc;
            border-left: 4px solid #2563eb;
            border-radius: 8px;
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
        }

        .config-description i {
            color: #2563eb;
            margin-top: 0.2rem;
            font-size: 1.1rem;
        }

        /* Subsecciones */
        .config-subsection {
            margin-top: 2rem;
            padding: 1.5rem;
            background: #f8fafc;
            border-radius: 12px;
            border: 1px solid #e0e7ff;
        }

        .subsection-header {
            margin-bottom: 1.5rem;
        }

        .subsection-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #2a2a5a;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
        }

        .subsection-title i {
            color: #2563eb;
        }

        .subsection-description {
            color: #6b7280;
            font-size: 0.9rem;
            margin-top: 0.5rem;
        }

        .preview-section {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 2px dashed #d1d5db;
        }

        /* Switch Toggle */
        .switch-container {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem;
            background: white;
            border-radius: 10px;
            border: 2px solid #e0e7ff;
            transition: all 0.3s ease;
        }

        .switch-container:hover {
            border-color: #2563eb;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.1);
        }

        .switch-info {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .switch-description {
            font-size: 0.85rem;
            color: #6b7280;
        }

        .switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 34px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 26px;
            width: 26px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: #2563eb;
        }

        input:checked + .slider:before {
            transform: translateX(26px);
        }

        .switch-label {
            font-weight: 500;
            color: #4b5563;
        }

        /* Selector de vacantes */
        .vacantes-selector {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }

        .vacante-select-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .vacante-select-label {
            font-weight: 600;
            color: #2a2a5a;
            font-size: 0.95rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .vacante-select-label i {
            color: #f59e0b;
            font-size: 0.9rem;
        }

        .select-wrapper {
            position: relative;
        }

        .select-icon {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #2563eb;
            pointer-events: none;
            transition: transform 0.3s ease;
        }

        .select-wrapper:hover .select-icon {
            transform: translateY(-50%) scale(1.1);
        }

        .vacante-select {
            width: 100%;
            padding: 14px 45px 14px 15px;
            border: 2px solid #e0e7ff;
            border-radius: 12px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: white;
            color: #2a2a5a;
            cursor: pointer;
            appearance: none;
            font-weight: 500;
        }

        .vacante-select:hover {
            border-color: #2563eb;
            background: #f8fafc;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.1);
        }

        .vacante-select:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .vacante-select option {
            padding: 12px;
            background: white;
            color: #2a2a5a;
        }

        .vacante-select option:hover {
            background: #f8fafc;
        }

        /* Preview de vacantes seleccionadas */
        .vacantes-preview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-top: 2rem;
        }

        .preview-card {
            background: linear-gradient(135deg, #f5f7ff 0%, #e6f0ff 100%);
            border-radius: 12px;
            padding: 1.5rem;
            border: 2px solid #e0e7ff;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .preview-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(180deg, #2563eb, #00c6ff);
        }

        .preview-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .preview-logo {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            color: #2563eb;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .preview-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 10px;
        }

        .preview-info h4 {
            font-size: 1rem;
            color: #2a2a5a;
            margin-bottom: 0.25rem;
        }

        .preview-info p {
            font-size: 0.85rem;
            color: #6b7280;
        }

        .preview-details {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            margin-top: 0.75rem;
        }

        .preview-tag {
            background: white;
            padding: 0.375rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            color: #4b5563;
            border: 1px solid #e0e7ff;
        }

        .empty-preview {
            background: #f9fafb;
            border: 2px dashed #d1d5db;
            border-radius: 12px;
            padding: 2rem;
            text-align: center;
            color: #9ca3af;
            transition: all 0.3s ease;
        }

        .empty-preview i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            opacity: 0.5;
        }

        .loading-preview {
            background: #f5f7ff;
            border: 2px dashed #2563eb;
            animation: pulse 1.5s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.5;
            }
        }

        /* Botones */
        .action-buttons {
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 2px dashed #d1d5db;
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
        }

        .btn-guardar {
            background: linear-gradient(90deg, #2563eb, #00c6ff);
            color: white;
            border: none;
            border-radius: 12px;
            padding: 14px 32px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-guardar:hover {
            background: linear-gradient(90deg, #1d4ed8, #0099cc);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4);
        }

        .btn-guardar:active {
            transform: translateY(0);
        }

        .btn-guardar:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .btn-guardar i {
            font-size: 1.1rem;
        }

        /* Estado badge */
        .estado-badge {
            padding: 0.375rem 0.875rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .estado-aleatorio {
            background: #dcfce7;
            color: #166534;
        }

        .estado-manual {
            background: #fef3c7;
            color: #92400e;
        }

        /* Mobile */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
            }

            .contenido {
                padding: 15px 10px;
            }

            .header-seccion {
                padding: 15px 15px 20px 15px;
                margin-bottom: 15px;
            }

            .titulo {
                font-size: 1.3rem;
            }

            .config-card {
                padding: 15px;
            }

            .config-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .config-subsection {
                padding: 1rem;
            }

            .switch-container {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .vacantes-selector,
            .vacantes-preview {
                grid-template-columns: 1fr;
            }

            .action-buttons {
                justify-content: center;
            }

            .btn-guardar {
                width: 100%;
                justify-content: center;
            }

            .subsection-title {
                font-size: 1rem;
            }

            .estado-badge {
                align-self: flex-start;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar-admin.php'; ?>
    <?php include 'userbar-admin.php'; ?>

    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <div class="breadcrumb">
                    <a href="panel-admin.php">
                        <i class="fas fa-shield-halved"></i> Panel de Administración
                    </a>
                    <span class="breadcrumb-separator">›</span>
                    <span>Configuración</span>
                </div>

                <h1 class="titulo">
                    <i class="fas fa-cog"></i>
                    Configuración del Sistema
                </h1>
            </div>

            <!-- Sección: Cards en Inicio (Home) -->
            <div class="config-card">
                <div class="config-header">
                    <div>
                        <h2 class="config-title">
                            <i class="fas fa-home"></i>
                            Cards en Inicio (Home)
                        </h2>
                    </div>
                    <span class="estado-badge <?php echo $config['modo_aleatorio'] ? 'estado-aleatorio' : 'estado-manual'; ?>">
                        <?php echo $config['modo_aleatorio'] ? 'Modo Aleatorio' : 'Modo Manual'; ?>
                    </span>
                </div>

                <p class="config-description">
                    <i class="fas fa-info-circle"></i> Configura las 3 vacantes destacadas que aparecen en la sección de "Trabajos Recomendados" de la página principal. 
                    Puedes elegir entre modo aleatorio (el sistema selecciona automáticamente) o modo manual (tú eliges específicamente cuáles mostrar).
                </p>

                <div class="config-subsection">
                    <div class="subsection-header">
                        <h3 class="subsection-title">
                            <i class="fas fa-toggle-on"></i> Modo de Selección
                        </h3>
                    </div>

                    <div class="switch-container">
                        <div class="switch-info">
                            <span class="switch-label">Modo Aleatorio</span>
                            <span class="switch-description">El sistema selecciona 3 vacantes activas al azar</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" id="modoAleatorioSwitch" <?php echo $config['modo_aleatorio'] ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>

                <div id="seleccionManual" class="config-subsection" style="<?php echo $config['modo_aleatorio'] ? 'display: none;' : ''; ?>">
                    <div class="subsection-header">
                        <h3 class="subsection-title">
                            <i class="fas fa-hand-pointer"></i> Selección Manual de Vacantes
                        </h3>
                        <p class="subsection-description">Elige exactamente las 3 vacantes que deseas destacar en el inicio</p>
                    </div>
                    
                    <div class="vacantes-selector">
                        <div class="vacante-select-group">
                            <label class="vacante-select-label">
                                <i class="fas fa-star"></i> Vacante Destacada #1
                            </label>
                            <div class="select-wrapper">
                                <select class="vacante-select" id="vacante1" name="vacante_1" data-slot="1">
                                    <option value="">Seleccionar vacante...</option>
                                    <?php foreach ($vacantes_disponibles as $vac): ?>
                                        <option value="<?php echo $vac['id']; ?>" <?php echo (isset($config['vacante_1_id']) && $config['vacante_1_id'] == $vac['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($vac['titulo']); ?> - <?php echo htmlspecialchars($vac['nombre_empresa']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <i class="fas fa-chevron-down select-icon"></i>
                            </div>
                        </div>

                        <div class="vacante-select-group">
                            <label class="vacante-select-label">
                                <i class="fas fa-star"></i> Vacante Destacada #2
                            </label>
                            <div class="select-wrapper">
                                <select class="vacante-select" id="vacante2" name="vacante_2" data-slot="2">
                                    <option value="">Seleccionar vacante...</option>
                                    <?php foreach ($vacantes_disponibles as $vac): ?>
                                        <option value="<?php echo $vac['id']; ?>" <?php echo (isset($config['vacante_2_id']) && $config['vacante_2_id'] == $vac['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($vac['titulo']); ?> - <?php echo htmlspecialchars($vac['nombre_empresa']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <i class="fas fa-chevron-down select-icon"></i>
                            </div>
                        </div>

                        <div class="vacante-select-group">
                            <label class="vacante-select-label">
                                <i class="fas fa-star"></i> Vacante Destacada #3
                            </label>
                            <div class="select-wrapper">
                                <select class="vacante-select" id="vacante3" name="vacante_3" data-slot="3">
                                    <option value="">Seleccionar vacante...</option>
                                    <?php foreach ($vacantes_disponibles as $vac): ?>
                                        <option value="<?php echo $vac['id']; ?>" <?php echo (isset($config['vacante_3_id']) && $config['vacante_3_id'] == $vac['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($vac['titulo']); ?> - <?php echo htmlspecialchars($vac['nombre_empresa']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <i class="fas fa-chevron-down select-icon"></i>
                            </div>
                        </div>
                    </div>

                    <div class="preview-section">
                        <div class="subsection-header">
                            <h3 class="subsection-title">
                                <i class="fas fa-eye"></i> Vista Previa
                            </h3>
                            <p class="subsection-description">Así se verán las vacantes seleccionadas en la página principal</p>
                        </div>

                        <div class="vacantes-preview" id="preview">
                            <?php for ($i = 1; $i <= 3; $i++): ?>
                                <div class="preview-slot" data-slot="<?php echo $i; ?>">
                                    <?php if (isset($vacantes_seleccionadas[$i])): 
                                        $vac = $vacantes_seleccionadas[$i];
                                    ?>
                                        <div class="preview-card">
                                            <div class="preview-header">
                                                <div class="preview-logo">
                                                    <?php if (!empty($vac['logo']) && file_exists($vac['logo'])): ?>
                                                        <img src="<?php echo htmlspecialchars($vac['logo']); ?>" alt="Logo">
                                                    <?php else: ?>
                                                        <?php echo strtoupper(substr($vac['nombre_empresa'], 0, 2)); ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="preview-info">
                                                    <h4><?php echo htmlspecialchars($vac['titulo']); ?></h4>
                                                    <p><?php echo htmlspecialchars($vac['nombre_empresa']); ?></p>
                                                </div>
                                            </div>
                                            <div class="preview-details">
                                                <span class="preview-tag"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($vac['ciudad']); ?></span>
                                                <span class="preview-tag"><i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($vac['tipo']); ?></span>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="empty-preview">
                                            <i class="fas fa-plus-circle"></i>
                                            <p>Selecciona una vacante</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <div class="action-buttons">
                        <button class="btn-guardar" id="btnGuardar">
                            <i class="fas fa-save"></i> Guardar Configuración
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            // Toggle entre modo aleatorio y manual
            $('#modoAleatorioSwitch').on('change', function() {
                const modoAleatorio = $(this).is(':checked') ? 1 : 0;
                
                $.ajax({
                    url: 'admin_configuracion.php',
                    method: 'POST',
                    data: {
                        action: 'toggle_modo',
                        modo_aleatorio: modoAleatorio
                    },
                    success: function(response) {
                        if (response.success) {
                            if (modoAleatorio) {
                                $('#seleccionManual').slideUp();
                                $('.estado-badge')
                                    .removeClass('estado-manual')
                                    .addClass('estado-aleatorio')
                                    .text('Modo Aleatorio');
                            } else {
                                $('#seleccionManual').slideDown();
                                $('.estado-badge')
                                    .removeClass('estado-aleatorio')
                                    .addClass('estado-manual')
                                    .text('Modo Manual');
                            }
                            
                            Swal.fire({
                                icon: 'success',
                                title: '¡Configuración actualizada!',
                                text: modoAleatorio ? 'Modo aleatorio activado' : 'Modo manual activado',
                                timer: 2000,
                                showConfirmButton: false
                            });
                        }
                    },
                    error: function() {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'No se pudo actualizar la configuración'
                        });
                        $('#modoAleatorioSwitch').prop('checked', !modoAleatorio);
                    }
                });
            });

            // Actualizar preview cuando cambian los selects
            $('.vacante-select').on('change', function() {
                const slot = $(this).data('slot');
                const vacanteId = $(this).val();
                actualizarPreview(slot, vacanteId);
            });

            // Guardar vacantes seleccionadas
            $('#btnGuardar').on('click', function() {
                const vacante1 = $('#vacante1').val();
                const vacante2 = $('#vacante2').val();
                const vacante3 = $('#vacante3').val();

                $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Guardando...');

                $.ajax({
                    url: 'admin_configuracion.php',
                    method: 'POST',
                    data: {
                        action: 'actualizar_vacantes',
                        vacante_1: vacante1,
                        vacante_2: vacante2,
                        vacante_3: vacante3
                    },
                    success: function(response) {
                        if (response.success) {
                            Swal.fire({
                                icon: 'success',
                                title: '¡Guardado exitoso!',
                                text: 'Las vacantes destacadas han sido actualizadas',
                                timer: 2000,
                                showConfirmButton: false
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'No se pudieron guardar los cambios'
                            });
                        }
                        $('#btnGuardar').prop('disabled', false).html('<i class="fas fa-save"></i> Guardar Configuración');
                    },
                    error: function() {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Error al procesar la solicitud'
                        });
                        $('#btnGuardar').prop('disabled', false).html('<i class="fas fa-save"></i> Guardar Configuración');
                    }
                });
            });

            // Función para actualizar la vista previa en tiempo real
            function actualizarPreview(slot, vacanteId) {
                const $previewSlot = $(`.preview-slot[data-slot="${slot}"]`);
                
                // Mostrar estado de carga
                $previewSlot.html(`
                    <div class="empty-preview loading-preview">
                        <i class="fas fa-spinner fa-spin"></i>
                        <p>Cargando...</p>
                    </div>
                `);

                if (!vacanteId || vacanteId === '') {
                    // Si no hay vacante seleccionada, mostrar el estado vacío
                    setTimeout(() => {
                        $previewSlot.html(`
                            <div class="empty-preview">
                                <i class="fas fa-plus-circle"></i>
                                <p>Selecciona una vacante</p>
                            </div>
                        `);
                    }, 300);
                    return;
                }

                // Obtener los detalles de la vacante
                $.ajax({
                    url: 'admin_configuracion.php',
                    method: 'POST',
                    data: {
                        action: 'obtener_vacante',
                        vacante_id: vacanteId
                    },
                    success: function(response) {
                        if (response.success && response.vacante) {
                            const vac = response.vacante;
                            
                            // Crear el logo
                            let logoHtml;
                            if (vac.logo && vac.logo !== '') {
                                logoHtml = `<img src="${escapeHtml(vac.logo)}" alt="Logo">`;
                            } else {
                                const iniciales = vac.nombre_empresa.substring(0, 2).toUpperCase();
                                logoHtml = iniciales;
                            }

                            // Construir el HTML de la preview card
                            const cardHtml = `
                                <div class="preview-card">
                                    <div class="preview-header">
                                        <div class="preview-logo">
                                            ${logoHtml}
                                        </div>
                                        <div class="preview-info">
                                            <h4>${escapeHtml(vac.titulo)}</h4>
                                            <p>${escapeHtml(vac.nombre_empresa)}</p>
                                        </div>
                                    </div>
                                    <div class="preview-details">
                                        <span class="preview-tag"><i class="fas fa-map-marker-alt"></i> ${escapeHtml(vac.ciudad)}</span>
                                        <span class="preview-tag"><i class="fas fa-briefcase"></i> ${escapeHtml(vac.tipo)}</span>
                                    </div>
                                </div>
                            `;

                            // Actualizar el preview con animación
                            $previewSlot.fadeOut(200, function() {
                                $(this).html(cardHtml).fadeIn(300);
                            });
                        } else {
                            $previewSlot.html(`
                                <div class="empty-preview">
                                    <i class="fas fa-exclamation-circle"></i>
                                    <p>Error al cargar la vacante</p>
                                </div>
                            `);
                        }
                    },
                    error: function() {
                        $previewSlot.html(`
                            <div class="empty-preview">
                                <i class="fas fa-exclamation-triangle"></i>
                                <p>Error de conexión</p>
                            </div>
                        `);
                    }
                });
            }

            // Función helper para escapar HTML y prevenir XSS
            function escapeHtml(text) {
                const map = {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                };
                return text.replace(/[&<>"']/g, m => map[m]);
            }
        });
    </script>
</body>
</html>