<?php
session_start();

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login_y_registro.php");
    exit;
}

require_once 'functions.php';

// Verificar si viene de un pago exitoso
$from_payment = isset($_GET['from_payment']) && $_GET['from_payment'] === 'success';
$user_plan = 'basico';
$plan_benefits = [];
$plan_actual = 'basico'; // Inicializamos $plan_actual

if ($from_payment || true) { // Forzamos la consulta para pruebas, puedes quitar el "|| true" después
    // Obtener el plan actual del usuario desde membresias
    $conexion = conectarDB();
    $usuario_id = $_SESSION['usuario_id'];
    
    $query = "SELECT plan FROM membresias WHERE user_id = ? AND status = 'active' ORDER BY current_period_end DESC LIMIT 1";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $resultado = $stmt->get_result();
    
    if ($resultado->num_rows > 0) {
        $datos = $resultado->fetch_assoc();
        $user_plan = $datos['plan'] ?? 'basico';
    } else {
        // Si no hay plan activo, verificar si hay un plan en empresas como fallback
        $query_fallback = "SELECT plan FROM empresas WHERE usuario_id = ?";
        $stmt_fallback = $conexion->prepare($query_fallback);
        $stmt_fallback->bind_param("i", $usuario_id);
        $stmt_fallback->execute();
        $resultado_fallback = $stmt_fallback->get_result();
        
        if ($resultado_fallback->num_rows > 0) {
            $datos_fallback = $resultado_fallback->fetch_assoc();
            $user_plan = $datos_fallback['plan'] ?? 'gratis';
        }
        $stmt_fallback->close();
    }
    $stmt->close();
    $conexion->close();
    
    $plan_actual = $user_plan; // Sincronizamos $plan_actual con $user_plan
}

// Definir beneficios por plan
$all_benefits = [
    'basico' => [
        'plan_name' => 'Plan Básico',
        'plan_color' => '#9333ea',
        'benefits' => [
            'Acceso a 50 ofertas laborales',
            'Perfil de empresa estándar',
            'Alertas básicas de candidatos',
            'Soporte básico vía email',
            'Publicación de hasta 10 vacantes'
        ]
    ],
    'profesional' => [
        'plan_name' => 'Plan Profesional',
        'plan_color' => '#2563eb',
        'benefits' => [
            'Acceso a más de 100 ofertas laborales premium',
            'Perfil de empresa destacado en búsquedas',
            'Alertas instantáneas de nuevos candidatos',
            'Estadísticas detalladas de tus vacantes',
            'Soporte prioritario vía email',
            'Filtros avanzados para candidatos',
            'Publicación ilimitada de vacantes',
            'Dashboard con analytics en tiempo real'
        ]
    ],
    'empresarial' => [
        'plan_name' => 'Plan Corporativo',
        'plan_color' => '#1d4ed8',
        'benefits' => [
            'Acceso ilimitado a toda la base de candidatos',
            'Herramientas de reclutamiento avanzadas',
            'Gestión completa de candidatos con CRM',
            'Analytics y reportes detallados',
            'Soporte prioritario 24/7',
            'API de integración con sistemas HR',
            'Experiencia de marca personalizada',
            'Múltiples usuarios para tu equipo',
            'Exportación de datos en múltiples formatos',
            'Consultoría especializada en reclutamiento'
        ]
    ]
];

$plan_benefits = $all_benefits[$user_plan] ?? $all_benefits['gratis'] ?? [];
if (!isset($plan_benefits['benefits'])) {
    $plan_benefits['benefits'] = [];
}

// Función para formatear fechas en español
function formatearFechaEspanol($fecha)
{
    error_log("Fecha recibida para formatear: " . print_r($fecha, true));

    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        error_log("Fecha inválida detectada: " . $fecha);
        return 'Fecha no disponible';
    }

    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        error_log("No se pudo crear el objeto DateTime para la fecha: " . $fecha);
        return 'Fecha no disponible';
    }

    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    $fecha_formateada = $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
    error_log("Fecha formateada: " . $fecha_formateada);
    return $fecha_formateada;
}

// Obtener mensajes de éxito o error de la sesión
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : null;
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

$usuario_id = (int) $_SESSION['usuario_id'];

// Verificar datos de la empresa y obtener el plan actual
$query = "SELECT nombre_empresa, categorias, descripcion, email, tamanio_empresa, logo, plan FROM empresas WHERE usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (datos empresa): " . $conexion->error);
}
$stmt->bind_param("i", $usuario_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (datos empresa): " . $stmt->error);
}
$resultado = $stmt->get_result();

$datos_completos = false;
$campos_faltantes = [];

if ($resultado->num_rows > 0) {
    $datos = $resultado->fetch_assoc();
    
    if (empty($datos['nombre_empresa']))
        $campos_faltantes[] = "Nombre de la empresa";
    if (empty($datos['categorias']))
        $campos_faltantes[] = "Categorías";
    if (empty($datos['descripcion']))
        $campos_faltantes[] = "Descripción";
    if (empty($datos['email']))
        $campos_faltantes[] = "Email";
    if (empty($datos['tamanio_empresa']))
        $campos_faltantes[] = "Tamaño de la empresa";
    if (empty($datos['logo']))
        $campos_faltantes[] = "Logo";
    $datos_completos = (count($campos_faltantes) === 0);
} else {
    $campos_faltantes = ["información básica de la empresa"];
}
$stmt->close();

// Obtener el ID de la empresa
$query = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    die("Error al preparar la consulta (obtener empresa): " . $conexion->error);
}
$stmt->bind_param("i", $usuario_id);
if (!$stmt->execute()) {
    die("Error al ejecutar la consulta (obtener empresa): " . $stmt->error);
}
$result = $stmt->get_result();
$empresa_id = $result->num_rows === 0 ? null : $result->fetch_assoc()['id'];
$stmt->close();

// Obtener las vacantes y contar el total
$vacantes = [];
$total_vacantes = 0;
$plan_limits = [
    'basico'       => 3,  // Básico
    'profesional'  => 5,  // Pro
    'empresarial'  => 10, // Empresarial
];

$limite_plan = $plan_limits[$plan_actual] ?? 3;
$puede_crear_vacante = true;
$mensaje_limite = '';

// Array para controlar qué vacantes mostrar bloqueadas (TODAS las que exceden)
$vacantes_bloqueadas = [];

if ($empresa_id) {
    // Contar el total de vacantes (todas, sin importar estado)
    $query = "SELECT COUNT(*) as total FROM vacantes WHERE empresa_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $total_vacantes = $result->fetch_assoc()['total'];
    $stmt->close();
    
    // Verificar límites según el plan
    if ($total_vacantes > $limite_plan) {
        $puede_crear_vacante = false;
        $mensaje_limite = "Has alcanzado el límite de $limite_plan vacantes de tu plan. Actualiza tu plan para crear más vacantes.";
        
        // ✅ Obtener TODAS las vacantes que exceden el límite (las más nuevas después del límite)
        $query = "SELECT id, created_at FROM vacantes WHERE empresa_id = ? ORDER BY created_at DESC LIMIT 100 OFFSET ?";
        $stmt = $conexion->prepare($query);
        $offset = $limite_plan; // Salta las que están dentro del límite
        $stmt->bind_param("ii", $empresa_id, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $vacantes_bloqueadas[] = $row['id'];
        }
        $stmt->close();
        
        error_log("Total vacantes: $total_vacantes, Límite: $limite_plan");
        error_log("Vacantes bloqueadas (" . count($vacantes_bloqueadas) . "): " . implode(', ', $vacantes_bloqueadas));
    }
    
    // Obtener las vacantes para mostrar
    $query = "SELECT 
        id,
        titulo,
        (SELECT COUNT(*) FROM postulaciones WHERE vacante_id = vacantes.id) as num_aplicaciones,
        CASE 
            WHEN fecha_expiracion >= CURDATE() AND estado = 'activa' THEN 'Activo' 
            WHEN estado = 'pausada' THEN 'Pausada'
            WHEN estado = 'desactivada' THEN 'Desactivada'
            ELSE 'Expirada' 
        END as estado,
        created_at,
        fecha_expiracion
        FROM vacantes
        WHERE empresa_id = ?
        ORDER BY created_at DESC";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        die("Error al preparar la consulta (vacantes): " . $conexion->error);
    }
    $stmt->bind_param("i", $empresa_id);
    if (!$stmt->execute()) {
        die("Error al ejecutar la consulta (vacantes): " . $stmt->error);
    }
    $vacantes = $stmt->get_result();
    $stmt->close();
}

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis vacantes</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="icon" href="./Logooo Yp.png" type="image/png">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include './userbar.php'; ?>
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
            padding: 20px;
            width: auto;
        }

        .sidebar:hover+.contenedor-principal {
            left: 250px;
        }

        .contenido {
            max-width: 1000px;
            margin: 0 auto;
        }

        .header-seccion {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
        }

        .plan-info {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }

        .plan-badge{
          padding:6px 12px;
          border-radius:20px;
          font-size:12px;
          font-weight:600;
          text-transform:uppercase;
          letter-spacing:.5px;
          line-height:1;
          display:inline-flex;
          align-items:center;
          gap:6px;
          border:1px solid transparent;
        }
                
        .plan-badge::before { content: none; }
        
        .plan-basico{
          background-color:#e3f2fd;
          color:#1565c0;
          border-color:#bbdefb;
        }
        .plan-profesional{
          background-color:#e3f2fd;
          color:#1565c0;
          border-color:#bbdefb;
        }
        .plan-empresarial{
          background-color:#e8f4fd;
          color:#1d4ed8;
          border-color:#93c5fd;
        }
        
        .vacantes-counter {
          font-size: 14px;
          color: #666;
          display: inline-flex;
          align-items: center;
          gap: 8px;
          padding: 0;
          border: 0;
          background: transparent;
          border-radius: 0;
        }
        
        .plan-basico {
          background-color: #e3f2fd;
          color: #1565c0;
          border-color: #bbdefb;
        }
        
        .plan-profesional {
          background-color: #e3f2fd;
          color: #1565c0;
          border-color: #bbdefb;
        }
        
        .plan-empresarial {
          background-color: #e8f4fd;
          color: #1d4ed8;
          border-color: #93c5fd;
        }

        .vacantes-counter strong {
          font-weight: inherit;
          color: inherit;
        }
        
        .vacantes-counter.limite-alcanzado {
          color: #b91c1c;
          background: #fef2f2;
          border-color: #fecaca;
        }

        .filtros-contenedor,
        .contenedor-tabla,
        .alerta {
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

        .filtros-contenedor:hover,
        .contenedor-tabla:hover,
        .alerta:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        .filtros-superior {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .grupo-filtro {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .select-filtro {
            padding: 12px 15px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.25s;
            background-color: #f8fafc;
            color: #000000;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23000000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 16px;
            padding-right: 40px;
            appearance: none;
        }

        .select-filtro:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .busqueda {
            display: flex;
            align-items: center;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            padding: 0 15px;
            background-color: #f8fafc;
            transition: all 0.25s;
        }

        .busqueda:focus-within {
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .busqueda input {
            border: none;
            outline: none;
            padding: 12px 15px 12px 0.5rem;
            font-size: 14px;
            background-color: transparent;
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

        td a {
            color: #2563eb;
            text-decoration: none;
            transition: color 0.2s;
        }

        td a:hover {
            color: #1d4ed8;
            text-decoration: underline;
        }

        .boton-crear {
            background: #2563eb;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.25s;
            box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
        }

        .boton-crear:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 6px 10px rgba(37, 99, 235, 0.4);
        }

        .boton-crear-disabled {
            background: #93c5fd;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 14px;
            cursor: not-allowed;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .boton-limite-alcanzado {
            background: #ffcccb;
            color: #d32f2f;
            padding: 12px 24px;
            border: 2px solid #f5c6cb;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.25s;
            animation: pulse-limit 2s infinite;
        }

        @keyframes pulse-limit {
            0%, 100% { 
                transform: scale(1);
                box-shadow: 0 0 0 0 rgba(211, 47, 47, 0.4);
            }
            50% { 
                transform: scale(1.02);
                box-shadow: 0 0 0 8px rgba(211, 47, 47, 0.1);
            }
        }

        .boton-limite-alcanzado:hover {
            background: #ffb3b3;
            transform: translateY(-1px);
        }

        .estado-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .estado-activo {
            background: #dcfce7;
            color: #166534;
        }

        .estado-expirado {
            background: #fee2e2;
            color: #991b1b;
        }

        .estado-pausada {
            background: #fef3c7;
            color: #92400e;
        }

        .estado-desactivada {
            background: #e5e7eb;
            color: #4b5563;
        }

        .alerta-advertencia {
            border-left: 4px solid #f97316;
        }

        .alerta-limite {
            border-left: 4px solid #dc2626;
            background-color: #fef2f2;
        }

        .alerta-titulo {
            font-weight: 600;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #f97316;
        }

        .alerta-limite .alerta-titulo {
            color: #dc2626;
        }

        .alerta-contenido {
            margin-bottom: 0.5rem;
            color: #000000;
        }

        .alerta-enlace {
            color: #2563eb;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.2s;
        }

        .alerta-enlace:hover {
            text-decoration: underline;
            color: #1d4ed8;
        }

        .acciones-contenedor {
            position: relative;
            display: inline-block;
        }

        .btn-acciones {
            background: none;
            border: none;
            cursor: pointer;
            color: #6b7280;
            font-size: 1.25rem;
            padding: 0.25rem;
            border-radius: 0.25rem;
            transition: background-color 0.2s;
        }

        .btn-acciones:hover {
            background-color: #e0e7ff;
            color: #2563eb;
        }

        .menu-acciones {
            position: absolute;
            right: 0;
            top: 100%;
            z-index: 10;
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            min-width: 160px;
            display: none;
            overflow: hidden;
            border: 1.5px solid #e0e7ff;
        }

        .menu-acciones.activo {
            display: block;
        }

        .accion-item {
            padding: 0.75rem 1rem;
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #000000;
            cursor: pointer;
            transition: background-color 0.2s, color 0.2s;
        }

        .accion-item:hover {
            background-color: #f8fafc;
        }

        .accion-item i {
            width: 16px;
        }

        .accion-item.disabled {
            color: #9ca3af;
            cursor: not-allowed;
            opacity: 0.5;
        }

        .accion-item.disabled:hover {
            background-color: transparent;
            color: #9ca3af;
        }

        .accion-editar:hover {
            color: #2563eb;
        }

        .accion-pausar:hover {
            color: #f59e0b;
        }

        .accion-desactivar:hover {
            color: #6b7280;
        }

        .accion-activar:hover {
            color: #166534;
        }

        .accion-renovar:hover {
            color: #10b981;
        }

        .accion-eliminar:hover {
            color: #dc2626;
        }

        .divider {
            height: 1px;
            background-color: #e0e7ff;
            margin: 0.25rem 0;
        }

        .accion-ver:not(.disabled):hover {
            color: #3b82f6;
        }

        .accion-copiar:hover {
            color: #8b5cf6;
        }

        .mensaje-no-resultados {
            display: none;
            text-align: center;
            padding: 2rem;
            color: #6b7280;
            font-size: 0.95rem;
        }

        .mensaje-no-resultados.visible {
            display: block;
        }

        /* Paginación */
        .pagination-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 25px;
            padding: 20px 0;
        }

        .pagination-btn {
            padding: 8px 12px;
            border: 1.5px solid #e0e7ff;
            border-radius: 8px;
            background: white;
            color: #2563eb;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .pagination-btn:hover:not(:disabled) {
            background: #2563eb;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(37, 99, 235, 0.2);
        }

        .pagination-btn:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }

        .pagination-btn.active {
            background: #2563eb;
            color: white;
            border-color: #2563eb;
        }

        .pagination-info {
            font-size: 14px;
            color: #6b7280;
            margin: 0 10px;
        }

        /* Animaciones */
        @keyframes explode {
            0% {
                opacity: 1;
                transform: scale(1);
            }

            50% {
                opacity: 0.5;
                transform: scale(1.1);
            }

            100% {
                opacity: 0;
                transform: scale(1.2);
            }
        }

        .explode-animation {
            animation: explode 0.5s ease-in-out forwards;
        }

        @keyframes zoomGlow {
            0% {
                transform: scale(1);
                box-shadow: 0 0 0 rgba(37, 99, 235, 0);
            }

            50% {
                transform: scale(1.05);
                box-shadow: 0 0 15px rgba(37, 99, 235, 0.5);
            }

            100% {
                transform: scale(1);
                box-shadow: 0 0 0 rgba(37, 99, 235, 0);
            }
        }

        .zoom-glow-animation {
            animation: zoomGlow 0.6s ease-in-out;
        }

        @keyframes blinkColor {

            0%,
            100% {
                opacity: 1;
            }

            50% {
                opacity: 0.3;
            }
        }

        .blink-color-animation {
            animation: blinkColor 0.8s ease-in-out;
        }

        /* Estilos para vacantes bloqueadas */
        .vacante-bloqueada {
            position: relative;
            opacity: 0.6;
            filter: blur(1px);
            pointer-events: none;
            user-select: none;
        }

        .vacante-bloqueada::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.8);
            z-index: 1;
        }

        .overlay-bloqueo {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(220, 38, 38, 0.9);
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 14px;
            z-index: 2;
            text-align: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }

        .overlay-bloqueo i {
            font-size: 16px;
        }

        /* Para las tarjetas móviles */
        .tarjeta-vacante.vacante-bloqueada {
            overflow: hidden;
        }

        /* Para la tabla desktop */
        .vacante-bloqueada td {
            position: relative;
        }

        /* Modal de bienvenida/beneficios */
        .welcome-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            animation: fadeIn 0.5s ease;
        }

        .welcome-modal.active {
            display: flex;
        }

        .welcome-modal-content {
            background: white;
            border-radius: 24px;
            padding: 40px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            text-align: center;
            position: relative;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.25);
            animation: slideInScale 0.6s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideInScale {
            from { 
                opacity: 0; 
                transform: scale(0.8) translateY(40px); 
            }
            to { 
                opacity: 1; 
                transform: scale(1) translateY(0); 
            }
        }

        .welcome-header {
            margin-bottom: 30px;
        }

        .welcome-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 36px;
            box-shadow: 0 10px 30px rgba(37, 99, 235, 0.3);
        }

        .welcome-title {
            font-size: 28px;
            font-weight: 700;
            color: #1a1a1a;
            margin-bottom: 10px;
        }

        .welcome-subtitle {
            font-size: 16px;
            color: #666;
            line-height: 1.6;
        }

        .plan-name-badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            color: white;
            margin: 20px 0;
            background: linear-gradient(135deg, var(--plan-color, #2563eb) 0%, var(--plan-color, #1d4ed8) 100%);
        }

        .benefits-list {
            text-align: left;
            margin: 30px 0;
        }

        .benefits-title {
            font-size: 20px;
            font-weight: 600;
            color: #1a1a1a;
            margin-bottom: 20px;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .benefit-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 0;
            border-bottom: 1px solid #f3f4f6;
            font-size: 15px;
            color: #374151;
        }

        .benefit-item:last-child {
            border-bottom: none;
        }

        .benefit-icon {
            width: 24px;
            height: 24px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 12px;
            font-weight: 600;
            flex-shrink: 0;
        }

        .welcome-actions {
            margin-top: 30px;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .btn-create-job {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            padding: 16px 32px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.3);
        }

        .btn-create-job:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 35px rgba(37, 99, 235, 0.4);
        }

        .btn-close-modal {
            background: #f8f9fa;
            color: #6b7280;
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-close-modal:hover {
            background: #e9ecef;
            color: #374151;
        }

        /* Estilos para el modal de límite de plan */
        .limit-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1001;
            animation: fadeIn 0.3s ease;
        }

        .limit-modal.active {
            display: flex;
        }

        .limit-modal-content {
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 500px;
            width: 90%;
            text-align: center;
            position: relative;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideInScale 0.4s ease-out;
        }

        .limit-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 32px;
            box-shadow: 0 10px 30px rgba(220, 38, 38, 0.3);
        }

        .limit-title {
            font-size: 24px;
            font-weight: 700;
            color: #1a1a1a;
            margin-bottom: 15px;
        }

        .limit-description {
            font-size: 16px;
            color: #666;
            line-height: 1.6;
            margin-bottom: 30px;
        }

        .limit-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-upgrade-plan {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            padding: 14px 28px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.3);
        }

        .btn-upgrade-plan:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.4);
        }

        .btn-cancel-limit {
            background: #f8f9fa;
            color: #6b7280;
            padding: 14px 28px;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-cancel-limit:hover {
            background: #e9ecef;
            color: #374151;
        }

        /* Mobile styles */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 15px 10px;
                width: 100%;
            }

            .header-seccion {
                padding: 15px;
                margin-bottom: 15px;
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .titulo {
                font-size: 1.4rem;
            }

            .plan-info {
                width: 100%;
                justify-content: space-between;
            }

            .boton-crear,
            .boton-crear-disabled,
            .boton-limite-alcanzado {
                width: 100%;
                justify-content: center;
                padding: 10px;
            }

            .filtros-contenedor,
            .contenedor-tabla,
            .alerta {
                padding: 15px;
                margin-bottom: 15px;
                border-radius: 10px;
            }

            .filtros-contenedor:hover,
            .contenedor-tabla:hover,
            .alerta:hover {
                transform: none;
            }

            .filtros-superior {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .grupo-filtro {
                width: 100%;
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }

            .select-filtro,
            .busqueda {
                width: 100%;
            }

            .busqueda input {
                width: 100%;
            }

            .tabla-desktop {
                display: none;
            }

            .tarjetas-mobile {
                display: block;
            }

            .tarjeta-vacante {
                background: white;
                border-radius: 10px;
                border: 1px solid #e0e7ff;
                padding: 15px;
                margin-bottom: 15px;
                position: relative;
            }

            .tarjeta-titulo {
                font-weight: 600;
                font-size: 1rem;
                margin-bottom: 10px;
                padding-right: 30px;
            }

            .tarjeta-info {
                display: grid;
                grid-template-columns: auto auto;
                gap: 10px;
                margin-bottom: 15px;
            }

            .tarjeta-info-item {
                display: flex;
                flex-direction: column;
            }

            .tarjeta-label {
                font-size: 0.75rem;
                color: #6b7280;
                margin-bottom: 3px;
            }

            .tarjeta-valor {
                font-size: 0.875rem;
            }

            .tarjeta-acciones {
                position: absolute;
                top: 15px;
                right: 15px;
            }

            .tarjeta-acciones .btn-acciones {
                font-size: 1.25rem;
                width: 30px;
                height: 30px;
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .tarjeta-acciones .menu-acciones {
                right: 0;
                top: 100%;
            }

            .menu-acciones {
                min-width: 180px;
            }

            .accion-item {
                padding: 12px 15px;
                font-size: 1rem;
            }

            .alerta {
                padding: 15px;
            }

            .alerta-titulo {
                font-size: 0.95rem;
            }

            .alerta-contenido {
                font-size: 0.85rem;
            }

            .menu-filtros-mobile {
                margin-bottom: 15px;
            }

            .filtros-toggle {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 12px 15px;
                background: white;
                border-radius: 10px;
                border: 1.5px solid #e0e7ff;
                width: 100%;
                cursor: pointer;
            }

            .filtros-toggle-icon {
                transition: transform 0.3s;
            }

            .filtros-toggle.active .filtros-toggle-icon {
                transform: rotate(180deg);
            }

            .filtros-contenedor {
                display: none;
            }

            .filtros-contenedor.active {
                display: block;
            }

            .no-vacantes {
                text-align: center;
                padding: 30px 15px;
                font-size: 0.9rem;
            }

            .menu-acciones.activo {
                width: 200px;
                right: -10px;
            }

            .welcome-modal-content,
            .limit-modal-content {
                padding: 30px 20px;
                margin: 20px;
            }

            .welcome-title,
            .limit-title {
                font-size: 24px;
            }

            .benefits-title {
                font-size: 18px;
            }

            .benefit-item {
                font-size: 14px;
            }

            .limit-actions {
                flex-direction: column;
            }

            .btn-upgrade-plan,
            .btn-cancel-limit {
                width: 100%;
                justify-content: center;
            }

            .pagination-container {
                
                flex-direction: column; 
                gap: 10px;
                margin-top: 15px;
            }
        
            
            .pagination-nav {
                display: flex;
                gap: 20px; 
                justify-content: center;
            }
        
            .pagination-info {
                font-size: 14px; 
                width: 100%;
                text-align: center;
                order: -1; 
                margin-bottom: 5px;
            }

            .pagination-btn {
                padding: 6px 10px;
                font-size: 12px;
            }

            .pagination-info {
                font-size: 12px;
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <?php include './sidebar.php'; ?>
    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <div>
                    <h1 class="titulo">Mis vacantes</h1>
                    <div class="plan-info">
                        <div class="plan-badge <?php echo 'plan-' . htmlspecialchars($plan_actual); ?>">
                          <?php
                            $labels = [
                              'basico'       => 'Plan Básico',
                              'profesional'  => 'Plan Profesional',
                              'empresarial'  => 'Plan Empresarial'
                            ];
                            echo $labels[$plan_actual] ?? 'Plan Básico';
                          ?>
                        </div>
                        
                        <div class="vacantes-counter">
                          <i class="fas fa-clipboard-list"></i>
                          <span><?php echo $total_vacantes; ?> / <?php echo $limite_plan; ?> vacantes</span>
                        </div>
                    </div>
                </div>
                
                <?php if ($datos_completos && $puede_crear_vacante): ?>
                    <a href="crear_vacantes.php" class="boton-crear">
                        <i class="fas fa-plus"></i> Crear vacante
                    </a>
                <?php elseif ($datos_completos && !$puede_crear_vacante): ?>
                    <button class="boton-limite-alcanzado" id="boton-limite-alcanzado">
                        <i class="fas fa-exclamation-triangle"></i> Límite alcanzado
                    </button>
                <?php else: ?>
                    <a href="#" class="boton-crear-disabled" id="boton-deshabilitado">
                        <i class="fas fa-plus"></i> Crear vacante
                    </a>
                <?php endif; ?>
            </div>

            <?php if (!$datos_completos): ?>
                <div class="alerta alerta-advertencia">
                    <div class="alerta-titulo">
                        <i class="fas fa-exclamation-triangle"></i> ¡Información de empresa incompleta!
                    </div>
                    <div class="alerta-contenido">
                        Para publicar vacantes, es necesario completar todos los datos obligatorios de tu empresa.
                        <?php if (count($campos_faltantes) > 0): ?>
                            <p>Campos pendientes: <?php echo implode(", ", $campos_faltantes); ?></p>
                        <?php endif; ?>
                    </div>
                    <a href="mi-empresa.php" class="alerta-enlace">Completar información de mi empresa</a>
                </div>
            <?php endif; ?>

            <?php if (!$puede_crear_vacante && $mensaje_limite): ?>
                <div class="alerta alerta-limite">
                    <div class="alerta-titulo">
                        <i class="fas fa-ban"></i> Límite de vacantes alcanzado
                    </div>
                    <div class="alerta-contenido">
                        Has alcanzado el límite de <?php echo $limite_plan; ?> vacantes de tu plan. 
                        <strong><?php echo count($vacantes_bloqueadas); ?> vacante(s) han sido bloqueada(s).</strong> 
                        Actualiza tu plan para desbloquearlas y crear más vacantes.
                    </div>
                    <a href="planes.php" class="alerta-enlace">Ver planes y actualizar</a>
                </div>
            <?php endif; ?>

            <div class="filtros-contenedor">
                <div class="filtros-superior">
                    <div class="grupo-filtro">
                        <select class="select-filtro" id="estado-filtro">
                            <option value="todos">Todos los estados</option>
                            <option value="activas">Activas</option>
                            <option value="pausadas">Pausadas</option>
                            <option value="expiradas">Expiradas</option>
                            <option value="desactivadas">Desactivadas</option>
                        </select>
                        <div class="busqueda">
                            <i class="fas fa-search text-gray-400"></i>
                            <input type="text" placeholder="Buscar vacante" id="buscar-vacante" />
                        </div>
                    </div>
                    <div class="grupo-filtro">
                        <span>Ordenar por</span>
                        <select class="select-filtro" id="ordenar-por">
                            <option value="reciente">Más reciente</option>
                            <option value="antiguo">Más antiguo</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="contenedor-tabla tabla-desktop">
                <div class="mensaje-no-resultados" id="mensaje-no-resultados-desktop">
                    No se encontraron vacantes que coincidan con los filtros.
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>TÍTULO</th>
                            <th>SOLICITANTES</th>
                            <th>ESTADO</th>
                            <th>PUBLICADO</th>
                            <th>EXPIRA</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="tbody-vacantes">
                        <?php if ($vacantes->num_rows > 0): ?>
                            <?php 
                            $contador = 0;
                            while ($vacante = $vacantes->fetch_assoc()): 
                                $contador++;
                                $estaDentroLimite = $contador <= $limite_plan;
                                $estaBloqueada = in_array($vacante['id'], $vacantes_bloqueadas);
                                $claseBloqueo = $estaBloqueada ? 'vacante-bloqueada' : '';
                            ?>
                                <tr class="vacante-item <?php echo $claseBloqueo; ?>" 
                                    data-vacante-id="<?php echo htmlspecialchars($vacante['id']); ?>" 
                                    data-estado="<?php echo htmlspecialchars($vacante['estado']); ?>"
                                    data-bloqueada="<?php echo $estaBloqueada ? 'true' : 'false'; ?>">
                                    
                                    <td>
                                        <?php if ($estaBloqueada): ?>
                                            <div class="overlay-bloqueo">
                                                <i class="fas fa-lock"></i>
                                                Límite de plan - Actualiza para desbloquear
                                            </div>
                                        <?php endif; ?>
                                        <?php echo htmlspecialchars($vacante['titulo']); ?>
                                        <?php if ($estaBloqueada): ?>
                                            <br><small style="color: #dc2626; font-style: italic;">
                                                (Excede límite de plan)
                                            </small>
                                        <?php elseif ($estaDentroLimite): ?>
                                            <br><small style="color: #16a34a; font-style: italic;">
                                                (Dentro del límite)
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!$estaBloqueada): ?>
                                            <a
                                                href="solicitudes_de_alumnos.php?vacante_id=<?php echo htmlspecialchars($vacante['id']); ?>">
                                                <?php echo htmlspecialchars($vacante['num_aplicaciones']); ?>
                                                candidato<?php echo $vacante['num_aplicaciones'] != 1 ? 's' : ''; ?>
                                            </a>
                                        <?php else: ?>
                                            <span style="color: #9ca3af;">
                                                <?php echo htmlspecialchars($vacante['num_aplicaciones']); ?>
                                                candidato<?php echo $vacante['num_aplicaciones'] != 1 ? 's' : ''; ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $claseEstado = '';
                                        switch ($vacante['estado']) {
                                            case 'Activo':
                                                $claseEstado = 'estado-activo';
                                                break;
                                            case 'Pausada':
                                                $claseEstado = 'estado-pausada';
                                                break;
                                            case 'Desactivada':
                                                $claseEstado = 'estado-desactivada';
                                                break;
                                            default:
                                                $claseEstado = 'estado-expirado';
                                        }
                                        
                                        // Si está bloqueada, mostrar estado especial
                                        if ($estaBloqueada) {
                                            $claseEstado = 'estado-desactivada';
                                        }
                                        ?>
                                        <span class="estado-badge <?php echo $claseEstado; ?>">
                                            <?php echo $estaBloqueada ? 'Bloqueada' : htmlspecialchars($vacante['estado']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo formatearFechaEspanol($vacante['created_at']); ?></td>
                                    <td><?php echo formatearFechaEspanol($vacante['fecha_expiracion']); ?></td>
                                    <td>
                                        <?php if (!$estaBloqueada): ?>
                                            <div class="acciones-contenedor">
                                                <button type="button" class="btn-acciones">
                                                    <i class="fas fa-ellipsis-v"></i>
                                                </button>
                                                <div class="menu-acciones" data-vacante-id="<?php echo htmlspecialchars($vacante['id']); ?>">
                                                    <div class="accion-item accion-ver <?php echo ($vacante['estado'] == 'Expirada' || $vacante['estado'] == 'Desactivada ' || $vacante['estado'] == 'Pausada') ? 'disabled' : ''; ?>">
                                                        <i class="fas fa-eye"></i>
                                                        <span>Ver vacante</span>
                                                    </div>
                                                    <div class="accion-item accion-copiar <?php echo ($vacante['estado'] == 'Desactivada' || $vacante['estado'] == 'Pausada') ? 'disabled' : ''; ?>">
                                                        <i class="fas fa-copy"></i>
                                                        <span>Copiar Link</span>
                                                    </div>
                                                    <div class="divider"></div>
                                                    <div class="accion-item accion-editar <?php echo ($vacante['estado'] == 'Desactivada' || $vacante['estado'] == 'Pausada') ? 'disabled' : ''; ?>">
                                                        <i class="fas fa-edit"></i>
                                                        <span>Editar</span>
                                                    </div>
                                                    <?php if ($vacante['estado'] == 'Activo'): ?>
                                                        <div class="accion-item accion-pausar" data-action="pausar">
                                                            <i class="fas fa-pause"></i>
                                                            <span>Pausar</span>
                                                        </div>
                                                    <?php elseif ($vacante['estado'] == 'Pausada'): ?>
                                                        <div class="accion-item accion-pausar" data-action="reanudar">
                                                            <i class="fas fa-play"></i>
                                                            <span>Reanudar</span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($vacante['estado'] == 'Expirada'): ?>
                                                        <div class="accion-item accion-renovar" data-action="renovar">
                                                            <i class="fas fa-redo"></i>
                                                            <span>Renovar (30 días)</span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($vacante['estado'] != 'Expirada'): ?>
                                                    <div class="divider"></div>
                                                    <?php if ($vacante['estado'] == 'Desactivada'): ?>
                                                        <div class="accion-item accion-activar" data-action="activar">
                                                            <i class="fas fa-check-circle"></i>
                                                            <span>Activar</span>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="accion-item accion-desactivar" data-action="desactivar">
                                                            <i class="fas fa-ban"></i>
                                                            <span>Desactivar</span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php endif; ?>
                                                    <div class="divider"></div>
                                                    <div class="accion-item accion-eliminar" data-action="eliminar">
                                                        <i class="fas fa-trash-alt"></i>
                                                        <span>Eliminar</span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #dc2626; font-size: 12px;">
                                                <i class="fas fa-lock"></i> Bloqueada
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr id="fila-vacia">
                                <td colspan="6" style="text-align: center; padding: 2rem;">
                                    No has creado ninguna vacante aún.
                                    <?php if ($datos_completos && $puede_crear_vacante): ?>
                                        <a href="crear_vacantes.php" style="color: #2563eb; text-decoration: none;">Crear tu
                                            primera vacante</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                
                <!-- Paginación Desktop -->
                <div class="pagination-container" id="pagination-desktop">
                    <button class="pagination-btn" id="prev-btn-desktop" disabled>
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <span class="pagination-info" id="page-info-desktop"></span>
                    <button class="pagination-btn" id="next-btn-desktop">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>

            <div class="tarjetas-mobile">
                <div class="mensaje-no-resultados" id="mensaje-no-resultados-mobile">
                    No se encontraron vacantes que coincidan con los filtros.
                </div>
                <?php
                if ($vacantes->num_rows > 0):
                    $vacantes->data_seek(0);
                    $contador = 0;
                    while ($vacante = $vacantes->fetch_assoc()):
                        $contador++;
                        $estaDentroLimite = $contador <= $limite_plan;
                        $estaBloqueada = in_array($vacante['id'], $vacantes_bloqueadas);
                        $claseBloqueo = $estaBloqueada ? 'vacante-bloqueada' : '';
                        
                        $claseEstado = '';
                        switch ($vacante['estado']) {
                            case 'Activo':
                                $claseEstado = 'estado-activo';
                                break;
                            case 'Pausada':
                                $claseEstado = 'estado-pausada';
                                break;
                            case 'Desactivada':
                                $claseEstado = 'estado-desactivada';
                                break;
                            default:
                                $claseEstado = 'estado-expirado';
                        }
                        
                        // Si está bloqueada, mostrar estado especial
                        if ($estaBloqueada) {
                            $claseEstado = 'estado-desactivada';
                        }
                        ?>
                        <div class="tarjeta-vacante vacante-item <?php echo $claseBloqueo; ?>"
                            data-vacante-id="<?php echo htmlspecialchars($vacante['id']); ?>" 
                            data-estado="<?php echo htmlspecialchars($vacante['estado']); ?>"
                            data-bloqueada="<?php echo $estaBloqueada ? 'true' : 'false'; ?>">
                            
                            <?php if ($estaBloqueada): ?>
                                <div class="overlay-bloqueo">
                                    <i class="fas fa-lock"></i>
                                    Límite de plan - Actualiza para desbloquear
                                </div>
                            <?php endif; ?>
                            
                            <div class="tarjeta-titulo">
                                <?php echo htmlspecialchars($vacante['titulo']); ?>
                                <?php if ($estaBloqueada): ?>
                                    <br><small style="color: #dc2626; font-style: italic;">
                                        (Excede límite de plan)
                                    </small>
                                <?php elseif ($estaDentroLimite): ?>
                                    <br><small style="color: #16a34a; font-style: italic;">
                                        (Dentro del límite)
                                    </small>
                                <?php endif; ?>
                            </div>
                            <div class="tarjeta-info">
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">ESTADO</div>
                                    <div class="tarjeta-valor">
                                        <span class="estado-badge <?php echo $claseEstado; ?>">
                                            <?php echo $estaBloqueada ? 'Bloqueada' : htmlspecialchars($vacante['estado']); ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">SOLICITANTES</div>
                                    <div class="tarjeta-valor">
                                        <?php if (!$estaBloqueada): ?>
                                            <a
                                                href="solicitudes_de_alumnos.php?vacante_id=<?php echo htmlspecialchars($vacante['id']); ?>">
                                                <?php echo htmlspecialchars($vacante['num_aplicaciones']); ?>
                                                candidato<?php echo $vacante['num_aplicaciones'] != 1 ? 's' : ''; ?>
                                            </a>
                                        <?php else: ?>
                                            <span style="color: #9ca3af;">
                                                <?php echo htmlspecialchars($vacante['num_aplicaciones']); ?>
                                                candidato<?php echo $vacante['num_aplicaciones'] != 1 ? 's' : ''; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">PUBLICADO</div>
                                    <div class="tarjeta-valor">
                                        <?php echo formatearFechaEspanol($vacante['created_at']); ?>
                                    </div>
                                </div>
                                <div class="tarjeta-info-item">
                                    <div class="tarjeta-label">EXPIRA</div>
                                    <div class="tarjeta-valor">
                                        <?php echo formatearFechaEspanol($vacante['fecha_expiracion']); ?>
                                    </div>
                                </div>
                            </div>
                            <div class="tarjeta-acciones">
                                <?php if (!$estaBloqueada): ?>
                                    <div class="acciones-contenedor">
                                        <button type="button" class="btn-acciones">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <div class="menu-acciones" data-vacante-id="<?php echo htmlspecialchars($vacante['id']); ?>">
                                            <div class="accion-item accion-ver <?php echo ($vacante['estado'] == 'Expirada' || $vacante['estado'] == 'Desactivada ' || $vacante['estado'] == 'Pausada') ? 'disabled' : ''; ?>">
                                                <i class="fas fa-eye"></i>
                                                <span>Ver vacante</span>
                                            </div>
                                            <div class="accion-item accion-copiar <?php echo ($vacante['estado'] == 'Desactivada' || $vacante['estado'] == 'Pausada') ? 'disabled' : ''; ?>">
                                                <i class="fas fa-copy"></i>
                                                <span>Copiar Link</span>
                                            </div>
                                            <div class="divider"></div>
                                            <div class="accion-item accion-editar <?php echo ($vacante['estado'] == 'Desactivada' || $vacante['estado'] == 'Pausada') ? 'disabled' : ''; ?>">
                                                <i class="fas fa-edit"></i>
                                                <span>Editar</span>
                                            </div>
                                            <?php if ($vacante['estado'] == 'Activo'): ?>
                                                <div class="accion-item accion-pausar" data-action="pausar">
                                                    <i class="fas fa-pause"></i>
                                                    <span>Pausar</span>
                                                </div>
                                            <?php elseif ($vacante['estado'] == 'Pausada'): ?>
                                                <div class="accion-item accion-pausar" data-action="reanudar">
                                                    <i class="fas fa-play"></i>
                                                    <span>Reanudar</span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($vacante['estado'] == 'Expirada'): ?>
                                                <div class="accion-item accion-renovar" data-action="renovar">
                                                    <i class="fas fa-redo"></i>
                                                    <span>Renovar (30 días)</span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($vacante['estado'] != 'Expirada'): ?>
                                            <div class="divider"></div>
                                            <?php if ($vacante['estado'] == 'Desactivada'): ?>
                                                <div class="accion-item accion-activar" data-action="activar">
                                                    <i class="fas fa-check-circle"></i>
                                                    <span>Activar</span>
                                                </div>
                                            <?php else: ?>
                                                <div class="accion-item accion-desactivar" data-action="desactivar">
                                                    <i class="fas fa-ban"></i>
                                                    <span>Desactivar</span>
                                                </div>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                            <div class="divider"></div>
                                            <div class="accion-item accion-eliminar" data-action="eliminar">
                                                <i class="fas fa-trash-alt"></i>
                                                <span>Eliminar</span>
                                            </div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div style="text-align: center; padding: 10px; color: #dc2626;">
                                        <i class="fas fa-lock"></i> Vacante bloqueada por límite de plan
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="contenedor-tabla no-vacantes" id="mensaje-vacio-mobile">
                        No has creado ninguna vacante aún.
                        <?php if ($datos_completos && $puede_crear_vacante): ?>
                            <div style="margin-top: 15px;">
                                <a href="crear_vacantes.php" style="color: #2563eb; text-decoration: none;">Crear tu primera
                                    vacante</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Paginación Mobile -->
                <div class="pagination-container" id="pagination-mobile">
                    <span class="pagination-info" id="page-info-mobile"></span>
                    
                    <div class="pagination-nav">
                        <button class="pagination-btn" id="prev-btn-mobile" disabled>
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <button class="pagination-btn" id="next-btn-mobile">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de bienvenida/beneficios -->
    <?php if ($from_payment && !empty($plan_benefits)): ?>
    <div class="welcome-modal active" id="welcomeModal">
        <div class="welcome-modal-content">
            <div class="welcome-header">
                <div class="welcome-icon">
                    <i class="fas fa-crown"></i>
                </div>
                <h2 class="welcome-title">¡Felicidades! 🎉</h2>
                <p class="welcome-subtitle">
                    Tu pago ha sido procesado exitosamente y ya tienes acceso a todos los beneficios de tu nueva suscripción.
                </p>
                <div class="plan-name-badge" style="--plan-color: <?php echo $plan_benefits['plan_color']; ?>">
                    <?php echo htmlspecialchars($plan_benefits['plan_name']); ?>
                </div>
            </div>

            <div class="benefits-list">
                <h3 class="benefits-title">
                    <i class="fas fa-star"></i>
                    Beneficios que ahora tienes disponibles
                </h3>
                <?php foreach ($plan_benefits['benefits'] as $benefit): ?>
                <div class="benefit-item">
                    <div class="benefit-icon">
                        <i class="fas fa-check"></i>
                    </div>
                    <span><?php echo htmlspecialchars($benefit); ?></span>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="welcome-actions">
                <a href="crear_vacantes.php" class="btn-create-job">
                    <i class="fas fa-plus"></i>
                    Crear mi primera vacante
                </a>
                <button class="btn-close-modal" onclick="closeWelcomeModal()">
                    Explorar más tarde
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Modal de límite de plan alcanzado -->
    <div class="limit-modal" id="limitModal">
        <div class="limit-modal-content">
            <div class="limit-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h2 class="limit-title">¡Límite de vacantes alcanzado!</h2>
            <p class="limit-description">
                Has alcanzado el límite de <strong><?php echo $limite_plan; ?> vacantes</strong> de tu plan.
                Para crear más vacantes y acceder a funciones premium, actualiza tu plan.
            </p>

            <div class="limit-actions">
                <a href="planes.php" class="btn-upgrade-plan">
                    <i class="fas fa-rocket"></i>
                    Actualizar Plan
                </a>
                <button class="btn-cancel-limit" onclick="closeLimitModal()">
                    <i class="fas fa-times"></i>
                    Más tarde
                </button>
            </div>
        </div>
    </div>
    <script>
    // Variables de paginación
    const itemsPerPage = 10;
    let currentPageDesktop = 1;
    let currentPageMobile = 1;
    let filteredItemsDesktop = [];
    let filteredItemsMobile = [];

    // Funciones para modales
    function closeWelcomeModal() {
        document.getElementById('welcomeModal')?.classList.remove('active');
    }
    function openLimitModal() {
        document.getElementById('limitModal')?.classList.add('active');
    }
    function closeLimitModal() {
        document.getElementById('limitModal')?.classList.remove('active');
    }

    // Función para manejar la vacante bloqueada
    function manejarVacanteBloqueada() {
        $('.vacante-bloqueada').each(function() {
            const $vacante = $(this);
            
            // Deshabilitar todos los enlaces
            $vacante.find('a').on('click', function(e) {
                e.preventDefault();
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Vacante bloqueada',
                        text: 'Esta vacante está bloqueada por límite de plan. Actualiza tu plan para desbloquearla.',
                        confirmButtonText: 'Entendido'
                    });
                }
                return false;
            });
            
            // Deshabilitar cualquier interacción
            $vacante.css('pointer-events', 'none');
        });
    }

    // Utilidad: formateo fecha ES -> Date
    function parseDateSpanish(dateStr) {
        if (dateStr === 'Fecha no disponible' || !dateStr) return null;
        const meses = { 'Ene':0,'Feb':1,'Mar':2,'Abr':3,'May':4,'Jun':5,'Jul':6,'Ago':7,'Sep':8,'Oct':9,'Nov':10,'Dic':11 };
        const parts = dateStr.trim().split(' ');
        if (parts.length !== 3) return null;
        const day = parseInt(parts[0], 10);
        const month = meses[parts[1]];
        const year = parseInt(parts[2], 10);
        if (isNaN(day) || month === undefined || isNaN(year)) return null;
        return new Date(year, month, day);
    }

    function paginateItems(page, isMobile) {
        const items = isMobile ? filteredItemsMobile : filteredItemsDesktop;
        const totalItems = items.length;
        const totalPages = Math.ceil(totalItems / itemsPerPage);

        if (page < 1) page = 1;
        if (page > totalPages && totalPages > 0) page = totalPages;
        if (totalPages === 0) page = 1;

        const startIndex = (page - 1) * itemsPerPage;
        const endIndex = startIndex + itemsPerPage;

        if (isMobile) { $('.tarjetas-mobile .vacante-item').hide(); }
        else { $('#tbody-vacantes .vacante-item').hide(); }

        for (let i = startIndex; i < endIndex && i < items.length; i++) {
            $(items[i]).show();
        }

        const prefix = isMobile ? 'mobile' : 'desktop';
        $(`#prev-btn-${prefix}`).prop('disabled', page <= 1);
        $(`#next-btn-${prefix}`).prop('disabled', page >= totalPages || totalPages === 0);

        if (totalItems === 0) {
            $(`#page-info-${prefix}`).text('No hay resultados');
            $(`#pagination-${prefix}`).hide();
        } else {
            $(`#page-info-${prefix}`).text(`Página ${page} de ${totalPages} (${totalItems} vacante${totalItems !== 1 ? 's' : ''})`);
            $(`#pagination-${prefix}`).show();
        }
        return page;
    }

    function updatePagination(isMobile) {
        if (isMobile) currentPageMobile = paginateItems(currentPageMobile, true);
        else currentPageDesktop = paginateItems(currentPageDesktop, false);
    }

    // Habilitar/Deshabilitar acciones según estado
    function setMenuActionsEnabled($menu, enabled) {
        const method = enabled ? 'removeClass' : 'addClass';
        $menu.find('.accion-ver')[method]('disabled');
        $menu.find('.accion-copiar')[method]('disabled');
        $menu.find('.accion-editar')[method]('disabled');
    }

    // Reconstruye el menú estándar para estado ACTIVO
    function buildActiveMenuHTML() {
        return '' +
            '<div class="accion-item accion-ver">' +
                '<i class="fas fa-eye"></i><span>Ver vacante</span>' +
            '</div>' +
            '<div class="accion-item accion-copiar">' +
                '<i class="fas fa-copy"></i><span>Copiar Link</span>' +
            '</div>' +
            '<div class="divider"></div>' +
            '<div class="accion-item accion-editar">' +
                '<i class="fas fa-edit"></i><span>Editar</span>' +
            '</div>' +
            '<div class="accion-item accion-pausar" data-action="pausar">' +
                '<i class="fas fa-pause"></i><span>Pausar</span>' +
            '</div>' +
            '<div class="divider"></div>' +
            '<div class="accion-item accion-desactivar" data-action="desactivar">' +
                '<i class="fas fa-ban"></i><span>Desactivar</span>' +
            '</div>' +
            '<div class="divider"></div>' +
            '<div class="accion-item accion-eliminar" data-action="eliminar">' +
                '<i class="fas fa-trash-alt"></i><span>Eliminar</span>' +
            '</div>';
    }

    $(document).ready(function () {
        // Mensajes flash (si vienen de PHP)
        if (typeof Swal !== 'undefined') {
            <?php if (!empty($success_message ?? null)): ?>
            Swal.fire({ icon:'success', title:'<?= addslashes($success_message) ?>', showConfirmButton:false, timer:1500 });
            <?php elseif (!empty($error_message ?? null)): ?>
            Swal.fire({ icon:'error', title:'Error', text:'<?= addslashes($error_message) ?>', confirmButtonText:'Entendido' });
            <?php endif; ?>
        }

        const isMobile = window.innerWidth <= 768;

        // Ajuste de sidebar anclada
        const isPinned = localStorage.getItem('sidebarPinned') === 'true';
        if (isPinned && !isMobile) $('.contenedor-principal').css('left', '250px');

        // Inicializar arrays de items filtrados
        filteredItemsDesktop = $('#tbody-vacantes .vacante-item').toArray();
        filteredItemsMobile = $('.tarjetas-mobile .vacante-item').toArray();
        updatePagination(false);
        updatePagination(true);

        // Manejar vacantes bloqueadas
        manejarVacanteBloqueada();

        // Paginación Desktop
        $('#prev-btn-desktop').on('click', function(){ if (currentPageDesktop > 1) { currentPageDesktop--; updatePagination(false);} });
        $('#next-btn-desktop').on('click', function(){ currentPageDesktop++; updatePagination(false); });
        // Paginación Mobile
        $('#prev-btn-mobile').on('click', function(){ if (currentPageMobile > 1) { currentPageMobile--; updatePagination(true);} });
        $('#next-btn-mobile').on('click', function(){ currentPageMobile++; updatePagination(true); });

        // Sidebar interactions
        $('#pinSidebar').on('click', function () {
            if (isMobile) return;
            const newPinnedState = $('#sidebar').hasClass('pinned');
            $('.contenedor-principal').css('left', newPinnedState ? '250px' : '70px');
        });
        $('.sidebar').hover(
            function(){ if (!isMobile && !$('#sidebar').hasClass('pinned')) $('.contenedor-principal').css('left','250px'); },
            function(){ if (!isMobile && !$('#sidebar').hasClass('pinned')) $('.contenedor-principal').css('left','70px'); }
        );

        // Botones top
        $('#boton-deshabilitado').on('click', function (e) {
            e.preventDefault();
            if (typeof Swal === 'undefined') { alert('Para crear vacantes, primero debes completar la información de tu empresa.'); return; }
            Swal.fire({ icon:'warning', title:'Acción no permitida', text:'Para crear vacantes, primero debes completar la información de tu empresa.', confirmButtonText:'Entendido' });
        });
        $('#boton-limite-alcanzado').on('click', function (e) { e.preventDefault(); openLimitModal(); });

        // Menú acciones
        $(document).on('click touchstart', '.btn-acciones', function (e) {
            e.stopPropagation(); e.preventDefault();
            $('.menu-acciones').not($(this).next('.menu-acciones')).removeClass('activo');
            $(this).next('.menu-acciones').toggleClass('activo');
        });
        $(document).on('click', function () { $('.menu-acciones').removeClass('activo'); });
        $('.menu-acciones').on('click', function (e) { e.stopPropagation(); });

        // Ver (ignorar si disabled)
        $('.menu-acciones').on('click touchstart', '.accion-ver:not(.disabled)', function(e) {
            e.preventDefault();
            const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
            window.location.href = `detalles_vacante.php?id=${vacanteId}`;
        });

        // Copiar (ignorar si disabled)
        $('.menu-acciones').on('click touchstart', '.accion-copiar:not(.disabled)', function(e) {
            e.preventDefault();
            const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
            const url = `${window.location.origin}/detalles_vacante.php?id=${vacanteId}`;
            const el = document.createElement('textarea');
            el.value = url; document.body.appendChild(el); el.select(); document.execCommand('copy'); document.body.removeChild(el);
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon:'success', title:'Link copiado', text:'El enlace ha sido copiado al portapapeles', timer:1500, showConfirmButton:false });
            }
        });

        // Editar (ignorar si disabled)
        $('.menu-acciones').on('click touchstart', '.accion-editar:not(.disabled)', function (e) {
            e.preventDefault();
            const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
            const $row = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
            $row.addClass('zoom-glow-animation');
            setTimeout(() => { window.location.href = `editar_vacante.php?id=${vacanteId}`; }, 600);
        });

        // Pausar / Reanudar
        $('.menu-acciones').on('click touchstart', '.accion-pausar', function (e) {
            e.preventDefault();
            const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
            const accion = $(this).data('action');
            const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
            const actionText = accion === 'pausar' ? 'pausar' : 'reanudar';
            if (typeof Swal === 'undefined') { realizarAccion(vacanteId, accion, $elemento); return; }
            Swal.fire({ title:`¿Estás seguro de que deseas ${actionText} esta vacante?`, icon:'question', showCancelButton:true, confirmButtonText:'Sí', cancelButtonText:'No' })
                .then((r)=>{ if (r.isConfirmed) realizarAccion(vacanteId, accion, $elemento); });
        });

        // Renovar
        $('.menu-acciones').on('click touchstart', '.accion-renovar', function (e) {
            e.preventDefault();
            const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
            const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
            if (typeof Swal === 'undefined') { realizarAccion(vacanteId, 'renovar', $elemento); return; }
            Swal.fire({ title:'¿Renovar esta vacante por 30 días más?', text:'La vacante se reactivará y estará disponible por 30 días adicionales.', icon:'question', showCancelButton:true, confirmButtonText:'Sí, renovar', cancelButtonText:'Cancelar' })
                .then((r)=>{ if (r.isConfirmed) realizarAccion(vacanteId, 'renovar', $elemento); });
        });

        // Desactivar / Activar
        $('.menu-acciones').on('click touchstart', '.accion-desactivar, .accion-activar', function (e) {
            e.preventDefault();
            const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
            const accion = $(this).hasClass('accion-desactivar') ? 'desactivar' : 'activar';
            const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
            const titulo = accion === 'desactivar' ? '¿Estás seguro de que deseas desactivar esta vacante?' : '¿Estás seguro de que deseas activar esta vacante?';
            if (typeof Swal === 'undefined') { realizarAccion(vacanteId, accion, $elemento); return; }
            Swal.fire({ title: titulo, icon:'question', showCancelButton:true, confirmButtonText:'Sí', cancelButtonText:'No' })
                .then((r)=>{ if (r.isConfirmed) realizarAccion(vacanteId, accion, $elemento); });
        });

        // Eliminar
        $('.menu-acciones').on('click touchstart', '.accion-eliminar', function (e) {
            e.preventDefault();
            const vacanteId = $(this).closest('.menu-acciones').data('vacante-id');
            const $elemento = $(`.vacante-item[data-vacante-id="${vacanteId}"]`);
            if (typeof Swal === 'undefined') { realizarAccion(vacanteId, 'eliminar', $elemento); return; }
            Swal.fire({ title:'¿Estás seguro de que deseas eliminar esta vacante?', text:'Esta acción no se puede deshacer y eliminará todas las postulaciones asociadas.', icon:'warning', showCancelButton:true, confirmButtonText:'Sí, eliminar', cancelButtonText:'Cancelar' })
                .then((r)=>{ if (r.isConfirmed) realizarAccion(vacanteId, 'eliminar', $elemento); });
        });

        function realizarAccion(vacanteId, accion, $elemento) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({ title:'Procesando...', text:'Por favor, espera.', allowOutsideClick:false, didOpen:()=>Swal.showLoading() });
            }

            $.post('procesar_accion_vacante.php', { vacante_id: vacanteId, accion: accion }, function (response) {
                if (typeof Swal !== 'undefined') Swal.close();

                if (typeof response !== 'object' || response === null) {
                    if (typeof Swal !== 'undefined') Swal.fire({ icon:'error', title:'Error', text:'Respuesta inválida del servidor.', confirmButtonText:'Entendido' });
                    return;
                }
                if (!response.success) {
                    if (typeof Swal !== 'undefined') Swal.fire({ icon:'error', title:'Error', text: response.message || 'No se pudo realizar la acción.', confirmButtonText:'Entendido' });
                    return;
                }

                const $badge = $elemento.find('.estado-badge');
                const $menu = $elemento.find('.menu-acciones');
                let newClass = '', newText = '', newEstado = '';

                switch (accion) {
                    case 'eliminar':
                        $elemento.addClass('explode-animation');
                        setTimeout(() => {
                            $elemento.remove();
                            filteredItemsDesktop = $('#tbody-vacantes .vacante-item').toArray();
                            filteredItemsMobile = $('.tarjetas-mobile .vacante-item').toArray();
                            currentPageDesktop = 1; currentPageMobile = 1;
                            updatePagination(false); updatePagination(true);

                            if ($('#tbody-vacantes .vacante-item').length === 0) {
                                $('#tbody-vacantes').html(`
                                    <tr id="fila-vacia">
                                        <td colspan="6" style="text-align: center; padding: 2rem;">
                                            No has creado ninguna vacante aún.
                                            <?php if ($datos_completos && $puede_crear_vacante): ?>
                                            <a href="crear_vacantes.php" style="color:#2563eb;text-decoration:none;">Crear tu primera vacante</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                `);
                                $('.tarjetas-mobile').html(`
                                    <div class="contenedor-tabla no-vacantes" id="mensaje-vacio-mobile">
                                        No has creado ninguna vacante aún.
                                        <?php if ($datos_completos && $puede_crear_vacante): ?>
                                        <div style="margin-top:15px;"><a href="crear_vacantes.php" style="color:#2563eb;text-decoration:none;">Crear tu primera vacante</a></div>
                                        <?php endif; ?>
                                    </div>
                                `);
                            }
                        }, 500);
                        break;

                        case 'pausar':
                        newClass = 'estado-pausada'; newText = 'Pausada'; newEstado = 'Pausada';
                        $menu.find('.accion-pausar').replaceWith(
                            '<div class="accion-item accion-pausar" data-action="reanudar"><i class="fas fa-play"></i><span>Reanudar</span></div>'
                        );
                        // Bloquear Ver/Copiar/Editar mientras esté pausada
                        setMenuActionsEnabled($menu, false);
                        break;
                        
                        case 'reanudar':
                        newClass = 'estado-activo'; newText = 'Activo'; newEstado = 'Activo';
                        $menu.find('.accion-pausar').replaceWith(
                            '<div class="accion-item accion-pausar" data-action="pausar"><i class="fas fa-pause"></i><span>Pausar</span></div>'
                        );
                        setMenuActionsEnabled($menu, true);
                        break;

                    case 'renovar':
                        newClass = 'estado-activo'; newText = 'Activo'; newEstado = 'Activo';
                        $menu.html(buildActiveMenuHTML()); // reconstruye menú base activo
                        setMenuActionsEnabled($menu, true);
                        break;

                    case 'desactivar':
                        newClass = 'estado-desactivada'; newText = 'Desactivada'; newEstado = 'Desactivada';
                        $menu.find('.accion-desactivar').replaceWith(
                            '<div class="accion-item accion-activar" data-action="activar"><i class="fas fa-check-circle"></i><span>Activar</span></div>'
                        );
                        $menu.find('.accion-pausar').remove(); // no aplica en desactivada
                        setMenuActionsEnabled($menu, false); // 🔒 Deshabilitar Ver/Copiar/Editar
                        break;

                    case 'activar':
                        newClass = 'estado-activo'; newText = 'Activo'; newEstado = 'Activo';
                        $menu.find('.accion-activar').replaceWith(
                            '<div class="accion-item accion-desactivar" data-action="desactivar"><i class="fas fa-ban"></i><span>Desactivar</span></div>'
                        );
                        // Reponer "pausar" si no existe (puede venir de desactivada)
                        if ($menu.find('.accion-pausar').length === 0) {
                            $menu.find('.divider').first().after(
                                '<div class="accion-item accion-pausar" data-action="pausar"><i class="fas fa-pause"></i><span>Pausar</span></div>'
                            );
                        }
                        setMenuActionsEnabled($menu, true); // 🔓 Habilitar Ver/Copiar/Editar
                        break;
                }

                if (accion !== 'eliminar') {
                    $badge.removeClass('estado-activo estado-pausada estado-desactivada estado-expirado')
                          .addClass(newClass).text(newText).addClass('blink-color-animation');
                    $elemento.attr('data-estado', newEstado);
                }

                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon:'success', title:'Éxito', text: response.message, timer:1500, showConfirmButton:false });
                }

                // Si fue renovar, recargar para traer nuevas fechas (cache-buster)
                if (accion === 'renovar') {
                    setTimeout(() => {
                        const url = new URL(window.location.href);
                        url.searchParams.set('r', Date.now());
                        window.location.replace(url.toString());
                    }, 800);
                }
            }, 'json').fail(function () {
                if (typeof Swal !== 'undefined') {
                    Swal.close();
                    Swal.fire({ icon:'error', title:'Error', text:'Error en la solicitud al servidor.', confirmButtonText:'Entendido' });
                }
            });
        }

        // Filtros y búsqueda
        $('#estado-filtro, #ordenar-por').on('change', filtrarVacantes);
        $('#buscar-vacante').on('keyup', filtrarVacantes);

        function filtrarVacantes() {
            const estado = $('#estado-filtro').val();
            const ordenar = $('#ordenar-por').val();
            const busqueda = ($('#buscar-vacante').val() || '').toLowerCase();

            let $vacantesDesktop = $('#tbody-vacantes .vacante-item');
            let itemsDesktopFiltrados = [];
            $vacantesDesktop.each(function() {
                const $this = $(this);
                const titulo = $this.find('td:first').text().toLowerCase();
                const estadoVacante = $this.find('.estado-badge').text().trim().toLowerCase();
                let mostrar = true;

                if (estado !== 'todos') {
                    const estadoMap = { 'activas':'activo','pausadas':'pausada','expiradas':'expirada','desactivadas':'desactivada' };
                    if (estadoVacante !== estadoMap[estado]) mostrar = false;
                }
                if (busqueda && !titulo.includes(busqueda)) mostrar = false;
                if (mostrar) itemsDesktopFiltrados.push(this);
            });

            let $vacantesMobile = $('.tarjetas-mobile .vacante-item');
            let itemsMobileFiltrados = [];
            $vacantesMobile.each(function() {
                const $this = $(this);
                const titulo = $this.find('.tarjeta-titulo').text().toLowerCase();
                const estadoVacante = $this.find('.estado-badge').text().trim().toLowerCase();
                let mostrar = true;

                if (estado !== 'todos') {
                    const estadoMap = { 'activas':'activo','pausadas':'pausada','expiradas':'expirada','desactivadas':'desactivada' };
                    if (estadoVacante !== estadoMap[estado]) mostrar = false;
                }
                if (busqueda && !titulo.includes(busqueda)) mostrar = false;
                if (mostrar) itemsMobileFiltrados.push(this);
            });

            // Ordenar Desktop por "PUBLICADO" (que ahora es created_at)
            if (itemsDesktopFiltrados.length > 0) {
                itemsDesktopFiltrados.sort(function (a, b) {
                    const fechaAStr = $(a).find('td:nth-child(4)').text().trim();
                    const fechaBStr = $(b).find('td:nth-child(4)').text().trim();
                    const dateA = parseDateSpanish(fechaAStr);
                    const dateB = parseDateSpanish(fechaBStr);
                    if (!dateA || !dateB) return 0;
                    return ordenar === 'reciente' ? dateB - dateA : dateA - dateB;
                });
                itemsDesktopFiltrados.forEach(function(item) { $('#tbody-vacantes').append(item); });
            }

            // Ordenar Mobile por "PUBLICADO" (que ahora es created_at)
            if (itemsMobileFiltrados.length > 0) {
                itemsMobileFiltrados.sort(function (a, b) {
                    const fechaAStr = $(a).find('.tarjeta-info-item:has(.tarjeta-label:contains("PUBLICADO")) .tarjeta-valor').text().trim();
                    const fechaBStr = $(b).find('.tarjeta-info-item:has(.tarjeta-label:contains("PUBLICADO")) .tarjeta-valor').text().trim();
                    const dateA = parseDateSpanish(fechaAStr);
                    const dateB = parseDateSpanish(fechaBStr);
                    if (!dateA || !dateB) return 0;
                    return ordenar === 'reciente' ? dateB - dateA : dateA - dateB;
                });
                itemsMobileFiltrados.forEach(function(item) { $('.tarjetas-mobile').append(item); });
            }

            filteredItemsDesktop = itemsDesktopFiltrados;
            filteredItemsMobile = itemsMobileFiltrados;

            const $filaVacia = $('#fila-vacia');
            const $mensajeVacioMobile = $('#mensaje-vacio-mobile');

            if (itemsDesktopFiltrados.length === 0) {
                $('#mensaje-no-resultados-desktop').addClass('visible');
                $filaVacia.hide();
            } else {
                $('#mensaje-no-resultados-desktop').removeClass('visible');
                $filaVacia.hide();
            }

            if (itemsMobileFiltrados.length === 0) {
                $('#mensaje-no-resultados-mobile').addClass('visible');
                $mensajeVacioMobile.hide();
            } else {
                $('#mensaje-no-resultados-mobile').removeClass('visible');
                $mensajeVacioMobile.hide();
            }

            currentPageDesktop = 1;
            currentPageMobile = 1;
            updatePagination(false);
            updatePagination(true);
            
            // Re-aplicar manejo de vacantes bloqueadas después de filtrar
            setTimeout(manejarVacanteBloqueada, 100);
        }

        // Layout responsive
        function adjustLayout() {
            const w = window.innerWidth;
            if (w <= 768) { $('.tabla-desktop').hide(); $('.tarjetas-mobile').show(); }
            else { $('.tabla-desktop').show(); $('.tarjetas-mobile').hide(); }
        }
        adjustLayout();
        $(window).on('resize', adjustLayout);
    });

    // Toast cuando se vuelve de editar
    $(document).ready(function () {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('success') === 'vacante_actualizada' && typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: '¡Vacante Actualizada!',
                text: 'La vacante ha sido editada exitosamente.',
                confirmButtonText: 'Aceptar',
                confirmButtonColor: '#2563eb',
                timer: 3000,
                timerProgressBar: true
            }).then(() => {
                window.history.replaceState({}, document.title, 'mis-vacantes.php');
            });
        }
    });
</script>
</body>
</html>