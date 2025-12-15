<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Nota: Asumiendo que 'functions.php' contiene conectarDB()
require_once 'functions.php';

// Verificar si el usuario ha iniciado sesión
// Nota: Asumiendo que session_start() se llama en 'functions.php' o antes.
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit;
}

// Verificar si se proporcionó un vacante_id válido
if (!isset($_GET['vacante_id']) || !is_numeric($_GET['vacante_id'])) {
    header("Location: mis-vacantes.php");
    exit;
}

$vacante_id = (int) $_GET['vacante_id'];
$usuario_id = (int) $_SESSION['usuario_id'];

// Obtener conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener el id y nombre de la empresa para el usuario
$query = "SELECT e.id, e.nombre_empresa FROM empresas e WHERE e.usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (obtener empresa): " . $conexion->error);
}
$stmt->bind_param("i", $usuario_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (obtener empresa): " . $stmt->error);
}
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    header("Location: mis-vacantes.php");
    exit;
}
$empresa = $result->fetch_assoc();
$empresa_id = $empresa['id'];
$nombre_empresa = $empresa['nombre_empresa'];
$stmt->close();

/* ============================
   Plan de la empresa (membresía)
   ============================ */
$plan = 'basico'; // fallback
$planes_map = [
    'basico'      => 5,
    'profesional' => 50,
    'empresarial' => PHP_INT_MAX    // ilimitado
];

$qPlan = "SELECT plan 
          FROM membresias 
          WHERE user_id = ? AND status = 'active' 
          ORDER BY current_period_end DESC 
          LIMIT 1";
$stmt = $conexion->prepare($qPlan);
if ($stmt) {
    $stmt->bind_param("i", $usuario_id);
    if ($stmt->execute()) {
        $rsPlan = $stmt->get_result();
        if ($rsPlan && $rsPlan->num_rows > 0) {
            $plan = strtolower(trim(($rsPlan->fetch_assoc()['plan'] ?? 'basico')));
        }
    }
    $stmt->close();
}
$limite_postulantes = $planes_map[$plan] ?? 5;

/* ============================
   Banner de upgrade (según plan)
   ============================ */
$banner = [
    'clickable' => true,
    'class'     => 'info',
    'title'     => '',
    'desc'      => '',
    'cta'       => 'Ver planes',
    'href'      => 'planes.php'
];

if ($plan === 'basico') {
    $banner['class'] = 'upgrade';
    $banner['title'] = 'Visualiza más aspirantes';
    $banner['desc']  = 'Para ver más de ' . $limite_postulantes . ' aspirantes en esta vacante, mejora al plan Profesional.';
    $banner['cta']   = 'Mejorar a Profesional';
    $banner['href']  = 'planes.php#profesional';
} elseif ($plan === 'profesional') {
    $banner['class'] = 'upgrade';
    $banner['title'] = 'Desbloquea aún más aspirantes';
    $banner['desc']  = 'Mejora al plan Empresarial y consulta todos los aspirantes sin límite.';
    $banner['cta']   = 'Mejorar a Empresarial';
    $banner['href']  = 'planes.php#empresarial';
} else { // empresarial
    $banner['clickable'] = false;
    $banner['class']     = 'ok';
    $banner['title']     = '¡Todo listo!';
    $banner['desc']      = 'Ahora puedes ver todas las vacantes y todos los aspirantes.';
}

// Verificar si la vacante pertenece a la empresa del usuario
$query = "SELECT id, titulo FROM vacantes WHERE id = ? AND empresa_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (verificar vacante): " . $conexion->error);
}
$stmt->bind_param("ii", $vacante_id, $empresa_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (verificar vacante): " . $stmt->error);
}
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    header("Location: mis-vacantes.php");
    exit;
}
$vacante = $result->fetch_assoc();
$titulo_vacante = $vacante['titulo'];
$stmt->close();

// Obtener las postulaciones para la vacante (incluyendo teléfono, campo de recomendación y resultados de evaluación)
$query = "SELECT p.perfil_id, pi.nombre, pi.apellido, p.fecha_postulacion, pi.cv, p.estado, p.id as postulacion_id, 
                 pi.usuario_id, pi.codigo_pais, pi.telefono, p.recomendado_yopracticando,
                 re.id as resultado_id, re.evaluacion_id, re.porcentaje, re.aprobado, re.puntaje_total, re.puntaje_maximo,
                 re.respuestas_correctas, re.total_preguntas,
                 e.titulo as evaluacion_titulo, e.tipo_evaluacion,
                 v.evaluacion_id as evaluacion_requerida_id
          FROM postulaciones p
          INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
          INNER JOIN vacantes v ON p.vacante_id = v.id
          LEFT JOIN resultados_evaluaciones re ON p.id = re.postulacion_id
          LEFT JOIN evaluaciones e ON re.evaluacion_id = e.id
          WHERE p.vacante_id = ?
          ORDER BY p.recomendado_yopracticando DESC, p.fecha_postulacion DESC";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (postulaciones): " . $conexion->error);
}
$stmt->bind_param("i", $vacante_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (postulaciones): " . $stmt->error);
}
$postulaciones = $stmt->get_result();
$stmt->close();

// Función para formatear fecha con mes en español
function formatearFechaEspanol($fecha)
{
    $meses_es = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    $mes_num = (int) date('m', strtotime($fecha)) - 1;
    return date('d', strtotime($fecha)) . ' ' . $meses_es[$mes_num] . ' ' . date('Y', strtotime($fecha));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitudes para <?php echo htmlspecialchars($titulo_vacante); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    
    <?php include './userbar.php'; ?>
    <style>
    * { margin:0; padding:0; box-sizing:border-box; font-family:'Poppins', sans-serif; }
    body { background-color:#f0f5ff; }

    .contenedor-principal { position:absolute; left:70px; right:0; transition:left 0.3s ease-in-out; min-height:100vh; padding:20px; width:auto; }
    .sidebar:hover + .contenedor-principal { left:250px; }
    .contenedor { max-width:1000px; margin:0 auto; }

    /* =========================
       Banner de upgrade planes
       ========================= */
    .upgrade-banner{
      display:flex; align-items:center; justify-content:space-between;
      gap:16px; padding:16px 20px; border-radius:14px; margin:0 auto 16px auto;
      max-width:1000px; background:linear-gradient(135deg,#eef3ff, #ffffff);
      border:1.5px solid #e0e7ff; box-shadow:0 6px 18px rgba(0,0,0,.06);
      transition:transform .2s ease, box-shadow .2s ease, background .2s ease;
      cursor:default;
    }
    .upgrade-banner.upgrade{ background:linear-gradient(135deg,#e8efff,#ffffff); }
    .upgrade-banner.ok{ background:linear-gradient(135deg,#e9fff3,#ffffff); border-color:#ccebdc; }

    .upgrade-banner[role="button"]{ cursor:pointer; }
    .upgrade-banner[role="button"]:hover{
      transform:translateY(-2px); box-shadow:0 12px 28px rgba(37,99,235,.12);
    }
    .ub-left{ display:flex; align-items:center; gap:14px; }
    .ub-icon{
      width:40px; height:40px; border-radius:10px; display:grid; place-items:center;
      background:#2563eb12; border:1px solid #dbeafe;
    }
    .upgrade-banner.ok .ub-icon{
      background:#10b98114; border-color:#bbf7d0;
    }
    .ub-icon i{ font-size:18px; color:#2563eb; }
    .upgrade-banner.ok .ub-icon i{ color:#10b981; }

    .ub-texts{ display:flex; flex-direction:column; gap:4px; }
    .ub-title{ font-weight:600; font-size:1.05rem; color:#111827; }
    .ub-desc{ color:#4b5563; font-size:.9rem; }

    .ub-cta{ display:flex; align-items:center; gap:10px; padding:10px 14px; border-radius:10px;
      background:#2563eb; color:#fff; font-weight:600; border:1px solid #1d4ed8;
      box-shadow:0 6px 14px rgba(37,99,235,.18); transition:transform .2s ease, opacity .2s ease;
    }
    .upgrade-banner[role="button"] .ub-cta{ pointer-events:none; }
    .ub-cta i{ font-size:.9rem; }
    .upgrade-banner.ok .ub-cta{
      background:#10b981; border-color:#059669; box-shadow:0 6px 14px rgba(16,185,129,.18);
    }
    .upgrade-banner.ok .ub-cta.ok-msg{ cursor:default; }

    @media (max-width:768px){
      .upgrade-banner{ padding:14px; gap:12px; border-radius:12px; }
      .ub-title{ font-size:1rem; }
      .ub-desc{ font-size:.85rem; }
      .ub-cta{ padding:8px 12px; font-size:.9rem; }
    }

    /* =========================
       CONTENIDO
       ========================= */
    .header { display:flex; justify-content:space-between; align-items:center; background-color:#ffffff; border-radius:15px; padding:20px 30px; margin-bottom:25px; box-shadow:0 5px 15px rgba(0,0,0,0.05); max-width:1000px; margin-left:auto; margin-right:auto; }
    .header h1 { color:#2563eb; font-weight:600; font-size:1.8rem; }
    .btn-volver { display:inline-flex; align-items:center; gap:8px; background:#ffffff; color:#2563eb; padding:10px 20px; border:1.5px solid #e0e7ff; border-radius:10px; text-decoration:none; font-weight:500; font-size:14px; transition:all 0.25s; }
    .btn-volver:hover { background:#f8fafc; transform:translateY(-2px); box-shadow:0 6px 10px rgba(37, 99, 235, 0.2); }

    .contenedor-tabla { background-color:#ffffff; border-radius:15px; padding:25px 30px; margin-bottom:25px; box-shadow:0 5px 15px rgba(0,0,0,0.05); transition:transform 0.3s ease, box-shadow 0.3s ease; max-width:1000px; margin-left:auto; margin-right:auto; }
    .contenedor-tabla:hover { transform:translateY(-5px); box-shadow:0 10px 25px rgba(0,0,0,0.08); }

    table { width:100%; border-collapse:collapse; }
    th { text-align:left; padding:1rem; font-size:.9rem; font-weight:600; color:#000000; background:#f8fafc; border-bottom:2px solid #e0e7ff; cursor:pointer; user-select:none; position:relative; }
    th:hover { background:#f1f5f9; }
    th.sortable { padding-right:30px; }
    .sort-icons { position:absolute; right:10px; top:50%; transform:translateY(-50%); display:flex; flex-direction:column; gap:2px; }
    .sort-icon { font-size:10px; color:#cbd5e1; transition:color .2s; }
    .sort-icon.active { color:#2563eb; }

    td { padding:1rem; font-size:.9rem; color:#000000; border-bottom:1px solid #e0e7ff; }
    td a { color:#2563eb; text-decoration:none; transition:color .2s; }
    td a:hover { color:#1d4ed8; text-decoration:underline; }

    .sin-postulaciones { text-align:center; padding:3rem; color:#4b5563; font-size:1rem; }

    .estado-badge { padding:.25rem .75rem; border-radius:9999px; font-size:.75rem; font-weight:500; }
    .estado-leido { background:#dbeafe; color:#1e40af; }
    .estado-aceptado { background:#dcfce7; color:#166534; }
    .estado-rechazado { background:#fee2e2; color:#991b1b; }
    .estado-pendiente { background:#f3f4f6; color:#4b5563; }
    .estado-entrevista { background:#e0f2fe; color:#0369a1; }

    /* ====================================================
       Sugerencia de YoPracticando
       ==================================================== */
    .sugerencia-yp {
        background: linear-gradient(135deg, #fef3c7 0%, #fef9e7 100%);
        border-left: 4px solid #f59e0b;
        position: relative;
    }
    
    .badge-yp {
        display: inline-block;
        background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
        color: white;
        padding: 3px 10px;
        border-radius: 12px;
        font-size: 0.65rem;
        font-weight: 600;
        margin-bottom: 6px;
        box-shadow: 0 2px 4px rgba(245, 158, 11, 0.3);
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .nombre-container {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

/* ====================================================
        Menú de Acciones (ACTUALIZADO)
        ==================================================== */
    .acciones-contenedor { 
        position: relative; 
        display: inline-block; 
        z-index: 10; /* Asegura un z-index alto para el contenedor del botón */
    }
    .btn-acciones { 
        background: none; 
        border: none; 
        cursor: pointer; 
        color: #6b7280; 
        font-size: 1.25rem; 
        padding: .25rem; 
        border-radius: .25rem; 
        transition: background-color .2s, transform .2s; 
        display: block; 
    }
    .btn-acciones:hover { 
        background-color: #e0e7ff; 
        color: #2563eb; 
        transform: rotate(90deg); 
    }
    
    .menu-acciones { 
        /* CLAVE: Cambiar a absoluto para que flote sobre la tabla */
        position: absolute; 
        right: 0; /* Por defecto abre hacia la izquierda (alineado a la derecha del botón) */
        top: 100%; 
        margin-top: 5px; /* Separación visual del botón */
        z-index: 1000; /* CLAVE: Asegura que esté por encima de todo */
        background: white; 
        border-radius: 8px;
        box-shadow: 0 6px 15px rgba(0,0,0,0.1);
        min-width: 180px; /* Ancho ajustado para texto completo */
        max-width: 250px;
        display: none; 
        overflow: hidden; 
        border: 1px solid #e0e7ff;
        opacity: 0; 
        transform: translateY(-5px);
        transition: opacity .2s ease, transform .2s ease; 
    }
    .menu-acciones.activo { 
        display: block; 
        opacity: 1; 
        transform: translateY(0); 
    }
    .accion-item { 
        padding: .5rem .75rem;
        font-size: .85rem;
        color: #1f2937; 
        cursor: pointer; 
        transition: background-color .2s, color .2s; 
        display: flex; 
        align-items: center; 
        gap: 8px; 
        white-space: nowrap;
    }
    .accion-item:hover { background-color: #f3f4f6; }
    .accion-divider { height: 1px; background-color: #e0e7ff; margin: .25rem 0; }

    .accion-item.disabled{
        opacity: .45;
        pointer-events: none;
        filter: grayscale(35%);
    }

    /* Ajuste adicional para evitar que la celda de acciones corte el menú */
    .contenedor-tabla table td:last-child {
        overflow: visible; /* CLAVE para escritorio */
    }

    /* Limitación por plan (postulantes > N) */
    .fila-limitada { background:#eef2f7 !important; }
    .texto-oculto { color:#9aa4b2; letter-spacing:.2em; }
    .texto-oculto::after { content:"────────────────"; white-space:nowrap; }

    /* Loading & modal & success (igual) */
    .loading-overlay { position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:rgba(0, 0, 0, 0.5); width:100%; height:100%; display:none; z-index:1000; }
    .spinner { position:absolute; top:50%; left:50%; transform:translate(-50%, -50%); border:4px solid #f3f4f6; border-top:4px solid #2563eb; border-radius:50%; width:40px; height:40px; animation:spin 1s linear infinite; }
    @keyframes spin { 0%{transform:translate(-50%,-50%) rotate(0deg);} 100%{transform:translate(-50%,-50%) rotate(360deg);} }

    .modal-overlay { position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0, 0, 0, 0.5); display:none; justify-content:center; align-items:flex-start; z-index:1000; }
    .modal { position:absolute; top:20px; left:50%; transform:translateX(-50%); background:white; border-radius:15px; padding:25px; width:90%; max-width:400px; box-shadow:0 10px 25px rgba(0,0,0,0.1); text-align:center; animation:fadeIn .3s ease; }
    @keyframes fadeIn { from{opacity:0; transform:translateX(-50%) scale(.95);} to{opacity:1; transform:translateX(-50%) scale(1);} }
    .modal h3 { font-size:1.2rem; font-weight:600; color:#2563eb; margin-bottom:15px; }
    .modal p { font-size:0.9rem; color:#4b5563; margin-bottom:20px; }
    .modal-buttons { display:flex; justify-content:center; gap:15px; }
    .modal-btn { padding:10px 20px; border-radius:10px; font-size:0.9rem; font-weight:500; cursor:pointer; transition:all 0.2s; }
    .modal-btn-confirm { background:#2563eb; color:white; border:none; }
    .modal-btn-delete { background:#dc2626; color:white; border:none; }
    .modal-btn-cancel { background:#f3f4f6; color:#4b5563; border:none; }

    /* Botón Ver Resultado */
    .btn-ver-resultado {
        background: #2563eb;
        color: white;
        border: none;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .btn-ver-resultado:hover {
        background: #1d4ed8;
        transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(37, 99, 235, 0.3);
    }
    .btn-ver-resultado i {
        font-size: 0.8rem;
    }

    /* Modal de Resultados de Evaluación */
    .modal-resultados-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.6);
        display: none;
        justify-content: center;
        align-items: center;
        z-index: 2000;
        padding: 20px;
    }
    .modal-resultados-overlay.activo {
        display: flex;
    }
    .modal-resultados {
        background: white;
        border-radius: 16px;
        padding: 30px;
        width: 100%;
        max-width: 600px;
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
    .modal-resultados-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 25px;
        padding-bottom: 20px;
        border-bottom: 2px solid #e5e7eb;
    }
    .modal-resultados-header h2 {
        font-size: 1.5rem;
        font-weight: 700;
        color: #1e293b;
        margin: 0;
    }
    .btn-cerrar-modal {
        background: transparent;
        border: none;
        color: #64748b;
        font-size: 1.5rem;
        cursor: pointer;
        padding: 0;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        transition: all 0.2s;
    }
    .btn-cerrar-modal:hover {
        background: #f1f5f9;
        color: #1e293b;
    }
    .resultado-resumen {
        background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%);
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 25px;
        border: 2px solid #e5e7eb;
    }
    .resultado-header-info {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
        margin-bottom: 20px;
    }
    .resultado-info-item {
        text-align: center;
    }
    .resultado-info-label {
        font-size: 0.85rem;
        color: #64748b;
        margin-bottom: 8px;
        font-weight: 500;
    }
    .resultado-info-value {
        font-size: 1.5rem;
        font-weight: 700;
        color: #1e293b;
    }
    .resultado-porcentaje {
        text-align: center;
        margin: 20px 0;
    }
    .resultado-porcentaje-numero {
        font-size: 3rem;
        font-weight: 700;
        margin-bottom: 10px;
    }
    .resultado-porcentaje-label {
        font-size: 1rem;
        color: #64748b;
        margin-bottom: 15px;
    }
    .resultado-badge {
        display: inline-block;
        padding: 10px 20px;
        border-radius: 25px;
        font-size: 1rem;
        font-weight: 600;
        margin-top: 10px;
    }
    .resultado-badge.aprobado {
        background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
        color: #166534;
        border: 2px solid #86efac;
    }
    .resultado-badge.reprobado {
        background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
        color: #991b1b;
        border: 2px solid #fca5a5;
    }
    .resultado-positivo-negativo {
        display: block;
        font-size: 2rem;
        font-weight: 800;
        margin: 15px 0;
        text-transform: uppercase;
        letter-spacing: 2px;
    }
    .resultado-positivo-negativo.positivo {
        color: #10b981;
        text-shadow: 0 2px 4px rgba(16, 185, 129, 0.3);
    }
    .resultado-positivo-negativo.negativo {
        color: #dc2626;
        text-shadow: 0 2px 4px rgba(220, 38, 38, 0.3);
    }
    .resultado-fraccion {
        font-size: 1.5rem;
        font-weight: 700;
        color: #2563eb;
        margin-left: 8px;
    }
    .resultado-detalles {
        margin-top: 25px;
    }
    .resultado-detalles-title {
        font-size: 1.1rem;
        font-weight: 600;
        color: #1e293b;
        margin-bottom: 15px;
    }
    .resultado-detalle-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 12px;
        background: #f8fafc;
        border-radius: 8px;
        margin-bottom: 10px;
        border-left: 4px solid #2563eb;
    }
    .resultado-detalle-label {
        font-size: 0.9rem;
        color: #64748b;
    }
    .resultado-detalle-value {
        font-size: 0.9rem;
        font-weight: 600;
        color: #1e293b;
    }
    .modal-loading {
        text-align: center;
        padding: 40px;
        color: #64748b;
    }
    .modal-loading i {
        font-size: 2rem;
        margin-bottom: 10px;
        animation: spin 1s linear infinite;
    }
    .btn-ver-respuestas:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 12px rgba(37, 99, 235, 0.4);
    }
    .respuesta-item {
        background: #f8fafc;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 20px;
        border: 2px solid #e5e7eb;
    }
    .respuesta-item-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 15px;
    }
    .respuesta-pregunta-numero {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        color: white;
        border-radius: 50%;
        font-weight: 700;
        font-size: 0.9rem;
        margin-right: 12px;
        flex-shrink: 0;
    }
    .respuesta-pregunta-texto {
        flex: 1;
        font-size: 1rem;
        font-weight: 600;
        color: #1e293b;
        line-height: 1.5;
    }
    .respuesta-estado {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.85rem;
        font-weight: 600;
        margin-left: 12px;
    }
    .respuesta-estado.correcta {
        background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
        color: #166534;
        border: 2px solid #86efac;
    }
    .respuesta-estado.incorrecta {
        background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
        color: #991b1b;
        border: 2px solid #fca5a5;
    }
    .respuesta-estado.puntos {
        background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
        color: #1e40af;
        border: 2px solid #93c5fd;
    }
    .respuesta-opciones {
        margin-top: 15px;
    }
    .respuesta-opcion {
        padding: 12px 15px;
        margin-bottom: 8px;
        border-radius: 8px;
        border: 2px solid #e5e7eb;
        background: white;
        transition: all 0.2s;
    }
    .respuesta-opcion.seleccionada {
        border-color: #2563eb;
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        font-weight: 600;
    }
    .respuesta-opcion.correcta {
        border-color: #10b981;
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
    }
    .respuesta-opcion.incorrecta {
        border-color: #ef4444;
        background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
    }
    .respuesta-opcion-label {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .respuesta-opcion-letra {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 24px;
        height: 24px;
        background: #64748b;
        color: white;
        border-radius: 4px;
        font-weight: 700;
        font-size: 0.75rem;
        flex-shrink: 0;
    }
    .respuesta-opcion.seleccionada .respuesta-opcion-letra {
        background: #2563eb;
    }
    .respuesta-opcion.correcta .respuesta-opcion-letra {
        background: #10b981;
    }
    .respuesta-opcion.incorrecta .respuesta-opcion-letra {
        background: #ef4444;
    }
    .respuesta-opcion-texto {
        flex: 1;
        color: #1e293b;
    }
    .respuesta-opcion-puntos {
        margin-left: auto;
        padding: 4px 10px;
        background: #f1f5f9;
        border-radius: 12px;
        font-size: 0.85rem;
        font-weight: 600;
        color: #1e40af;
    }
    .respuesta-abierta {
        margin-top: 15px;
        padding: 15px;
        background: white;
        border-radius: 8px;
        border: 2px solid #e5e7eb;
        color: #1e293b;
        line-height: 1.6;
        white-space: pre-wrap;
    }

    /* Mobile */
    .tarjetas-mobile { display:none; }
    .tarjeta-postulacion { 
        background:white; 
        border-radius:10px; 
        border:1px solid #e0e7ff; 
        padding:15px; 
        margin-bottom:15px; 
        position:relative; /* CLAVE: Para que el botón de acciones absolute funcione */
        overflow: visible; /* CLAVE: Para que el menú de acciones no sea recortado */
        z-index: 1; /* Asegura que el menú flote sobre otras tarjetas */
    }
    .tarjeta-postulacion.limitada { background:#eef2f7; }
    .tarjeta-postulacion.sugerencia-yp {
        background: linear-gradient(135deg, #fef3c7 0%, #fef9e7 100%);
        border-left: 4px solid #f59e0b;
    }
    
    .tarjeta-acciones {
        position: absolute; /* Lo saca del flujo de la tarjeta */
        top: 10px;
        right: 10px;
        z-index: 10;
    }

    .tarjeta-nombre { font-weight:600; font-size:1rem; margin-bottom:10px; padding-right:30px; }
    .tarjeta-info { display:grid; grid-template-columns:auto auto; gap:10px; margin-bottom:15px; }
    .tarjeta-label { font-size:.75rem; color:#6b7280; margin-bottom:3px; }
    .tarjeta-valor { font-size:.875rem; }

    /* Paginación */
    .pagination-container { display:flex; justify-content:center; align-items:center; gap:10px; margin-top:25px; padding:20px 0; }
    .pagination-btn { padding:8px 12px; border:1.5px solid #e0e7ff; border-radius:8px; background:white; color:#2563eb; cursor:pointer; font-size:14px; font-weight:500; transition:all 0.2s; }
    .pagination-btn:hover:not(:disabled) { background:#2563eb; color:white; transform:translateY(-2px); box-shadow:0 4px 8px rgba(37, 99, 235, .2); }
    .pagination-btn:disabled { opacity:.4; cursor:not-allowed; }
    .pagination-info { font-size:14px; color:#6b7280; margin:0 10px; }

    @media (max-width:768px){
        .contenedor-principal { left:0 !important; padding:15px 10px; width:100%; }
        .header { padding:15px; margin-bottom:15px; flex-direction:column; gap:15px; align-items:flex-start; }
        .header h1 { font-size:1.4rem; }
        .btn-volver { width:100%; justify-content:center; padding:10px; }
        .contenedor-tabla { padding:0; background:transparent; box-shadow:none; }
        .contenedor-tabla:hover { transform:none; box-shadow:none; }
        .tabla-desktop { display:none; }
        .tarjetas-mobile { display:block; }
        
        /* 🆕 AJUSTE CLAVE para el menú de acciones en móvil */
        .tarjeta-postulacion .menu-acciones {
            right: 0; /* Asegura que el borde derecho del menú se alinee con el borde derecho del contenedor */
            left: auto; /* Permite que el menú se expanda hacia la izquierda (sin recortarse por el lado derecho de la pantalla) */
            /* Z-index 1000 ya definido globalmente es suficiente. */
        }
        
        /* Asegura que el botón se vea */
        .tarjeta-acciones .btn-acciones {
            transform: none; /* Evita la rotación si el espacio es limitado */
        }
    }
    .contenedor-tabla { overflow-x:auto; -webkit-overflow-scrolling:touch; }
    .contenedor-tabla table { min-width:920px; table-layout:fixed; }
    .texto-oculto { display:block; width:100%; overflow:hidden; white-space:nowrap; text-overflow:clip; }
    .texto-oculto::after { content:"──────────────"; }
    
    th:nth-child(3), 
    td:nth-child(3) { 
        width: 170px !important; 
    }
    
    th:nth-child(4), 
    td:nth-child(4) { 
        width: 175px !important; 
    }

    /* Columna 5 (CV): La ajustamos para que no ocupe espacio de más */
    th:nth-child(5), 
    td:nth-child(5) { 
        width: 100px; 
    }

    /* Columna 6 (Detalles) */
    th:nth-child(6), 
    td:nth-child(6) { 
        width: 110px; 
    }
</style>
</head>

<body>
    <?php include './sidebar.php'; ?>
    <div class="loading-overlay"><div class="spinner"></div></div>

    <div class="modal-overlay" id="confirmModal">
        <div class="modal">
            <h3 id="modalTitle">Confirmar Acción</h3>
            <p id="modalMessage"></p>
            <div class="modal-buttons" id="modalButtons">
                <button class="modal-btn modal-btn-confirm" id="modalConfirmBtn">Aceptar</button>
                <button class="modal-btn modal-btn-cancel" id="modalCancelBtn">Cancelar</button>
            </div>
        </div>
    </div>

    <!-- Modal de Resultados de Evaluación -->
    <div class="modal-resultados-overlay" id="modalResultados">
        <div class="modal-resultados">
            <div class="modal-resultados-header">
                <h2 id="modalResultadosTitulo">Resultado de Evaluación</h2>
                <button class="btn-cerrar-modal" onclick="cerrarModalResultados()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div id="modalResultadosContenido">
                <div class="modal-loading">
                    <i class="fas fa-spinner"></i>
                    <p>Cargando resultados...</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Respuestas de Evaluación -->
    <div class="modal-resultados-overlay" id="modalRespuestas">
        <div class="modal-resultados" style="max-width: 800px;">
            <div class="modal-resultados-header">
                <h2 id="modalRespuestasTitulo">Respuestas del Alumno</h2>
                <button class="btn-cerrar-modal" onclick="cerrarModalRespuestas()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div id="modalRespuestasContenido">
                <div class="modal-loading">
                    <i class="fas fa-spinner"></i>
                    <p>Cargando respuestas...</p>
                </div>
            </div>
        </div>
    </div>

    <div class="success-message" id="successMessage"></div>

    <div class="contenedor-principal">
        <div class="contenedor">

            <div class="upgrade-banner <?php echo htmlspecialchars($banner['class']); ?>"
                <?php if($banner['clickable']): ?>
                    onclick="window.location.href='<?php echo $banner['href']; ?>'"
                    role="button" tabindex="0"
                <?php endif; ?>>
              <div class="ub-left">
                <div class="ub-icon">
                  <?php if($banner['class']==='ok'): ?>
                    <i class="fas fa-check-circle"></i>
                  <?php else: ?>
                    <i class="fas fa-crown"></i>
                  <?php endif; ?>
                </div>
                <div class="ub-texts">
                  <div class="ub-title"><?php echo htmlspecialchars($banner['title']); ?></div>
                  <div class="ub-desc"><?php echo htmlspecialchars($banner['desc']); ?></div>
                </div>
              </div>

              <?php if ($banner['clickable']): ?>
                <div class="ub-cta">
                  <span><?php echo htmlspecialchars($banner['cta']); ?></span>
                  <i class="fas fa-arrow-right"></i>
                </div>
              <?php else: ?>
                <div class="ub-cta ok-msg">
                  <i class="fas fa-unlock"></i><span>Acceso completo</span>
                </div>
              <?php endif; ?>
            </div>
            <div class="header">
                <h1>Solicitudes para: <?php echo htmlspecialchars($titulo_vacante); ?></h1>
                <a href="mis-vacantes.php" class="btn-volver">
                    <i class="fas fa-arrow-left"></i>
                    Volver a Mis Vacantes
                </a>
            </div>

            <div class="contenedor-tabla tabla-desktop">
                <?php if ($postulaciones->num_rows === 0): ?>
                    <p class="sin-postulaciones">No hay solicitantes aún para esta vacante.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th class="sortable" data-column="nombre">NOMBRE
                                    <span class="sort-icons"><i class="fas fa-caret-up sort-icon sort-up"></i><i class="fas fa-caret-down sort-icon sort-down"></i></span>
                                </th>
                                <th class="sortable" data-column="apellido">APELLIDO
                                    <span class="sort-icons"><i class="fas fa-caret-up sort-icon sort-up"></i><i class="fas fa-caret-down sort-icon sort-down"></i></span>
                                </th>
                                <th class="sortable" data-column="estado">ESTADO
                                    <span class="sort-icons"><i class="fas fa-caret-up sort-icon sort-up"></i><i class="fas fa-caret-down sort-icon sort-down"></i></span>
                                </th>
                                <th>EVALUACIÓN</th>
                                <th>CV</th>
                                <th>DETALLES</th>
                                <th class="sortable" data-column="fecha">FECHA
                                    <span class="sort-icons"><i class="fas fa-caret-up sort-icon sort-up"></i><i class="fas fa-caret-down sort-icon sort-down"></i></span>
                                </th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="tbody-postulaciones">
                            <?php
                            $i = 0;
                            while ($postulacion = $postulaciones->fetch_assoc()):
                                $limitada = ($i >= $limite_postulantes); // desde N+1 limitar
                                $i++;
                                $esRecomendacion = (int)$postulacion['recomendado_yopracticando'] === 1;

                                $estado_bd = $postulacion['estado'] ?? 'pendiente';
                                $estado_mostrar = 'Pendiente';
                                $claseEstado = 'estado-pendiente';
                                switch ($estado_bd) {
                                    case 'leida': $estado_mostrar='Leído'; $claseEstado='estado-leido'; break;
                                    case 'aceptada': $estado_mostrar='Aceptado'; $claseEstado='estado-aceptado'; break;
                                    case 'rechazada': $estado_mostrar='Rechazado'; $claseEstado='estado-rechazado'; break;
                                    case 'entrevista': $estado_mostrar='Entrevista'; $claseEstado='estado-entrevista'; break;
                                }
                            ?>
                                <tr class="postulacion-item <?php echo $limitada ? 'fila-limitada' : ''; ?> <?php echo $esRecomendacion ? 'sugerencia-yp' : ''; ?>"
                                    data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>"
                                    data-perfil-id="<?php echo $postulacion['perfil_id']; ?>"
                                    data-alumno-nombre="<?php echo htmlspecialchars($postulacion['nombre']); ?>"
                                    data-alumno-telefono="<?php echo htmlspecialchars(($postulacion['codigo_pais'] ?? '').($postulacion['telefono'] ?? '')); ?>"
                                    data-empresa-nombre="<?php echo htmlspecialchars($nombre_empresa); ?>"
                                    data-nombre="<?php echo htmlspecialchars($postulacion['nombre'] ?? ''); ?>"
                                    data-apellido="<?php echo htmlspecialchars($postulacion['apellido'] ?? ''); ?>"
                                    data-estado="<?php echo htmlspecialchars($estado_bd); ?>"
                                    data-fecha="<?php echo htmlspecialchars($postulacion['fecha_postulacion']); ?>">

                                    <td>
    <span><?php echo htmlspecialchars($postulacion['nombre'] ?? ''); ?></span>
</td>
                                    
                                    <td>
                                        <?php if ($limitada): ?>
                                            <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($postulacion['apellido'] ?? ''); ?>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($limitada): ?>
                                            <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <span class="estado-badge <?php echo $claseEstado; ?>"><?php echo htmlspecialchars($estado_mostrar); ?></span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($limitada): ?>
                                            <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <?php if (!empty($postulacion['resultado_id'])): ?>
                                                <button class="btn-ver-resultado" 
                                                        onclick="verResultadoEvaluacion(<?php echo $postulacion['resultado_id']; ?>, <?php echo $postulacion['postulacion_id']; ?>)"
                                                        data-resultado-id="<?php echo $postulacion['resultado_id']; ?>"
                                                        data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>">
                                                    <i class="fas fa-chart-line"></i> Ver Resultado
                                                </button>
                                            <?php elseif (!empty($postulacion['evaluacion_requerida_id'])): ?>
                                                <span style="color: #94a3b8; font-size: 0.9rem;">No completada</span>
                                            <?php else: ?>
                                                <span style="color: #94a3b8; font-size: 0.9rem;">N/A</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($limitada): ?>
                                            <a href="planes.php">Ver CV</a>
                                        <?php else: ?>
                                            <?php if (!empty($postulacion['cv'])): ?>
                                                <a href="cv_y_fotos/<?php echo htmlspecialchars($postulacion['cv']); ?>" target="_blank">Ver CV</a>
                                            <?php else: ?>
                                                No disponible
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($limitada): ?>
                                               <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <a href="perfil_alumno.php?usuario_id=<?php echo $postulacion['usuario_id']; ?>">Ver Perfil</a>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($limitada): ?>
                                            <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <?php echo formatearFechaEspanol($postulacion['fecha_postulacion']); ?>
                                        <?php endif; ?>
                                    </td>

<td>
    <?php if ($limitada): ?>
        <span class="texto-oculto" title="Acciones disponibles mejorando tu plan"></span>
    <?php else: ?>
        <div style="display: flex; align-items: center; gap: 10px; justify-content: flex-end;">
            <div class="acciones-contenedor">
                <button type="button" class="btn-acciones"><i class="fas fa-ellipsis-v"></i></button>
                <div class="menu-acciones"
                     data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>"
                     data-perfil-id="<?php echo $postulacion['perfil_id']; ?>">
                     <div class="accion-item" data-estado="Leído"><i class="fas fa-eye"></i> Marcar como leído</div>
                     <div class="accion-item" data-estado="Entrevista"><i class="fas fa-handshake"></i> Invitar a entrevista</div>
                     <div class="accion-item whatsapp-action" data-accion="whatsapp"><i class="fab fa-whatsapp"></i> Mandar WhatsApp</div>
                     <div class="accion-item" data-estado="Aceptado"><i class="fas fa-check-circle"></i> Aceptar candidato</div>
                     <div class="accion-item" data-estado="Rechazado"><i class="fas fa-times-circle"></i> Rechazar candidato</div>
                     <div class="accion-divider"></div>
                     <div class="accion-item eliminar-action" data-accion="eliminar"><i class="fas fa-trash"></i> Eliminar candidato</div>
                </div>
            </div>
            <?php if ($esRecomendacion): ?>
                <span class="badge-yp">Sugerencia YP</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>

                    <div class="pagination-container" id="pagination-desktop">
                        <button class="pagination-btn" id="prev-btn-desktop" disabled><i class="fas fa-chevron-left"></i></button>
                        <span class="pagination-info" id="page-info-desktop"></span>
                        <button class="pagination-btn" id="next-btn-desktop"><i class="fas fa-chevron-right"></i></button>
                    </div>
                <?php endif; ?>
            </div>

            <div class="tarjetas-mobile">
                <?php
                if ($postulaciones->num_rows > 0):
                    $postulaciones->data_seek(0);
                    $i = 0;
                    while ($postulacion = $postulaciones->fetch_assoc()):
                        $limitada = ($i >= $limite_postulantes);
                        $i++;
                        $esRecomendacion = (int)$postulacion['recomendado_yopracticando'] === 1;

                        $estado_bd = $postulacion['estado'] ?? 'pendiente';
                        $estado_mostrar = 'Pendiente';
                        $claseEstado = 'estado-pendiente';
                        switch ($estado_bd) {
                            case 'leida': $estado_mostrar='Leído'; $claseEstado='estado-leido'; break;
                            case 'aceptada': $estado_mostrar='Aceptado'; $claseEstado='estado-aceptado'; break;
                            case 'rechazada': $estado_mostrar='Rechazado'; $claseEstado='estado-rechazado'; break;
                            case 'entrevista': $estado_mostrar='Entrevista'; $claseEstado='estado-entrevista'; break;
                        }
                ?>
                        <div class="tarjeta-postulacion postulacion-item <?php echo $limitada ? 'limitada' : ''; ?> <?php echo $esRecomendacion ? 'sugerencia-yp' : ''; ?>"
                             data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>"
                             data-perfil-id="<?php echo $postulacion['perfil_id']; ?>"
                             data-alumno-nombre="<?php echo htmlspecialchars($postulacion['nombre']); ?>"
                             data-alumno-telefono="<?php echo htmlspecialchars(($postulacion['codigo_pais'] ?? '').($postulacion['telefono'] ?? '')); ?>"
                             data-empresa-nombre="<?php echo htmlspecialchars($nombre_empresa); ?>"
                             data-nombre="<?php echo htmlspecialchars($postulacion['nombre'] ?? ''); ?>"
                             data-apellido="<?php echo htmlspecialchars($postulacion['apellido'] ?? ''); ?>"
                             data-estado="<?php echo htmlspecialchars($estado_bd); ?>"
                             data-fecha="<?php echo htmlspecialchars($postulacion['fecha_postulacion']); ?>">

                            <div class="tarjeta-nombre">
                                <div class="nombre-container">
                                    <?php if ($esRecomendacion): ?>
                                        <span class="badge-yp">Sugerencia YP</span>
                                    <?php endif; ?>
                                    <span><?php echo htmlspecialchars(($postulacion['nombre'] ?? '') . ' ' . ($postulacion['apellido'] ?? '')); ?></span>
                                </div>
                            </div>
                            <div class="tarjeta-info">
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">ESTADO</div>
                                    <div class="tarjeta-valor">
                                        <?php if ($limitada): ?>
                                            <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <span class="estado-badge <?php echo $claseEstado; ?>"><?php echo htmlspecialchars($estado_mostrar); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">EVALUACIÓN</div>
                                    <div class="tarjeta-valor">
                                        <?php if ($limitada): ?>
                                            <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <?php if (!empty($postulacion['resultado_id'])): ?>
                                                <button class="btn-ver-resultado" 
                                                        onclick="verResultadoEvaluacion(<?php echo $postulacion['resultado_id']; ?>, <?php echo $postulacion['postulacion_id']; ?>)"
                                                        data-resultado-id="<?php echo $postulacion['resultado_id']; ?>"
                                                        data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>"
                                                        style="padding: 6px 12px; background: #2563eb; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 0.85rem;">
                                                    <i class="fas fa-chart-line"></i> Ver Resultado
                                                </button>
                                            <?php elseif (!empty($postulacion['evaluacion_requerida_id'])): ?>
                                                <span style="color: #94a3b8; font-size: 0.85rem;">No completada</span>
                                            <?php else: ?>
                                                <span style="color: #94a3b8; font-size: 0.85rem;">N/A</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">CV</div>
                                    <div class="tarjeta-valor">
                                        <?php if ($limitada): ?>
                                            <a href="planes.php">Ver CV</a>
                                        <?php else: ?>
                                            <?php if (!empty($postulacion['cv'])): ?>
                                                <a href="cv_y_fotos/<?php echo htmlspecialchars($postulacion['cv']); ?>" target="_blank">Ver CV</a>
                                            <?php else: ?>
                                                No disponible
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">DETALLES</div>
                                    <div class="tarjeta-valor">
                                        <?php if ($limitada): ?>
                                            <a href="planes.php">Ver Perfil</a>
                                        <?php else: ?>
                                            <a href="perfil_alumno.php?usuario_id=<?php echo $postulacion['usuario_id']; ?>">Ver Perfil</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">FECHA</div>
                                    <div class="tarjeta-valor">
                                        <?php if ($limitada): ?>
                                            <span class="texto-oculto"></span>
                                        <?php else: ?>
                                            <?php echo formatearFechaEspanol($postulacion['fecha_postulacion']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="tarjeta-acciones">
                                <?php if ($limitada): ?>
                                    <span class="texto-oculto" title="Acciones disponibles mejorando tu plan"></span>
                                <?php else: ?>
                                    <div class="acciones-contenedor">
                                        <button type="button" class="btn-acciones"><i class="fas fa-ellipsis-v"></i></button>
                                        <div class="menu-acciones"
                                             data-postulacion-id="<?php echo $postulacion['postulacion_id']; ?>"
                                             data-perfil-id="<?php echo $postulacion['perfil_id']; ?>">
                                            <div class="accion-item" data-estado="Leído"><i class="fas fa-eye"></i> Marcar como leído</div>
                                            <div class="accion-item" data-estado="Entrevista"><i class="fas fa-handshake"></i> Invitar a entrevista</div>
                                            <div class="accion-item whatsapp-action" data-accion="whatsapp"><i class="fab fa-whatsapp"></i> Mandar WhatsApp</div>
                                            <div class="accion-item" data-estado="Aceptado"><i class="fas fa-check-circle"></i> Aceptar candidato</div>
                                            <div class="accion-item" data-estado="Rechazado"><i class="fas fa-times-circle"></i> Rechazar candidato</div>
                                            <div class="accion-divider"></div>
                                            <div class="accion-item eliminar-action" data-accion="eliminar"><i class="fas fa-trash"></i> Eliminar candidato</div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                <?php
                    endwhile;
                else:
                ?>
                    <div class="sin-postulaciones">No hay solicitantes aún para esta vacante.</div>
                <?php endif; ?>

                <div class="pagination-container" id="pagination-mobile">
                    <button class="pagination-btn" id="prev-btn-mobile" disabled><i class="fas fa-chevron-left"></i></button>
                    <span class="pagination-info" id="page-info-mobile"></span>
                    <button class="pagination-btn" id="next-btn-mobile"><i class="fas fa-chevron-right"></i></button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <script>
        $(document).ready(function () {
            toastr.options = {
                "closeButton": true,
                "progressBar": true,
                "positionClass": "toast-top-right",
                "timeOut": "5000",
                "extendedTimeOut": "1000",
                "showEasing": "swing",
                "hideEasing": "linear",
                "showMethod": "fadeIn",
                "hideMethod": "fadeOut"
            };

            const isMobile = window.innerWidth <= 768;

            // Variables de paginación
            const itemsPerPage = 10;
            let currentPageDesktop = 1;
            let currentPageMobile = 1;
            let currentSortColumn = 'fecha';
            let currentSortOrder = 'desc'; // DESC por defecto

            // Control de disponibilidad de acciones por estado
            function normalizeState(s){
                s = (s || '').toString().toLowerCase();
                if (s === 'leída' || s === 'leido') return 'leida';
                if (s === 'aceptado') return 'aceptada';
                if (s === 'rechazado') return 'rechazada';
                return s;
            }

            function setActionAvailability($row){
                const estado = normalizeState($row.data('estado') || 'pendiente');
                const $menu = $row.find('.menu-acciones');
                const $items = $menu.find('.accion-item[data-estado]');

                $items.removeClass('disabled');
                $items.each(function(){
                    const targetState = normalizeState($(this).data('estado'));
                    if (targetState === estado) {
                        $(this).addClass('disabled');
                    }
                });
            }

            $('.postulacion-item').each(function(){
                setActionAvailability($(this));
            });

            let currentPostulacionId = null;
            let currentNuevoEstado = null;
            let currentPerfilId = null;

            // ======= Toggle Menú =======
            $('.btn-acciones').on('click', function(e) {
                e.stopPropagation();
                const $menu = $(this).siblings('.menu-acciones');
                $('.menu-acciones').not($menu).removeClass('activo');
                $menu.toggleClass('activo');
            });

            $(document).on('click', function(e) {
                if (!$(e.target).closest('.acciones-contenedor').length) {
                    $('.menu-acciones').removeClass('activo');
                }
            });

            // ======= Acciones: Cambiar estado =======
            $('.accion-item[data-estado]').on('click', function () {
                if ($(this).hasClass('disabled')) return;

                const menuContainer = $(this).parent();
                const postulacionId = menuContainer.data('postulacion-id');
                const perfilId = menuContainer.data('perfil-id');
                const nuevoEstado = $(this).data('estado');

                menuContainer.removeClass('activo');

                currentPostulacionId = postulacionId;
                currentNuevoEstado = nuevoEstado;
                currentPerfilId = perfilId;

                $('#modalTitle').text('Confirmar Acción');
                $('#modalMessage').text(`¿Estás seguro de cambiar el estado a "${nuevoEstado}"?`);
                $('#modalButtons').html(`
                    <button class="modal-btn modal-btn-confirm" id="modalConfirmBtn">Aceptar</button>
                    <button class="modal-btn modal-btn-cancel" id="modalCancelBtn">Cancelar</button>
                `);
                $('#confirmModal').fadeIn();
            });

            // Eliminar
            $('.accion-item[data-accion="eliminar"]').on('click', function () {
                const menuContainer = $(this).parent();
                const postulacionId = menuContainer.data('postulacion-id');

                menuContainer.removeClass('activo');

                currentPostulacionId = postulacionId;

                let container;
                if ($(this).closest('.tarjeta-postulacion').length) container = $(this).closest('.tarjeta-postulacion');
                else container = $(`tr[data-postulacion-id="${postulacionId}"]`);
                const nombreAlumno = container.data('alumno-nombre');

                $('#modalTitle').text('Eliminar Candidato');
                $('#modalMessage').text(`¿Estás seguro de que deseas eliminar a ${nombreAlumno}? Esta acción no se puede deshacer.`);
                $('#modalButtons').html(`
                    <button class="modal-btn modal-btn-delete" id="modalDeleteBtn">Eliminar</button>
                    <button class="modal-btn modal-btn-cancel" id="modalCancelBtn">Cancelar</button>
                `);
                $('#confirmModal').fadeIn();
            });

            // WhatsApp
            $('.accion-item[data-accion="whatsapp"]').on('click', function () {
                const menuContainer = $(this).parent();
                menuContainer.removeClass('activo');

                let container;
                if ($(this).closest('.tarjeta-postulacion').length) {
                    container = $(this).closest('.tarjeta-postulacion');
                } else {
                    const postulacionId = menuContainer.data('postulacion-id');
                    container = $(`tr[data-postulacion-id="${postulacionId}"]`);
                }

                const nombreAlumno = container.data('alumno-nombre');
                const telefonoAlumno = (container.data('alumno-telefono') || '').toString();
                const nombreEmpresa = container.data('empresa-nombre');

                const mensaje = `Hola ${nombreAlumno}, Somos ${nombreEmpresa} y queríamos informarte que hemos revisado tu CV recientemente.`;
                const telefonoLimpio = telefonoAlumno.replace(/[\s\-\+\(\)]/g, '');
                const whatsappUrl = `https://wa.me/${telefonoLimpio}?text=${encodeURIComponent(mensaje)}`;
                window.open(whatsappUrl, '_blank');
            });

            // Confirmar cambio de estado
            $(document).on('click', '#modalConfirmBtn', function () {
                $('#confirmModal').fadeOut();
                $('.loading-overlay').fadeIn();

                $.post('actualizar_estado_postulacion.php', {
                    postulacion_id: currentPostulacionId,
                    estado: currentNuevoEstado
                }, function (response) {
                    $('.loading-overlay').fadeOut();

                    if (response.success) {
                        const nuevo = currentNuevoEstado;

                        toastr.success(`Estado actualizado a ${nuevo}`, 'Éxito');

                        let estadoMostrar = 'Pendiente';
                        let claseEstado = 'estado-pendiente';
                        if (nuevo === 'Leído') { estadoMostrar='Leído'; claseEstado='estado-leido'; }
                        if (nuevo === 'Aceptado') { estadoMostrar='Aceptado'; claseEstado='estado-aceptado'; }
                        if (nuevo === 'Rechazado') { estadoMostrar='Rechazado'; claseEstado='estado-rechazado'; }
                        if (nuevo === 'Entrevista') { estadoMostrar='Entrevista'; claseEstado='estado-entrevista'; }

                        const $row  = $(`tr[data-postulacion-id="${currentPostulacionId}"]`);
                        const $card = $(`.tarjeta-postulacion[data-postulacion-id="${currentPostulacionId}"]`);

                        // Desktop
                        if ($row.length) {
                            const $badgeContainer = $row.find('td:nth-child(3)');
                            const newBadgeHtml = `<span class="estado-badge ${claseEstado}">${estadoMostrar}</span>`;
                            $badgeContainer.html(newBadgeHtml);
                            $row.data('estado', nuevo.toLowerCase());
                            setActionAvailability($row);
                        }
                        // Mobile
                        if ($card.length) {
                            const $badge = $card.find('.estado-badge');
                            $badge.removeClass('estado-pendiente estado-leido estado-aceptado estado-rechazado estado-entrevista')
                                  .addClass(claseEstado).text(estadoMostrar);
                            $card.data('estado', nuevo.toLowerCase());
                            setActionAvailability($card);
                        }

                        if (nuevo === 'Entrevista') {
                            window.location.href = `chat.php?perfil_id=${currentPerfilId}&postulacion_id=${currentPostulacionId}`;
                            return;
                        }
                    } else {
                        toastr.error(response.message || 'Error desconocido', 'Error al Actualizar');
                    }
                }, 'json').fail(function (jqXHR, textStatus) {
                    $('.loading-overlay').fadeOut();
                    toastr.error('Error en la solicitud AJAX: ' + textStatus, 'Error');
                });
            });

            // Confirmar eliminación
            $(document).on('click', '#modalDeleteBtn', function () {
                $('#confirmModal').fadeOut();
                $('.loading-overlay').fadeIn();

                $.post('actualizar_estado_postulacion.php', {
                    postulacion_id: currentPostulacionId,
                    accion: 'eliminar'
                }, function (response) {
                    $('.loading-overlay').fadeOut();

                    if (response.success) {
                        toastr.success('Candidato eliminado correctamente', 'Eliminado');

                        const $row  = $(`tr[data-postulacion-id="${currentPostulacionId}"]`);
                        const $card = $(`.tarjeta-postulacion[data-postulacion-id="${currentPostulacionId}"]`);

                        $row.fadeOut(300, function() {
                            $(this).remove();
                            updatePagination(false);
                            if ($('#tbody-postulaciones .postulacion-item').length === 0) {
                                $('.contenedor-tabla').html('<p class="sin-postulaciones">No hay solicitantes aún para esta vacante.</p>');
                            }
                        });

                        $card.fadeOut(300, function() {
                            $(this).remove();
                            updatePagination(true);
                            if ($('.tarjetas-mobile .postulacion-item').length === 0) {
                                $('.tarjetas-mobile').html('<div class="sin-postulaciones">No hay solicitantes aún para esta vacante.</div>');
                            }
                        });
                    } else {
                        toastr.error(response.message || 'Error desconocido', 'Error al Eliminar');
                    }
                }, 'json').fail(function (jqXHR, textStatus) {
                    $('.loading-overlay').fadeOut();
                    toastr.error('Error en la solicitud AJAX: ' + textStatus, 'Error');
                });
            });

            // Cancelar modal
            $(document).on('click', '#modalCancelBtn', function () {
                $('#confirmModal').fadeOut();
                currentPostulacionId = null;
                currentNuevoEstado = null;
                currentPerfilId = null;
            });

            // Paginación simplificada
            function updatePagination(isMobile) {
                // Implementación básica de paginación
                const items = isMobile ? $('.tarjetas-mobile .postulacion-item') : $('#tbody-postulaciones .postulacion-item');
                const totalItems = items.length;
                const totalPages = Math.ceil(totalItems / itemsPerPage);
                const currentPage = isMobile ? currentPageMobile : currentPageDesktop;

                items.hide();
                items.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage).show();

                const pageInfo = isMobile ? '#page-info-mobile' : '#page-info-desktop';
                const prevBtn = isMobile ? '#prev-btn-mobile' : '#prev-btn-desktop';
                const nextBtn = isMobile ? '#next-btn-mobile' : '#next-btn-desktop';

                $(pageInfo).text(`Página ${currentPage} de ${totalPages}`);
                $(prevBtn).prop('disabled', currentPage === 1);
                $(nextBtn).prop('disabled', currentPage === totalPages);
            }

            $('#prev-btn-desktop, #prev-btn-mobile').on('click', function() {
                const isMob = $(this).attr('id').includes('mobile');
                if (isMob && currentPageMobile > 1) {
                    currentPageMobile--;
                    updatePagination(true);
                } else if (!isMob && currentPageDesktop > 1) {
                    currentPageDesktop--;
                    updatePagination(false);
                }
            });

            $('#next-btn-desktop, #next-btn-mobile').on('click', function() {
                const isMob = $(this).attr('id').includes('mobile');
                const items = isMob ? $('.tarjetas-mobile .postulacion-item') : $('#tbody-postulaciones .postulacion-item');
                const totalPages = Math.ceil(items.length / itemsPerPage);
                
                if (isMob && currentPageMobile < totalPages) {
                    currentPageMobile++;
                    updatePagination(true);
                } else if (!isMob && currentPageDesktop < totalPages) {
                    currentPageDesktop++;
                    updatePagination(false);
                }
            });

            // Inicializar paginación
            updatePagination(false);
            updatePagination(true);
        });

        // Funciones para el modal de resultados de evaluación
        let resultadoIdGlobal = null;
        function verResultadoEvaluacion(resultadoId, postulacionId) {
            resultadoIdGlobal = resultadoId;
            const modal = document.getElementById('modalResultados');
            const contenido = document.getElementById('modalResultadosContenido');
            
            // Mostrar modal con loading
            modal.classList.add('activo');
            contenido.innerHTML = `
                <div class="modal-loading">
                    <i class="fas fa-spinner"></i>
                    <p>Cargando resultados...</p>
                </div>
            `;

            // Obtener datos del resultado
            $.ajax({
                url: 'obtener_resultado_evaluacion.php',
                method: 'GET',
                data: { resultado_id: resultadoId },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        const data = response.data;
                        mostrarResultadoEvaluacion(data);
                    } else {
                        contenido.innerHTML = `
                            <div style="text-align: center; padding: 40px;">
                                <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #dc2626; margin-bottom: 15px;"></i>
                                <p style="color: #64748b; font-size: 1rem;">${response.message || 'Error al cargar los resultados'}</p>
                            </div>
                        `;
                    }
                },
                error: function(xhr, status, error) {
                    contenido.innerHTML = `
                        <div style="text-align: center; padding: 40px;">
                            <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #dc2626; margin-bottom: 15px;"></i>
                            <p style="color: #64748b; font-size: 1rem;">Error al cargar los resultados. Por favor, intenta de nuevo.</p>
                        </div>
                    `;
                }
            });
        }

        function mostrarResultadoEvaluacion(data) {
            const contenido = document.getElementById('modalResultadosContenido');
            const titulo = document.getElementById('modalResultadosTitulo');
            
            // Actualizar título
            titulo.textContent = `Resultado: ${data.evaluacion_titulo}`;
            
            // Determinar color del porcentaje según si aprobó
            const colorPorcentaje = data.aprobado ? '#10b981' : '#dc2626';
            const colorPuntaje = data.aprobado ? '#10b981' : '#64748b';
            
            // Determinar si mostrar fracción (para psicométricas/personalizadas)
            const mostrarFraccion = data.mostrar_fraccion && data.fraccion_texto;
            
            // Generar texto de puntaje: fracción para psicométricas/personalizadas, decimal para confianza
            let puntajeTexto = `${data.puntaje_total} / ${data.puntaje_maximo}`;
            if (mostrarFraccion) {
                puntajeTexto = `${data.fraccion_texto} <span class="resultado-fraccion">(${data.puntaje_total} / ${data.puntaje_maximo})</span>`;
            }
            
            // Crear HTML del resultado
            const html = `
                <div class="resultado-resumen">
                    <div class="resultado-header-info">
                        <div class="resultado-info-item">
                            <div class="resultado-info-label">Candidato</div>
                            <div class="resultado-info-value" style="font-size: 1.1rem;">${data.candidato_nombre}</div>
                        </div>
                        <div class="resultado-info-item">
                            <div class="resultado-info-label">Tipo de Evaluación</div>
                            <div class="resultado-info-value" style="font-size: 1rem;">${data.evaluacion_tipo_nombre}</div>
                        </div>
                    </div>
                    
                    <div class="resultado-porcentaje">
                        <div class="resultado-positivo-negativo ${data.aprobado ? 'positivo' : 'negativo'}">
                            ${data.resultado_positivo_negativo || (data.aprobado ? 'POSITIVO' : 'NEGATIVO')}
                        </div>
                        <div class="resultado-porcentaje-numero" style="color: ${colorPorcentaje}">${data.porcentaje}%</div>
                        <div class="resultado-porcentaje-label">Porcentaje de Aprobación</div>
                        <span class="resultado-badge ${data.aprobado ? 'aprobado' : 'reprobado'}">
                            <i class="fas ${data.aprobado ? 'fa-check-circle' : 'fa-times-circle'}"></i>
                            ${data.resultado_texto}
                        </span>
                    </div>
                    
                    <div class="resultado-detalles">
                        <div class="resultado-detalles-title">
                            <i class="fas fa-info-circle"></i> Detalles del Resultado
                        </div>
                        <div class="resultado-detalle-item">
                            <span class="resultado-detalle-label">${mostrarFraccion ? 'Respuestas Correctas' : 'Puntaje Obtenido'}</span>
                            <span class="resultado-detalle-value" style="color: ${colorPuntaje}">${puntajeTexto}</span>
                        </div>
                        <div class="resultado-detalle-item">
                            <span class="resultado-detalle-label">Fecha de Finalización</span>
                            <span class="resultado-detalle-value">${data.fecha_finalizacion}</span>
                        </div>
                    </div>
                    <div style="margin-top: 25px; text-align: center;">
                        <button class="btn-ver-respuestas" onclick="verRespuestasEvaluacion(resultadoIdGlobal)" style="padding: 12px 24px; background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%); color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; transition: all 0.3s; box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);">
                            <i class="fas fa-list-check"></i> Ver Respuestas
                        </button>
                    </div>
                </div>
            `;
            
            contenido.innerHTML = html;
        }

        function cerrarModalResultados() {
            const modal = document.getElementById('modalResultados');
            modal.classList.remove('activo');
        }

        // Cerrar modal al hacer clic fuera
        document.getElementById('modalResultados').addEventListener('click', function(e) {
            if (e.target === this) {
                cerrarModalResultados();
            }
        });

        // Cerrar modal con ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                cerrarModalResultados();
                cerrarModalRespuestas();
            }
        });

        // Funciones para el modal de respuestas
        function verRespuestasEvaluacion(resultadoId) {
            if (!resultadoId) {
                resultadoId = resultadoIdGlobal;
            }
            
            const modal = document.getElementById('modalRespuestas');
            const contenido = document.getElementById('modalRespuestasContenido');
            const titulo = document.getElementById('modalRespuestasTitulo');
            
            // Cerrar modal de resultados
            cerrarModalResultados();
            
            // Mostrar modal de respuestas con loading
            modal.classList.add('activo');
            contenido.innerHTML = `
                <div class="modal-loading">
                    <i class="fas fa-spinner"></i>
                    <p>Cargando respuestas...</p>
                </div>
            `;

            // Obtener respuestas
            $.ajax({
                url: 'obtener_respuestas_evaluacion.php',
                method: 'GET',
                data: { resultado_id: resultadoId },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        mostrarRespuestasEvaluacion(response.data);
                    } else {
                        contenido.innerHTML = `
                            <div style="text-align: center; padding: 40px;">
                                <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #dc2626; margin-bottom: 15px;"></i>
                                <p style="color: #64748b; font-size: 1rem;">${response.message || 'Error al cargar las respuestas'}</p>
                            </div>
                        `;
                    }
                },
                error: function(xhr, status, error) {
                    contenido.innerHTML = `
                        <div style="text-align: center; padding: 40px;">
                            <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #dc2626; margin-bottom: 15px;"></i>
                            <p style="color: #64748b; font-size: 1rem;">Error al cargar las respuestas. Por favor, intenta de nuevo.</p>
                        </div>
                    `;
                }
            });
        }

        function mostrarRespuestasEvaluacion(data) {
            const contenido = document.getElementById('modalRespuestasContenido');
            const titulo = document.getElementById('modalRespuestasTitulo');
            
            titulo.textContent = `Respuestas: ${data.evaluacion_titulo}`;
            
            const tipoEvaluacion = data.tipo_evaluacion;
            const respuestas = data.respuestas;
            
            let html = '<div style="max-height: 70vh; overflow-y: auto;">';
            
            respuestas.forEach((respuesta, index) => {
                const numPregunta = index + 1;
                
                html += '<div class="respuesta-item">';
                html += '<div class="respuesta-item-header">';
                html += '<div style="display: flex; align-items: flex-start; flex: 1;">';
                html += `<span class="respuesta-pregunta-numero">${numPregunta}</span>`;
                html += `<div class="respuesta-pregunta-texto" style="white-space: pre-wrap;">${respuesta.pregunta || ''}</div>`;
                html += '</div>';
                
                // Estado según tipo de evaluación
                if (respuesta.tipo === 'multiple' && respuesta.opcion_seleccionada) {
                    const esCorrecta = respuesta.opcion_seleccionada.es_correcta;
                    
                    if (tipoEvaluacion === 'psicometrico' || tipoEvaluacion === 'personalizado') {
                        html += `<span class="respuesta-estado ${esCorrecta ? 'correcta' : 'incorrecta'}">`;
                        html += `<i class="fas ${esCorrecta ? 'fa-check-circle' : 'fa-times-circle'}"></i> `;
                        html += esCorrecta ? 'Correcta' : 'Incorrecta';
                        html += '</span>';
                    } else if (tipoEvaluacion === 'confianza') {
                        const puntos = respuesta.puntaje_obtenido || 0;
                        html += `<span class="respuesta-estado puntos">`;
                        html += `<i class="fas fa-star"></i> ${puntos} puntos`;
                        html += '</span>';
                    }
                }
                
                html += '</div>'; // cierre respuesta-item-header
                
                // Mostrar opciones si es múltiple
                if (respuesta.tipo === 'multiple' && respuesta.todas_opciones) {
                    html += '<div class="respuesta-opciones">';
                    
                    const letras = ['A', 'B', 'C', 'D', 'E', 'F'];
                    respuesta.todas_opciones.forEach((opcion, opcIndex) => {
                        const esSeleccionada = respuesta.opcion_seleccionada && respuesta.opcion_seleccionada.id === opcion.id;
                        let clases = 'respuesta-opcion';
                        
                        if (esSeleccionada) {
                            clases += ' seleccionada';
                        }
                        
                        if (tipoEvaluacion === 'psicometrico' || tipoEvaluacion === 'personalizado') {
                            if (opcion.es_correcta) {
                                clases += ' correcta';
                            } else if (esSeleccionada && !opcion.es_correcta) {
                                clases += ' incorrecta';
                            }
                        }
                        
                        html += `<div class="${clases}">`;
                        html += '<div class="respuesta-opcion-label">';
                        html += `<span class="respuesta-opcion-letra">${letras[opcIndex]}</span>`;
                        html += `<span class="respuesta-opcion-texto" style="white-space: pre-wrap;">${opcion.opcion || ''}</span>`;
                        
                        if (tipoEvaluacion === 'confianza' && esSeleccionada) {
                            html += `<span class="respuesta-opcion-puntos">${opcion.valor_puntuacion || 0} pts</span>`;
                        }
                        
                        html += '</div>';
                        html += '</div>';
                    });
                    
                    html += '</div>'; // cierre respuesta-opciones
                } else if (respuesta.tipo === 'abierta' && respuesta.respuesta_abierta) {
                    // Respuesta abierta
                    html += '<div class="respuesta-abierta">';
                    html += respuesta.respuesta_abierta;
                    html += '</div>';
                }
                
                html += '</div>'; // cierre respuesta-item
            });
            
            html += '</div>'; // cierre del contenedor scrollable
            
            contenido.innerHTML = html;
        }

        function cerrarModalRespuestas() {
            const modal = document.getElementById('modalRespuestas');
            modal.classList.remove('activo');
        }

        // Cerrar modal de respuestas al hacer clic fuera
        document.getElementById('modalRespuestas').addEventListener('click', function(e) {
            if (e.target === this) {
                cerrarModalRespuestas();
            }
        });
    </script>
</body>
</html>
<?php
$conexion->close();
?>