<?php
session_start();


// Conectar a la base de datos y obtener empresas
require_once 'functions.php';
include './navbar.php';
$conexion = conectarDB();

// Obtener estados y ciudades desde functions.php
$estadosYCiudades = obtenerEstadosYCiudades();

// Función para formatear números con comas
function formatearNumero($numero) {
    return number_format($numero, 2, '.', ',');
}

// Consultar empresas desde la base de datos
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
    ORDER BY e.id DESC LIMIT 10";
$resultado = $conexion->query($query);

// Arreglo para almacenar las empresas
$empresas = [];
if ($resultado && $resultado->num_rows > 0) {
    while ($fila = $resultado->fetch_assoc()) {
        $empresas[] = $fila;
    }
}

// Obtener configuración de vacantes destacadas
$config_query = $conexion->query("SELECT * FROM configuracion_index LIMIT 1");
$config = null;
if ($config_query && $config_query->num_rows > 0) {
    $config = $config_query->fetch_assoc();
}

// Determinar query según modo (aleatorio o manual)
if ($config && $config['modo_aleatorio'] == 0) {
    // Modo manual: obtener las vacantes específicas seleccionadas
    $vacantes_ids = [];
    if (!empty($config['vacante_1_id'])) $vacantes_ids[] = $config['vacante_1_id'];
    if (!empty($config['vacante_2_id'])) $vacantes_ids[] = $config['vacante_2_id'];
    if (!empty($config['vacante_3_id'])) $vacantes_ids[] = $config['vacante_3_id'];
    
    if (!empty($vacantes_ids)) {
        $ids_string = implode(',', $vacantes_ids);
        $query_vacantes = "
            SELECT v.*, e.nombre_empresa, e.logo
            FROM vacantes v
            JOIN empresas e ON v.empresa_id = e.id
            WHERE v.id IN ($ids_string)
            ORDER BY FIELD(v.id, $ids_string)";
    } else {
        // Si no hay vacantes configuradas, usar modo aleatorio por defecto
        $query_vacantes = "
            SELECT v.*, e.nombre_empresa, e.logo
            FROM vacantes v
            JOIN empresas e ON v.empresa_id = e.id
            WHERE v.fecha_expiracion >= CURDATE() AND v.estado = 'activa'
            ORDER BY RAND() LIMIT 3";
    }
} else {
    // Modo aleatorio (por defecto)
    $query_vacantes = "
        SELECT v.*, e.nombre_empresa, e.logo
        FROM vacantes v
        JOIN empresas e ON v.empresa_id = e.id
        WHERE v.fecha_expiracion >= CURDATE() AND v.estado = 'activa'
        ORDER BY RAND() LIMIT 3";
}

$resultado_vacantes = $conexion->query($query_vacantes);

// Arreglo para almacenar las vacantes
$vacantes = [];
if ($resultado_vacantes && $resultado_vacantes->num_rows > 0) {
    while ($row = $resultado_vacantes->fetch_assoc()) {
        $today = new DateTime();
        $fecha_publicacion = new DateTime($row['fecha_publicacion']);
        $fecha_expiracion = new DateTime($row['fecha_expiracion']);

        $vacante = [
            'id' => $row['id'],
            'titulo' => $row['titulo'],
            'empresa' => $row['nombre_empresa'],
            'logo' => $row['logo'],
            'descripcion' => $row['descripcion'],
            'ubicacion' => $row['ciudad'],
            'tipo_contrato_display' => ucwords(str_replace('_', ' ', $row['modalidad'])),
            'categoria' => $row['categoria'],
            'tipo' => $row['tipo'],
            'dias_publicado' => $today->diff($fecha_publicacion)->days,
            'dias_cierre' => $today->diff($fecha_expiracion)->days
        ];

        if (isset($row['tipo_pago']) && $row['tipo_pago'] === 'rango') {
            $salario_min = formatearNumero($row['salario_minimo'] ?? 0);
            $salario_max = formatearNumero($row['salario_maximo'] ?? 0);
            $vacante['salario'] = $salario_min . " - " . $salario_max . " " .
                ($row['moneda'] ?? '') . " / " . ($row['tipo_tarifa'] ?? 'semana');
        } else {
            $salario_fijo = formatearNumero($row['salario_fijo'] ?? 0);
            $vacante['salario'] = $salario_fijo . " " .
                ($row['moneda'] ?? '') . " / " . ($row['tipo_tarifa'] ?? 'semana');
        }

        $vacantes[] = $vacante;
    }
}

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet" />
    <link rel="stylesheet" href="./assets/css/common/index.css"/>
</head>

<body>
    <!-- Programador Fundador: Scott Hurtado -->
    <!-- Programador Colaborador Principal: Karim Talamante -->
    <!-- Programadores Colaboradores: Juan Ortiz -->
    <!-- Programadores Colaboradores: German Machado -->

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="hero-bg"></div>
        <div class="container hero-container">
            <h1 class="hero-title fade-in">Encuentra Prácticas y tu primer empleo</h1>
            <div class="subtitle fade-in">¡Selecciona tu Estado y Ciudad, y busca ahora!</div>

            <div class="search-wrapper">
                <form action="vacantes.php" method="get" class="search-section fade-in">
                    <div class="search-input">
                        <span class="search-icon">
                            <i class="fas fa-search"></i>
                        </span>
                        <input type="text" name="query" placeholder="Título del trabajo o palabras clave">
                    </div>

                    <!-- Dropdown de Estados -->
                    <div class="location-dropdown">
                        <div class="custom-dropdown">
                            <input type="hidden" name="estado" id="estado-input">
                            <div class="dropdown-selected" id="estado-selected">
                                <span>Estado</span>
                                <i class="fas fa-chevron-down dropdown-icon"></i>
                            </div>
                            <div class="dropdown-menu" id="estado-menu">
                                <div class="dropdown-search">
                                    <i class="fas fa-search"></i>
                                    <input type="text" id="estado-search" placeholder="Buscar estado...">
                                </div>
                                <div class="dropdown-list" id="estado-list"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Dropdown de Ciudades -->
                    <div class="location-dropdown">
                        <div class="custom-dropdown">
                            <input type="hidden" name="ciudad" id="ciudad-input">
                            <div class="dropdown-selected" id="ciudad-selected">
                                <span>Ciudad</span>
                                <i class="fas fa-chevron-down dropdown-icon"></i>
                            </div>
                            <div class="dropdown-menu" id="ciudad-menu">
                                <div class="dropdown-search">
                                    <i class="fas fa-search"></i>
                                    <input type="text" id="ciudad-search" placeholder="Buscar ciudad...">
                                </div>
                                <div class="dropdown-list" id="ciudad-list"></div>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="search-button">Buscar</button>
                </form>
            </div>

            <div class="careers-wrapper fade-in">
                <img src="./studentshello.png" alt="Profesionales de distintas carreras" class="careers-image">
            </div>
        </div>
    </section>

    <!-- Role Cards Section -->
    <section class="section section-white">
        <div class="decoration-circle decoration-circle-1"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">¿Qué estás buscando?</h2>
                <p class="section-description fade-in">Encuentra la mejor oportunidad según tu perfil</p>
            </div>

            <div class="role-container">
                <div class="role-card slide-in-left" id="left-card">
                    <div class="role-badge">
                        <i class="fas fa-graduation-cap"></i> Estudiantes
                    </div>
                    <img alt="Estudiantes explorando oportunidades profesionales" src="./forstudent.png" />
                    <div class="role-card-content">
                        <h2>Soy Estudiante</h2>
                        <a href="vacantes.php" class="btn-role">Buscar Vacantes</a>
                    </div>
                </div>

                <div class="role-card slide-in-right" id="right-card">
                    <div class="role-badge">
                        <i class="fas fa-building"></i> Empresas
                    </div>
                    <img alt="Profesionales en un entorno empresarial" src="./foremployer.png" />
                    <div class="role-card-content">
                        <h2>Soy Empresa</h2>
                        <a href="registro.php"<?php echo (isset($_SESSION['tipo_usuario']) && $_SESSION['tipo_usuario'] == 'alumno') ? 'index.php' : 'mis-vacantes.php'; ?>" class="btn-role">Publicar Oferta</a>
                    </div>
                </div>
            </div>

            <!-- Sección de Mockup Mobile App -->
            <div class="mockup-section">
                <div class="mockup-container">
                    <div class="mockup-content fade-in">
                        <h2 class="mockup-title">Descarga la App</h2>
                        <div class="app-stores">
                            <a href="https://apps.apple.com/mx/app/yo-practicando/id6749046008" class="app-store-link">
                                <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/e/eb/Download_on_the_App_Store_Badge_ESMX_RGB_blk.svg/2560px-Download_on_the_App_Store_Badge_ESMX_RGB_blk.svg.png" alt="Descargar en App Store">
                            </a>
                            <a href="https://play.google.com/store/apps/details?id=com.yopracticando&hl=es_MX" class="app-store-link">
                                <img src="https://es.logodownload.org/wp-content/uploads/2019/06/disponible-en-google-play-badge-6.png" alt="Obtener en Google Play">
                            </a>
                        </div>
                    </div>
                    <div class="mockup-image-container fade-in">
                        <img src="./mockup.png" alt="YoPracticando Mobile App" class="mockup-image">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Companies Section -->
    <section class="section section-blue">
        <div class="decoration-circle decoration-circle-2"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">Empresas Destacadas</h2>
                <p class="section-description fade-in">Conoce las compañías que confían en nosotros</p>
            </div>

            <div class="companies-section">
                <div class="company-cards-container">
                    <div class="company-cards">
                        <?php
                        $card_colors = ['card-sky-blue', 'card-purple', 'card-banana', 'card-deep-blue', 'card-strawberry'];

                        if (empty($empresas)) {
                            ?>
                            <div class="company-card card-sky-blue fade-in">
                                <div class="promo-badge">
                                    <span class="promo-badge-text">TOP</span>
                                </div>
                                <div class="company-logo logo-white">
                                    <span class="blue-text" style="font-size: 28px;">TP</span>
                                </div>
                                <div class="company-name">TechPro</div>
                                <button class="action-button btn-orange">Ver más</button>
                            </div>
                            <?php
                        } else {
                            foreach ($empresas as $index => $empresa):
                                $color_class = $card_colors[$index % count($card_colors)];
                                $logo_path = !empty($empresa['logo']) ? $empresa['logo'] : '';
                                $logo_exists = !empty($logo_path) && file_exists($logo_path);
                                ?>
                                <div class="company-card <?php echo $color_class; ?> fade-in">
                                    <?php if (isset($empresa['destacada']) && $empresa['destacada']): ?>
                                        <div class="promo-badge">
                                            <span class="promo-badge-text">TOP</span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="company-logo <?php echo $logo_exists ? 'logo-white' : ''; ?>">
                                        <?php if ($logo_exists): ?>
                                            <div class="company-logo-content"
                                                style="background-image: url('<?php echo htmlspecialchars($logo_path); ?>');"></div>
                                        <?php else: ?>
                                            <span <?php echo $color_class == 'card-sky-blue' ? 'class="blue-text" style="font-size: 28px;"' : ''; ?>>
                                                <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 2)); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="company-name"><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></div>
                                    <a href="detalles_empresa.php?id=<?php echo $empresa['id']; ?>" class="action-button btn-orange">Ver
                                        más</a>
                                </div>
                            <?php endforeach;
                        } ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Recommended Jobs Section -->
    <section class="section section-white">
        <div class="decoration-circle decoration-circle-3"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">Trabajos Recomendados</h2>
                <p class="section-description fade-in">Explora los mejores trabajos que se adaptan a ti</p>
            </div>

            <div class="job-cards-container">
                <div class="job-cards-grid">
                    <?php if (empty($vacantes)): ?>
                        <div class="job-card fade-in">
                            <div class="job-card-header">
                                <div class="company-badge">
                                    <span>TM</span>
                                </div>
                                <div class="job-header-info">
                                    <h3 class="job-title">Gerente de Marketing de Producto</h3>
                                    <p class="company-info">por Token Metrics, en <span class="job-domain">Estrategia de Marketing</span>
                                    </p>
                                </div>
                            </div>

                            <div class="job-card-body">
                                <div class="job-meta">
                                    <div class="job-details">
                                        <div class="detail-item">
                                            <i class="fas fa-map-marker-alt detail-icon"></i>
                                            <span>San Diego</span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="far fa-clock detail-icon"></i>
                                            <span>Medio Tiempo</span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-wifi detail-icon"></i>
                                            <span>Remoto</span>
                                        </div>
                                    </div>

                                    <div class="salary">
                                        <i class="fas fa-dollar-sign detail-icon"></i>
                                        <span>200.00 - 250.00 /semana</span>
                                    </div>
                                </div>
                            </div>

                            <div class="job-card-footer">
                                <span class="job-deadline"><i class="fas fa-calendar-alt"></i> 240 días restantes</span>
                                <button class="apply-button">Aplicar</button>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($vacantes as $vacante): ?>
                            <div class="job-card fade-in">
                                <div class="job-card-header">
                                    <div class="company-badge">
                                        <?php
                                        $vacante_logo_path = !empty($vacante['logo']) ? $vacante['logo'] : '';
                                        $vacante_logo_exists = !empty($vacante_logo_path) && file_exists($vacante_logo_path);
                                        ?>
                                        <?php if ($vacante_logo_exists): ?>
                                            <div class="company-logo-content"
                                                style="background-image: url('<?php echo htmlspecialchars($vacante_logo_path); ?>');"></div>
                                        <?php else: ?>
                                            <span><?php echo strtoupper(substr($vacante['empresa'], 0, 2)); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="job-header-info">
                                        <h3 class="job-title"><?php echo htmlspecialchars($vacante['titulo']); ?></h3>
                                        <p class="company-info">por <?php echo htmlspecialchars($vacante['empresa']); ?>, en <span
                                                class="job-domain"><?php echo htmlspecialchars($vacante['categoria']); ?></span></p>
                                    </div>
                                </div>

                                <div class="job-card-body">
                                    <div class="job-meta">
                                        <div class="job-details">
                                            <div class="detail-item">
                                                <i class="fas fa-map-marker-alt detail-icon"></i>
                                                <span><?php echo htmlspecialchars($vacante['ubicacion']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="far fa-clock detail-icon"></i>
                                                <span><?php echo htmlspecialchars($vacante['tipo_contrato_display']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="fas fa-briefcase detail-icon"></i>
                                                <span><?php echo htmlspecialchars($vacante['tipo']); ?></span>
                                            </div>
                                        </div>

                                        <div class="salary">
                                            <i class="fas fa-dollar-sign detail-icon"></i>
                                            <span><?php echo htmlspecialchars($vacante['salario']); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="job-card-footer">
                                    <span class="job-deadline"><i class="fas fa-calendar-alt"></i> <?php echo $vacante['dias_cierre']; ?> días
                                        restantes</span>
                                    <a href="detalles_vacante.php?id=<?php echo $vacante['id']; ?>" class="apply-button">Ver detalles</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="text-center" style="margin-top: 2rem; text-align: center;">
                <a href="vacantes.php" class="ver-mas"
                    style="display: inline-block; padding: 0.75rem 2rem; background: linear-gradient(90deg, #0066ff, #00c6ff); color: white; border-radius: 30px; text-decoration: none; font-weight: 600; box-shadow: 0 4px 10px rgba(0, 102, 255, 0.2); transition: all 0.3s ease;">
                    Ver todas las vacantes
                </a>
            </div>
        </div>
    </section>

    <script>
        // Datos de estados y ciudades desde PHP
        const mexicoData = <?php echo json_encode($estadosYCiudades); ?>;

        document.addEventListener('DOMContentLoaded', function () {
            const estadoSelected = document.getElementById('estado-selected');
            const estadoMenu = document.getElementById('estado-menu');
            const estadoList = document.getElementById('estado-list');
            const estadoSearch = document.getElementById('estado-search');
            const estadoInput = document.getElementById('estado-input');

            const ciudadSelected = document.getElementById('ciudad-selected');
            const ciudadMenu = document.getElementById('ciudad-menu');
            const ciudadList = document.getElementById('ciudad-list');
            const ciudadSearch = document.getElementById('ciudad-search');
            const ciudadInput = document.getElementById('ciudad-input');

            let selectedEstado = '';

            // Renderizar lista de estados
            function renderEstados(filter = '') {
                const estados = Object.keys(mexicoData).filter(estado => 
                    estado.toLowerCase().includes(filter.toLowerCase())
                );

                if (estados.length === 0) {
                    estadoList.innerHTML = '<div class="no-results">No se encontraron estados</div>';
                    return;
                }

                estadoList.innerHTML = estados.map(estado => `
                    <div class="dropdown-item" data-value="${estado}">
                        <span>${estado}</span>
                    </div>
                `).join('');

                // Agregar event listeners a los items
                document.querySelectorAll('#estado-list .dropdown-item').forEach(item => {
                    item.addEventListener('click', function() {
                        const value = this.getAttribute('data-value');
                        estadoSelected.querySelector('span').textContent = value;
                        estadoInput.value = value;
                        selectedEstado = value;
                        estadoMenu.classList.remove('show');
                        estadoSelected.classList.remove('active');
                        
                        // Resetear ciudades y renderizar las del estado seleccionado
                        ciudadSelected.querySelector('span').textContent = 'Ciudad';
                        ciudadInput.value = '';
                        renderCiudades();
                    });
                });
            }

            // Renderizar lista de ciudades según el estado seleccionado
            function renderCiudades(filter = '') {
                let ciudadesAMostrar = [];
                
                // Si hay un estado seleccionado, mostrar solo sus ciudades
                if (selectedEstado) {
                    ciudadesAMostrar = mexicoData[selectedEstado].filter(ciudad => 
                        ciudad.toLowerCase().includes(filter.toLowerCase())
                    ).map(ciudad => ({ ciudad, estado: selectedEstado }));
                } else {
                    // Si no hay estado seleccionado, mostrar todas las ciudades
                    Object.keys(mexicoData).forEach(estado => {
                        mexicoData[estado].forEach(ciudad => {
                            if (ciudad.toLowerCase().includes(filter.toLowerCase())) {
                                ciudadesAMostrar.push({ ciudad, estado });
                            }
                        });
                    });
                }

                if (ciudadesAMostrar.length === 0) {
                    ciudadList.innerHTML = '<div class="no-results">No se encontraron ciudades</div>';
                    return;
                }

                ciudadList.innerHTML = ciudadesAMostrar.map(item => `
                    <div class="dropdown-item" data-value="${item.ciudad}" data-estado="${item.estado}">
                        <span>${item.ciudad}${!selectedEstado ? `, ${item.estado}` : ''}</span>
                    </div>
                `).join('');

                // Agregar event listeners a los items
                document.querySelectorAll('#ciudad-list .dropdown-item').forEach(item => {
                    item.addEventListener('click', function() {
                        const ciudad = this.getAttribute('data-value');
                        const estado = this.getAttribute('data-estado');
                        
                        ciudadSelected.querySelector('span').textContent = ciudad;
                        ciudadInput.value = ciudad;
                        
                        // Autocompletar el estado si no está seleccionado
                        if (!selectedEstado || selectedEstado !== estado) {
                            selectedEstado = estado;
                            estadoSelected.querySelector('span').textContent = estado;
                            estadoInput.value = estado;
                        }
                        
                        ciudadMenu.classList.remove('show');
                        ciudadSelected.classList.remove('active');
                    });
                });
            }

            // Toggle dropdown de estados
            estadoSelected.addEventListener('click', function(e) {
                e.stopPropagation();
                estadoMenu.classList.toggle('show');
                estadoSelected.classList.toggle('active');
                ciudadMenu.classList.remove('show');
                ciudadSelected.classList.remove('active');
                if (estadoMenu.classList.contains('show')) {
                    estadoSearch.focus();
                }
            });

            // Toggle dropdown de ciudades
            ciudadSelected.addEventListener('click', function(e) {
                e.stopPropagation();
                ciudadMenu.classList.toggle('show');
                ciudadSelected.classList.toggle('active');
                estadoMenu.classList.remove('show');
                estadoSelected.classList.remove('active');
                if (ciudadMenu.classList.contains('show')) {
                    ciudadSearch.focus();
                }
            });

            // Buscar estados
            estadoSearch.addEventListener('input', function() {
                renderEstados(this.value);
            });

            // Buscar ciudades
            ciudadSearch.addEventListener('input', function() {
                renderCiudades(this.value);
            });

            // Cerrar dropdown al hacer clic fuera
            document.addEventListener('click', function(e) {
                if (!estadoSelected.contains(e.target) && !estadoMenu.contains(e.target)) {
                    estadoMenu.classList.remove('show');
                    estadoSelected.classList.remove('active');
                }
                if (!ciudadSelected.contains(e.target) && !ciudadMenu.contains(e.target)) {
                    ciudadMenu.classList.remove('show');
                    ciudadSelected.classList.remove('active');
                }
            });

            // Prevenir que los dropdown se cierren al hacer clic dentro del menu
            estadoMenu.addEventListener('click', function(e) {
                e.stopPropagation();
            });
            ciudadMenu.addEventListener('click', function(e) {
                e.stopPropagation();
            });

            // Inicializar lista de estados
            renderEstados();

            // Al abrir el dropdown de ciudades, siempre renderizar las ciudades disponibles
            ciudadSelected.addEventListener('click', function() {
                renderCiudades();
            });

            // Animaciones de scroll
            const animatedElements = document.querySelectorAll('.fade-in, .slide-in-left, .slide-in-right');

            function checkVisibility() {
                animatedElements.forEach(element => {
                    const elementPosition = element.getBoundingClientRect();
                    const windowHeight = window.innerHeight;

                    if (elementPosition.top < windowHeight * 0.9) {
                        element.classList.add('visible');
                    }
                });
            }

            setTimeout(checkVisibility, 100);
            window.addEventListener('scroll', checkVisibility);

            // Notificaciones
            function showNotification(message, type = 'success') {
                const notification = document.createElement('div');
                notification.className = 'notification';
                notification.innerHTML = `<i class="fas fa-check-circle"></i> ${message}`;

                if (type === 'error') {
                    notification.style.backgroundColor = '#ef4444';
                    notification.innerHTML = `<i class="fas fa-exclamation-circle"></i> ${message}`;
                }

                document.body.appendChild(notification);

                setTimeout(() => {
                    notification.classList.add('show');
                }, 100);

                setTimeout(() => {
                    notification.classList.remove('show');
                    setTimeout(() => {
                        notification.remove();
                    }, 500);
                }, 3000);
            }

            const urlParams = new URLSearchParams(window.location.search);
            const success = urlParams.get('success');
            const error = urlParams.get('error');

            if (success) {
                switch (success) {
                    case 'cuenta_eliminada':
                        showNotification('Tu cuenta ha sido eliminada exitosamente.');
                        break;
                    case 'contrasena_restablecida':
                        showNotification('Contraseña restablecida exitosamente. Revisa tu correo.');
                        break;
                    default:
                        showNotification('Operación exitosa.');
                        break;
                }
            } else if (error) {
                switch (error) {
                    case 'sesion_no_iniciada':
                        showNotification('Debes iniciar sesión para realizar esta acción.', 'error');
                        break;
                    default:
                        showNotification('Error desconocido.', 'error');
                        break;
                }
            }

            // Hacer las tarjetas de trabajo clickeables
            const jobCards = document.querySelectorAll('.job-card');
            
            jobCards.forEach(card => {
                const detailsLink = card.querySelector('.apply-button').getAttribute('href');
                card.style.cursor = 'pointer';
                
                card.addEventListener('click', function(e) {
                    if (!e.target.classList.contains('apply-button')) {
                        window.location.href = detailsLink;
                    }
                });
            });
        });
    </script>

    <?php include './footer.php'; ?>
</body>

</html>