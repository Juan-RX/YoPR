<?php
// Enable all error reporting
ini_set('display_errors', 1); ini_set('display_startup_errors', 1); error_reporting(E_ALL);

require_once 'functions.php';
include './navbar.php';

// Verificar si se proporcionó un ID de empresa
if (!isset($_GET['id'])) {
    header("Location: listado_empresas.php");
    exit;
}

$empresa_id = $_GET['id'];

// Conectar a la base de datos
$conexion = conectarDB();

// Consultar datos de la empresa específica
$query = "
    SELECT 
        e.*, 
        u.email, 
        (SELECT COUNT(*) 
         FROM vacantes v 
         WHERE v.empresa_id = e.id 
           AND v.estado = 'activa' 
           AND v.fecha_expiracion >= CURDATE()) AS num_vacantes
    FROM empresas e 
    JOIN registro_usuarios u ON e.usuario_id = u.id 
    WHERE e.id = ?
";

$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $empresa_id);
$stmt->execute();
$resultado = $stmt->get_result();

// Verificar si la empresa existe
if ($resultado->num_rows === 0) {
    header("Location: listado_empresas.php");
    exit;
}

// Obtener datos de la empresa
$empresa = $resultado->fetch_assoc();

// Cerrar conexión
$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($empresa['nombre_empresa']); ?> - Detalles</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/empresa/detalles_empresa.css"/>
</head>
<body>
    <div class="container">
        <a href="listado_empresas.php" class="back-link fade-in">
            <i class="fas fa-arrow-left"></i> Volver al listado
        </a>

        <div class="empresa-header fade-in">
            <div class="empresa-logo">
                <?php if (!empty($empresa['logo'])): ?>
                    <img src="<?php echo htmlspecialchars($empresa['logo']); ?>" alt="<?php echo htmlspecialchars($empresa['nombre_empresa']); ?>">
                <?php else: ?>
                    <div class="empresa-logo-placeholder">
                        <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 1)); ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="empresa-info-header">
                <div class="empresa-nombre">
                    <h1><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></h1>
                    <?php if (isset($empresa['verificada']) && $empresa['verificada']): ?>
                        <i class="fas fa-check-circle verificado" title="Empresa verificada"></i>
                    <?php endif; ?>
                </div>

                <div class="empresa-categorias">
                    <?php if (!empty($empresa['categorias'])): ?>
                        <span class="categoria">
                            <i class="fas fa-tag"></i>
                            <?php echo htmlspecialchars($empresa['categorias']); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div style="margin-top: 1rem; display: flex; flex-wrap: wrap; gap: 0.5rem;">
                    <?php if (!empty($empresa['tamanio_empresa'])): ?>
                        <span class="tag tag-azul">
                            <i class="fas fa-building"></i>
                            <?php echo htmlspecialchars($empresa['tamanio_empresa']); ?>
                        </span>
                    <?php endif; ?>
                    
                    <span class="tag tag-azul">
                        <i class="fas fa-briefcase"></i>
                        <?php echo $empresa['num_vacantes']; ?> vacantes activas
                    </span>
                    
                    <?php if (!empty($empresa['anio_fundacion'])): ?>
                        <span class="tag tag-azul">
                            <i class="fas fa-calendar-alt"></i>
                            Fundada en <?php echo htmlspecialchars($empresa['anio_fundacion']); ?>
                        </span>
                    <?php endif; ?>
                    
                    <?php if (!empty($empresa['ubicacion'])): ?>
                        <span class="tag tag-azul">
                            <i class="fas fa-map-marker-alt"></i>
                            <?php echo htmlspecialchars($empresa['ubicacion']); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Botón de favorito en la esquina superior derecha -->
            <button class="favorito-btn" id="favorito-btn">
                <i class="far fa-heart"></i>
            </button>
        </div>

        <div class="content-grid">
            <div class="content-section fade-in">
                <h2 class="section-title">Acerca de la empresa</h2>
                <div class="empresa-descripcion">
                    <?php echo $empresa['descripcion']; ?>
                </div>

                <?php if ($empresa['num_vacantes'] > 0): ?>
                    <div class="vacantes-section">
                        <h2 class="section-title">Vacantes disponibles</h2>
                        <div id="vacantes-container">
                            <!-- Aquí se cargarían las vacantes de la empresa -->
                            <p>Esta empresa tiene <?php echo $empresa['num_vacantes']; ?> vacantes activas. <a href="vacantes.php?empresa_id=<?php echo $empresa['id']; ?>">Ver todas</a></p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="content-section fade-in">
                <h2 class="section-title">Sitio web</h2>
                <?php if (!empty($empresa['pagina_web'])): ?>
                    <a href="<?php echo htmlspecialchars($empresa['pagina_web']); ?>" target="_blank" class="action-btn web-btn">
                        <i class="fas fa-globe"></i> Visitar sitio web
                    </a>
                <?php else: ?>
                    <p>Esta empresa no ha proporcionado un sitio web.</p>
                <?php endif; ?>

                <div class="redes-section">
                    <h2 class="section-title">Redes sociales</h2>
                    <div class="social-links">
                        <?php if (!empty($empresa['facebook'])): ?>
                            <a href="<?php echo htmlspecialchars($empresa['facebook']); ?>" target="_blank" class="social-link-container" title="Facebook">
                                <div class="social-link" style="background-color: rgba(24, 119, 242, 0.1); color: #1877F2;">
                                    <i class="fab fa-facebook-f"></i>
                                </div>
                                <span class="social-name" style="color: #1877F2;">Facebook</span>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($empresa['instagram'])): ?>
                            <a href="<?php echo htmlspecialchars($empresa['instagram']); ?>" target="_blank" class="social-link-container" title="Instagram">
                                <div class="social-link" style="background-color: rgba(225, 48, 108, 0.1); color: #E1306C;">
                                    <i class="fab fa-instagram"></i>
                                </div>
                                <span class="social-name" style="color: #E1306C;">Instagram</span>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($empresa['x'])): ?>
                            <a href="<?php echo htmlspecialchars($empresa['x']); ?>" target="_blank" class="social-link-container" title="X (Twitter)">
                                <div class="social-link" style="background-color: rgba(0, 0, 0, 0.1); color: #000000;">
                                    <span style="font-weight: bold;">X</span>
                                </div>
                                <span class="social-name" style="color: #000000;">X</span>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($empresa['tiktok'])): ?>
                            <a href="<?php echo htmlspecialchars($empresa['tiktok']); ?>" target="_blank" class="social-link-container" title="TikTok">
                                <div class="social-link" style="background-color: rgba(255, 0, 79, 0.1);">
                                    <i class="fab fa-tiktok" style="color: #ff004f;"></i>
                                </div>
                                <span class="social-name tiktok-gradient">TikTok</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Función para alternar favoritos con animación
        document.addEventListener('DOMContentLoaded', function() {
            const favoritoBtn = document.getElementById('favorito-btn');
            
            if (favoritoBtn) {
                favoritoBtn.addEventListener('click', function() {
                    const icon = this.querySelector('i');
                    
                    // Añadir efecto de pulsación
                    this.classList.add('pulsate');
                    
                    // Alternar clases de icono
                    icon.classList.toggle('far');
                    icon.classList.toggle('fas');
                    this.classList.toggle('activo');
                    
                    // Quitar clase de animación después de completarse
                    setTimeout(() => {
                        this.classList.remove('pulsate');
                    }, 300);
                });
            }

            // Inicializar visibilidad para elementos con fade-in
            document.querySelectorAll('.fade-in').forEach(el => {
                setTimeout(() => {
                    el.classList.add('visible');
                }, 100);
            });
        });
    </script>
</body>
</html>