<?php
session_start();
require_once 'functions.php';
// Verificar si el usuario está autenticado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$usuario_id = $_SESSION['usuario_id'];
$conexion = conectarDB();

// Obtener favoritos de empresas
$query_empresas = "
    SELECT f.id as favorito_id, f.tipo, e.* 
    FROM favoritos f
    JOIN empresas e ON f.item_id = e.id
    WHERE f.usuario_id = ? AND f.tipo = 'empresa'
    ORDER BY f.fecha_creacion DESC
";
$stmt_empresas = $conexion->prepare($query_empresas);
$stmt_empresas->bind_param("i", $usuario_id);
$stmt_empresas->execute();
$resultado_empresas = $stmt_empresas->get_result();
$empresas_favoritas = [];
while ($row = $resultado_empresas->fetch_assoc()) {
    $empresas_favoritas[] = $row;
}

// Obtener favoritos de vacantes
$query_vacantes = "
    SELECT f.id as favorito_id, f.tipo, v.*, e.nombre_empresa, e.logo
    FROM favoritos f
    JOIN vacantes v ON f.item_id = v.id
    JOIN empresas e ON v.empresa_id = e.id
    WHERE f.usuario_id = ? AND f.tipo = 'vacante'
    ORDER BY f.fecha_creacion DESC
";
$stmt_vacantes = $conexion->prepare($query_vacantes);
$stmt_vacantes->bind_param("i", $usuario_id);
$stmt_vacantes->execute();
$resultado_vacantes = $stmt_vacantes->get_result();
$vacantes_favoritas = [];
while ($row = $resultado_vacantes->fetch_assoc()) {
    // Calcular campos adicionales como en vacantes.php
    $today = new DateTime();
    $fecha_expiracion = new DateTime($row['fecha_expiracion']);
    $row['dias_cierre'] = $today->diff($fecha_expiracion)->days;
    
    $vacantes_favoritas[] = $row;
}

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Favoritos</title>
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/alumno/favoritos.css"/>
</head>


<body>
    <?php include './userbar.php'; ?>
    <?php require_once 'sidebar.php'; ?>
    <div class="contenedor-principal">
        <div class="container">
            <div class="header">
                <h1>Mis Favoritos</h1>
                <p>Aquí puedes encontrar todas las empresas y vacantes que has marcado como favoritas.</p>
            </div>

            <div class="tabs">
                <div class="tab active" data-tab="empresas">
                    Empresas <span class="contador">(<?php echo count($empresas_favoritas); ?>)</span>
                </div>
                <div class="tab" data-tab="vacantes">
                    Vacantes <span class="contador">(<?php echo count($vacantes_favoritas); ?>)</span>
                </div>
            </div>

            <div class="tab-content active" id="empresas-tab">
                <?php if (empty($empresas_favoritas)): ?>
                    <div class="sin-favoritos">
                        <i class="far fa-heart"></i>
                        <h3>No tienes empresas favoritas</h3>
                        <p>Explora el directorio de empresas y agrega algunas a tus favoritos.</p>
                    </div>
                <?php else: ?>
                    <div class="favoritos-lista" id="lista-empresas">
                        <?php foreach ($empresas_favoritas as $empresa): ?>
                            <div class="favorito-card empresa-favorita" id="empresa-<?php echo $empresa['id']; ?>">
                                <div class="empresa-logo">
                                    <?php if (!empty($empresa['logo'])): ?>
                                        <img src="<?php echo $empresa['logo']; ?>" alt="<?php echo $empresa['nombre_empresa']; ?>">
                                    <?php else: ?>
                                        <div class="empresa-logo-placeholder">
                                            <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="empresa-info">
                                    <div class="empresa-nombre">
                                        <?php echo $empresa['nombre_empresa']; ?>
                                        <?php if (isset($empresa['verificada']) && $empresa['verificada']): ?>
                                            <i class="fas fa-check-circle verificado"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="empresa-detalles">
                                        <div class="detalle">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <span><?php echo !empty($empresa['ubicacion']) ? $empresa['ubicacion'] : 'No especificada'; ?></span>
                                        </div>
                                        <div class="detalle">
                                            <i class="fas fa-calendar-alt"></i>
                                            <span>Fundada en <?php echo !empty($empresa['anio_fundacion']) ? $empresa['anio_fundacion'] : 'No especificado'; ?></span>
                                        </div>
                                    </div>
                                    <div class="empresa-categorias">
                                        <?php if (!empty($empresa['categorias'])): ?>
                                            <?php 
                                            $categorias = explode(',', $empresa['categorias']);
                                            foreach($categorias as $categoria): 
                                                $categoria = trim($categoria);
                                                if (!empty($categoria)):
                                            ?>
                                                <div class="categoria">
                                                    <?php 
                                                    // Icono dependiendo de la categoría
                                                    $icono = 'fa-tag';
                                                    if (strtolower($categoria) == 'tecnologia') $icono = 'fa-laptop-code';
                                                    if (strtolower($categoria) == 'servicios') $icono = 'fa-concierge-bell';
                                                    if (strtolower($categoria) == 'comercio') $icono = 'fa-shopping-cart';
                                                    ?>
                                                    <i class="fas <?php echo $icono; ?>"></i>
                                                    <?php echo $categoria; ?>
                                                </div>
                                            <?php endif; endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="empresa-acciones">
                                    <button class="favorito-btn activo" 
                                            onclick="toggleFavorito(this, <?php echo $empresa['id']; ?>, 'empresa')" 
                                            aria-label="Quitar de favoritos"
                                            data-id="<?php echo $empresa['id']; ?>" 
                                            data-tipo="empresa">
                                        <i class="fas fa-heart"></i>
                                    </button>
                                    <a href="detalles_empresa.php?id=<?php echo $empresa['id']; ?>" class="ver-mas-btn">Ver detalles</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="tab-content" id="vacantes-tab">
                <?php if (empty($vacantes_favoritas)): ?>
                    <div class="sin-favoritos">
                        <i class="far fa-heart"></i>
                        <h3>No tienes vacantes favoritas</h3>
                        <p>Explora las vacantes disponibles y agrega algunas a tus favoritos.</p>
                    </div>
                <?php else: ?>
                    <div class="favoritos-lista" id="lista-vacantes">
                        <?php foreach ($vacantes_favoritas as $vacante): ?>
                            <div class="favorito-card vacante-favorita" id="vacante-<?php echo $vacante['id']; ?>">
                                <div class="empresa-mini">
                                    <div class="empresa-logo">
                                        <?php if (!empty($vacante['logo'])): ?>
                                            <img src="<?php echo $vacante['logo']; ?>" alt="<?php echo $vacante['nombre_empresa']; ?>">
                                        <?php else: ?>
                                            <div class="empresa-logo-placeholder">
                                                <?php echo strtoupper(substr($vacante['nombre_empresa'], 0, 1)); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="empresa-mini-nombre"><?php echo $vacante['nombre_empresa']; ?></div>
                                </div>
                                <div class="vacante-info">
                                    <h2 class="vacante-titulo"><?php echo $vacante['titulo']; ?></h2>
                                    <div class="vacante-etiquetas">
                                        <div class="vacante-etiqueta etiqueta-tipo-vacante">
                                            <i class="fas fa-briefcase"></i>
                                            <span><?php echo $vacante['tipo']; ?></span>
                                        </div>
                                        <div class="vacante-etiqueta etiqueta-ubicacion">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <span><?php echo $vacante['ciudad']; ?></span>
                                        </div>
                                        <div class="vacante-etiqueta etiqueta-contrato">
                                            <i class="fas fa-clock"></i>
                                            <span><?php echo ucwords(str_replace('_', ' ', $vacante['modalidad'])); ?></span>
                                        </div>
                                        <?php if ($vacante['tipo_pago'] === 'rango'): ?>
                                            <div class="vacante-etiqueta etiqueta-salario">
                                                <i class="fas fa-money-bill-wave"></i>
                                                <span>$<?php echo $vacante['salario_minimo']; ?> - $<?php echo $vacante['salario_maximo']; ?> <?php echo $vacante['moneda']; ?></span>
                                            </div>
                                        <?php else: ?>
                                            <div class="vacante-etiqueta etiqueta-salario">
                                                <i class="fas fa-money-bill-wave"></i>
                                                <span>$<?php echo $vacante['salario_fijo']; ?> <?php echo $vacante['moneda']; ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="vacante-etiqueta etiqueta-cierre">
                                            <i class="fas fa-calendar-day"></i>
                                            <span>Cierra en <?php echo $vacante['dias_cierre']; ?> días</span>
                                        </div>
                                    </div>
                                    <div class="vacante-meta">
                                        Publicado: <?php echo date('d/m/Y', strtotime($vacante['fecha_publicacion'])); ?>
                                    </div>
                                </div>
                                <div class="vacante-acciones">
                                    <button class="favorito-btn activo" 
                                            onclick="toggleFavorito(this, <?php echo $vacante['id']; ?>, 'vacante')" 
                                            aria-label="Quitar de favoritos"
                                            data-id="<?php echo $vacante['id']; ?>" 
                                            data-tipo="vacante">
                                        <i class="fas fa-heart"></i>
                                    </button>
                                    <a href="detalles_vacante.php?id=<?php echo $vacante['id']; ?>" class="ver-mas-btn">Ver detalles</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Navegación por pestañas
            const tabs = document.querySelectorAll('.tab');
            const tabContents = document.querySelectorAll('.tab-content');
            
            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    
                    // Desactivar todas las pestañas y contenidos
                    tabs.forEach(t => t.classList.remove('active'));
                    tabContents.forEach(c => c.classList.remove('active'));
                    
                    // Activar pestaña y contenido correspondiente
                    this.classList.add('active');
                    document.getElementById(`${tabId}-tab`).classList.add('active');
                });
            });
            
            // Función para manejar favoritos
            window.toggleFavorito = function(btn, id, tipo) {
                const icon = btn.querySelector('i');
                const card = btn.closest('.favorito-card');
                
                // Agregar clase para animación de salida
                card.classList.add('fadeOut');
                
                // Determinar acción (siempre será eliminar en esta página)
                const accion = 'eliminar';
                
                // Enviar petición AJAX para eliminar de favoritos
                fetch('gestionar_favorito.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `item_id=${id}&tipo=${tipo}&accion=${accion}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Esperar a que termine la animación y eliminar elemento
                        setTimeout(() => {
                            card.remove();
                            
                            // Actualizar contador
                            const tabElement = document.querySelector(`.tab[data-tab="${tipo}s"]`);
                            const contadorElement = tabElement.querySelector('.contador');
                            const listaElement = document.getElementById(`lista-${tipo}s`);
                            const nuevoContador = listaElement.children.length;
                            
                            contadorElement.textContent = `(${nuevoContador})`;
                            
                            // Si no quedan elementos, mostrar mensaje de sin favoritos
                            if (nuevoContador === 0) {
                                const sinFavoritos = document.createElement('div');
                                sinFavoritos.className = 'sin-favoritos';
                                sinFavoritos.innerHTML = `
                                    <i class="far fa-heart"></i>
                                    <h3>No tienes ${tipo}s favoritas</h3>
                                    <p>Explora las ${tipo}s disponibles y agrega algunas a tus favoritos.</p>
                                `;
                                
                                const tabContent = document.getElementById(`${tipo}s-tab`);
                                tabContent.innerHTML = '';
                                tabContent.appendChild(sinFavoritos);
                            }
                        }, 500);
                    } else {
                        console.error('Error al gestionar favorito:', data.mensaje);
                        // Quitar animación de salida si hay error
                        card.classList.remove('fadeOut');
                    }
                })
                .catch(error => {
                    console.error('Error en la petición:', error);
                    // Quitar animación de salida si hay error
                    card.classList.remove('fadeOut');
                });
            }

            // Ajustar layout según sidebar
            function ajustarLayout() {
                const contenedorPrincipal = document.querySelector('.contenedor-principal');
                
                if (window.innerWidth <= 768) {
                    // Forzar estilos en móvil
                    contenedorPrincipal.style.marginLeft = '0px'; // <-- CAMBIO AQUÍ
                    // contenedorPrincipal.style.width = '100%'; // <-- Ya no es necesario
                } else {
                    // En desktop, borramos el estilo inline
                    contenedorPrincipal.style.marginLeft = ''; // <-- CAMBIO AQUÍ
                    // contenedorPrincipal.style.width = '';      // <-- Ya no es necesario
                }
            }
        
        // Ejecutar al cargar
        ajustarLayout();
        
        // Ejecutar al cambiar tamaño de ventana
        window.addEventListener('resize', ajustarLayout);
        
    </script>
</body>
</html>