<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$_SESSION['admin_id'] = 1;
$_SESSION['nombre_usuario'] = 'Administrador';
$_SESSION['tipo_usuario'] = 'admin';

require_once 'functions.php';

$empresa_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($empresa_id <= 0) {
    header("Location: panel-admin.php");
    exit;
}

$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener información completa de la empresa
$query = "SELECT 
    e.*,
    ru.nombre_usuario as registrado_por,
    ru.email as email_registro,
    ru.telefono as telefono_registro,
    COUNT(DISTINCT v.id) as total_vacantes,
    COUNT(DISTINCT CASE WHEN v.estado = 'activa' THEN v.id END) as vacantes_activas,
    COUNT(DISTINCT p.perfil_id) as total_candidatos
FROM empresas e
JOIN registro_usuarios ru ON e.usuario_id = ru.id
LEFT JOIN vacantes v ON e.id = v.empresa_id
LEFT JOIN postulaciones p ON v.id = p.vacante_id
WHERE e.id = ? AND e.activo = 1
GROUP BY e.id";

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
$stmt->close();

function formatearFecha($fecha) {
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'No disponible';
    }
    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'No disponible';
    }
    return $fecha_dt->format('d/m/Y H:i');
}

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($empresa['nombre_empresa']); ?> | Admin</title>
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

        .header-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
        }

        .banner {
            height: 200px;
            background: linear-gradient(135deg, #2563eb 0%, #00c6ff 100%);
            position: relative;
        }

        .logo-empresa-container {
            position: absolute;
            bottom: -60px;
            left: 30px;
        }

        .logo-empresa {
            width: 140px;
            height: 140px;
            border-radius: 20px;
            background: white;
            padding: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .logo-empresa img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .logo-placeholder {
            font-size: 3rem;
            font-weight: 700;
            color: #2563eb;
        }

        .header-info {
            padding: 70px 30px 30px 30px;
        }

        .empresa-nombre {
            font-size: 2rem;
            font-weight: 700;
            color: #2a2a5a;
            margin-bottom: 0.5rem;
        }

        .empresa-categoria {
            color: #6b7280;
            font-size: 1rem;
            margin-bottom: 1rem;
        }

        .stats-row {
            display: flex;
            gap: 2rem;
            margin-top: 1.5rem;
        }

        .stat-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: #eff6ff;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #2563eb;
        }

        .stat-info h4 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2563eb;
        }

        .stat-info p {
            font-size: 0.85rem;
            color: #6b7280;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .info-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .info-card-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #e0e7ff;
        }

        .info-card-title i {
            color: #2563eb;
        }

        .info-item {
            margin-bottom: 1.25rem;
        }

        .info-item:last-child {
            margin-bottom: 0;
        }

        .info-label {
            font-size: 0.85rem;
            color: #6b7280;
            margin-bottom: 0.25rem;
            font-weight: 500;
        }

        .info-value {
            font-size: 0.95rem;
            color: #2a2a5a;
            font-weight: 500;
        }

        .info-value a {
            color: #2563eb;
            text-decoration: none;
        }

        .info-value a:hover {
            text-decoration: underline;
        }

        .social-links {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .social-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: #f8fafc;
            border-radius: 10px;
            color: #2563eb;
            text-decoration: none;
            transition: all 0.3s;
            border: 1px solid #e0e7ff;
        }

        .social-link:hover {
            background: #eff6ff;
            transform: translateY(-2px);
        }

        .descripcion-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
        }

        .descripcion-content {
            color: #4b5563;
            line-height: 1.6;
        }

        .btn-accion {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 12px 24px;
            background: linear-gradient(90deg, #2563eb, #00c6ff);
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s;
            cursor: pointer;
        }

        .btn-accion:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(37, 99, 235, 0.3);
        }

        .btn-secondary {
            background: #6b7280;
        }

        .btn-secondary:hover {
            background: #4b5563;
        }

        .actions-bar {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 2rem;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
            }

            .contenido {
                padding: 15px 10px;
            }

            .banner {
                height: 150px;
            }

            .logo-empresa-container {
                bottom: -50px;
                left: 15px;
            }

            .logo-empresa {
                width: 100px;
                height: 100px;
            }

            .header-info {
                padding: 60px 15px 20px 15px;
            }

            .empresa-nombre {
                font-size: 1.5rem;
            }

            .stats-row {
                flex-direction: column;
                gap: 1rem;
            }

            .info-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .info-card {
                padding: 20px 15px;
            }

            .actions-bar {
                flex-direction: column;
            }

            .btn-accion {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar-admin.php'; ?>
    <?php include 'userbar-admin.php'; ?>

    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-card">
                <div class="banner">
                    <div class="logo-empresa-container">
                        <div class="logo-empresa">
                            <?php if (!empty($empresa['logo']) && file_exists($empresa['logo'])): ?>
                                <img src="<?php echo htmlspecialchars($empresa['logo']); ?>" alt="Logo">
                            <?php else: ?>
                                <div class="logo-placeholder">
                                    <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 2)); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="header-info">
                    <h1 class="empresa-nombre"><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></h1>
                    <?php if (!empty($empresa['categorias'])): ?>
                        <div class="empresa-categoria">
                            <i class="fas fa-tag"></i> <?php echo htmlspecialchars($empresa['categorias']); ?>
                        </div>
                    <?php endif; ?>

                    <div class="stats-row">
                        <div class="stat-item">
                            <div class="stat-icon">
                                <i class="fas fa-briefcase"></i>
                            </div>
                            <div class="stat-info">
                                <h4><?php echo $empresa['total_vacantes']; ?></h4>
                                <p>Vacantes Totales</p>
                            </div>
                        </div>

                        <div class="stat-item">
                            <div class="stat-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <div class="stat-info">
                                <h4><?php echo $empresa['vacantes_activas']; ?></h4>
                                <p>Vacantes Activas</p>
                            </div>
                        </div>

                        <div class="stat-item">
                            <div class="stat-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-info">
                                <h4><?php echo $empresa['total_candidatos']; ?></h4>
                                <p>Candidatos</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($empresa['descripcion'])): ?>
            <div class="descripcion-card">
                <h2 class="info-card-title">
                    <i class="fas fa-align-left"></i> Descripción de la Empresa
                </h2>
                <div class="descripcion-content">
                    <?php echo $empresa['descripcion']; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="info-grid">
                <div class="info-card">
                    <h3 class="info-card-title">
                        <i class="fas fa-address-card"></i> Datos de Contacto
                    </h3>
                    
                    <div class="info-item">
                        <div class="info-label">Email</div>
                        <div class="info-value">
                            <a href="mailto:<?php echo htmlspecialchars($empresa['email']); ?>">
                                <?php echo htmlspecialchars($empresa['email']); ?>
                            </a>
                        </div>
                    </div>

                    <?php if (!empty($empresa['telefono'])): ?>
                    <div class="info-item">
                        <div class="info-label">Teléfono</div>
                        <div class="info-value">
                            <a href="tel:<?php echo htmlspecialchars($empresa['telefono']); ?>">
                                <?php echo htmlspecialchars($empresa['telefono']); ?>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($empresa['pagina_web'])): ?>
                    <div class="info-item">
                        <div class="info-label">Página Web</div>
                        <div class="info-value">
                            <a href="<?php echo htmlspecialchars($empresa['pagina_web']); ?>" target="_blank">
                                <?php echo htmlspecialchars($empresa['pagina_web']); ?> <i class="fas fa-external-link-alt"></i>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($empresa['direccion'])): ?>
                    <div class="info-item">
                        <div class="info-label">Dirección</div>
                        <div class="info-value"><?php echo htmlspecialchars($empresa['direccion']); ?></div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($empresa['ubicacion'])): ?>
                    <div class="info-item">
                        <div class="info-label">Ubicación</div>
                        <div class="info-value"><?php echo htmlspecialchars($empresa['ubicacion']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="info-card">
                    <h3 class="info-card-title">
                        <i class="fas fa-info-circle"></i> Información General
                    </h3>
                    
                    <?php if (!empty($empresa['anio_fundacion'])): ?>
                    <div class="info-item">
                        <div class="info-label">Año de Fundación</div>
                        <div class="info-value"><?php echo htmlspecialchars($empresa['anio_fundacion']); ?></div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($empresa['tamanio_empresa'])): ?>
                    <div class="info-item">
                        <div class="info-label">Tamaño de Empresa</div>
                        <div class="info-value"><?php echo htmlspecialchars($empresa['tamanio_empresa']); ?></div>
                    </div>
                    <?php endif; ?>

                    <div class="info-item">
                        <div class="info-label">Plan</div>
                        <div class="info-value"><?php echo ucfirst(htmlspecialchars($empresa['plan'])); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Fecha de Registro</div>
                        <div class="info-value"><?php echo formatearFecha($empresa['fecha_creacion']); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Última Actualización</div>
                        <div class="info-value"><?php echo formatearFecha($empresa['fecha_actualizacion']); ?></div>
                    </div>
                </div>

                <div class="info-card">
                    <h3 class="info-card-title">
                        <i class="fas fa-user"></i> Registro de Usuario
                    </h3>
                    
                    <div class="info-item">
                        <div class="info-label">Usuario ID</div>
                        <div class="info-value"><?php echo htmlspecialchars($empresa['usuario_id']); ?></div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">Registrado por</div>
                        <div class="info-value"><?php echo htmlspecialchars($empresa['registrado_por']); ?></div>
                    </div>
                </div>

                <?php if (!empty($empresa['facebook']) || !empty($empresa['instagram']) || !empty($empresa['x']) || !empty($empresa['tiktok'])): ?>
                <div class="info-card">
                    <h3 class="info-card-title">
                        <i class="fas fa-share-nodes"></i> Redes Sociales
                    </h3>
                    
                    <div class="social-links">
                        <?php if (!empty($empresa['facebook'])): ?>
                        <a href="<?php echo htmlspecialchars($empresa['facebook']); ?>" target="_blank" class="social-link">
                            <i class="fab fa-facebook"></i> Facebook
                        </a>
                        <?php endif; ?>

                        <?php if (!empty($empresa['instagram'])): ?>
                        <a href="<?php echo htmlspecialchars($empresa['instagram']); ?>" target="_blank" class="social-link">
                            <i class="fab fa-instagram"></i> Instagram
                        </a>
                        <?php endif; ?>

                        <?php if (!empty($empresa['x'])): ?>
                        <a href="<?php echo htmlspecialchars($empresa['x']); ?>" target="_blank" class="social-link">
                            <i class="fab fa-x-twitter"></i> X (Twitter)
                        </a>
                        <?php endif; ?>

                        <?php if (!empty($empresa['tiktok'])): ?>
                        <a href="<?php echo htmlspecialchars($empresa['tiktok']); ?>" target="_blank" class="social-link">
                            <i class="fab fa-tiktok"></i> TikTok
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="actions-bar">
                <?php if ($empresa['total_vacantes'] > 0): ?>
                <a href="admin-vacantes.php?empresa_id=<?php echo $empresa['id']; ?>" class="btn-accion">
                    <i class="fas fa-briefcase"></i> Ver Vacantes
                </a>
                <?php endif; ?>
                <a href="panel-admin.php" class="btn-accion btn-secondary">
                    <i class="fas fa-arrow-left"></i> Volver al Panel
                </a>
            </div>
        </div>
    </div>
</body>
</html>