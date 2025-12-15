<?php
session_start();
require_once 'functions.php';

// Obtener estados y ciudades desde functions.php
$estadosYCiudades = obtenerEstadosYCiudades();

// Función para limpiar y limitar la descripción
function limitarDescripcion($texto, $limite_palabras = 150) {
    $texto = preg_replace('/^\s*[•\-\*]\s+/m', '', $texto);
    $texto = preg_replace('/^\s*\d+\.\s+/m', '', $texto);
    $texto = preg_replace('/\s+/', ' ', $texto);
    
    $palabras = explode(' ', trim($texto));
    if (count($palabras) > $limite_palabras) {
        $texto = implode(' ', array_slice($palabras, 0, $limite_palabras)) . '...';
    }
    
    return trim($texto);
}

// Verificar si el usuario está logueado
function usuarioLogueado() {
    return isset($_SESSION['user_id']) || isset($_SESSION['usuario_id']) || isset($_SESSION['logged_in']);
}

// Verificar si intenta acceder a página 2 o superior sin estar logueado
$pagina_solicitada = isset($_GET['pagina']) ? max(1, intval($_GET['pagina'])) : 1;
if ($pagina_solicitada > 1 && !usuarioLogueado()) {
    header("Location: registro.php");
    exit;
}

include 'navbar.php';

// Conectar a la base de datos
$conexion = conectarDB();

// Capturar parámetros de búsqueda
$busqueda = isset($_GET['query']) ? trim($_GET['query']) : '';
$estado_seleccionado = isset($_GET['estado']) ? trim($_GET['estado']) : '';
$ciudad_seleccionada = isset($_GET['ciudad']) ? trim($_GET['ciudad']) : '';
$carrera_seleccionada = isset($_GET['carrera']) ? trim($_GET['carrera']) : '';

// Capturar filtros adicionales
$filtro_tipos = isset($_GET['filtro_tipo']) ? $_GET['filtro_tipo'] : [];
$filtro_modalidades = isset($_GET['filtro_modalidad']) ? $_GET['filtro_modalidad'] : [];
$filtro_cierre = isset($_GET['filtro_cierre']) ? $_GET['filtro_cierre'] : [];
$filtro_categorias = isset($_GET['filtro_categoria']) ? $_GET['filtro_categoria'] : [];

// Consultar vacantes activas con información de la empresa
$query = "
    SELECT v.*, e.nombre_empresa, e.logo
    FROM vacantes v
    JOIN empresas e ON v.empresa_id = e.id
    WHERE v.fecha_expiracion >= CURDATE()
    AND v.estado = 'activa'
";

// Añadir condiciones de búsqueda
if (!empty($busqueda)) {
    $busqueda_escape = $conexion->real_escape_string($busqueda);
    $query .= " AND (v.titulo LIKE '%$busqueda_escape%' 
                   OR v.descripcion LIKE '%$busqueda_escape%' 
                   OR e.nombre_empresa LIKE '%$busqueda_escape%')";
}

// Añadir condición de estado
if (!empty($estado_seleccionado)) {
    $estado_escape = $conexion->real_escape_string($estado_seleccionado);
    $query .= " AND v.estado_ubicacion = '$estado_escape'";
}

// Añadir condición de ciudad
if (!empty($ciudad_seleccionada)) {
    $ciudad_escape = $conexion->real_escape_string($ciudad_seleccionada);
    $query .= " AND v.ciudad = '$ciudad_escape'";
}

// Añadir condición de carrera
if (!empty($carrera_seleccionada)) {
    $carrera_escape = $conexion->real_escape_string($carrera_seleccionada);
    $query .= " AND v.carrera LIKE '%$carrera_escape%'";
}

// Añadir condición de tipo de vacante
if (!empty($filtro_tipos)) {
    $tipos_conditions = [];
    foreach ($filtro_tipos as $tipo) {
        $tipo_escape = $conexion->real_escape_string($tipo);
        $tipos_conditions[] = "v.tipo = '$tipo_escape'";
    }
    $query .= " AND (" . implode(' OR ', $tipos_conditions) . ")";
}

// Añadir condición de modalidad
if (!empty($filtro_modalidades)) {
    $modalidades_conditions = [];
    foreach ($filtro_modalidades as $mod) {
        $mod_escape = $conexion->real_escape_string($mod);
        $mod_normalizado = str_replace(' ', '_', $mod);
        $modalidades_conditions[] = "(v.modalidad = '$mod_escape' OR v.modalidad = '$mod_normalizado')";
    }
    $query .= " AND (" . implode(' OR ', $modalidades_conditions) . ")";
}

// Añadir condición de categoría
if (!empty($filtro_categorias)) {
    $categorias_conditions = [];
    foreach ($filtro_categorias as $cat) {
        $cat_escape = $conexion->real_escape_string($cat);
        $categorias_conditions[] = "v.categoria = '$cat_escape'";
    }
    $query .= " AND (" . implode(' OR ', $categorias_conditions) . ")";
}

// Añadir condición de días de cierre
if (!empty($filtro_cierre)) {
    $cierre_conditions = [];
    foreach ($filtro_cierre as $dias) {
        $dias = intval($dias);
        if ($dias === 7) {
            $cierre_conditions[] = "DATEDIFF(v.fecha_expiracion, CURDATE()) < 7";
        } elseif ($dias === 15) {
            $cierre_conditions[] = "(DATEDIFF(v.fecha_expiracion, CURDATE()) >= 7 AND DATEDIFF(v.fecha_expiracion, CURDATE()) <= 15)";
        } elseif ($dias === 30) {
            $cierre_conditions[] = "(DATEDIFF(v.fecha_expiracion, CURDATE()) > 15 AND DATEDIFF(v.fecha_expiracion, CURDATE()) <= 30)";
        }
    }
    if (!empty($cierre_conditions)) {
        $query .= " AND (" . implode(' OR ', $cierre_conditions) . ")";
    }
}

$query .= " ORDER BY v.fecha_publicacion DESC";

$result = $conexion->query($query);
$vacantes = [];

while ($row = $result->fetch_assoc()) {
    $today = new DateTime();
    $fecha_publicacion = new DateTime($row['fecha_publicacion']);
    $fecha_expiracion = new DateTime($row['fecha_expiracion']);

    $vacante = [
        'id' => $row['id'],
        'titulo' => $row['titulo'],
        'empresa' => $row['nombre_empresa'],
        'logo' => $row['logo'],
        'descripcion' => limitarDescripcion(strip_tags($row['descripcion']), 150),
        'ubicacion' => $row['ciudad'],
        'estado' => $row['estado_ubicacion'] ?? '',
        'tipo_contrato_display' => ucwords(str_replace('_', ' ', $row['modalidad'])),
        'categoria' => $row['categoria'],
        'tipo' => $row['tipo'],
        'carrera' => $row['carrera'],
        'dias_publicado' => $today->diff($fecha_publicacion)->days,
        'dias_cierre' => $today->diff($fecha_expiracion)->days,
        'solicitantes' => 0
    ];

    if ($row['tipo_pago'] === 'rango') {
        $salario_min = number_format($row['salario_minimo'], 2, '.', ',');
        $salario_max = number_format($row['salario_maximo'], 2, '.', ',');
        $vacante['salario'] = "$$salario_min - $$salario_max $row[moneda] / $row[tipo_tarifa]";
    } else {
        if ($row['salario_fijo'] == 0) {
            $vacante['salario'] = "Sin remuneración";
        } else {
            $salario_fijo = number_format($row['salario_fijo'], 2, '.', ',');
            $vacante['salario'] = "$$salario_fijo $row[moneda] / $row[tipo_tarifa]";
        }
    }

    $vacantes[] = $vacante;
}

// Definir tipos de vacante y modalidades
$tipos_vacante = ['Prácticas', 'Servicio Social'];
$modalidades = ['Tiempo Completo', 'Medio Tiempo', 'Remoto', 'Hibrido'];

$categorias = [
    'Económicas y Administrativas',
    'Ciencias Exactas y Naturales',
    'Ingeniería',
    'Ciencias Sociales',
    'Ciencias Biológicas y de Salud',
    'Humanidades y Artes'
];

// Obtener lista de carreras desde la función centralizada
$carreras = obtenerCarreras();

// Obtener ciudades y estados únicos
$ciudades = [];
$estados = [];
foreach ($vacantes as $vacante) {
    if (!in_array($vacante['ubicacion'], $ciudades)) {
        $ciudades[] = $vacante['ubicacion'];
    }
    if (!empty($vacante['estado']) && !in_array($vacante['estado'], $estados)) {
        $estados[] = $vacante['estado'];
    }
}
sort($ciudades);
sort($estados);

// Configuración de paginación (se manejará en JavaScript)
$vacantes_por_pagina = 10;
$total_vacantes = count($vacantes);
// Todas las vacantes se renderizan, la paginación se hace en JS
$vacantes_pagina_actual = $vacantes;

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vacantes</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/common/vacantes.css"/>
    
    <style>
        @media (min-width: 769px) {
            #btn-limpiar-principal, 
            #limpiar-filtros-desktop {
                display: none !important;
            }
        }
    </style>
</head>


<body>
    <div class="container">
        <div class="busqueda-header">
            <h1 class="titulo-pagina">Encuentra tu vacante ideal</h1>
            
            <form method="get" action="vacantes.php" class="search-bar-container">
                <div class="search-input-wrap">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" name="query" id="buscador" class="search-input" 
                           placeholder="Buscar vacantes..." 
                           value="<?= htmlspecialchars($busqueda) ?>" autocomplete="off">
                    <button type="button" id="limpiar-busqueda" class="clear-search <?= !empty($busqueda) ? 'visible' : '' ?>">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <!-- Mobile Filters Button -->
                <div class="mobile-filters">
                    <button type="button" class="filtro-btn" id="mobile-filtro-btn">
                        <i class="fas fa-filter"></i>
                        <span>Filtros</span>
                    </button>
                    
                    <div class="mobile-filtro-dropdown" id="mobile-filtro-dropdown">
                        <div style="padding: 1.25rem;">
                            
                            <div class="mobile-filtro-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 1px solid #eee; padding-bottom: 10px;">
                                <span style="font-weight: 600; color: #333;">Filtros activos</span>
                                <button type="button" id="limpiar-filtros-mobile" class="btn-limpiar-texto">
                                    Limpiar todo
                                </button>
                            </div>
                            <div class="filtro-grupo">
                                <h3 class="filtro-titulo">Tipo de vacante</h3>
                                <?php foreach ($tipos_vacante as $index => $tipo): ?>
                                <div class="filtro-check">
                                    <input type="checkbox" id="mobile_tipo_vacante<?= $index ?>" value="<?= $tipo ?>" data-filtro="tipo_vacante" data-mobile="true">
                                    <label for="mobile_tipo_vacante<?= $index ?>"><?= $tipo ?></label>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="filtro-separador"></div>

                            <div class="filtro-grupo">
                                <h3 class="filtro-titulo">Modalidad</h3>
                                <?php foreach ($modalidades as $index => $modalidad): ?>
                                <div class="filtro-check">
                                    <input type="checkbox" id="mobile_modalidad<?= $index ?>" value="<?= $modalidad ?>" data-filtro="modalidad" data-mobile="true">
                                    <label for="mobile_modalidad<?= $index ?>"><?= $modalidad ?></label>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="filtro-separador"></div>

                            <div class="filtro-grupo">
                                <h3 class="filtro-titulo">Días de cierre</h3>
                                <div class="filtro-check">
                                    <input type="checkbox" id="mobile_cierre1" value="7" data-filtro="dias_cierre" data-mobile="true">
                                    <label for="mobile_cierre1">Menos de 7 días</label>
                                </div>
                                <div class="filtro-check">
                                    <input type="checkbox" id="mobile_cierre2" value="15" data-filtro="dias_cierre" data-mobile="true">
                                    <label for="mobile_cierre2">7-15 días</label>
                                </div>
                                <div class="filtro-check">
                                    <input type="checkbox" id="mobile_cierre3" value="30" data-filtro="dias_cierre" data-mobile="true">
                                    <label for="mobile_cierre3">15-30 días</label>
                                </div>
                            </div>

                            <div class="filtro-separador"></div>

                            <div class="filtro-grupo">
                                <h3 class="filtro-titulo">Categorías</h3>
                                <?php foreach ($categorias as $index => $categoria): ?>
                                <div class="filtro-check">
                                    <input type="checkbox" id="mobile_categoria<?= $index ?>" value="<?= $categoria ?>" data-filtro="categoria" data-mobile="true">
                                    <label for="mobile_categoria<?= $index ?>"><?= $categoria ?></label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Dropdown de Estados -->
                <div class="location-dropdown">
                    <div class="custom-dropdown">
                        <input type="hidden" name="estado" id="estado-input" value="<?= htmlspecialchars($estado_seleccionado) ?>">
                        <div class="dropdown-selected" id="estado-selected">
                            <span><?= !empty($estado_seleccionado) ? htmlspecialchars($estado_seleccionado) : 'Estado' ?></span>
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
                        <input type="hidden" name="ciudad" id="ciudad-input" value="<?= htmlspecialchars($ciudad_seleccionada) ?>">
                        <div class="dropdown-selected" id="ciudad-selected">
                            <span><?= !empty($ciudad_seleccionada) ? htmlspecialchars($ciudad_seleccionada) : 'Ciudad' ?></span>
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

                <!-- Dropdown de Carreras -->
                <div class="location-dropdown">
                    <div class="custom-dropdown">
                        <input type="hidden" name="carrera" id="carrera-input" value="<?= htmlspecialchars($carrera_seleccionada) ?>">
                        <div class="dropdown-selected" id="carrera-selected">
                            <span><?= !empty($carrera_seleccionada) ? htmlspecialchars($carrera_seleccionada) : 'Carrera' ?></span>
                            <i class="fas fa-chevron-down dropdown-icon"></i>
                        </div>
                        <div class="dropdown-menu" id="carrera-menu">
                            <div class="dropdown-search">
                                <i class="fas fa-search"></i>
                                <input type="text" id="carrera-search" placeholder="Buscar carrera...">
                            </div>
                            <div class="dropdown-list" id="carrera-list"></div>
                        </div>
                    </div>
                </div>
                
                <div class="botones-accion">
                    <button type="submit" class="buscar-btn">Buscar</button>
                    <button type="button" id="btn-limpiar-principal" class="limpiar-btn">
                        <i class="fas fa-eraser"></i> Limpiar
                    </button>
                </div>
            </form>
            
            <div id="resultados-contador" class="results-count"><?= count($vacantes) ?> vacantes encontradas</div>
        </div>

        <div class="content-container">
            <div class="filtros-container">
                <div class="filtro-card">
                    <div class="filtro-header" style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-filter"></i>
                            <span>Filtros</span>
                        </div>
                        <button type="button" id="limpiar-filtros-desktop" class="btn-limpiar-filtros" title="Limpiar todos los filtros">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                    
                    <div class="filtro-body">
                        <div class="filtro-grupo">
                            <h3 class="filtro-titulo">Tipo de vacante</h3>
                            <?php foreach ($tipos_vacante as $index => $tipo): ?>
                            <div class="filtro-check">
                                <input type="checkbox" id="tipo_vacante<?= $index ?>" value="<?= $tipo ?>" data-filtro="tipo_vacante">
                                <label for="tipo_vacante<?= $index ?>"><?= $tipo ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="filtro-separador"></div>

                        <div class="filtro-grupo">
                            <h3 class="filtro-titulo">Modalidad</h3>
                            <?php foreach ($modalidades as $index => $modalidad): ?>
                            <div class="filtro-check">
                                <input type="checkbox" id="modalidad<?= $index ?>" value="<?= $modalidad ?>" data-filtro="modalidad">
                                <label for="modalidad<?= $index ?>"><?= $modalidad ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="filtro-separador"></div>

                        <div class="filtro-grupo">
                            <h3 class="filtro-titulo">Días de cierre</h3>
                            <div class="filtro-check">
                                <input type="checkbox" id="cierre1" value="7" data-filtro="dias_cierre">
                                <label for="cierre1">Menos de 7 días</label>
                            </div>
                            <div class="filtro-check">
                                <input type="checkbox" id="cierre2" value="15" data-filtro="dias_cierre">
                                <label for="cierre2">7-15 días</label>
                            </div>
                            <div class="filtro-check">
                                <input type="checkbox" id="cierre3" value="30" data-filtro="dias_cierre">
                                <label for="cierre3">15-30 días</label>
                            </div>
                        </div>

                        <div class="filtro-separador"></div>

                        <div class="filtro-grupo">
                            <h3 class="filtro-titulo">Categorías</h3>
                            <?php foreach ($categorias as $index => $categoria): ?>
                            <div class="filtro-check">
                                <input type="checkbox" id="categoria<?= $index ?>" value="<?= $categoria ?>" data-filtro="categoria">
                                <label for="categoria<?= $index ?>"><?= $categoria ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="contenido-principal">
                <div class="ordenar-container">
                    <select class="ordenar-select" id="ordenar-select">
                        <option value="recientes">Más recientes</option>
                        <option value="salario">Mejor pagadas</option>
                        <option value="cierre">Cierre próximo</option>
                        <option value="alfabetico">Alfabéticamente</option>
                    </select>
                </div>

                <div id="vacantes-container">
                    <?php if (empty($vacantes_pagina_actual)): ?>
                        <div class="sin-resultados">
                            <i class="fas fa-search"></i>
                            <h3>No se encontraron vacantes</h3>
                            <p>Intenta con otros términos de búsqueda o ajusta los filtros.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($vacantes_pagina_actual as $vacante): ?>
                        <div class="vacante-card" 
                             data-carrera="<?= htmlspecialchars($vacante['carrera']) ?>"
                             data-titulo="<?= htmlspecialchars($vacante['titulo']) ?>"
                             data-descripcion="<?= htmlspecialchars($vacante['descripcion']) ?>"
                             data-empresa="<?= htmlspecialchars($vacante['empresa']) ?>"
                             data-tipo="<?= htmlspecialchars($vacante['tipo']) ?>"
                             data-ubicacion="<?= htmlspecialchars($vacante['ubicacion']) ?>"
                             data-estado="<?= htmlspecialchars($vacante['estado']) ?>"
                             data-modalidad="<?= htmlspecialchars($vacante['tipo_contrato_display']) ?>"
                             data-categoria="<?= htmlspecialchars($vacante['categoria']) ?>"
                             data-dias-cierre="<?= $vacante['dias_cierre'] ?>"
                             data-dias-publicado="<?= $vacante['dias_publicado'] ?>"
                             style="display: none;">
                            <div class="vacante-body">
                                <div class="empresa-logo-container">
                                    <?php if (!empty($vacante['logo'])): ?>
                                    <div class="empresa-logo">
                                        <img src="<?= $vacante['logo'] ?>" alt="<?= $vacante['empresa'] ?>">
                                    </div>
                                    <?php else: ?>
                                    <div class="empresa-logo">
                                        <div class="empresa-logo-placeholder">
                                            <?= strtoupper(substr($vacante['empresa'], 0, 1)) ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="empresa-nombre"><?= $vacante['empresa'] ?></div>
                                </div>

                                <div class="vacante-contenido">
                                    <h2 class="vacante-titulo"><?= $vacante['titulo'] ?></h2>
                                    <p class="vacante-descripcion"><?= $vacante['descripcion'] ?></p>
                                    
                                    <div class="vacante-etiquetas">
                                        <div class="vacante-etiqueta etiqueta-tipo-vacante">
                                            <i class="fas fa-briefcase"></i>
                                            <span><?= $vacante['tipo'] ?></span>
                                        </div>
                                        <div class="vacante-etiqueta etiqueta-ubicacion">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <span><?= $vacante['ubicacion'] ?><?= !empty($vacante['estado']) ? ', ' . $vacante['estado'] : '' ?></span>
                                        </div>
                                        <div class="vacante-etiqueta etiqueta-contrato">
                                            <i class="fas fa-clock"></i>
                                            <span><?= $vacante['tipo_contrato_display'] ?></span>
                                        </div>
                                        <div class="vacante-etiqueta etiqueta-categoria">
                                            <i class="fas fa-tag"></i>
                                            <span><?= $vacante['categoria'] ?></span>
                                        </div>
                                        <?php if ($vacante['tipo'] !== 'Servicio Social'): ?>
                                        <div class="vacante-etiqueta etiqueta-salario">
                                            <i class="fas fa-money-bill-wave"></i>
                                            <span><?= $vacante['salario'] ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <div class="vacante-etiqueta etiqueta-cierre">
                                            <i class="fas fa-calendar-day"></i>
                                            <span>Cierra en <?= $vacante['dias_cierre'] ?> días</span>
                                        </div>
                                    </div>
                                    
                                    <div class="vacante-meta">
                                        <span>Publicado hace <?= $vacante['dias_publicado'] ?> día<?= $vacante['dias_publicado'] !== 1 ? 's' : '' ?></span>
                                    </div>
                                </div>

                                <div class="vacante-acciones">
                                    <button class="favorito-btn <?php echo checkFavorito($vacante['id'], 'vacante') ? 'activo' : ''; ?>" 
                                        onclick="toggleFavorito(this, <?php echo $vacante['id']; ?>, 'vacante')">
                                        <i class="<?php echo checkFavorito($vacante['id'], 'vacante') ? 'fas' : 'far'; ?> fa-heart"></i>
                                    </button>
                                    <a href="detalles_vacante.php?id=<?= $vacante['id'] ?>" class="ver-mas-btn">Ver detalles</a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if (!usuarioLogueado()): ?>
                <div id="mensaje-registro" style="background: #fff3cd; border: 1px solid #ffc107; border-radius: 8px; padding: 15px; margin-bottom: 20px; margin-top: 20px; text-align: center; display: none;">
                    <i class="fas fa-info-circle" style="color: #856404; margin-right: 8px;"></i>
                    <strong>¿Quieres ver más vacantes?</strong> 
                    <a href="registro.php" style="color: #0066cc; text-decoration: underline; margin-left: 5px;">Regístrate gratis</a>
                </div>
                <?php endif; ?>
                
                <div class="paginacion" id="paginacion-container" style="display: none;">
                    <ul class="paginacion-lista" id="paginacion-lista">
                    </ul>
                </div>
            </div>
        </div>
    </div>

<script>
    // Datos de estados y ciudades desde PHP
    const mexicoData = <?php echo json_encode($estadosYCiudades); ?>;
    // Lista de carreras desde PHP
    const carrerasData = <?php echo json_encode($carreras); ?>;
    
    // Variables de paginación
    let paginaActual = 1;
    const vacantesPorPagina = 10;
    const usuarioLogueado = <?php echo usuarioLogueado() ? 'true' : 'false'; ?>;

    document.addEventListener('DOMContentLoaded', function() {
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

        const carreraSelected = document.getElementById('carrera-selected');
        const carreraMenu = document.getElementById('carrera-menu');
        const carreraList = document.getElementById('carrera-list');
        const carreraSearch = document.getElementById('carrera-search');
        const carreraInput = document.getElementById('carrera-input');

        let selectedEstado = estadoInput.value || '';

        // Renderizar estados
        function renderEstados(filter = '') {
            const estados = Object.keys(mexicoData).filter(estado => 
                estado.toLowerCase().includes(filter.toLowerCase())
            );

            if (estados.length === 0) {
                estadoList.innerHTML = '<div class="no-results">No se encontraron estados</div>';
                return;
            }

            estadoList.innerHTML = estados.map(estado => `
                <div class="dropdown-item ${estado === selectedEstado ? 'selected' : ''}" data-value="${estado}">
                    <span>${estado}</span>
                </div>
            `).join('');

            document.querySelectorAll('#estado-list .dropdown-item').forEach(item => {
                item.addEventListener('click', function() {
                    const value = this.getAttribute('data-value');
                    estadoSelected.querySelector('span').textContent = value;
                    estadoInput.value = value;
                    selectedEstado = value;
                    estadoMenu.classList.remove('show');
                    estadoSelected.classList.remove('active');
                    
                    ciudadSelected.querySelector('span').textContent = 'Ciudad';
                    ciudadInput.value = '';
                    renderCiudades();
                    
                    // Filtrar en tiempo real sin recargar
                    paginaActual = 1;
                    filtrarVacantes();
                });
            });
        }

        // Renderizar ciudades
        function renderCiudades(filter = '') {
            if (!selectedEstado) {
                ciudadList.innerHTML = '<div class="no-results">Selecciona primero un estado</div>';
                return;
            }
            
            let ciudadesAMostrar = mexicoData[selectedEstado].filter(ciudad => 
                ciudad.toLowerCase().includes(filter.toLowerCase())
            ).map(ciudad => ({ ciudad, estado: selectedEstado }));

            if (ciudadesAMostrar.length === 0) {
                ciudadList.innerHTML = '<div class="no-results">No se encontraron ciudades</div>';
                return;
            }

            ciudadList.innerHTML = ciudadesAMostrar.map(item => `
                <div class="dropdown-item" data-value="${item.ciudad}" data-estado="${item.estado}">
                    <span>${item.ciudad}</span>
                </div>
            `).join('');

            document.querySelectorAll('#ciudad-list .dropdown-item').forEach(item => {
                item.addEventListener('click', function() {
                    const ciudad = this.getAttribute('data-value');
                    const estado = this.getAttribute('data-estado');
                    
                    ciudadSelected.querySelector('span').textContent = ciudad;
                    ciudadInput.value = ciudad;
                    
                    if (!selectedEstado || selectedEstado !== estado) {
                        selectedEstado = estado;
                        estadoSelected.querySelector('span').textContent = estado;
                        estadoInput.value = estado;
                    }
                    
                    ciudadMenu.classList.remove('show');
                    ciudadSelected.classList.remove('active');
                    
                    // Filtrar en tiempo real sin recargar
                    paginaActual = 1;
                    filtrarVacantes();
                });
            });
        }

        // Renderizar carreras
        function renderCarreras(filter = '') {
            const carrerasFiltradas = carrerasData.filter(carrera => 
                carrera.toLowerCase().includes(filter.toLowerCase())
            );

            if (carrerasFiltradas.length === 0) {
                carreraList.innerHTML = '<div class="no-results">No se encontraron carreras</div>';
                return;
            }

            carreraList.innerHTML = carrerasFiltradas.map(carrera => `
                <div class="dropdown-item ${carrera === carreraInput.value ? 'selected' : ''}" data-value="${carrera}">
                    <span>${carrera}</span>
                </div>
            `).join('');

            document.querySelectorAll('#carrera-list .dropdown-item').forEach(item => {
                item.addEventListener('click', function() {
                    const value = this.getAttribute('data-value');
                    carreraSelected.querySelector('span').textContent = value;
                    carreraInput.value = value;
                    carreraMenu.classList.remove('show');
                    carreraSelected.classList.remove('active');
                    
                    // Filtrar en tiempo real sin recargar
                    paginaActual = 1;
                    filtrarVacantes();
                });
            });
        }

        // Toggle dropdowns
        estadoSelected.addEventListener('click', function(e) {
            e.stopPropagation();
            estadoMenu.classList.toggle('show');
            estadoSelected.classList.toggle('active');
            ciudadMenu.classList.remove('show');
            ciudadSelected.classList.remove('active');
            carreraMenu.classList.remove('show');
            carreraSelected.classList.remove('active');
            if (estadoMenu.classList.contains('show')) {
                estadoSearch.focus();
            }
        });

        ciudadSelected.addEventListener('click', function(e) {
            e.stopPropagation();
            
            if (!selectedEstado) {
                alert('Por favor, selecciona primero un estado');
                return;
            }
            
            ciudadMenu.classList.toggle('show');
            ciudadSelected.classList.toggle('active');
            estadoMenu.classList.remove('show');
            estadoSelected.classList.remove('active');
            carreraMenu.classList.remove('show');
            carreraSelected.classList.remove('active');
            if (ciudadMenu.classList.contains('show')) {
                renderCiudades();
                ciudadSearch.focus();
            }
        });

        carreraSelected.addEventListener('click', function(e) {
            e.stopPropagation();
            carreraMenu.classList.toggle('show');
            carreraSelected.classList.toggle('active');
            estadoMenu.classList.remove('show');
            estadoSelected.classList.remove('active');
            ciudadMenu.classList.remove('show');
            ciudadSelected.classList.remove('active');
            if (carreraMenu.classList.contains('show')) {
                carreraSearch.focus();
                renderCarreras();
            }
        });

        // Búsqueda en dropdowns
        estadoSearch.addEventListener('input', function() {
            renderEstados(this.value);
        });

        ciudadSearch.addEventListener('input', function() {
            renderCiudades(this.value);
        });

        carreraSearch.addEventListener('input', function() {
            renderCarreras(this.value);
        });

        // Cerrar al hacer clic fuera
        document.addEventListener('click', function(e) {
            if (!estadoSelected.contains(e.target) && !estadoMenu.contains(e.target)) {
                estadoMenu.classList.remove('show');
                estadoSelected.classList.remove('active');
            }
            if (!ciudadSelected.contains(e.target) && !ciudadMenu.contains(e.target)) {
                ciudadMenu.classList.remove('show');
                ciudadSelected.classList.remove('active');
            }
            if (!carreraSelected.contains(e.target) && !carreraMenu.contains(e.target)) {
                carreraMenu.classList.remove('show');
                carreraSelected.classList.remove('active');
            }
        });

        estadoMenu.addEventListener('click', function(e) {
            e.stopPropagation();
        });
        
        ciudadMenu.addEventListener('click', function(e) {
            e.stopPropagation();
        });

        carreraMenu.addEventListener('click', function(e) {
            e.stopPropagation();
        });

        // Inicializar
        renderEstados();
        if (selectedEstado) {
            renderCiudades();
        }
        
        // Restaurar filtros seleccionados desde URL
        const urlParams = new URLSearchParams(window.location.search);
        const tiposFiltro = urlParams.getAll('filtro_tipo[]');
        const modalidadesFiltro = urlParams.getAll('filtro_modalidad[]');
        const cierreFiltro = urlParams.getAll('filtro_cierre[]');
        const categoriasFiltro = urlParams.getAll('filtro_categoria[]');
        
        // Marcar checkboxes según filtros en URL
        tiposFiltro.forEach(tipo => {
            document.querySelectorAll(`input[data-filtro="tipo_vacante"][value="${tipo}"]`).forEach(cb => cb.checked = true);
        });
        
        modalidadesFiltro.forEach(modalidad => {
            document.querySelectorAll(`input[data-filtro="modalidad"][value="${modalidad}"]`).forEach(cb => cb.checked = true);
        });
        
        cierreFiltro.forEach(dias => {
            document.querySelectorAll(`input[data-filtro="dias_cierre"][value="${dias}"]`).forEach(cb => cb.checked = true);
        });
        
        categoriasFiltro.forEach(categoria => {
            document.querySelectorAll(`input[data-filtro="categoria"][value="${categoria}"]`).forEach(cb => cb.checked = true);
        });

        // Limpiar búsqueda
        const buscadorInput = document.getElementById('buscador');
        const limpiarBtn = document.getElementById('limpiar-busqueda');
        
        limpiarBtn.addEventListener('click', function() {
            buscadorInput.value = '';
            this.classList.remove('visible');
            paginaActual = 1;
            filtrarVacantes();
        });

        // Búsqueda en tiempo real
        let timeoutId;
        buscadorInput.addEventListener('input', function() {
            if (this.value.length > 0) {
                limpiarBtn.classList.add('visible');
            } else {
                limpiarBtn.classList.remove('visible');
            }
            
            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => {
                paginaActual = 1;
                filtrarVacantes();
            }, 300);
        });

        // Mobile filters functionality
        const mobileFiltroBtn = document.getElementById('mobile-filtro-btn');
        const mobileFiltroDropdown = document.getElementById('mobile-filtro-dropdown');

        if (mobileFiltroBtn) {
            mobileFiltroBtn.addEventListener('click', function(e) {
                e.preventDefault();
                mobileFiltroDropdown.classList.toggle('open');
            });
        }

        // Sync mobile and desktop filters
        function syncFilters() {
            document.querySelectorAll('input[type="checkbox"][data-filtro]:not([data-mobile])').forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    const filtro = this.getAttribute('data-filtro');
                    const valor = this.value;
                    const mobileCheckbox = document.querySelector(`input[data-mobile][data-filtro="${filtro}"][value="${valor}"]`);
                    
                    if (mobileCheckbox) {
                        mobileCheckbox.checked = this.checked;
                    }
                });
            });
            
            document.querySelectorAll('input[type="checkbox"][data-mobile]').forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    const filtro = this.getAttribute('data-filtro');
                    const valor = this.value;
                    const desktopCheckbox = document.querySelector(`input[data-filtro="${filtro}"]:not([data-mobile])[value="${valor}"]`);
                    
                    if (desktopCheckbox) {
                        desktopCheckbox.checked = this.checked;
                    }
                });
            });
        }

        syncFilters();

        // Fade in effect for filter cards
        document.querySelectorAll('.filtro-card').forEach(card => {
            card.classList.add('visible');
        });

        // Función de filtrado y paginación de vacantes
        function filtrarVacantes() {
            const searchTerm = buscadorInput.value.toLowerCase();
            const estadoSelec = estadoInput.value;
            const ciudadSelec = ciudadInput.value;
            const carreraSelec = carreraInput.value;
            
            // Obtener filtros seleccionados
            const tiposSeleccionados = Array.from(document.querySelectorAll('input[data-filtro="tipo_vacante"]:checked:not([data-mobile])')).map(cb => cb.value);
            const modalidadesSeleccionadas = Array.from(document.querySelectorAll('input[data-filtro="modalidad"]:checked:not([data-mobile])')).map(cb => cb.value);
            const diasCierreSeleccionados = Array.from(document.querySelectorAll('input[data-filtro="dias_cierre"]:checked:not([data-mobile])')).map(cb => parseInt(cb.value));
            const categoriasSeleccionadas = Array.from(document.querySelectorAll('input[data-filtro="categoria"]:checked:not([data-mobile])')).map(cb => cb.value);
            
            const vacantesContainer = document.getElementById('vacantes-container');
            const todasLasVacantes = Array.from(vacantesContainer.querySelectorAll('.vacante-card'));
            
            // Filtrar vacantes
            const vacantesFiltradas = todasLasVacantes.filter(card => {
                const titulo = card.getAttribute('data-titulo').toLowerCase();
                const descripcion = card.getAttribute('data-descripcion').toLowerCase();
                const empresa = card.getAttribute('data-empresa').toLowerCase();
                const carrerasVacante = card.getAttribute('data-carrera') || '';
                const carrerasArray = carrerasVacante.split(',').map(c => c.trim().toLowerCase());
                
                const tipo = card.getAttribute('data-tipo');
                const ubicacion = card.getAttribute('data-ubicacion');
                const estadoVacante = card.getAttribute('data-estado');
                const modalidad = card.getAttribute('data-modalidad');
                const categoria = card.getAttribute('data-categoria');
                const diasCierre = parseInt(card.getAttribute('data-dias-cierre'));
                
                // Verificar búsqueda de texto
                const cumpleBusqueda = !searchTerm || 
                    titulo.includes(searchTerm) || 
                    descripcion.includes(searchTerm) || 
                    empresa.includes(searchTerm);
                
                // Verificar estado
                const cumpleEstado = !estadoSelec || estadoVacante === estadoSelec;
                
                // Verificar ciudad
                const cumpleCiudad = !ciudadSelec || ubicacion === ciudadSelec;
                
                // Verificar carrera
                const cumpleCarrera = !carreraSelec || carrerasArray.some(c => c.includes(carreraSelec.toLowerCase()));
                
                // Verificar tipo de vacante
                const cumpleTipo = tiposSeleccionados.length === 0 || tiposSeleccionados.includes(tipo);
                
                // Verificar modalidad
                const cumpleModalidad = modalidadesSeleccionadas.length === 0 || modalidadesSeleccionadas.includes(modalidad);
                
                // Verificar días de cierre
                let cumpleDiasCierre = diasCierreSeleccionados.length === 0;
                if (!cumpleDiasCierre) {
                    cumpleDiasCierre = diasCierreSeleccionados.some(valor => {
                        if (valor === 7) return diasCierre < 7;
                        if (valor === 15) return diasCierre >= 7 && diasCierre <= 15;
                        if (valor === 30) return diasCierre > 15 && diasCierre <= 30;
                        return false;
                    });
                }

                // Verificar categoría
                const cumpleCategoria = categoriasSeleccionadas.length === 0 || categoriasSeleccionadas.includes(categoria);
                
                return cumpleBusqueda && cumpleEstado && cumpleCiudad && cumpleCarrera && 
                       cumpleTipo && cumpleModalidad && cumpleDiasCierre && cumpleCategoria;
            });
            
            // Actualizar contador
            document.getElementById('resultados-contador').textContent = `${vacantesFiltradas.length} vacantes encontradas`;
            
            // Ocultar todas las vacantes primero
            todasLasVacantes.forEach(card => card.style.display = 'none');
            
            // Si no hay resultados
            if (vacantesFiltradas.length === 0) {
                let sinResultados = vacantesContainer.querySelector('.sin-resultados');
                if (!sinResultados) {
                    const mensajeDiv = document.createElement('div');
                    mensajeDiv.className = 'sin-resultados';
                    mensajeDiv.innerHTML = `
                        <i class="fas fa-search"></i>
                        <h3>No se encontraron vacantes</h3>
                        <p>Intenta con otros términos de búsqueda o ajusta los filtros.</p>
                    `;
                    vacantesContainer.appendChild(mensajeDiv);
                }
                document.getElementById('paginacion-container').style.display = 'none';
                const mensajeRegistro = document.getElementById('mensaje-registro');
                if (mensajeRegistro) mensajeRegistro.style.display = 'none';
                return;
            } else {
                const sinResultados = vacantesContainer.querySelector('.sin-resultados');
                if (sinResultados) {
                    sinResultados.remove();
                }
            }
            
            // Calcular paginación
            const totalPaginas = Math.ceil(vacantesFiltradas.length / vacantesPorPagina);
            
            // Asegurarse de que paginaActual no exceda el total
            if (paginaActual > totalPaginas) {
                paginaActual = 1;
            }
            
            // Mostrar solo las vacantes de la página actual
            const inicio = (paginaActual - 1) * vacantesPorPagina;
            const fin = inicio + vacantesPorPagina;
            
            vacantesFiltradas.slice(inicio, fin).forEach(card => {
                card.style.display = '';
            });
            
            // Actualizar controles de paginación
            actualizarPaginacion(totalPaginas, vacantesFiltradas.length);
        }
        
        // Función para actualizar los controles de paginación
        function actualizarPaginacion(totalPaginas, totalVacantes) {
            const paginacionContainer = document.getElementById('paginacion-container');
            const paginacionLista = document.getElementById('paginacion-lista');
            const mensajeRegistro = document.getElementById('mensaje-registro');
            
            if (totalPaginas <= 1) {
                paginacionContainer.style.display = 'none';
                if (mensajeRegistro) mensajeRegistro.style.display = 'none';
                return;
            }
            
            // Mostrar mensaje de registro si no está logueado y hay más de 1 página
            if (!usuarioLogueado && mensajeRegistro && totalPaginas > 1) {
                mensajeRegistro.style.display = 'block';
            }
            
            paginacionContainer.style.display = 'flex';
            paginacionLista.innerHTML = '';
            
            // Botón Anterior
            const anteriorLi = document.createElement('li');
            anteriorLi.className = `paginacion-item ${paginaActual <= 1 ? 'disabled' : ''}`;
            const anteriorA = document.createElement('a');
            anteriorA.href = '#';
            anteriorA.textContent = 'Anterior';
            anteriorA.onclick = function(e) {
                e.preventDefault();
                if (paginaActual > 1) {
                    paginaActual--;
                    filtrarVacantes();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            };
            anteriorLi.appendChild(anteriorA);
            paginacionLista.appendChild(anteriorLi);
            
            // Números de página
            for (let i = 1; i <= totalPaginas; i++) {
                const paginaLi = document.createElement('li');
                paginaLi.className = `paginacion-item ${i === paginaActual ? 'activo' : ''}`;
                const paginaA = document.createElement('a');
                paginaA.href = '#';
                paginaA.textContent = i;
                paginaA.onclick = function(e) {
                    e.preventDefault();
                    if (!usuarioLogueado && i > 1) {
                        window.location.href = 'registro.php';
                        return;
                    }
                    paginaActual = i;
                    filtrarVacantes();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                };
                paginaLi.appendChild(paginaA);
                paginacionLista.appendChild(paginaLi);
            }
            
            // Botón Siguiente
            const siguienteLi = document.createElement('li');
            siguienteLi.className = `paginacion-item ${paginaActual >= totalPaginas ? 'disabled' : ''}`;
            const siguienteA = document.createElement('a');
            siguienteA.href = '#';
            siguienteA.textContent = 'Siguiente';
            siguienteA.onclick = function(e) {
                e.preventDefault();
                if (!usuarioLogueado && paginaActual === 1) {
                    window.location.href = 'registro.php';
                    return;
                }
                if (paginaActual < totalPaginas) {
                    paginaActual++;
                    filtrarVacantes();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            };
            siguienteLi.appendChild(siguienteA);
            paginacionLista.appendChild(siguienteLi);
        }
        
        // Event listeners para filtros - FILTRAR EN TIEMPO REAL
        document.querySelectorAll('input[type="checkbox"][data-filtro]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                paginaActual = 1; // Resetear a página 1 al filtrar
                filtrarVacantes();
            });
        });
        
        // --- INICIO CÓDIGO NUEVO JS ---
        function limpiarTodosLosFiltros() {
            // 1. Limpiar Checkboxes (Desktop y Mobile)
            document.querySelectorAll('input[type="checkbox"][data-filtro]').forEach(checkbox => {
                checkbox.checked = false;
            });

            // 2. Limpiar Dropdowns (Inputs ocultos y Texto visual)
            // Estado
            if(estadoInput) estadoInput.value = '';
            if(estadoSelected) estadoSelected.querySelector('span').textContent = 'Estado';
            selectedEstado = ''; 
            
            // Ciudad
            if(ciudadInput) ciudadInput.value = '';
            if(ciudadSelected) ciudadSelected.querySelector('span').textContent = 'Ciudad';
            if(ciudadList) ciudadList.innerHTML = '<div class="no-results">Selecciona primero un estado</div>';
            
            // Carrera
            if(carreraInput) carreraInput.value = '';
            if(carreraSelected) carreraSelected.querySelector('span').textContent = 'Carrera';

            // 3. Limpiar Buscador de texto
            const buscadorInput = document.getElementById('buscador');
            if(buscadorInput) buscadorInput.value = '';
            const limpiarBusquedaBtn = document.getElementById('limpiar-busqueda');
            if(limpiarBusquedaBtn) limpiarBusquedaBtn.classList.remove('visible');

            // 4. Resetear ordenamiento
            const ordenarSelect = document.getElementById('ordenar-select');
            if(ordenarSelect) ordenarSelect.value = 'recientes';

            // 5. Resetear Paginación y Filtrar
            paginaActual = 1;
            filtrarVacantes();
        }

        // Listeners para los botones
        const btnLimpiarDesktop = document.getElementById('limpiar-filtros-desktop');
        const btnLimpiarMobile = document.getElementById('limpiar-filtros-mobile');
        
        const btnLimpiarPrincipal = document.getElementById('btn-limpiar-principal');

        if (btnLimpiarPrincipal) {
            btnLimpiarPrincipal.addEventListener('click', function(e) {
                e.preventDefault();
                limpiarTodosLosFiltros();
            });
        }

        if (btnLimpiarDesktop) {
            btnLimpiarDesktop.addEventListener('click', function(e) {
                e.preventDefault();
                limpiarTodosLosFiltros();
            });
        }

        if (btnLimpiarMobile) {
            btnLimpiarMobile.addEventListener('click', function(e) {
                e.preventDefault();
                limpiarTodosLosFiltros();
                // Cerrar menú móvil si está abierto
                const mobileFiltroDropdown = document.getElementById('mobile-filtro-dropdown');
                if(mobileFiltroDropdown) mobileFiltroDropdown.classList.remove('open');
            });
        }

        // Inicializar la vista
        filtrarVacantes();
        
        // Inicializar la vista
        filtrarVacantes();
        
        // Ordenar vacantes
        const ordenarSelect = document.getElementById('ordenar-select');
        ordenarSelect.addEventListener('change', function() {
            ordenarVacantes(this.value);
            paginaActual = 1;
            filtrarVacantes();
        });
        
        function ordenarVacantes(criterio) {
            const container = document.getElementById('vacantes-container');
            const vacantes = Array.from(container.querySelectorAll('.vacante-card'));
            
            vacantes.sort((a, b) => {
                switch(criterio) {
                    case 'recientes':
                        const diasA = parseInt(a.getAttribute('data-dias-publicado'));
                        const diasB = parseInt(b.getAttribute('data-dias-publicado'));
                        return diasA - diasB;
                        
                    case 'salario':
                        const salarioEtiquetaA = a.querySelector('.etiqueta-salario');
                        const salarioEtiquetaB = b.querySelector('.etiqueta-salario');
                        
                        if (!salarioEtiquetaA && !salarioEtiquetaB) return 0;
                        if (!salarioEtiquetaA) return 1;
                        if (!salarioEtiquetaB) return -1;
                        
                        const salarioTextoA = salarioEtiquetaA.textContent;
                        const salarioTextoB = salarioEtiquetaB.textContent;
                        
                        if (salarioTextoA.includes('Sin remuneración')) return 1;
                        if (salarioTextoB.includes('Sin remuneración')) return -1;
                        
                        const numerosA = salarioTextoA.match(/[\d,]+(?:\.\d+)?/g);
                        const numerosB = salarioTextoB.match(/[\d,]+(?:\.\d+)?/g);
                        
                        if (!numerosA || !numerosB) return 0;
                        
                        let salarioMaxA, salarioMaxB;
                        
                        if (numerosA.length > 1) {
                            salarioMaxA = parseFloat(numerosA[1].replace(/,/g, ''));
                        } else {
                            salarioMaxA = parseFloat(numerosA[0].replace(/,/g, ''));
                        }
                        
                        if (numerosB.length > 1) {
                            salarioMaxB = parseFloat(numerosB[1].replace(/,/g, ''));
                        } else {
                            salarioMaxB = parseFloat(numerosB[0].replace(/,/g, ''));
                        }
                        
                        return salarioMaxB - salarioMaxA;
                        
                    case 'cierre':
                        const cierreA = parseInt(a.getAttribute('data-dias-cierre'));
                        const cierreB = parseInt(b.getAttribute('data-dias-cierre'));
                        return cierreA - cierreB;
                        
                    case 'alfabetico':
                        const tituloA = a.getAttribute('data-titulo').toLowerCase();
                        const tituloB = b.getAttribute('data-titulo').toLowerCase();
                        return tituloA.localeCompare(tituloB);
                        
                    default:
                        return 0;
                }
            });
            
            vacantes.forEach(vacante => container.appendChild(vacante));
        }

        // Función para favoritos
        window.toggleFavorito = function(btn, id, tipo) {
            const icon = btn.querySelector('i');
            const accion = btn.classList.contains('activo') ? 'eliminar' : 'agregar';
            
            icon.classList.toggle('far');
            icon.classList.toggle('fas');
            btn.classList.toggle('activo');
            
            fetch('gestionar_favorito.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `item_id=${id}&tipo=${tipo}&accion=${accion}`
            })
            .then(response => response.json())
            .then(data => {
                if (!data.success) {
                    icon.classList.toggle('far');
                    icon.classList.toggle('fas');
                    btn.classList.toggle('activo');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                icon.classList.toggle('far');
                icon.classList.toggle('fas');
                btn.classList.toggle('activo');
            });
        }
    });
</script>
    
    <?php include './footer.php'; ?>
</body>
</html>