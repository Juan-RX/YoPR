<?php
require_once 'functions.php';
include 'navbar.php';
require_once 'enviar_correo.php'; // Ajusta si tu ruta es distinta

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Verificar si existe el ID de la vacante en la URL
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: vacantes.php");
    exit;
}

$vacante_id = (int)$_GET['id'];

/* ------------------------------------------------------------------
   1) BLOQUEO BACKEND: si la vacante está DESACTIVADA, no se puede ver
   ------------------------------------------------------------------ */
$estadoStmt = $conexion->prepare("SELECT estado, fecha_expiracion FROM vacantes WHERE id = ?");
if (!$estadoStmt) {
    http_response_code(500);
    exit('Error al preparar la consulta de estado: ' . $conexion->error);
}
$estadoStmt->bind_param("i", $vacante_id);
$estadoStmt->execute();
$estadoRes = $estadoStmt->get_result();
if ($estadoRes->num_rows === 0) {
    // No existe
    header("Location: vacantes.php?error=vacante_no_encontrada");
    exit;
}
list($estadoVacante, $fechaExp) = array_values($estadoRes->fetch_assoc());
$estadoStmt->close();

// 🔁 Cambio: si está desactivada -> redirigir al listado con aviso
if (strtolower($estadoVacante) === 'desactivada') {
    header("Location: vacantes.php?error=vacante_desactivada");
    exit;
}

// 2) Obtener los datos completos de la vacante (permitimos que esté pausada; expiradas se filtran por fecha)
$query = "
    SELECT v.*, e.nombre_empresa, e.logo 
    FROM vacantes v 
    INNER JOIN empresas e ON v.empresa_id = e.id 
    WHERE v.id = ? AND v.fecha_expiracion >= CURDATE()
";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (vacantes): " . $conexion->error);
}
$stmt->bind_param("i", $vacante_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (vacantes): " . $stmt->error);
}
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    header("Location: vacantes.php?error=vacante_no_encontrada");
    exit;
}
$vacante = $resultado->fetch_assoc();
$stmt->close();

// 3) Verificar el tipo de usuario si está logueado (usar la sesión como fuente de verdad)
$usuario_logeado = isset($_SESSION['usuario_id']);
$es_alumno  = false;
$es_empresa = false;
$ya_aplico  = false;
$tiene_cv   = false; // Verificar si tiene CV
$usuario_id = null;
$perfil_id  = null;

if ($usuario_logeado) {
    $usuario_id  = (int)$_SESSION['usuario_id'];
    $tipo_sesion = strtolower($_SESSION['tipo_usuario'] ?? '');

    if ($tipo_sesion === 'alumno') {
        $es_alumno = true;

        // Verificar si es alumno (perfil_infob) Y si tiene CV
        $qPerfil = "SELECT id, cv FROM perfil_infob WHERE usuario_id = ?";
        $sPerfil = $conexion->prepare($qPerfil);
        if (!$sPerfil) {
            die("Error al preparar la consulta (perfil): " . $conexion->error);
        }
        $sPerfil->bind_param("i", $usuario_id);
        $sPerfil->execute();
        $rPerfil = $sPerfil->get_result();

        if ($rPerfil->num_rows > 0) {
            $perfil     = $rPerfil->fetch_assoc();
            $perfil_id  = (int)$perfil['id'];
            $tiene_cv   = !empty($perfil['cv']);

            // Verificar si ya aplicó
            $qAplico = "SELECT id FROM postulaciones WHERE perfil_id = ? AND vacante_id = ?";
            $sAplico = $conexion->prepare($qAplico);
            if (!$sAplico) {
                die("Error al preparar la consulta (postulaciones): " . $conexion->error);
            }
            $sAplico->bind_param("ii", $perfil_id, $vacante_id);
            $sAplico->execute();
            $rAplico = $sAplico->get_result();
            $ya_aplico = ($rAplico->num_rows > 0);
            $sAplico->close();
        }
        $sPerfil->close();

    } elseif ($tipo_sesion === 'empresa') {
        $es_empresa = true;
    }
}


// 4) Obtener el usuario_id de la empresa y enviar notificación de visualización
$query_empresa = "SELECT usuario_id FROM empresas WHERE id = (SELECT empresa_id FROM vacantes WHERE id = ?)";
$stmt_empresa = $conexion->prepare($query_empresa);
$stmt_empresa->bind_param("i", $vacante_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();

if ($result_empresa->num_rows > 0) {
    $usuario_empresa = (int)$result_empresa->fetch_assoc()['usuario_id'];

    if ($es_alumno) { 
        
        // 1. Obtenemos el nombre completo de la sesión
        $nombre_completo = $_SESSION['nombre'] ?? 'Un alumno';
        
        // --- LÓGICA PARA RECORTAR EL NOMBRE ---
        // Dividimos el nombre en palabras (usando el espacio como separador)
        $palabras = explode(' ', trim($nombre_completo));
        

        if (count($palabras) > 1) {
            $nombre_para_mostrar = $palabras[0] . ' ...';
        } else {
            // Si solo tiene 1 o 2 palabras (ej: Juan Pérez), lo dejamos tal cual
            $nombre_para_mostrar = $nombre_completo;
        }

        // 2. Obtenemos el título de la vacante
        $tituloNoti = $vacante['titulo'] ?? 'Vacante';
        
        // 3. Creamos el mensaje personalizado (usando <strong> para negritas)
        $mensaje_personalizado = 'El alumno <strong>' . htmlspecialchars($nombre_para_mostrar) . '</strong> ha visto tu vacante "' . $tituloNoti . '".';

        // 4. Enviamos la notificación
        crearNotificacion(
            $usuario_empresa,
            'vacante_leida',
            'Vacante vista',
            $mensaje_personalizado, 
            "detalles_vacante.php?id=$vacante_id" 
        );
    }
}
$stmt_empresa->close();

$conexion->close();

// Función para sanitizar HTML permitiendo ciertas etiquetas
function sanitize_html($text) {
    $allowed_tags = '<p><br><ul><ol><li><strong><em><u><b><i><a><h1><h2><h3><h4><h5><h6><blockquote><code><pre><hr><table><tr><td><th><thead><tbody><span><div><img>';
    $text = strip_tags($text, $allowed_tags);
    // Limpieza adicional para enlaces peligrosos
    $text = preg_replace('/<a\s[^>]*href\s*=\s*["\']javascript:.*?["\']/i', '<a>', $text);
    return $text;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalles de la Vacante - <?php echo htmlspecialchars($vacante['titulo']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/common/detalles_vacante.css"/>
</head>
<body>
    <div class="notification-container" id="notificationContainer"></div>

    <div class="container">
        <div class="header">
            <h1 class="titulo-pagina">Detalles de la vacante</h1>
            <a href="vacantes.php" class="btn-volver">
                <i class="fas fa-arrow-left"></i> Volver al listado
            </a>
        </div>

        <div class="contenido-principal">
            <div class="vacante-details">
                <div class="seccion">
                    <h2 class="seccion-titulo">Información básica</h2>
                    <div class="detalles-grupo">
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-briefcase"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Título</div>
                                <div class="detalle-contenido"><?php echo htmlspecialchars($vacante['titulo']); ?></div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-info-circle"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Tipo</div>
                                <div class="detalle-contenido"><?php echo htmlspecialchars($vacante['tipo']); ?></div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-money-bill-wave"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Remuneración</div>
                                <div class="detalle-contenido">
                                    <?php 
                                    if ($vacante['tipo_pago'] === 'rango') {
                                        echo htmlspecialchars(number_format((float)$vacante['salario_minimo'], 2)) . ' - ' . 
                                             htmlspecialchars(number_format((float)$vacante['salario_maximo'], 2)) . ' ' . 
                                             htmlspecialchars($vacante['moneda']) . ' / ' . 
                                             htmlspecialchars($vacante['tipo_tarifa']);
                                    } else {
                                        echo htmlspecialchars(number_format((float)$vacante['salario_fijo'], 2)) . ' ' . 
                                             htmlspecialchars($vacante['moneda']) . ' / ' . 
                                             htmlspecialchars($vacante['tipo_tarifa']);
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="far fa-calendar-alt"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Fecha límite</div>
                                <div class="detalle-contenido">
                                    <?php 
                                    $meses_es = array("Enero","Febrero","Marzo","Abril","Mayo","Junio","Julio","Agosto","Septiembre","Octubre","Noviembre","Diciembre");
                                    $fecha = new DateTime($vacante['fecha_expiracion']);
                                    echo $fecha->format('d') . ' de ' . $meses_es[$fecha->format('n')-1] . ', ' . $fecha->format('Y');
                                    ?>
                                </div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-calendar-check"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Fecha de publicación</div>
                                <div class="detalle-contenido">
                                    <?php 
                                    $meses_es = array("Enero","Febrero","Marzo","Abril","Mayo","Junio","Julio","Agosto","Septiembre","Octubre","Noviembre","Diciembre");
                                    $fecha = new DateTime($vacante['fecha_publicacion']);
                                    echo $fecha->format('d') . ' de ' . $meses_es[$fecha->format('n')-1] . ', ' . $fecha->format('Y');
                                    ?>
                                </div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-users"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Cantidad a reclutar</div>
                                <div class="detalle-contenido">
                                    <?php 
                                    if (!empty($vacante['cantidad'])) {
                                        if ($vacante['cantidad'] === 'mas') {
                                            echo 'Más de 5 personas';
                                        } else {
                                            $cant = (int)$vacante['cantidad'];
                                            echo htmlspecialchars($cant) . ' ' . ($cant === 1 ? 'persona' : 'personas');
                                        }
                                    } else {
                                        echo 'No especificado';
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-user-graduate"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Carreras</div>
                                <div class="detalle-contenido">
                                    <div class="tags-container">
                                        <?php 
                                        if (!empty($vacante['carrera'])) {
                                            $carreras = explode(',', $vacante['carrera']);
                                            foreach ($carreras as $carrera) {
                                                $carrera = trim($carrera);
                                                $carrera_nombre = '';
                                                switch ($carrera) {
                                                    case 'sistemas': $carrera_nombre = 'Ing. en Sistemas Computacionales'; break;
                                                    case 'industrial': $carrera_nombre = 'Ing. Industrial'; break;
                                                    case 'administracion': $carrera_nombre = 'Administración de Empresas'; break;
                                                    case 'contaduria': $carrera_nombre = 'Contaduría Pública'; break;
                                                    case 'mecanica': $carrera_nombre = 'Ing. Mecánica'; break;
                                                    case 'electronica': $carrera_nombre = 'Ing. Electrónica'; break;
                                                    case 'quimica': $carrera_nombre = 'Ing. Química'; break;
                                                    case 'gestion': $carrera_nombre = 'Gestión Empresarial'; break;
                                                    default: $carrera_nombre = $carrera;
                                                }
                                                echo '<span class="tag">' . htmlspecialchars($carrera_nombre) . '</span>';
                                            }
                                        } else {
                                            echo '<span>No especificado</span>';
                                        }
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-map-marker-alt"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Ubicación</div>
                                <div class="detalle-contenido"><?php echo htmlspecialchars($vacante['ciudad']); ?></div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-tags"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Categoría</div>
                                <div class="detalle-contenido"><?php echo htmlspecialchars($vacante['categoria']); ?></div>
                            </div>
                        </div>
                        <div class="detalle-item">
                            <div class="detalle-icono"><i class="fas fa-clock"></i></div>
                            <div class="detalle-info">
                                <div class="detalle-titulo">Modalidad</div>
                                <div class="detalle-contenido">
                                    <div class="tags-container">
                                        <?php 
                                        if (!empty($vacante['modalidad'])) {
                                            $modalidades = explode(',', $vacante['modalidad']);
                                            foreach ($modalidades as $modalidad) {
                                                $modalidad = trim($modalidad);
                                                $modalidad_nombre = '';
                                                switch ($modalidad) {
                                                    case 'medio_tiempo': $modalidad_nombre = 'Medio tiempo'; break;
                                                    case 'tiempo_completo': $modalidad_nombre = 'Tiempo completo'; break;
                                                    case 'remoto': $modalidad_nombre = 'Remoto'; break;
                                                    case 'hibrido': $modalidad_nombre = 'Híbrido'; break;
                                                    default: $modalidad_nombre = $modalidad;
                                                }
                                                echo '<span class="tag">' . htmlspecialchars($modalidad_nombre) . '</span>';
                                            }
                                        } else {
                                            echo '<span>No especificado</span>';
                                        }
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="seccion">
                    <h2 class="seccion-titulo">Descripción</h2>
                    <div class="descripcion-seccion">
                        <div class="descripcion-text">
                            <?php echo sanitize_html($vacante['descripcion']); ?>
                        </div>
                    </div>
                </div>

                <!-- Desktop apply button -->
                <div class="postular-btn desktop-apply-btn">
                    <?php if ($usuario_logeado): ?>
                        <?php if ($es_alumno): ?>
                            <?php if ($ya_aplico): ?>
                                <button class="btn-postular" disabled>Ya aplicaste</button>
                            <?php elseif (!$tiene_cv): ?>
                                <a href="perfil.php" class="btn-subir-cv">
                                    <i class="fas fa-file-upload"></i>
                                    Sube tu CV para postularte
                                </a>
                            <?php else: ?>
                                <button class="btn-postular" id="btn-postular-desktop">Postularme</button>
                            <?php endif; ?>
                        <?php elseif ($es_empresa): ?>
                            <button class="btn-postular" disabled>No puedes postularte porque eres empresa</button>
                        <?php else: ?>
                            <button class="btn-postular" disabled>Debes ser alumno para postularte</button>
                        <?php endif; ?>
                    <?php else: ?>
                        <button class="btn-postular" id="btn-login-desktop">Inicia sesión para postularte</button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Sidebar empresa -->
            <div class="empresa-sidebar">
                <div class="empresa-info">
                    <?php if (!empty($vacante['logo'])): ?>
                        <img src="<?php echo htmlspecialchars($vacante['logo']); ?>" alt="Logo de <?php echo htmlspecialchars($vacante['nombre_empresa']); ?>" class="empresa-logo">
                    <?php else: ?>
                        <div class="empresa-logo-placeholder">
                            <i class="fas fa-building"></i>
                        </div>
                    <?php endif; ?>
                    
                    <h3 class="empresa-nombre"><?php echo htmlspecialchars($vacante['nombre_empresa']); ?></h3>
                    <p class="empresa-ubicacion">
                        <i class="fas fa-map-marker-alt"></i>
                        <?php echo htmlspecialchars($vacante['ciudad']); ?>, México
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Fixed apply button for mobile -->
    <div class="fixed-apply-btn" style="display: none;">
        <?php if ($usuario_logeado): ?>
            <?php if ($es_alumno): ?>
                <?php if ($ya_aplico): ?>
                    <button class="btn-postular" disabled>Ya aplicaste</button>
                <?php elseif (!$tiene_cv): ?>
                    <a href="perfil.php" class="btn-subir-cv">
                        <i class="fas fa-file-upload"></i>
                        Sube tu CV para postularte
                    </a>
                <?php else: ?>
                    <button class="btn-postular" id="btn-postular-mobile">Postularme</button>
                <?php endif; ?>
            <?php elseif ($es_empresa): ?>
                <button class="btn-postular" disabled>No puedes postularte porque eres empresa</button>
            <?php else: ?>
                <button class="btn-postular" disabled>Debes ser alumno para postularte</button>
            <?php endif; ?>
        <?php else: ?>
            <button class="btn-postular" id="btn-login-mobile">Inicia sesión para postularte</button>
        <?php endif; ?>
    </div>

    <!-- Modal de Evaluación -->
    <div class="modal-evaluacion-overlay" id="modalEvaluacion">
        <div class="modal-evaluacion">
            <div class="modal-evaluacion-header">
                <h2 id="modalEvaluacionTitulo">Evaluación</h2>
                <button class="btn-cerrar-modal-evaluacion" onclick="cerrarModalEvaluacion()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-evaluacion-body" id="modalEvaluacionBody">
                <div class="modal-loading-evaluacion">
                    <i class="fas fa-spinner fa-spin"></i>
                    <p>Cargando evaluación...</p>
                </div>
            </div>
        </div>
    </div>

    <style>
        /* Estilos del Modal de Evaluación */
        .modal-evaluacion-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 10000;
            padding: 20px;
        }
        .modal-evaluacion-overlay.activo {
            display: flex !important;
        }
        .modal-evaluacion-overlay:not(.activo) {
            display: none !important;
        }
        .modal-evaluacion {
            background: white;
            border-radius: 16px;
            width: 100%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            animation: fadeInScale 0.3s ease;
        }
        @keyframes fadeInScale {
            from {
                opacity: 0;
                transform: scale(0.95);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        .modal-evaluacion-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            border-bottom: 2px solid #e5e7eb;
            position: sticky;
            top: 0;
            background: white;
            z-index: 10;
        }
        .modal-evaluacion-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1e293b;
            margin: 0;
        }
        .btn-cerrar-modal-evaluacion {
            background: transparent;
            border: none;
            color: #64748b;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 6px;
            transition: all 0.2s;
        }
        .btn-cerrar-modal-evaluacion:hover {
            background: #f1f5f9;
            color: #1e293b;
        }
        .modal-evaluacion-body {
            padding: 30px;
        }
        .modal-loading-evaluacion {
            text-align: center;
            padding: 40px;
            color: #64748b;
        }
        .modal-loading-evaluacion i {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        .evaluacion-info {
            margin-bottom: 25px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
            border-left: 4px solid #2563eb;
        }
        .evaluacion-info h3 {
            font-size: 1.2rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 10px;
        }
        .evaluacion-info p {
            color: #64748b;
            margin: 0;
        }
        .form-evaluacion {
            display: flex;
            flex-direction: column;
            gap: 25px;
        }
        .pregunta-item {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e0e7ff;
        }
        .pregunta-numero-badge {
            display: inline-block;
            background: #2563eb;
            color: white;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.9rem;
            margin-right: 10px;
        }
        .pregunta-texto {
            font-size: 1.05rem;
            font-weight: 500;
            color: #1e293b;
            margin-bottom: 15px;
        }
        .opciones-evaluacion {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .opcion-evaluacion {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            background: white;
            border-radius: 8px;
            border: 2px solid #e0e7ff;
            cursor: pointer;
            transition: all 0.3s;
        }
        .opcion-evaluacion:hover {
            border-color: #2563eb;
            background: #f0f5ff;
        }
        .opcion-evaluacion input[type="radio"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        .opcion-evaluacion input[type="radio"]:checked + .opcion-label {
            color: #2563eb;
            font-weight: 600;
        }
        .opcion-label {
            flex: 1;
            color: #1e293b;
        }
        .opcion-valor-puntuacion {
            background: #e0e7ff;
            color: #3730a3;
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .respuesta-abierta-evaluacion {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e7ff;
            border-radius: 8px;
            font-size: 1rem;
            font-family: inherit;
            resize: vertical;
            min-height: 100px;
        }
        .respuesta-abierta-evaluacion:focus {
            outline: none;
            border-color: #2563eb;
        }
        .btn-enviar-evaluacion {
            background: #2563eb;
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 20px;
        }
        .btn-enviar-evaluacion:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        .btn-enviar-evaluacion:disabled {
            background: #94a3b8;
            cursor: not-allowed;
            transform: none;
        }
    </style>

    <script>
        // Mostrar botón fijo en móvil
        let isMobile = window.innerWidth <= 768;
        function syncButtons() {
            if (isMobile) {
                document.querySelector('.fixed-apply-btn').style.display = 'block';
                document.querySelector('.desktop-apply-btn').style.display = 'none';
            } else {
                document.querySelector('.fixed-apply-btn').style.display = 'none';
                document.querySelector('.desktop-apply-btn').style.display = 'flex';
            }
        }
        syncButtons();
        window.addEventListener('resize', function() {
            const currentIsMobile = window.innerWidth <= 768;
            if (currentIsMobile !== isMobile) {
                isMobile = currentIsMobile;
                syncButtons();
            }
        });

        function showNotification(message, type) {
            const container = document.getElementById('notificationContainer');
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            const icon = document.createElement('i');
            if (type === 'warning') icon.className = 'fas fa-exclamation-triangle notification-icon';
            else if (type === 'error') icon.className = 'fas fa-times-circle notification-icon';
            else icon.className = 'fas fa-envelope notification-icon';
            const messageElement = document.createElement('span');
            messageElement.className = 'notification-message';
            messageElement.textContent = message;
            notification.appendChild(icon);
            notification.appendChild(messageElement);
            container.appendChild(notification);
            setTimeout(() => notification.remove(), 4000);
        }

        function handleApplication() {
            const vacanteId = <?php echo json_encode($vacante_id); ?>;
            const usuarioId = <?php echo json_encode($usuario_id ?? null); ?>;

            if (!usuarioId) {
                showNotification('Debes iniciar sesión para postularte', 'error');
                setTimeout(() => {
                    window.location.href = 'registro.php?redirect=' + encodeURIComponent(window.location.href);
                }, 2000);
                return;
            }

            fetch('postular.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json','Accept': 'application/json'},
                body: JSON.stringify({vacante_id: vacanteId, usuario_id: usuarioId})
            })
            .then(response => {
                if (!response.ok) throw new Error('Error en la respuesta del servidor');
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Si tiene evaluación, mostrar modal de evaluación
                    if (data.tiene_evaluacion && data.evaluacion) {
                        mostrarModalEvaluacion(data.evaluacion, vacanteId, data.postulacion_id || null);
                    } else {
                        // Si no tiene evaluación, postulación exitosa
                        showNotification('Te has postulado exitosamente.', 'success');
                        const buttons = document.querySelectorAll('.btn-postular');
                        buttons.forEach(button => {
                            button.disabled = true;
                            button.textContent = 'Ya aplicaste';
                        });
                    }
                } else {
                    const messageType = (data.message && data.message.includes('CV')) ? 'warning' : 'error';
                    showNotification('Error: ' + (data.message || 'No se pudo procesar la postulación'), messageType);
                    if (data.message && data.message.includes('CV')) {
                        setTimeout(() => { window.location.href = 'perfil.php'; }, 3000);
                    }
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Hubo un error al postularte.', 'error');
            });
        }

        // Funciones para el modal de evaluación
        let evaluacionActual = null;
        let vacanteIdEvaluacion = null;
        let postulacionIdEvaluacion = null;

        function mostrarModalEvaluacion(evaluacion, vacanteId, postulacionId = null) {
            evaluacionActual = evaluacion;
            vacanteIdEvaluacion = vacanteId;
            postulacionIdEvaluacion = postulacionId;
            const modal = document.getElementById('modalEvaluacion');
            const titulo = document.getElementById('modalEvaluacionTitulo');
            const body = document.getElementById('modalEvaluacionBody');
            
            titulo.textContent = evaluacion.titulo || 'Evaluación';
            body.innerHTML = '<div class="modal-loading-evaluacion"><i class="fas fa-spinner fa-spin"></i><p>Cargando evaluación...</p></div>';
            modal.classList.add('activo');
            
            // Cargar las preguntas de la evaluación
            cargarEvaluacion(evaluacion.id);
        }

        function cargarEvaluacion(evaluacionId) {
            fetch(`obtener_evaluacion_alumno.php?evaluacion_id=${evaluacionId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        renderizarEvaluacion(data.evaluacion, data.preguntas);
                    } else {
                        document.getElementById('modalEvaluacionBody').innerHTML = `
                            <div style="text-align: center; padding: 40px;">
                                <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #dc2626; margin-bottom: 15px;"></i>
                                <p style="color: #64748b;">${data.message || 'Error al cargar la evaluación'}</p>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('modalEvaluacionBody').innerHTML = `
                        <div style="text-align: center; padding: 40px;">
                            <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #dc2626; margin-bottom: 15px;"></i>
                            <p style="color: #64748b;">Error al cargar la evaluación. Por favor, intenta de nuevo.</p>
                        </div>
                    `;
                });
        }

        function renderizarEvaluacion(evaluacion, preguntas) {
            const body = document.getElementById('modalEvaluacionBody');
            const esConfianza = evaluacion.tipo_evaluacion === 'confianza';
            
            let html = `
                <div class="evaluacion-info">
                    <h3>${evaluacion.titulo}</h3>
                    ${evaluacion.descripcion ? `<p>${evaluacion.descripcion}</p>` : ''}
                    <p style="margin-top: 10px; font-size: 0.9rem; color: #64748b;">
                        <i class="fas fa-info-circle"></i> Tipo: ${evaluacion.tipo_evaluacion_nombre}
                    </p>
                </div>
                <form class="form-evaluacion" id="formEvaluacion" onsubmit="enviarEvaluacion(event)">
                    <input type="hidden" name="evaluacion_id" value="${evaluacion.id}">
                    <input type="hidden" name="tipo_evaluacion" value="${evaluacion.tipo_evaluacion}">
                    <input type="hidden" name="vacante_id" value="${vacanteIdEvaluacion}">
                    ${postulacionIdEvaluacion ? `<input type="hidden" name="postulacion_id" value="${postulacionIdEvaluacion}">` : ''}
            `;
            
            preguntas.forEach((pregunta, index) => {
                // Escapar HTML pero preservar caracteres Unicode
                const preguntaTexto = pregunta.pregunta || '';
                html += `
                    <div class="pregunta-item">
                        <div class="pregunta-texto">
                            <span class="pregunta-numero-badge">${index + 1}</span>
                            <span style="white-space: pre-wrap;">${preguntaTexto}</span>
                        </div>
                `;
                
                if (pregunta.tipo === 'multiple' && pregunta.opciones) {
                    html += '<div class="opciones-evaluacion">';
                    const letras = ['A', 'B', 'C', 'D', 'E', 'F'];
                    pregunta.opciones.forEach((opcion, opcIndex) => {
                        const opcionTexto = opcion.opcion || '';
                        html += `
                            <label class="opcion-evaluacion">
                                <input type="radio" name="pregunta_${pregunta.id}" value="${opcion.id}" required>
                                <span class="opcion-label" style="white-space: pre-wrap;">${letras[opcIndex]}) ${opcionTexto}</span>
                            </label>
                        `;
                    });
                    html += '</div>';
                } else {
                    html += `
                        <textarea 
                            class="respuesta-abierta-evaluacion" 
                            name="pregunta_${pregunta.id}" 
                            placeholder="Escribe tu respuesta aquí..." 
                            required></textarea>
                    `;
                }
                
                html += '</div>';
            });
            
            html += `
                    <button type="submit" class="btn-enviar-evaluacion" id="btnEnviarEvaluacion">
                        <i class="fas fa-paper-plane"></i> Enviar Evaluación
                    </button>
                </form>
            `;
            
            body.innerHTML = html;
        }

        function enviarEvaluacion(event) {
            event.preventDefault();
            const form = document.getElementById('formEvaluacion');
            const btnEnviar = document.getElementById('btnEnviarEvaluacion');
            const formData = new FormData(form);
            
            btnEnviar.disabled = true;
            btnEnviar.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Enviando...';
            
            fetch('procesar_evaluacion.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => {
                        try {
                            const json = JSON.parse(text);
                            throw new Error(json.message || 'Error del servidor: ' + response.status);
                        } catch (e) {
                            throw new Error('Error del servidor: ' + response.status + ' - ' + text.substring(0, 100));
                        }
                    });
                }
                return response.json();
            })
            .then(data => {
                console.log('Respuesta del servidor:', data);
                
                // Cerrar el modal siempre, independientemente del resultado
                console.log('Cerrando modal...');
                cerrarModalEvaluacion();
                
                if (data && data.success) {
                    // Mostrar notificación de éxito
                    showNotification('Evaluación completada. Tu postulación ha sido confirmada.', 'success');
                    
                    // Recargar la página después de 1 segundo para reflejar los cambios
                    setTimeout(() => {
                        console.log('Recargando página...');
                        window.location.reload();
                    }, 1000);
                } else {
                    console.error('Error en la respuesta:', data);
                    showNotification('Error: ' + (data?.message || 'No se pudo procesar la evaluación'), 'error');
                    // No recargar si hay error, para que el usuario pueda ver el mensaje
                }
            })
            .catch(error => {
                console.error('Error completo:', error);
                // Cerrar el modal incluso si hay error
                cerrarModalEvaluacion();
                showNotification('Error: ' + (error.message || 'Hubo un error al enviar la evaluación. Por favor, intenta de nuevo.'), 'error');
                btnEnviar.disabled = false;
                btnEnviar.innerHTML = '<i class="fas fa-paper-plane"></i> Enviar Evaluación';
            });
        }

        function cerrarModalEvaluacion() {
            console.log('Ejecutando cerrarModalEvaluacion()');
            const modal = document.getElementById('modalEvaluacion');
            if (modal) {
                console.log('Modal encontrado, removiendo clase activo');
                modal.classList.remove('activo');
                // Forzar el cierre con display none por si acaso
                modal.style.display = 'none';
                
                // Limpiar el contenido del modal
                const body = document.getElementById('modalEvaluacionBody');
                if (body) {
                    body.innerHTML = '<div class="modal-loading-evaluacion"><i class="fas fa-spinner fa-spin"></i><p>Cargando evaluación...</p></div>';
                }
            } else {
                console.error('Modal no encontrado!');
            }
            evaluacionActual = null;
            vacanteIdEvaluacion = null;
            postulacionIdEvaluacion = null;
        }

        // Cerrar modal al hacer clic fuera
        document.getElementById('modalEvaluacion')?.addEventListener('click', function(e) {
            if (e.target === this) {
                cerrarModalEvaluacion();
            }
        });

        // Cerrar modal con ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                cerrarModalEvaluacion();
            }
        });

        <?php if ($usuario_logeado && $es_alumno && !$ya_aplico && $tiene_cv): ?>
        document.getElementById('btn-postular-desktop')?.addEventListener('click', handleApplication);
        document.getElementById('btn-postular-mobile')?.addEventListener('click', handleApplication);
        <?php endif; ?>

        <?php if (!$usuario_logeado): ?>
        document.getElementById('btn-login-desktop')?.addEventListener('click', () => {
            window.location.href = 'registro.php?redirect=' + encodeURIComponent(window.location.href);
        });
        document.getElementById('btn-login-mobile')?.addEventListener('click', () => {
            window.location.href = 'registro.php?redirect=' + encodeURIComponent(window.location.href);
        });
        <?php endif; ?>
    </script>
    <?php include './footer.php'; ?>
</body>
</html>
