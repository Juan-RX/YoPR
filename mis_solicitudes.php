<?php
session_start();

if (!isset($_SESSION['usuario_id'])) {
    header("Location: login_y_registro.php");
    exit;
}


require_once 'functions.php';


$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

$alumno_id = (int)$_SESSION['usuario_id'];

// Obtener el id de perfil_infob para el alumno
$query = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (obtener perfil): " . $conexion->error);
}
$stmt->bind_param("i", $alumno_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (obtener perfil): " . $stmt->error);
}
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    $perfil_id = null; // El alumno no tiene perfil, no podrá tener postulaciones
} else {
    $perfil = $result->fetch_assoc();
    $perfil_id = $perfil['id'];
}
$stmt->close();

// Consultar las postulaciones del alumno incluyendo el estado y evaluaciones
$postulaciones = [];
if ($perfil_id) {
    $query = "SELECT v.titulo, p.fecha_postulacion, p.estado, p.id as postulacion_id, p.vacante_id,
                     e.id as evaluacion_id, e.titulo as evaluacion_titulo, e.tipo_evaluacion,
                     re.id as resultado_id
              FROM postulaciones p 
              INNER JOIN vacantes v ON p.vacante_id = v.id 
              LEFT JOIN evaluaciones e ON v.id = e.vacante_id AND e.estado = 'activa'
              LEFT JOIN resultados_evaluaciones re ON e.id = re.evaluacion_id AND re.candidato_id = ? AND re.postulacion_id = p.id
              WHERE p.perfil_id = ? 
              ORDER BY p.fecha_postulacion DESC";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        die("Error al preparar la consulta (postulaciones): " . $conexion->error);
    }
    $stmt->bind_param("ii", $alumno_id, $perfil_id);
    if (!$stmt->execute()) {
        die("Error al ejecutar la consulta (postulaciones): " . $stmt->error);
    }
    $result = $stmt->get_result();
    $postulaciones = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Solicitudes</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png"/>
    <style>
    /* Estilos base */
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
        font-family: 'Poppins', sans-serif;
    }

    body {
        background-color: #f0f5ff;
    }

    /* Contenedor principal */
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
        max-width: 1000px;
        margin: 0 auto;
    }

    /* Header */
    .header-seccion {
        background-color: #ffffff;
        border-radius: 15px;
        padding: 20px 30px;
        margin-bottom: 25px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        max-width: 1000px;
        margin-left: auto;
        margin-right: auto;
    }

    .titulo {
        color: #2563eb;
        font-weight: 600;
        font-size: 1.8rem;
    }

    /* Filtros contenedor */
    .filtros-contenedor {
        background-color: #ffffff;
        border-radius: 15px;
        padding: 25px 30px;
        margin-bottom: 25px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        max-width: 1000px;
        margin-left: auto;
        margin-right: auto;
    }

    .filtros-contenedor:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
    }

    .filtros-superior {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
    }

    .grupo-filtro {
        display: flex;
        gap: 1rem;
        align-items: center;
    }

    .busqueda {
        display: flex;
        align-items: center;
        border: 1.5px solid #e0e7ff;
        border-radius: 10px;
        padding: 0 15px;
        background-color: #f8fafc;
        transition: all 0.25s;
        flex: 1;
        min-width: 200px;
    }

    .busqueda:focus-within {
        border-color: #2563eb;
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
        background-color: #fff;
    }

    .busqueda i {
        color: #6b7280;
    }

    .busqueda input {
        border: none;
        outline: none;
        padding: 12px 15px 12px 0.5rem;
        font-size: 14px;
        background-color: transparent;
        color: #000000;
        width: 100%;
    }

    /* Estilos del select personalizado */
    .custom-select {
        position: relative;
        display: inline-block;
        min-width: 180px;
    }

    .select-selected {
        padding: 12px 15px;
        border: 1.5px solid #e0e7ff;
        border-radius: 10px;
        font-size: 14px;
        color: #000000;
        background-color: #f8fafc;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        transition: all 0.25s;
    }

    .select-selected:hover {
        border-color: #2563eb;
        background-color: #fff;
    }

    .select-items {
        position: absolute;
        background: white;
        border: 1.5px solid #e0e7ff;
        border-radius: 10px;
        top: 100%;
        left: 0;
        right: 0;
        z-index: 99;
        box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
        max-height: 0;
        overflow: hidden;
        opacity: 0;
        transition: all 0.3s ease-in-out;
    }

    .select-items.show {
        max-height: 200px;
        opacity: 1;
        margin-top: 0.5rem;
    }

    .select-items div {
        padding: 12px 15px;
        font-size: 14px;
        color: #000000;
        cursor: pointer;
        transition: background-color 0.2s ease;
    }

    .select-items div:hover {
        background: #f8fafc;
    }

    /* Contenedor tabla */
    .contenedor-tabla {
        background-color: #ffffff;
        border-radius: 15px;
        padding: 25px 30px;
        margin-bottom: 25px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        max-width: 1000px;
        margin-left: auto;
        margin-right: auto;
    }

    .contenedor-tabla:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    th {
        text-align: left;
        padding: 1rem;
        font-size: 0.9rem;
        font-weight: 600;
        color: #000000;
        background: #f8fafc;
        border-bottom: 2px solid #e0e7ff;
    }

    td {
        padding: 1rem;
        font-size: 0.9rem;
        color: #000000;
        border-bottom: 1px solid #e0e7ff;
    }

    tr:hover td {
        background: #f8fafc;
    }

    /* Estilos para las etiquetas de estado */
    .estado-badge {
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 500;
    }

    .estado-pendiente {
        background: #f3f4f6;
        color: #4b5563;
    }

    .estado-leido {
        background: #dbeafe;
        color: #1e40af;
    }

    .estado-aceptado {
        background: #dcfce7;
        color: #166534;
    }

    .estado-rechazado {
        background: #fee2e2;
        color: #991b1b;
    }

    .estado-entrevista {
        background: #e0f2fe;
        color: #0369a1;
    }

    /* Placeholder color */
    ::placeholder {
        color: #000000;
        opacity: 0.5;
    }

    /* Estilos para el botón de filtros en móvil */
    .menu-filtros-mobile {
        display: none;
        margin-bottom: 15px;
    }

    .filtros-toggle {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 12px 15px;
        background: #ffffff;
        border-radius: 10px;
        border: 1.5px solid #e0e7ff;
        width: 100%;
        cursor: pointer;
        color: #2563eb;
        font-size: 14px;
        font-weight: 500;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
        transition: all 0.3s ease;
    }

    .filtros-toggle:hover {
        background: #f8fafc;
        border-color: #2563eb;
    }

    .filtros-toggle-icon {
        transition: transform 0.3s;
    }

    .filtros-toggle.active .filtros-toggle-icon {
        transform: rotate(180deg);
    }

    /* Animaciones para el contenedor de filtros */
    @keyframes filterOpen {
        0% {
            opacity: 0;
            transform: translateY(-20px);
            height: 0;
        }
        100% {
            opacity: 1;
            transform: translateY(0);
            height: auto;
        }
    }

    @keyframes filterClose {
        0% {
            opacity: 1;
            transform: translateY(0);
            height: auto;
        }
        100% {
            opacity: 0;
            transform: translateY(-20px);
            height: 0;
        }
    }

    /* Mobile Styles */
    @media (max-width: 768px) {
        .contenedor-principal {
            left: 0 !important;
            padding: 15px 10px;
            width: 100%;
        }

        .header-seccion {
            padding: 15px 20px;
            margin-bottom: 15px;
        }

        .titulo {
            font-size: 1.4rem;
            text-align: center;
        }

        /* Mostrar el botón de filtros en móvil */
        .menu-filtros-mobile {
            display: block;
        }

        .filtros-contenedor {
            padding: 15px;
            margin-bottom: 15px;
            border-radius: 10px;
            display: none;
            overflow: hidden; /* Para evitar desbordes durante la animación */
        }

        .filtros-contenedor.active {
            display: block;
            animation: filterOpen 0.3s ease forwards;
        }

        .filtros-contenedor.closing {
            display: block;
            animation: filterClose 0.3s ease forwards;
        }

        .filtros-contenedor:hover {
            transform: none;
        }

        .filtros-superior {
            flex-direction: column;
            gap: 15px;
            align-items: stretch;
        }

        .grupo-filtro {
            width: 100%;
            flex-direction: row;
            align-items: center;
            gap: 10px;
            justify-content: space-between;
        }

        .busqueda {
            width: 100%;
            min-width: unset;
        }

        .busqueda input {
            width: 100%;
        }

        .custom-select {
            width: 50%;
        }

        .select-selected {
            width: 100%;
            font-size: 13px;
        }

        .grupo-filtro span {
            font-size: 14px;
            color: #000000;
            font-weight: 500;
            white-space: nowrap;
        }

        /* Hide desktop table on mobile */
        .tabla-desktop {
            display: none;
        }

        /* Card style for mobile */
        .tarjetas-mobile {
            display: grid;
            gap: 15px;
        }

        .tarjeta-solicitud {
            background-color: #ffffff;
            border-radius: 10px;
            padding: 15px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            border: 1px solid #e0e7ff;
        }

        .tarjeta-titulo {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 12px;
            color: #000000;
        }

        .tarjeta-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .tarjeta-fecha {
            font-size: 0.8rem;
            color: #6b7280;
        }

        .no-solicitudes {
            text-align: center;
            padding: 30px 15px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            font-size: 0.9rem;
            color: #4b5563;
        }

        .contenedor-tabla {
            padding: 0;
            background: transparent;
            box-shadow: none;
        }

        .contenedor-tabla:hover {
            transform: none;
            box-shadow: none;
        }
    }

    /* Ajustes para pantallas intermedias (tablets) */
    @media (min-width: 769px) and (max-width: 1024px) {
        .contenedor-principal {
            padding: 15px;
        }

        .filtros-superior {
            flex-direction: row;
            gap: 1rem;
        }

        .grupo-filtro {
            flex-direction: row;
            justify-content: space-between;
        }

        .busqueda {
            min-width: 150px;
        }

        .custom-select {
            min-width: 150px;
        }
    }
    
    /* Modificaciones para que el dropdown se superponga correctamente */
.custom-select {
    position: relative;
    display: inline-block;
    min-width: 180px;
    z-index: 50; /* Aumentar z-index del contenedor */
}

.select-items {
    position: absolute;
    background: white;
    border: 1.5px solid #e0e7ff;
    border-radius: 10px;
    top: 100%;
    left: 0;
    right: 0;
    z-index: 1000; /* Aumentar z-index para que esté por encima de todo */
    box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
    max-height: 0;
    overflow: hidden;
    opacity: 0;
    transition: all 0.3s ease-in-out;
    pointer-events: none; /* Desactivar interacción cuando está cerrado */
}

.select-items.show {
    max-height: 200px;
    opacity: 1;
    margin-top: 0.5rem;
    pointer-events: auto; /* Reactivar interacción cuando está visible */
}

/* En dispositivos móviles, asegurar que el dropdown no se recorte */
@media (max-width: 768px) {
    .select-items {
        width: 100%;
        max-height: none; /* Eliminar la restricción de altura en móvil cuando está cerrado */
    }
    
    .select-items.show {
        max-height: 250px; /* Mayor altura para móviles cuando está abierto */
    }
    
    /* Asegurar que los contenedores padre no recorten el dropdown */
    .filtros-contenedor {
        overflow: visible !important; /* Sobrescribir overflow:hidden para que no recorte dropdowns */
    }
    
    .grupo-filtro {
        position: relative; /* Para contener correctamente elementos absolutos */
    }
}
    </style>
</head>
 <?php
    include './userbar.php';
    include './sidebar.php';
  ?> 

<body>
    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <h1 class="titulo">Mis Solicitudes</h1>
            </div>

            <!-- Mobile Filters Toggle -->
            <div class="menu-filtros-mobile">
                <button class="filtros-toggle">
                    <span>Filtrar y ordenar</span>
                    <i class="fas fa-chevron-down filtros-toggle-icon"></i>
                </button>
            </div>

            <div class="filtros-contenedor">
                <div class="filtros-superior">
                    <div class="grupo-filtro">
                        <div class="busqueda">
                            <i class="fas fa-search"></i>
                            <input type="text" id="searchInput" placeholder="Buscar solicitud" />
                        </div>
                    </div>
                    <div class="grupo-filtro">
                        <span>Ordenar por</span>
                        <div class="custom-select">
                            <div class="select-selected">Más reciente <i class="fas fa-chevron-down"></i></div>
                            <div class="select-items">
                                <div data-value="desc">Más reciente</div>
                                <div data-value="asc">Más antiguo</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Desktop Table View -->
            <div class="contenedor-tabla tabla-desktop">
                <table>
                    <thead>
                        <tr>
                            <th>TÍTULO</th>
                            <th>ESTADO</th>
                            <th>EVALUACIÓN</th>
                            <th>PUBLICADO</th>
                        </tr>
                    </thead>
                    <tbody id="solicitudesTable">
                        <?php if (count($postulaciones) > 0): ?>
                            <?php foreach ($postulaciones as $postulacion): ?>
                                <tr data-date="<?php echo date('Y-m-d', strtotime($postulacion['fecha_postulacion'])); ?>">
                                    <td><?php echo htmlspecialchars($postulacion['titulo']); ?></td>
                                    <td>
                                        <?php
                                        $estado_bd = strtolower($postulacion['estado'] ?? 'pendiente');
                                        $estado_mostrar = 'Pendiente';
                                        $claseEstado = 'estado-pendiente';
                                        switch ($estado_bd) {
                                            case 'leida': 
                                                $estado_mostrar = 'Leído'; 
                                                $claseEstado = 'estado-leido'; 
                                                break;
                                            case 'aceptada': 
                                                $estado_mostrar = 'Aceptado'; 
                                                $claseEstado = 'estado-aceptado'; 
                                                break;
                                            case 'rechazada': 
                                                $estado_mostrar = 'Rechazado'; 
                                                $claseEstado = 'estado-rechazado'; 
                                                break;
                                            case 'entrevista': 
                                                $estado_mostrar = 'Entrevista'; 
                                                $claseEstado = 'estado-entrevista'; 
                                                break;
                                            default: 
                                                $estado_mostrar = 'Pendiente'; 
                                                $claseEstado = 'estado-pendiente';
                                        }
                                        ?>
                                        <span class="estado-badge <?php echo $claseEstado; ?>">
                                            <?php echo htmlspecialchars($estado_mostrar); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($postulacion['evaluacion_id'])): ?>
                                            <?php if (!empty($postulacion['resultado_id'])): ?>
                                                <span style="color: #10b981; font-size: 0.9rem;">
                                                    <i class="fas fa-check-circle"></i> Completada
                                                </span>
                                            <?php else: ?>
                                                <a href="realizar_evaluacion.php?evaluacion_id=<?php echo $postulacion['evaluacion_id']; ?>&postulacion_id=<?php echo $postulacion['postulacion_id']; ?>" 
                                                   class="btn-realizar-evaluacion"
                                                   style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #2563eb; color: white; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: 500; transition: all 0.2s;">
                                                    <i class="fas fa-clipboard-check"></i> Realizar
                                                </a>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color: #94a3b8; font-size: 0.9rem;">No disponible</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('d M Y', strtotime($postulacion['fecha_postulacion'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 2rem;">
                                    No has realizado ninguna solicitud aún.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Card View -->
            <div class="tarjetas-mobile">
                <?php if (count($postulaciones) > 0): ?>
                    <?php foreach ($postulaciones as $postulacion): ?>
                        <?php
                        $estado_bd = strtolower($postulacion['estado'] ?? 'pendiente');
                        $estado_mostrar = 'Pendiente';
                        $claseEstado = 'estado-pendiente';
                        switch ($estado_bd) {
                            case 'leida': 
                                $estado_mostrar = 'Leído'; 
                                $claseEstado = 'estado-leido'; 
                                break;
                            case 'aceptada': 
                                $estado_mostrar = 'Aceptado'; 
                                $claseEstado = 'estado-aceptado'; 
                                break;
                            case 'rechazada': 
                                $estado_mostrar = 'Rechazado'; 
                                $claseEstado = 'estado-rechazado'; 
                                break;
                            case 'entrevista': 
                                $estado_mostrar = 'Entrevista'; 
                                $claseEstado = 'estado-entrevista'; 
                                break;
                            default: 
                                $estado_mostrar = 'Pendiente'; 
                                $claseEstado = 'estado-pendiente';
                        }
                        ?>
                        <div class="tarjeta-solicitud"
                            data-date="<?php echo date('Y-m-d', strtotime($postulacion['fecha_postulacion'])); ?>">
                            <div class="tarjeta-titulo"><?php echo htmlspecialchars($postulacion['titulo']); ?></div>
                            <div class="tarjeta-info">
                                <span class="estado-badge <?php echo $claseEstado; ?>">
                                    <?php echo htmlspecialchars($estado_mostrar); ?>
                                </span>
                                <?php if (!empty($postulacion['evaluacion_id'])): ?>
                                    <?php if (!empty($postulacion['resultado_id'])): ?>
                                        <span style="color: #10b981; font-size: 0.85rem;">
                                            <i class="fas fa-check-circle"></i> Evaluación completada
                                        </span>
                                    <?php else: ?>
                                        <a href="realizar_evaluacion.php?evaluacion_id=<?php echo $postulacion['evaluacion_id']; ?>&postulacion_id=<?php echo $postulacion['postulacion_id']; ?>" 
                                           class="btn-realizar-evaluacion"
                                           style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: #2563eb; color: white; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: 500;">
                                            <i class="fas fa-clipboard-check"></i> Realizar Evaluación
                                        </a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #94a3b8; font-size: 0.85rem;">Sin evaluación</span>
                                <?php endif; ?>
                                <span
                                    class="tarjeta-fecha"><?php echo date('d M Y', strtotime($postulacion['fecha_postulacion'])); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-solicitudes">
                        No has realizado ninguna solicitud aún.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function () {
            // Detectar si estamos en móvil
            const isMobile = window.innerWidth <= 768;

            // Mostrar los elementos correctos según el tamaño de pantalla
            function adjustLayout() {
                const windowWidth = window.innerWidth;

                if (windowWidth <= 768) {
                    $('.tabla-desktop').hide();
                    $('.tarjetas-mobile').show();

                    // Ocultar filtros por defecto en móvil
                    if (!$('.filtros-toggle').hasClass('active')) {
                        $('.filtros-contenedor').removeClass('active').hide();
                    }
                } else {
                    $('.tabla-desktop').show();
                    $('.tarjetas-mobile').hide();
                    $('.filtros-contenedor').show().addClass('active');
                }
            }

            // Ejecutar al cargar
            adjustLayout();

            // Ejecutar cuando cambie el tamaño de la ventana
            $(window).on('resize', function () {
                adjustLayout();
            });

            // Mover a la derecha cuando el sidebar se abra
            $('.sidebar').hover(
                function () {
                    if (!isMobile) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function () {
                    if (!isMobile) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );

            // Toggle de filtros en móvil con animación personalizada
            $('.filtros-toggle').on('click', function () {
                const $this = $(this);
                const $filtrosContenedor = $('.filtros-contenedor');

                $this.toggleClass('active');

                if ($this.hasClass('active')) {
                    // Mostrar con animación de apertura
                    $filtrosContenedor.removeClass('closing').addClass('active').show();
                } else {
                    // Cerrar con animación de cierre
                    $filtrosContenedor.removeClass('active').addClass('closing');
                    // Ocultar el contenedor después de que termine la animación
                    setTimeout(() => {
                        if (!$this.hasClass('active')) {
                            $filtrosContenedor.hide();
                        }
                    }, 300); // 300ms coincide con la duración de la animación
                }
            });

            const searchInput = document.getElementById('searchInput');
            const tableBody = document.getElementById('solicitudesTable');
            const rows = Array.from(tableBody.getElementsByTagName('tr'));
            const cardElements = Array.from(document.querySelectorAll('.tarjeta-solicitud'));
            const selectSelected = document.querySelector('.select-selected');
            const selectItems = document.querySelector('.select-items');
            const options = selectItems.querySelectorAll('div');
            let sortOrder = 'desc';

            function filterAndSortSolicitudes() {
                const searchTerm = searchInput.value.trim().toLowerCase();

                // Filter and sort table rows (desktop)
                let filteredRows = rows.filter(row => {
                    if (!row.cells || row.cells.length < 3) return true; // Skip placeholder row
                    const title = row.cells[0].textContent.toLowerCase();
                    return searchTerm.length < 2 || title.startsWith(searchTerm);
                });

                filteredRows.sort((a, b) => {
                    if (!a.getAttribute('data-date') || !b.getAttribute('data-date')) return 0;
                    const dateA = new Date(a.getAttribute('data-date'));
                    const dateB = new Date(b.getAttribute('data-date'));
                    return sortOrder === 'desc' ? dateB - dateA : dateA - dateB;
                });

                tableBody.innerHTML = '';
                if (filteredRows.length === 0) {
                    const noResultsRow = document.createElement('tr');
                    const noResultsCell = document.createElement('td');
                    noResultsCell.setAttribute('colspan', '3');
                    noResultsCell.style.textAlign = 'center';
                    noResultsCell.style.padding = '2rem';
                    noResultsCell.textContent = 'No se encontraron solicitudes que coincidan con tu búsqueda.';
                    noResultsRow.appendChild(noResultsCell);
                    tableBody.appendChild(noResultsRow);
                } else {
                    filteredRows.forEach(row => tableBody.appendChild(row));
                }

                // Filter and sort cards (mobile)
                let filteredCards = cardElements.filter(card => {
                    const title = card.querySelector('.tarjeta-titulo').textContent.toLowerCase();
                    return searchTerm.length < 2 || title.startsWith(searchTerm);
                });

                filteredCards.sort((a, b) => {
                    if (!a.getAttribute('data-date') || !b.getAttribute('data-date')) return 0;
                    const dateA = new Date(a.getAttribute('data-date'));
                    const dateB = new Date(b.getAttribute('data-date'));
                    return sortOrder === 'desc' ? dateB - dateA : dateA - dateB;
                });

                const cardsContainer = document.querySelector('.tarjetas-mobile');
                cardsContainer.innerHTML = '';

                if (filteredCards.length === 0) {
                    const noResults = document.createElement('div');
                    noResults.className = 'no-solicitudes';
                    noResults.textContent = 'No se encontraron solicitudes que coincidan con tu búsqueda.';
                    cardsContainer.appendChild(noResults);
                } else {
                    filteredCards.forEach(card => cardsContainer.appendChild(card));
                }
            }

            searchInput.addEventListener('input', filterAndSortSolicitudes);
            selectSelected.addEventListener('click', () => {
                selectItems.classList.toggle('show');
            });

            options.forEach(option => {
                option.addEventListener('click', () => {
                    selectSelected.childNodes[0].textContent = option.textContent;
                    sortOrder = option.getAttribute('data-value');
                    selectItems.classList.remove('show');
                    filterAndSortSolicitudes();
                });
            });

            document.addEventListener('click', (e) => {
                if (!selectSelected.contains(e.target) && !selectItems.contains(e.target)) {
                    selectItems.classList.remove('show');
                }
            });

            // Para actualizar la página cada cierto tiempo y ver cambios
            setInterval(function () {
                location.reload();
            }, 30000); // Actualiza cada 30 segundos

            filterAndSortSolicitudes();
        });
    </script>
</body>
</html>