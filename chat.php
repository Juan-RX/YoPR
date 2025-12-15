<?php
session_start();
require_once 'functions.php';

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit;
}

$usuario_id   = $_SESSION['usuario_id'];
$tipo_usuario = $_SESSION['tipo_usuario'] ?? '';
$conexion     = conectarDB();

if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener ID de empresa o alumno según el tipo de usuario
$id_entidad = 0;
if ($tipo_usuario === 'empresa') {
    $query = "SELECT id FROM empresas WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) $id_entidad = $result->fetch_assoc()['id'];
    $stmt->close();
} elseif ($tipo_usuario === 'alumno') {
    $query = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) $id_entidad = $result->fetch_assoc()['id'];
    $stmt->close();
}

// Obtener las vacantes si es empresa
$vacantes_list = [];
if ($tipo_usuario === 'empresa') {
    $query = "SELECT id, titulo FROM vacantes WHERE empresa_id = ? ORDER BY fecha_publicacion DESC";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $id_entidad);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $vacantes_list[] = $row;
    $stmt->close();
}

// Parámetros de la URL
$conversacion_id = isset($_GET['conversacion_id']) ? (int)$_GET['conversacion_id'] : 0;
$perfil_id       = isset($_GET['perfil_id']) ? (int)$_GET['perfil_id'] : 0;
$empresa_id      = isset($_GET['empresa_id']) ? (int)$_GET['empresa_id'] : 0;
$postulacion_id = isset($_GET['postulacion_id']) ? (int)$_GET['postulacion_id'] : 0;

// Crear conversación si viene desde empresa a alumno
if ($tipo_usuario === 'empresa' && $perfil_id > 0 && $postulacion_id > 0) {
    $query = "SELECT id FROM conversaciones WHERE empresa_id = ? AND perfil_id = ? AND postulacion_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("iii", $id_entidad, $perfil_id, $postulacion_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $conversacion_id = $result->fetch_assoc()['id'];
        $stmt->close();
    } else {
        $stmt->close();
        $query = "INSERT INTO conversaciones (empresa_id, perfil_id, postulacion_id) VALUES (?, ?, ?)";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("iii", $id_entidad, $perfil_id, $postulacion_id);
        $stmt->execute();
        $conversacion_id = $conexion->insert_id;
        $stmt->close();

        // Notificación al alumno
        $query_vacante = "SELECT v.titulo, e.nombre_empresa FROM postulaciones p 
                           INNER JOIN vacantes v ON p.vacante_id = v.id 
                           INNER JOIN empresas e ON v.empresa_id = e.id 
                           WHERE p.id = ?";
        $stmt_vacante = $conexion->prepare($query_vacante);
        $stmt_vacante->bind_param("i", $postulacion_id);
        $stmt_vacante->execute();
        $result_vacante = $stmt_vacante->get_result();

        if ($result_vacante->num_rows > 0) {
            $info_vacante    = $result_vacante->fetch_assoc();
            $titulo_vacante = $info_vacante['titulo'];
            $nombre_empresa = $info_vacante['nombre_empresa'];

            $query_alumno = "SELECT usuario_id FROM perfil_infob WHERE id = ?";
            $stmt_alumno = $conexion->prepare($query_alumno);
            $stmt_alumno->bind_param("i", $perfil_id);
            $stmt_alumno->execute();
            $result_alumno = $stmt_alumno->get_result();

            if ($result_alumno->num_rows > 0) {
                $usuario_alumno_id = $result_alumno->fetch_assoc()['usuario_id'];

                $tipo    = 'nuevo_chat';
                $titulo  = 'Nueva conversación';
                $mensaje = "$nombre_empresa ha iniciado una conversación contigo para el puesto: $titulo_vacante";
                $enlace  = "chat.php?conversacion_id=$conversacion_id";
                $datos_adicionales = json_encode([
                    'conversacion_id' => $conversacion_id,
                    'empresa_nombre'  => $nombre_empresa,
                    'vacante_titulo'  => $titulo_vacante
                ]);

                $query_notif = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, datos_adicionales) 
                                VALUES (?, ?, ?, ?, ?, ?)";
                $stmt_notif = $conexion->prepare($query_notif);
                $stmt_notif->bind_param("isssss", $usuario_alumno_id, $tipo, $titulo, $mensaje, $enlace, $datos_adicionales);
                $stmt_notif->execute();
                $stmt_notif->close();
            }
            $stmt_alumno->close();
        }
        $stmt_vacante->close();
    }
}

// Listado de conversaciones (incluye estado de postulación)
if ($tipo_usuario === 'empresa') {
    $query = "SELECT c.id, c.perfil_id, c.ultimo_mensaje, c.archivado, c.favorito,
                      p.nombre, p.apellido, v.titulo, v.id as vacante_id, po.estado,
                      (SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id = c.id AND m.leido = 0 AND m.remitente_tipo = 'alumno') as no_leidos 
              FROM conversaciones c 
              INNER JOIN perfil_infob p ON c.perfil_id = p.id 
              INNER JOIN postulaciones po ON c.postulacion_id = po.id 
              INNER JOIN vacantes v ON po.vacante_id = v.id 
              WHERE c.empresa_id = ? AND c.eliminado = 0
              ORDER BY c.favorito DESC, c.ultimo_mensaje DESC";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $id_entidad);
} else {
    $query = "SELECT c.id, c.empresa_id, c.ultimo_mensaje, c.archivado, c.favorito,
                      e.nombre_empresa, v.titulo, v.id as vacante_id, po.estado,
                      (SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id = c.id AND m.leido = 0 AND m.remitente_tipo = 'empresa') as no_leidos 
              FROM conversaciones c 
              INNER JOIN empresas e ON c.empresa_id = e.id 
              INNER JOIN postulaciones po ON c.postulacion_id = po.id 
              INNER JOIN vacantes v ON po.vacante_id = v.id 
              WHERE c.perfil_id = ? AND c.eliminado = 0
              ORDER BY c.favorito DESC, c.ultimo_mensaje DESC";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $id_entidad);
}
$stmt->execute();
$conversaciones = $stmt->get_result();
$stmt->close();

// Conversación activa + mensajes
$mensajes = [];
$conversacion_activa = null;

if ($conversacion_id > 0) {
    if ($tipo_usuario === 'empresa') {
        $query = "SELECT c.*, p.nombre, p.apellido, v.titulo, v.id as vacante_id, e.nombre_empresa, po.estado 
                  FROM conversaciones c 
                  INNER JOIN perfil_infob p ON c.perfil_id = p.id 
                  INNER JOIN postulaciones po ON c.postulacion_id = po.id 
                  INNER JOIN vacantes v ON po.vacante_id = v.id 
                  INNER JOIN empresas e ON c.empresa_id = e.id 
                  WHERE c.id = ? AND c.empresa_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    } else {
        $query = "SELECT c.*, p.nombre, p.apellido, v.titulo, v.id as vacante_id, e.nombre_empresa, po.estado 
                  FROM conversaciones c 
                  INNER JOIN perfil_infob p ON c.perfil_id = p.id 
                  INNER JOIN postulaciones po ON c.postulacion_id = po.id 
                  INNER JOIN vacantes v ON po.vacante_id = v.id 
                  INNER JOIN empresas e ON c.empresa_id = e.id 
                  WHERE c.id = ? AND c.perfil_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $conversacion_id, $id_entidad);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $conversacion_activa = $result->fetch_assoc();

        // Marcar como leído lo del "otro"
        $remitente_tipo = ($tipo_usuario === 'empresa') ? 'alumno' : 'empresa';
        $query = "UPDATE mensajes SET leido = 1 
                  WHERE conversacion_id = ? AND remitente_tipo = ? AND leido = 0";
        $stmt_update = $conexion->prepare($query);
        $stmt_update->bind_param("is", $conversacion_id, $remitente_tipo);
        $stmt_update->execute();
        $stmt_update->close();

        // Traer mensajes
        $query = "SELECT * FROM mensajes WHERE conversacion_id = ? ORDER BY fecha_envio ASC";
        $stmt_mensajes = $conexion->prepare($query);
        $stmt_mensajes->bind_param("i", $conversacion_id);
        $stmt_mensajes->execute();
        $mensajes = $stmt_mensajes->get_result();
        $stmt_mensajes->close();
    }
    $stmt->close();
}

function formatearFecha($fecha) {
    $hoy = date('Y-m-d');
    $f = date('Y-m-d', strtotime($fecha));
    if ($f === $hoy) return 'Hoy ' . date('H:i', strtotime($fecha));
    if (date('Y-m-d', strtotime('-1 day')) === $f) return 'Ayer ' . date('H:i', strtotime($fecha));
    $meses = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
    $mes = (int)date('m', strtotime($fecha)) - 1;
    return date('d', strtotime($fecha)) . ' ' . $meses[$mes] . ' ' . date('H:i', strtotime($fecha));
}

function obtenerEstadoBadge($estado) {
    switch ($estado) {
        case 'leida':      return ['texto' => 'Leído',       'clase' => 'estado-leido'];
        case 'aceptada':   return ['texto' => 'Aceptado',    'clase' => 'estado-aceptado'];
        case 'rechazada':  return ['texto' => 'Rechazado',   'clase' => 'estado-rechazado'];
        case 'entrevista': return ['texto' => 'Entrevista',  'clase' => 'estado-entrevista'];
        case 'pendiente':
        default:           return ['texto' => 'Pendiente',   'clase' => 'estado-pendiente'];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover"/>
  <title>Mensajes - YoPracticando</title>
  <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <style>
/* ======================= VARIABLES ======================= */
:root{
  --primary-color:#2563eb;
  --primary-dark:#1d4ed8;
  --primary-light:#e0e7ff;
  --secondary-color:#764ba2;
  --success-color:#10b981;
  --danger-color:#ef4444;
  --warning-color:#f59e0b;
  --dark-color:#1f2937;
  --light-color:#f0f5ff;
  --border-color:#e0e7ff;
  --text-primary:#000;
  --text-secondary:#6b7280;
  --text-muted:#9ca3af;
  --bg-chat:#f8fafc;
  --shadow-sm:0 5px 15px rgba(0,0,0,.05);
  --shadow-md:0 10px 25px rgba(0,0,0,.08);
  --shadow-lg:0 15px 35px rgba(0,0,0,.1);
  --radius-sm:12px;
  --radius-md:18px;
  --radius-lg:24px;
  --radius-xl:30px;
  --userbar-h:72px;
  --mobile-nav-h:60px;
  --mobile-filter-h:115px;
  --chat-sidebar-w:360px;
  --vh: 100vh;
}

/* ====== FIX DE ALTURAS / SCROLL EN DESKTOP ====== */
*{margin:0;padding:0;box-sizing:border-box;font-family:'Poppins',-apple-system,BlinkMacSystemFont,sans-serif}
body{
  background-color:var(--light-color);
  min-height:100vh; overflow-x:hidden; overflow-y:auto;
}
.contenedor-principal{
  position:relative; 
  /* Mobile-first: Ocupa todo el ancho por defecto */
  left:0; right:0; top:0; 
  width: 100%; 
  
  display:flex; flex-direction:column;
  height: calc(100vh - var(--userbar-h)); /* ocupa viewport real */
  min-height:0; /* permite que 1fr del hijo encoja */
  overflow:hidden; background:var(--light-color); z-index:5; 
  
  /* Transición para 'left' y 'width' (por si la sidebar se expande) */
  transition: left .3s ease-in-out, width .3s ease-in-out;
}

/* Desktop: Deja espacio para la sidebar principal */
@media (min-width: 769px) {
  .contenedor-principal {
    /* AJUSTA ESTE VALOR (80px) al ancho de tu sidebar principal */
    left: 80px; 
    width: calc(100% - 80px);
    right: auto; /* Anula el 'right:0' anterior */
  }
}

@media (min-width: 769px) {
  body.sidebar-open .contenedor-principal {
    /* Ajusta este valor al ancho de tu barra lateral EXPANDIDA */
    left: 280px; 
    width: calc(100% - 280px);
  }
}
.chat-container{
  display:grid; grid-template-columns:var(--chat-sidebar-w) minmax(0,1fr); grid-template-rows:minmax(0,1fr);
  gap:0; background:#fff; margin:12px 16px 16px; border-radius:var(--radius-xl);
  overflow:hidden; box-shadow:var(--shadow-sm); transition:transform .3s,box-shadow .3s;
  flex:1 1 auto; min-height:0; /* <- crítico */
}
.chat-main{
  display:grid !important; grid-template-rows:auto 1fr auto; 
  min-width:0; min-height:0; overflow:hidden; background:var(--bg-chat);
}
.mensajes-container{
  padding:18px 22px; overflow-y:auto !important; overflow-x:hidden;
  display:flex; flex-direction:column; gap:18px; background:var(--bg-chat);
  scrollbar-width:thin; scrollbar-color:var(--primary-light) transparent;
  min-height:0; max-height:none; /* <- clave para scroll */
}
.conversaciones-sidebar{
  width:var(--chat-sidebar-w)!important; min-width:var(--chat-sidebar-w)!important; max-width:var(--chat-sidebar-w)!important;
  background:#fff; border-right:2px solid var(--border-color);
  overflow-y:auto; overflow-x:hidden; scrollbar-width:thin;
  scrollbar-color:var(--primary-light) transparent; display:flex; flex-direction:column; flex-shrink:0; min-height:0;
}

/* ====== (resto de tu CSS original sin cambios estructurales) ====== */
/* ... HEADER ... */
.mobile-nav,.mobile-filter-header{display:none !important;visibility:hidden;pointer-events:none;height:0}
@media (max-width: 768px){ .mobile-nav,.mobile-filter-header{display:flex !important;visibility:visible;pointer-events:auto;height:auto}body.mobile-show-chat .mobile-filter-header{display:none !important} }
.header{
  background:#fff;border-radius:var(--radius-lg);padding:20px 30px;margin:16px 20px 0 20px;box-shadow:var(--shadow-sm);
  position:sticky;top:0;z-index:100;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;
}
.header:hover{transform:translateY(-2px);box-shadow:var(--shadow-md)}
.header h1{color:var(--primary-color);font-weight:600;font-size:1.8rem;position:relative;white-space:nowrap}
.header h1::after{content:'';position:absolute;bottom:-10px;left:0;width:60px;height:3px;background:var(--primary-color);border-radius:2px}
.header-controls{display:flex;align-items:center;gap:15px;flex-wrap:wrap}
.header-search-container{position:relative;display:flex;align-items:center;gap:10px}
.header-search-input{
  width:220px;padding:12px 15px 12px 40px;border:2px solid var(--border-color);
  border-radius:var(--radius-md);font-size:.9rem;outline:none;transition:.3s;background:linear-gradient(135deg,#f8fafc,#fff);color:var(--text-primary)
}
.header-search-input:focus{border-color:var(--primary-color);box-shadow:0 0 0 3px rgba(37,99,235,.1);background:#fff}
.header-search-input::placeholder{color:var(--text-muted)}
.header-search-icon{position:absolute;left:12px;color:var(--text-muted);font-size:.9rem;pointer-events:none}
.header-select{
  padding:12px 40px 12px 15px;border:2px solid var(--border-color);border-radius:var(--radius-md);
  font-size:.9rem;outline:none;transition:.3s;background:linear-gradient(135deg,#f8fafc,#fff);color:var(--text-primary);
  cursor:pointer;min-width:200px;font-weight:500;appearance:none;
  background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236b7280' d='M6 9L1 4h10z'/%3E%3C/svg%3E");
  background-repeat:no-repeat;background-position:right 12px center;background-size:12px
}
.header-select:hover{border-color:var(--primary-color);background:#fff}
.header-select:focus{border-color:var(--primary-color);box-shadow:0 0 0 3px rgba(37,99,235,.1);background:#fff}
.header-filter-dropdown{position:relative}
.header-filter-btn{
  background:var(--primary-color);color:#fff;border:none;padding:12px 18px;border-radius:var(--radius-md);cursor:pointer;
  font-size:.9rem;display:flex;align-items:center;gap:8px;transition:.3s;font-weight:500;box-shadow:0 2px 8px rgba(37,99,235,.2)
}
.header-filter-btn:hover{background:var(--primary-dark);transform:translateY(-1px);box-shadow:0 4px 12px rgba(37,99,235,.3)}
.header-filter-menu{
  position:absolute;top:100%;right:0;left:auto;background:#fff;border-radius:var(--radius-md);box-shadow:var(--shadow-lg);
  padding:10px 0;min-width:200px;z-index:100;display:none;border:1px solid var(--border-color);margin-top:5px
}
.header-filter-menu.show{display:block}
.filter-option{padding:10px 20px;cursor:pointer;transition:.2s;font-size:.9rem;color:var(--text-primary);display:flex;align-items:center;gap:10px}
.filter-option:hover{background:var(--primary-light);color:var(--primary-color)}
.filter-option.active{background:var(--primary-color);color:#fff}
.filter-option i{width:16px;text-align:center}

/* Tarjetas sidebar */
.conversaciones-list{flex:1;overflow-y:auto}
.conversacion-card{
  padding:20px 25px;border-bottom:1px solid rgba(224,231,255,.6);cursor:pointer;transition:.3s;position:relative;overflow:hidden;background:#fff
}
.conversacion-card:hover{background:#f8fafc;transform:translateX(5px);box-shadow:0 4px 12px rgba(37,99,235,.1)}
.conversacion-card.active{
  background:linear-gradient(135deg,rgba(37,99,235,.1),rgba(37,99,235,.05));color:var(--text-primary);
  transform:translateX(8px);box-shadow:0 4px 15px rgba(37,99,235,.15);border-left:4px solid var(--primary-color);
  margin-left:-25px;padding-left:49px
}
.conversacion-card.archivado{opacity:.6;background:#f3f4f6}
.conversacion-card.hidden{display:none}
.conversacion-info{margin-bottom:8px;overflow:hidden}
.conversacion-info h3{font-size:1rem;font-weight:600;margin-bottom:6px;color:inherit;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.conversacion-info p{font-size:.875rem;color:var(--text-secondary);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.4}
.conversacion-card.active .conversacion-info h3{color:var(--primary-color);font-weight:700}
.conversacion-meta{font-size:.75rem;color:var(--text-muted);font-weight:500}

/* Grid interno desktop */
@media (min-width:769px){
  .conversaciones-list .conversacion-card{
    display:grid;grid-template-columns:1fr 140px;grid-template-rows:auto auto auto;
    column-gap:12px;align-items:center;
  }
  .conversaciones-list .conversacion-card .conversacion-info{grid-column:1/2;grid-row:1/4;min-width:0;margin-right:0 !important}
  .conversaciones-list .conversacion-card .conversacion-meta,
  .conversaciones-list .conversacion-card .conversacion-actions,
  .conversaciones-list .conversacion-card .no-leidos{position:static !important;transform:none !important}
  .conversaciones-list .conversacion-card .conversacion-meta{grid-column:2/3;grid-row:1/2;justify-self:end}
  .conversaciones-list .conversacion-card .conversacion-actions{grid-column:2/3;grid-row:2/3;justify-self:end}
  .conversaciones-list .conversacion-card .no-leidos{grid-column:2/3;grid-row:3/4;justify-self:end}
}
@media (min-width:1440px){ .conversaciones-list .conversacion-card{grid-template-columns:1fr 150px} }

/* Panel derecho */
.chat-header{
  padding:8px 16px !important;background:#fff;border-bottom:1px solid var(--border-color) !important;
  display:flex;align-items:center;justify-content:center;flex-direction:column;gap:4px !important;box-shadow:none !important;flex-shrink:0;
}
.chat-info{text-align:center;max-width:100%;overflow:hidden}
.chat-info h2{
  font-size:1.05rem !important;font-weight:600;color:var(--text-primary);
  margin:0 0 2px !important;line-height:1.2 !important;overflow:hidden;text-overflow:ellipsis;white-space:nowrap
}
.chat-info p{
  font-size:.85rem !important;color:var(--text-secondary);
  margin:0 0 4px !important;line-height:1.2 !important;overflow:hidden;text-overflow:ellipsis;white-space:nowrap
}
.estado-badge{padding:.18rem .55rem !important;border-radius:9999px;font-size:.72rem !important;font-weight:500;display:inline-block;margin-top:2px !important}
.estado-leido{background:#dbeafe;color:#1e40af}
.estado-aceptado{background:#dcfce7;color:#166534}
.estado-rechazado{background:#fee2e2;color:#991b1b}
.estado-pendiente{background:#f3f4f6;color:#4b5563}
.estado-entrevista{background:#e0f2fe;color:#0369a1}

/* Mensajes */
.mensaje{max-width:70%;position:relative;animation:messageSlide .4s cubic-bezier(.4,0,.2,1);min-width:0}
@keyframes messageSlide{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
.mensaje-bubble{
  padding:12px 16px;border-radius:var(--radius-lg);word-wrap:break-word;overflow-wrap:break-word;hyphens:auto;
  line-height:1.6;box-shadow:var(--shadow-sm);font-size:.95rem;transition:.2s;max-width:100%
}
.mensaje-bubble:hover{transform:translateY(-1px);box-shadow:var(--shadow-md)}
.mensaje.enviado{align-self:flex-end}
.mensaje.enviado .mensaje-bubble{background:linear-gradient(135deg,var(--primary-color),var(--primary-dark));color:#fff;border-bottom-right-radius:var(--radius-sm)}
.mensaje.recibido{align-self:flex-start}
.mensaje.recibido .mensaje-bubble{background:#fff;color:var(--text-primary);border-bottom-left-radius:var(--radius-sm);border:2px solid var(--border-color)}
.mensaje-hora{font-size:.75rem;margin-top:6px;opacity:.8;font-weight:500}
.mensaje.enviado .mensaje-hora{text-align:right;color:rgba(255,255,255,.9)}
.mensaje.recibido .mensaje-hora{text-align:left;color:var(--text-muted)}

.typing-indicator{align-self:flex-start;padding:15px 20px;background:#fff;border-radius:var(--radius-lg);border-bottom-left-radius:var(--radius-sm);display:none;align-items:center;gap:6px;box-shadow:var(--shadow-sm);border:2px solid var(--border-color)}
.typing-dots{display:flex;gap:4px}
.typing-dots span{width:8px;height:8px;background:var(--primary-color);border-radius:50%;animation:typing 1.4s infinite ease-in-out}
.typing-dots span:nth-child(1){animation-delay:0s}
.typing-dots span:nth-child(2){animation-delay:.2s}
.typing-dots span:nth-child(3){animation-delay:.4s}
@keyframes typing{0%,60%,100%{transform:scale(.8);opacity:.5}30%{transform:scale(1);opacity:1}}

/* Composer */
.form-enviar{
  padding:14px 18px;background:#fff;border-top:1px solid var(--border-color);
  display:flex;gap:15px;align-items:center;box-shadow:0 -2px 8px rgba(0,0,0,.03);flex-shrink:0
}
.input-container{flex:1;position:relative;min-width:0}
.textarea-mensaje{
  width:100%;padding:15px 20px;border:2px solid var(--border-color);border-radius:var(--radius-md);resize:none;outline:none;
  font-size:.95rem;font-family:'Poppins',sans-serif;transition:.3s;min-height:50px;max-height:120px;background:#f8fafc;line-height:1.5;color:var(--text-primary)
}
.textarea-mensaje:focus{border-color:var(--primary-color);box-shadow:0 0 0 4px rgba(37,99,235,.15);background:#fff}
.textarea-mensaje::placeholder{color:var(--text-muted)}
.btn-enviar{
  width:50px;height:50px;border:none;background:linear-gradient(135deg,var(--primary-color),var(--primary-dark));
  color:#fff;border-radius:var(--radius-md);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:.3s;font-size:1.1rem;box-shadow:var(--shadow-sm);flex-shrink:0
}
.btn-enviar:hover:not(:disabled){background:linear-gradient(135deg,var(--primary-dark),#1e40af);transform:translateY(-2px);box-shadow:var(--shadow-md)}
.btn-enviar:disabled{opacity:.5;cursor:not-allowed;transform:none}

.sin-mensajes,.sin-conversaciones,.sin-chat-seleccionado,.sin-resultados{
  display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;color:var(--text-secondary);padding:50px 30px;flex:1
}
.sin-mensajes i,.sin-conversaciones i,.sin-chat-seleccionado i,.sin-resultados i{font-size:4.5rem;margin-bottom:20px;color:var(--primary-color);opacity:.4}
.sin-mensajes h3,.sin-conversaciones h3,.sin-chat-seleccionado h3,.sin-resultados h3{font-size:1.4rem;font-weight:600;color:var(--text-primary);margin-bottom:8px}
.sin-mensajes p,.sin-conversaciones p,.sin-chat-seleccionado p,.sin-resultados p{font-size:.95rem;color:var(--text-secondary)}

/* Esta nueva regla oculta el div por defecto para evitar el parpadeo al cargar */
#sinResultados {
  display: none;
}

/* Chips y favoritos */
.no-leidos{
  background:var(--primary-color);color:#fff;font-size:.75rem;font-weight:600;min-width:24px;height:24px;border-radius:12px;
  display:flex;align-items:center;justify-content:center;padding:0 8px;box-shadow:var(--shadow-sm);animation:pulse 2s infinite
}
@keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}
.conversacion-actions{display:flex;gap:6px;align-items:center}
.action-btn{
  width:32px;height:32px;border:none;border-radius:50%;background:rgba(255,255,255,.9);
  color:var(--text-secondary);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:.2s;font-size:.8rem;
  box-shadow:var(--shadow-sm);border:1px solid rgba(224,231,255,.5)
}
.action-btn:hover{background:#fff;color:var(--primary-color);transform:scale(1.1);box-shadow:var(--shadow-md)}
.action-btn.favorito.active{color:#fbbf24;background:#fef3c7}
.action-btn.archivar.active{color:var(--warning-color);background:#fef3c7}
.conversaciones-list .conversacion-card{ padding-left:56px; }
.fav-pin{ position:absolute;left:16px;top:50%;transform:translateY(-50%);width:22px;height:22px;border-radius:50%;background:#fde68a;border:2px solid #f59e0b;box-shadow:0 0 0 2px #fff, 0 2px 8px rgba(0,0,0,.06);display:none }
.conversacion-card.favorito .fav-pin{ display:block; }
.fav-pin::before{ content:"\f005";font-family:"Font Awesome 6 Free";font-weight:900;font-size:12px;color:#b45309;line-height:18px;width:100%;display:block;text-align:center; }
.conversacion-card.active{ margin-left:-25px; padding-left:80px; border-left:4px solid var(--primary-color); }

/* Breakpoints */
@media (max-width:1280px){ :root{ --chat-sidebar-w:330px } }
@media (max-width:1024px){ :root{ --chat-sidebar-w:300px } }

/* ===== MOVIL (MODIFICADO PARA FIX) ===== */
@media (max-width:768px){
  .header{display:none}.header-controls{display:none}
  
  /* FIX 2: Forzar limpieza de estilos en móvil con !important */
  .contenedor-principal {
      left: 0 !important;
      width: 100% !important;
      margin: 0 !important;
      padding: 0 !important;
      border: none !important;
      transform: none !important;
  }
  
  .mobile-nav{
    position:sticky;top:var(--userbar-h);
    display:flex;align-items:center;justify-content:center;padding:12px 16px;background:#f5f7ff;z-index:60;border-bottom:1px solid var(--border-color);
  }
  .mobile-back-btn{order:3;width:40px;height:40px;display:none;align-items:center;justify-content:center;margin-left:auto;position:relative;z-index:10}
  body.mobile-show-chat .mobile-back-btn{display:flex}
  
  /* FIX 3: Chat container ocupa 100% */
  .chat-container{
      display:flex !important;
      margin:0 !important;
      border-radius:0 !important;
      transform:none;
      flex-direction:row;
      width: 100% !important;
      min-height:calc(100vh - var(--userbar-h));
      min-height:calc(100dvh - var(--userbar-h)); /* Mejor soporte móvil */
  }
  
  .conversaciones-sidebar{
    width:100%!important;min-width:100%!important;max-width:100%!important;height:calc(100vh - (var(--userbar-h) + var(--mobile-nav-h) + var(--mobile-filter-h)));
    border-right:none;border-bottom:none;display:block;
  }
  .chat-main{
    width:100%;height:auto;display:none;position:relative !important;top:0 !important;left:0 !important;background:#fff;z-index:950;flex-direction:column;min-height:0
  }
  body.mobile-show-chat .conversaciones-sidebar{display:none !important}
  body.mobile-show-chat .chat-main{display:flex;height:calc(100vh - var(--userbar-h));overflow:hidden}
  body.mobile-show-chat .mensajes-container{flex:1;padding:12px;overflow-y:auto;margin-bottom:0;max-height:none;min-height:0}
  
  /* FIX 4: Soporte Safe Area para iPhone en el input */
  body.mobile-show-chat .form-enviar{
      flex-shrink:0;
      padding:12px;
      padding-bottom: calc(12px + env(safe-area-inset-bottom)); /* AREA SEGURA */
      position:relative;bottom:0;left:0;right:0;background:#fff;border-top:2px solid var(--border-color);z-index:10;gap:10px;
  }
  .conversacion-card{padding:15px 20px}
  .conversacion-card:hover{transform:none}
  .action-btn{width:36px;height:36px;font-size:.9rem}
}

/* XS */
@media (max-width:480px){
  .conversacion-card{padding:12px 15px}
  .conversacion-info h3{font-size:.95rem}
  .conversacion-info p{font-size:.8rem}
  .chat-header{padding:8px 12px !important}
  .chat-info h2{font-size:1rem;margin:0}
  .chat-info p{font-size:.78rem;margin-top:2px}
  .mensaje{max-width:85%}
  .mensaje-bubble{padding:12px 16px;font-size:.9rem}
  .conversacion-actions{gap:6px}
  .action-btn{width:28px;height:28px;font-size:.75rem}
  
}

/* Guardarraíles desktop vs móvil */
@media (min-width:769px){
  .mobile-nav,.mobile-filter-header{display:none !important}
  .header{display:flex !important}
  .chat-container{height:auto !important;border-radius:var(--radius-xl) !important}
  body.mobile-show-chat .conversaciones-sidebar{display:flex !important}
  body.mobile-show-chat #chatMain, body.mobile-show-chat .chat-main{display:flex !important;position:static !important;height:auto !important}
}

/* Móvil extra para filtros */
:root{ --mobile-nav-h: 60px; --mobile-filter-h: 96px; }
@media (max-width: 768px){
  .mobile-filter-header{
    background:#fff;padding:15px 20px;border-bottom:1px solid var(--border-color);
    display:flex;flex-direction:column;gap:10px;position:sticky;top:var(--userbar-h);z-index:60;margin-bottom:8px;
  }
  .mobile-nav{ position: sticky; top: 0; height: var(--mobile-nav-h); }
  .mobile-nav::before{ content: attr(data-title); font-weight:600; font-size:1.05rem; color:var(--text-primary); line-height: var(--mobile-nav-h); }
}

/* ===== Estilos faltantes para filtros en móvil ===== */
.mobile-search-container{
  position:relative; display:flex; align-items:center; gap:10px;
}
.mobile-search-input{
  width:100%; padding:12px 15px 12px 40px;
  border:2px solid var(--border-color); border-radius:var(--radius-md);
  background:linear-gradient(135deg,#f8fafc,#fff); outline:none; font-size:.95rem;
}
.mobile-search-input:focus{ border-color:var(--primary-color); box-shadow:0 0 0 3px rgba(37,99,235,.1); background:#fff; }
.mobile-search-icon{ position:absolute; left:12px; color:var(--text-muted); font-size:.95rem; }

.mobile-filters-row{ display:flex; align-items:center; gap:10px; }
.mobile-select{
  flex:1 1 auto; min-width:0;
  padding:12px 40px 12px 12px; border:2px solid var(--border-color);
  border-radius:var(--radius-md); background:linear-gradient(135deg,#f8fafc,#fff);
  font-size:.9rem; font-weight:500; outline:none; appearance:none;
  background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236b7280' d='M6 9L1 4h10z'/%3E%3C/svg%3E");
  background-repeat:no-repeat; background-position:right 12px center; background-size:12px;
}

.mobile-filter-dropdown{ position:relative; }
.mobile-filter-btn{
  width:44px; height:44px; border:none; border-radius:12px; cursor:pointer;
  background:var(--primary-color); color:#fff; display:flex; align-items:center; justify-content:center;
  box-shadow:0 2px 8px rgba(37,99,235,.25); transition:.2s;
}
.mobile-filter-btn:hover{ background:var(--primary-dark); transform:translateY(-1px); }

/* El menú DEBE estar oculto inicialmente */
.mobile-filter-menu{
  position:absolute; 
  top:52px; 
  right:auto; 
  left:auto;
  display:none; min-width:220px; padding:8px 0;
  background:#fff; border:1px solid var(--border-color); border-radius:12px;
  box-shadow:var(--shadow-lg); z-index:1000;
}
.mobile-filter-menu.show{ display:block; }

  </style>
</head>
<body>

<?php include './userbar.php'; ?>
<?php include './sidebar.php'; ?>

<div class="mobile-nav" id="mobileNav" data-title="Mensajes">
  <button class="mobile-back-btn" id="mobileBackBtn" onclick="showConversaciones()">
    <i class="fas fa-arrow-left"></i>
  </button>
</div>

<div class="mobile-filter-header">
  <div class="mobile-search-container">
      <input type="text" class="mobile-search-input" id="mobileSearchInput" placeholder="Buscar conversaciones...">
      <i class="fas fa-search mobile-search-icon"></i>
  </div>
  <div class="mobile-filters-row">
      <?php if ($tipo_usuario === 'empresa' && count($vacantes_list) > 0): ?>
      <select class="mobile-select" id="mobileVacanteSelect">
          <option value="">Todas las vacantes</option>
          <?php foreach ($vacantes_list as $vac): ?>
              <option value="<?php echo $vac['id']; ?>"><?php echo htmlspecialchars($vac['titulo']); ?></option>
          <?php endforeach; ?>
      </select>
      <?php endif; ?>
      <div class="mobile-filter-dropdown">
          <button class="mobile-filter-btn" id="mobileFilterBtn">
              <i class="fas fa-filter"></i>
          </button>
          <div class="mobile-filter-menu" id="mobileFilterMenu">
              <div class="filter-option" data-filter="todos"><i class="fas fa-comments"></i> Todas las conversaciones</div>
              <div class="filter-option" data-filter="favoritos"><i class="fas fa-star"></i> Favoritos</div>
              <div class="filter-option" data-filter="archivados"><i class="fas fa-archive"></i> Archivados</div>
              <div class="filter-option" data-filter="no_leidos"><i class="fas fa-circle"></i> No leídos</div>
          </div>
      </div>
  </div>
</div>

<div class="contenedor-principal">
  <div class="header">
    <h1><i class="fas fa-comments"></i> Mensajes</h1>
    <div class="header-controls">
      <div class="header-search-container">
        <input type="text" class="header-search-input" id="headerSearchInput" placeholder="Buscar conversaciones...">
        <i class="fas fa-search header-search-icon"></i>
      </div>
      <?php if ($tipo_usuario === 'empresa' && count($vacantes_list) > 0): ?>
      <select class="header-select" id="headerVacanteSelect">
        <option value="">Todas las vacantes</option>
        <?php foreach ($vacantes_list as $vac): ?>
          <option value="<?php echo $vac['id']; ?>"><?php echo htmlspecialchars($vac['titulo']); ?></option>
        <?php endforeach; ?>
      </select>
      <?php endif; ?>
      <div class="header-filter-dropdown">
        <button class="header-filter-btn" id="headerFilterBtn">
          <i class="fas fa-filter"></i><span>Filtros</span><i class="fas fa-chevron-down"></i>
        </button>
        <div class="header-filter-menu" id="headerFilterMenu">
          <div class="filter-option active" data-filter="todos"><i class="fas fa-comments"></i> Todas las conversaciones</div>
          <div class="filter-option" data-filter="favoritos"><i class="fas fa-star"></i> Favoritos</div>
          <div class="filter-option" data-filter="archivados"><i class="fas fa-archive"></i> Archivados</div>
          <div class="filter-option" data-filter="no_leidos"><i class="fas fa-circle"></i> No leídos</div>
        </div>
      </div>
    </div>
  </div>

  <div class="chat-container">
    <div class="conversaciones-sidebar" id="conversacionesSidebar">
      <div class="conversaciones-list">
        <?php if ($conversaciones->num_rows === 0): ?>
          <div class="sin-conversaciones">
            <i class="far fa-comments"></i>
            <h3>No hay conversaciones</h3>
            <p>Aún no tienes conversaciones activas</p>
          </div>
        <?php else: ?>
          <?php while ($conv = $conversaciones->fetch_assoc()):
            $estadoBadge = obtenerEstadoBadge($conv['estado']); ?>
          <div class="conversacion-card <?php echo ($conversacion_id == $conv['id']) ? 'active' : ''; ?> <?php echo $conv['archivado'] ? 'archivado' : ''; ?> <?php echo $conv['favorito'] ? 'favorito' : ''; ?>" 
             onclick="selectConversacion(<?php echo $conv['id']; ?>)"
             data-nombre="<?php 
                 if ($tipo_usuario === 'empresa') {
                     echo htmlspecialchars(strtolower($conv['nombre'] . ' ' . $conv['apellido']));
                 } else {
                     echo htmlspecialchars(strtolower($conv['nombre_empresa']));
                 }
              ?>"
             data-titulo="<?php echo htmlspecialchars(strtolower($conv['titulo'])); ?>"
             data-vacante-id="<?php echo $conv['vacante_id']; ?>"
             data-favorito="<?php echo $conv['favorito'] ? '1' : '0'; ?>"
             data-archivado="<?php echo $conv['archivado'] ? '1' : '0'; ?>"
             data-no-leidos="<?php echo $conv['no_leidos']; ?>">

            <span class="fav-pin" aria-hidden="true"></span>

            <div class="conversacion-info">
              <h3><?php echo ($tipo_usuario === 'empresa')
                      ? htmlspecialchars($conv['nombre'] . ' ' . $conv['apellido'])
                      : htmlspecialchars($conv['nombre_empresa']); ?>
              </h3>
              <p><?php echo htmlspecialchars($conv['titulo']); ?></p>
              <span class="estado-badge <?php echo $estadoBadge['clase']; ?>">
                <?php echo $estadoBadge['texto']; ?>
              </span>
            </div>

            <div class="conversacion-meta"><?php echo formatearFecha($conv['ultimo_mensaje']); ?></div>
            <div class="conversacion-actions">
              <button class="action-btn favorito <?php echo $conv['favorito'] ? 'active' : ''; ?>" 
                      onclick="event.stopPropagation(); toggleFavorito(<?php echo $conv['id']; ?>)" 
                      aria-pressed="<?php echo $conv['favorito'] ? 'true' : 'false'; ?>"
                      aria-label="<?php echo $conv['favorito'] ? 'Quitar de favoritos' : 'Agregar a favoritos'; ?>"
                      title="<?php echo $conv['favorito'] ? 'Quitar de favoritos' : 'Agregar a favoritos'; ?>">
                <i class="fas fa-star"></i>
              </button>
              <button class="action-btn archivar <?php echo $conv['archivado'] ? 'active' : ''; ?>" 
                      onclick="event.stopPropagation(); toggleArchivar(<?php echo $conv['id']; ?>)" 
                      aria-pressed="<?php echo $conv['archivado'] ? 'true' : 'false'; ?>"
                      aria-label="<?php echo $conv['archivado'] ? 'Desarchivar' : 'Archivar'; ?>"
                      title="<?php echo $conv['archivado'] ? 'Desarchivar' : 'Archivar'; ?>">
                <i class="fas fa-archive"></i>
              </button>
              <button class="action-btn eliminar" 
                      onclick="event.stopPropagation(); eliminarConversacion(<?php echo $conv['id']; ?>)" 
                      aria-label="Eliminar conversación"
                      title="Eliminar conversación">
                <i class="fas fa-trash"></i>
              </button>
            </div>

            <?php if ($conv['no_leidos'] > 0): ?>
              <div class="no-leidos"><?php echo $conv['no_leidos']; ?></div>
            <?php endif; ?>
          </div>
          <?php endwhile; ?>
          <div class="sin-resultados" id="sinResultados">
            <i class="fas fa-search"></i>
            <h3>Sin resultados</h3>
            <p>No se encontraron conversaciones que coincidan con tu búsqueda</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($conversacion_activa): 
      $estadoBadge = obtenerEstadoBadge($conversacion_activa['estado']); ?>
      <div class="chat-main" id="chatMain">
        <div class="chat-header">
          <div class="chat-info">
            <h2>
              <?php echo ($tipo_usuario === 'empresa')
                ? htmlspecialchars($conversacion_activa['nombre'] . ' ' . $conversacion_activa['apellido'])
                : htmlspecialchars($conversacion_activa['nombre_empresa']); ?>
            </h2>
            <p><?php echo htmlspecialchars($conversacion_activa['titulo']); ?></p>
            <span class="estado-badge <?php echo $estadoBadge['clase']; ?>">
              <?php echo $estadoBadge['texto']; ?>
            </span>
          </div>
        </div>

        <div class="mensajes-container" id="mensajesContainer">
          <?php if ($mensajes && $mensajes->num_rows > 0): ?>
            <?php while ($mensaje = $mensajes->fetch_assoc()):
              $is_sender = ($tipo_usuario === 'empresa' && $mensaje['remitente_tipo'] === 'empresa')
                           || ($tipo_usuario === 'alumno' && $mensaje['remitente_tipo'] === 'alumno'); ?>
              <div class="mensaje <?php echo $is_sender ? 'enviado' : 'recibido'; ?>" data-mensaje-id="<?php echo $mensaje['id']; ?>">
                <div class="mensaje-bubble"><?php echo nl2br(htmlspecialchars($mensaje['mensaje'])); ?></div>
                <div class="mensaje-hora"><?php echo formatearFecha($mensaje['fecha_envio']); ?></div>
              </div>
            <?php endwhile; ?>
          <?php else: ?>
            <div class="sin-mensajes">
              <i class="far fa-paper-plane"></i>
              <h3>¡Inicia la conversación!</h3>
              <p>No hay mensajes aún. Envía el primer mensaje para comenzar.</p>
            </div>
          <?php endif; ?>
          <div class="typing-indicator" id="typingIndicator">
            <div class="typing-dots"><span></span><span></span><span></span></div>
            <span style="margin-left: 8px; font-size: 0.875rem; color: var(--text-muted);">escribiendo...</span>
          </div>
        </div>

        <form class="form-enviar" id="formEnviar">
          <input type="hidden" name="conversacion_id" value="<?php echo $conversacion_id; ?>">
          <div class="input-container">
            <textarea class="textarea-mensaje" name="mensaje" placeholder="Escribe tu mensaje..." required id="mensajeInput"></textarea>
          </div>
          <button type="submit" class="btn-enviar" id="btnEnviar"><i class="fas fa-paper-plane"></i></button>
        </form>
      </div>
    <?php else: ?>
      <div class="sin-chat-seleccionado">
        <i class="far fa-comments"></i>
        <h3>Selecciona una conversación</h3>
        <p>Elige una conversación de la lista para comenzar a chatear</p>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="modal-overlay" id="modalEliminar" style="display:none">
  <div class="modal-content" style="background:#fff;border-radius:16px;max-width:420px;padding:22px;box-shadow:var(--shadow-lg);border:1px solid var(--border-color)">
    <h3 style="margin-bottom:8px">Eliminar conversación</h3>
    <p style="color:var(--text-secondary);margin-bottom:16px">¿Estás seguro de que quieres eliminar esta conversación? Esta acción no se puede deshacer.</p>
    <div class="modal-buttons" style="display:flex;gap:10px;justify-content:flex-end">
      <button class="modal-btn secondary" onclick="cerrarModal()" style="padding:10px 14px;border-radius:10px;border:1px solid var(--border-color);background:#fff;cursor:pointer">Cancelar</button>
      <button class="modal-btn primary" onclick="confirmarEliminar()" style="padding:10px 14px;border-radius:10px;border:none;background:var(--danger-color);color:#fff;cursor:pointer">Eliminar</button>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
/* ========= Helpers globales necesarios por los onclick inline ========= */
window.selectConversacion = function(conversacionId) {
  if (!conversacionId) return;
  try {
    const url = new URL(window.location.href);
    url.searchParams.set('conversacion_id', conversacionId);
    window.location.href = url.pathname + '?' + url.searchParams.toString();
  } catch (e) {
    window.location.href = 'chat.php?conversacion_id=' + encodeURIComponent(conversacionId);
  }
};
window.showConversaciones = function() {
  document.body.classList.remove('mobile-show-chat');
  const nav = document.getElementById('mobileNav');
  if (nav) nav.setAttribute('data-title','Mensajes');
};
window.showChat = function() {
  document.body.classList.add('mobile-show-chat');
  const nav = document.getElementById('mobileNav');
  if (nav) nav.setAttribute('data-title','Mensajes');
};

(function($){
  const conversacionId       = <?php echo $conversacion_id ? $conversacion_id : 0; ?>;
  const conversacionActiva = <?php echo $conversacion_activa ? 'true' : 'false'; ?>;

  const $container = $('#mensajesContainer');
  const $form = $('#formEnviar');
  const $input = $('#mensajeInput');
  const $btnEnviar = $('#btnEnviar');

  let mensajesIdsEnviados = new Set();
  let lastMessageId = 0;

  // Polling adaptativo
  let inFlight = false;
  let pollTimer = null;
  let stopped = false;
  const baseDelay = 1500, idleDelay = 5000, maxDelay = 12000, minDelay = 800;
  let currentDelay = baseDelay;
  let pendingImmediate = false;
  let sending = false;

  // Filtros/búsquedas
  let filtroActual = 'todos', busquedaActual = '', vacanteActual = '';

  // Locks para evitar doble click por conversación
  const _opsLock = new Map();

  function getFlag($el, attr){ return String($el.attr(attr) || '0') === '1'; }
  function setFlag($el, attr, val){ $el.attr(attr, val ? '1' : '0'); }
  function getInt($el, attr){ const v = parseInt($el.attr(attr)||'0',10); return isNaN(v)?0:v; }

  function syncNoLeidosUI($card){
    const n = getInt($card, 'data-no-leidos');
    let $b = $card.find('.no-leidos');
    if (n > 0){
      if (!$b.length){ $b = $('<div class="no-leidos"></div>').appendTo($card); }
      $b.text(n);
    } else {
      $b.remove();
    }
  }

  function respOk(payload) {
    try {
      if (typeof payload === 'string') {
        const t = payload.trim();
        if (!t) return false;
        if (t === '1' || t === 'ok' || t === 'OK' || t.toLowerCase() === 'true') return true;
        if (t[0] === '{' || t[0] === '[') payload = JSON.parse(t);
        else return false;
      }
    } catch (_) { return false; }

    if (!payload || typeof payload !== 'object') return false;

    const s = payload.success;
    const ok = payload.ok;
    const status = (payload.status || '').toString().toLowerCase();
    const deleted = payload.deleted;

    return (
      s === true || s === 1 || s === '1' || s === 'true' ||
      ok === true || ok === 1 || ok === '1' || ok === 'true' ||
      status === 'ok' || status === 'success' ||
      deleted === true || deleted === 1 || deleted === '1'
    );
  }

  // === SIEMPRE IR ABAJO ===
  function scrollToBottom(animate = true, force = true) {
    const c = $container[0];
    if (!c) return;
    if (animate) { $container.stop(true).animate({ scrollTop: c.scrollHeight }, 250); }
    else { c.scrollTop = c.scrollHeight; }
  }

  function hydrateFromDOM() {
    $('.mensaje[data-mensaje-id]').each(function(){
      const id = parseInt(this.getAttribute('data-mensaje-id'), 10);
      if (!isNaN(id)) { mensajesIdsEnviados.add(id); if (id > lastMessageId) lastMessageId = id; }
    });
  }

  function btnBusy($btn, busy) {
    if (!$btn || !$btn.length) return;
    if (busy) {
      $btn.attr('aria-busy','true').prop('disabled', true)
          .data('prev-html', $btn.html())
          .html('<i class="fas fa-spinner fa-spin"></i>');
    } else {
      $btn.attr('aria-busy','false').prop('disabled', false)
          .html($btn.data('prev-html') || '<i class="fas fa-check"></i>');
    }
  }
  function toast(m, tipo='info'){
    const $n = $(`<div class="notificacion" style="position:fixed;top:80px;right:20px;padding:12px 20px;border-radius:12px;color:#fff;font-weight:500;z-index:1001;max-width:320px;opacity:0;transform:translateX(100%);transition:all .3s cubic-bezier(.4,0,.2,1);">${m}</div>`);
    const bg = (tipo==='error')?'#dc2626':(tipo==='success')?'#16a34a':'#2563eb';
    $n.css('background',bg); $('body').append($n);
    setTimeout(()=> $n.css({opacity:1, transform:'translateX(0)'}),10);
    setTimeout(()=>{ $n.css({opacity:0, transform:'translateX(100%)'}); setTimeout(()=> $n.remove(),300); },3500);
  }

  function indexCardsById(){
    $('.conversacion-card').each(function(){
      const $card = $(this);
      if ($card.attr('data-cid')) return;
      const onclick = $card.attr('onclick') || '';
      const m = onclick.match(/selectConversacion\((\d+)\)/);
      if (m) $card.attr('data-cid', m[1]);
    });
  }
  function cardById(id){ return $(`.conversacion-card[data-cid="${id}"]`); }

  window.aplicarFiltros = function(){
    let visible = 0;
    $('.conversacion-card').each(function(){
      const $card = $(this);

      const nombre  = String(($card.attr('data-nombre')||'')).toLowerCase();
      const titulo  = String(($card.attr('data-titulo')||'')).toLowerCase();
      const vacId   = String($card.attr('data-vacante-id')||'');
      const favorito= getFlag($card, 'data-favorito');
      const archivado = getFlag($card, 'data-archivado');
      const noLeidos  = getInt($card, 'data-no-leidos');

      const coincideBusqueda = !busquedaActual || nombre.includes(busquedaActual) || titulo.includes(busquedaActual);
      const coincideVacante  = !vacanteActual || vacId === String(vacanteActual);

      let coincideFiltro = true;
      if (filtroActual==='favoritos')  coincideFiltro = favorito && !archivado;
      if (filtroActual==='archivados') coincideFiltro = archivado;
      if (filtroActual==='no_leidos')  coincideFiltro = (noLeidos > 0) && !archivado;

      if (coincideBusqueda && coincideVacante && coincideFiltro) { $card.removeClass('hidden'); visible++; }
      else { $card.addClass('hidden'); }
    });
    $('#sinResultados').toggle(visible===0 && (busquedaActual || filtroActual!=='todos' || vacanteActual));
  };

  function wireFiltros(){
    $('#headerSearchInput, #mobileSearchInput').on('input', function(){
      busquedaActual = String($(this).val()||'').toLowerCase();
      if (this.id==='headerSearchInput') $('#mobileSearchInput').val($(this).val());
      else $('#headerSearchInput').val($(this).val());
      window.aplicarFiltros();
    });
    $('#headerVacanteSelect, #mobileVacanteSelect').on('change', function(){
      vacanteActual = String($(this).val()||'');
      if (this.id==='headerVacanteSelect') $('#mobileVacanteSelect').val(vacanteActual);
      else $('#headerVacanteSelect').val(vacanteActual);
      window.aplicarFiltros();
    });
    $('#headerFilterBtn').on('click', function(e){ e.stopPropagation(); $('#headerFilterMenu').toggleClass('show'); });
    $('#mobileFilterBtn').on('click', function(e){ e.stopPropagation(); $('#mobileFilterMenu').toggleClass('show'); });
    $(document).on('click', function(){ $('#headerFilterMenu, #mobileFilterMenu').removeClass('show'); });
    $('.filter-option').on('click', function(){
      filtroActual = $(this).data('filter') || 'todos';
      $('.filter-option').removeClass('active');
      $(`[data-filter="${filtroActual}"]`).addClass('active');
      $('#headerFilterMenu, #mobileFilterMenu').removeClass('show');
      window.aplicarFiltros();
    });
  }

  function placeCard($card){
    const isArch = getFlag($card, 'data-archivado');
    const isFav  = getFlag($card, 'data-favorito');
    const $list  = $('.conversaciones-list');

    if (isArch) { $card.appendTo($list); return; }

    if (isFav) {
      const $target = $('.conversacion-card').filter(function(){
        const fav = getFlag($(this), 'data-favorito');
        const arch= getFlag($(this), 'data-archivado');
        return !fav && !arch;
      }).first();
      if ($target.length) $card.insertBefore($target);
      else {
        const $firstArch = $('.conversacion-card').filter(function(){ return getFlag($(this), 'data-archivado'); }).first();
        if ($firstArch.length) $card.insertBefore($firstArch); else $card.appendTo($list);
      }
      return;
    }

    const $lastFav = $('.conversacion-card').filter(function(){ const fav = getFlag($(this), 'data-favorito'); const arch= getFlag($(this), 'data-archivado'); return fav && !arch; }).last();
    const $firstArch = $('.conversacion-card').filter(function(){ return getFlag($(this), 'data-archivado'); }).first();

    if ($lastFav.length) {
      if ($firstArch.length) $card.insertBefore($firstArch);
      else $card.insertAfter($lastFav);
    } else {
      if ($firstArch.length) $card.insertBefore($firstArch);
      else $card.appendTo($list);
    }
  }

  function agregarMensajeAlDOM(mensaje, esPropio) {
    if (!mensaje || typeof mensaje.id === 'undefined') return false;
    const id = parseInt(mensaje.id, 10);
    if (mensajesIdsEnviados.has(id)) return false;
    mensajesIdsEnviados.add(id);
    const safeTexto = String(mensaje.texto || '').replace(/\n/g, '<br>');
    const hora = mensaje.hora || 'Ahora';
    const html = `
      <div class="mensaje ${esPropio ? 'enviado' : 'recibido'} fade-in" data-mensaje-id="${id}">
        <div class="mensaje-bubble">${safeTexto}</div>
        <div class="mensaje-hora">${hora}</div>
      </div>`;
    $('.sin-mensajes').remove();
    $container.append(html);
    scrollToBottom(true, true); // siempre abajo al agregar
    return true;
  }
  function desiredDelay(){ return (document.hidden) ? idleDelay : baseDelay; }
  function scheduleNext(delay){ clearTimeout(pollTimer); pollTimer = setTimeout(tick, delay); }

  function wireEnviar(){
    const ta = $input[0];
    if (ta) {
      ta.addEventListener('input', function(){ this.style.height='50px'; this.style.height=Math.min(this.scrollHeight,120)+'px'; });
      ta.addEventListener('keydown', function(e){ if (e.key==='Enter' && !e.shiftKey){ e.preventDefault(); $form.trigger('submit'); }});
    }
    $form.on('submit', function(e){
      e.preventDefault();
      if (sending) return;
      const msgText = ($input.val()||'').trim();
      if (!msgText) return;
      sending = true; $btnEnviar.prop('disabled',true).html('<i class="fas fa-spinner fa-spin"></i>');
      const tempId = 'temp_'+Date.now();
      $('.sin-mensajes').remove();
      $container.append(`<div class="mensaje enviado mensaje-enviando fade-in" data-temp-id="${tempId}"><div class="mensaje-bubble">${msgText.replace(/\n/g,'<br>')}</div><div class="mensaje-hora">Enviando...</div></div>`);
      scrollToBottom(true, true);
      $input.val('').css('height','50px');
      $.ajax({
        url:'enviar_mensaje.php', type:'POST', data:{conversacion_id:conversacionId, mensaje:msgText}, dataType:'json', timeout:10000
      }).done(function(res){
        const $temp = $(`[data-temp-id="${tempId}"]`);
        if (res && res.success && res.mensaje_id){
          const realId = parseInt(res.mensaje_id,10);
          $temp.removeClass('mensaje-enviando').attr('data-mensaje-id',realId).removeAttr('data-temp-id');
          $temp.find('.mensaje-hora').text('Ahora');
          if (!isNaN(realId)){ mensajesIdsEnviados.add(realId); if (realId>lastMessageId) lastMessageId=realId; }
          scrollToBottom(true, true);
          fetchNow();
        } else {
          $temp.addClass('mensaje-error'); $temp.find('.mensaje-hora').text('Error - Toca para reintentar');
          $temp.css('cursor','pointer').on('click', function(){ $(this).remove(); $input.val(msgText).focus(); });
          toast('Error al enviar el mensaje.','error');
        }
      }).fail(function(){
        const $temp = $(`[data-temp-id="${tempId}"]`);
        $temp.addClass('mensaje-error'); $temp.find('.mensaje-hora').text('Error de conexión - Toca para reintentar');
        $temp.css('cursor','pointer').on('click', function(){ $(this).remove(); $input.val(msgText).focus(); });
        toast('Error de conexión. Intenta de nuevo.','error');
      }).always(function(){
        sending=false; $btnEnviar.prop('disabled',false).html('<i class="fas fa-paper-plane"></i>');
      });
    });
  }

  function tick(){
    if (stopped || inFlight){ scheduleNext(desiredDelay()); return; }
    inFlight = true;
    $.ajax({
      url:'obtener_mensajes_nuevos.php', type:'GET',
      data:{ conversacion_id:conversacionId, ultimo_mensaje:lastMessageId }, dataType:'json', timeout:8000
    }).done(function(res){
      let nuevos=0;
      if (res && res.success && Array.isArray(res.mensajes)){
        res.mensajes.forEach(function(m){
          if (agregarMensajeAlDOM(m, m.is_sender)){
            nuevos++; const mid=parseInt(m.id,10); if (!isNaN(mid) && mid>lastMessageId) lastMessageId=mid;
          }
        });
        if (nuevos>0) scrollToBottom(true, true); // forzado
      }
      currentDelay = (nuevos>0)? Math.max(minDelay, Math.round(desiredDelay()*0.6))
                               : Math.min(maxDelay, Math.round(desiredDelay()*1.2));
    }).fail(function(){
      currentDelay = Math.min(maxDelay, Math.round(desiredDelay()*1.5));
    }).always(function(){
      inFlight=false;
      if (pendingImmediate){ pendingImmediate=true; scheduleNext(50); }
      else { scheduleNext(currentDelay); }
    });
  }
  function start(){ stopped=false; currentDelay=desiredDelay(); scheduleNext(200); }
  function stop(){ stopped=true; clearTimeout(pollTimer); pollTimer=null; }
  function fetchNow(){
    if (stopped) return;
    if (inFlight){ pendingImmediate=true; return; }
    clearTimeout(pollTimer); currentDelay=minDelay; tick();
  }

  function _nextVisibleConversationId(excludeId){
    const $next = $('.conversacion-card:not(.hidden)').filter(function(){
      return String($(this).attr('data-cid')) !== String(excludeId);
    }).first();
    return $next.length ? $next.attr('data-cid') : 0;
  }

  window.toggleFavorito = function(id){
    if (!id) return;
    if (_opsLock.get(id)) return;
    const $card = cardById(id);
    const $btn  = $card.find('.action-btn.favorito');
    if (!$card.length || !$btn.length) return;

    const wasFav = getFlag($card, 'data-favorito');
    const optimistic = !wasFav;

    _opsLock.set(id, true);
    btnBusy($btn, true);

    setFlag($card, 'data-favorito', optimistic);
    $card.toggleClass('favorito', optimistic);
    $btn.toggleClass('active', optimistic)
        .attr('aria-pressed', optimistic ? 'true':'false')
        .attr('title', optimistic ? 'Quitar de favoritos' : 'Agregar a favoritos');

    placeCard($card);
    window.aplicarFiltros();

    $.ajax({
      url:'acciones_conversacion.php', type:'POST', dataType:'json',
      data:{accion:'favorito', conversacion_id:id}, timeout:10000
    }).done(function(r){
      if (!r || !r.success){
        setFlag($card, 'data-favorito', wasFav);
        $card.toggleClass('favorito', wasFav);
        $btn.toggleClass('active', wasFav)
            .attr('aria-pressed', wasFav ? 'true':'false')
            .attr('title', wasFav ? 'Quitar de favoritos' : 'Agregar a favoritos');
        placeCard($card); window.aplicarFiltros();
        toast('No se pudo actualizar favoritos.','error');
        return;
      }
      if (typeof r.favorito !== 'undefined'){
        const finalFav = !!r.favorito;
        setFlag($card, 'data-favorito', finalFav);
        $card.toggleClass('favorito', finalFav);
        $btn.toggleClass('active', finalFav)
            .attr('aria-pressed', finalFav ? 'true':'false')
            .attr('title', finalFav ? 'Quitar de favoritos':'Agregar a favoritos');
        placeCard($card); window.aplicarFiltros();
      }
      toast(optimistic ? 'Agregado a favoritos.' : 'Quitado de favoritos.', 'success');
    }).fail(function(){
      setFlag($card, 'data-favorito', wasFav);
      $card.toggleClass('favorito', wasFav);
      $btn.toggleClass('active', wasFav)
          .attr('aria-pressed', wasFav ? 'true':'false')
          .attr('title', wasFav ? 'Quitar de favoritos' : 'Agregar a favoritos');
      placeCard($card); window.aplicarFiltros();
      toast('Error de conexión al actualizar favoritos.','error');
    }).always(function(){
      btnBusy($btn, false);
      _opsLock.delete(id);
    });
  };

  window.toggleArchivar = function(id){
    if (!id) return;
    if (_opsLock.get(id)) return;

    const $card = cardById(id);
    const $btn  = $card.find('.action-btn.archivar');
    if (!$card.length || !$btn.length) return;

    const url = new URL(window.location.href);
    const viewingId = parseInt(url.searchParams.get('conversacion_id')||'0',10);
    const isViewingThis = viewingId === parseInt(id,10);

    const wasArch    = getFlag($card, 'data-archivado');
    const optimistic = !wasArch;

    _opsLock.set(id, true);
    btnBusy($btn, true);

    setFlag($card, 'data-archivado', optimistic);
    $card.toggleClass('archivado', optimistic);
    $btn.toggleClass('active', optimistic)
        .attr('aria-pressed', optimistic ? 'true':'false')
        .attr('title', optimistic ? 'Desarchivar':'Archivar');

    placeCard($card);
    window.aplicarFiltros();

    $.ajax({
      url:'acciones_conversacion.php',
      type:'POST', dataType:'json',
      data:{ accion:'archivar', conversacion_id:id },
      timeout:10000
    }).done(function(r){
      if (!r || !r.success){
        setFlag($card, 'data-archivado', wasArch);
        $card.toggleClass('archivado', wasArch);
        $btn.toggleClass('active', wasArch)
            .attr('aria-pressed', wasArch ? 'true':'false')
            .attr('title', wasArch ? 'Desarchivar':'Archivar');
        placeCard($card); window.aplicarFiltros();
        toast('No se pudo actualizar el archivo.','error');
        return;
      }
      if (typeof r.archivado !== 'undefined'){
        const finalArch = !!r.archivado;
        setFlag($card, 'data-archivado', finalArch);
        $card.toggleClass('archivado', finalArch);
        $btn.toggleClass('active', finalArch)
            .attr('aria-pressed', finalArch ? 'true':'false')
            .attr('title', finalArch ? 'Desarchivar':'Archivar');
        placeCard($card);
        window.aplicarFiltros();
      }

      if (isViewingThis){
        const nextId = _nextVisibleConversationId(id);
        if (nextId) selectConversacion(nextId);
        else window.location.href = 'chat.php';
      }

      toast(optimistic ? 'Conversación archivada.' : 'Conversación desarchivada.', 'success');
    }).fail(function(){
      setFlag($card, 'data-archivado', wasArch);
      $card.toggleClass('archivado', wasArch);
      $btn.toggleClass('active', wasArch)
          .attr('aria-pressed', wasArch ? 'true':'false')
          .attr('title', wasArch ? 'Desarchivar':'Archivar');
      placeCard($card); window.aplicarFiltros();
      toast('Error de conexión al archivar.','error');
    }).always(function(){
      btnBusy($btn, false);
      _opsLock.delete(id);
    });
  };

  let conversacionIdEliminar = 0;
  window.eliminarConversacion = function(id){
    conversacionIdEliminar=id; $('#modalEliminar').css('display','flex');
  };
  window.cerrarModal = function(){
    $('#modalEliminar').css('display','none'); conversacionIdEliminar=0;
  };
  window.confirmarEliminar = function () {
    if (!conversacionIdEliminar) return;

    const url = new URL(window.location.href);
    const viewingId = parseInt(url.searchParams.get('conversacion_id') || '0', 10);
    const isViewingThis = viewingId === parseInt(conversacionIdEliminar, 10);

    const nextIdCandidate = (function (currentId) {
      const $cur = cardById(currentId);
      if (!$cur.length) return _nextVisibleConversationId(currentId);
      let $sib = $cur.nextAll('.conversacion-card:not(.hidden)').first();
      if ($sib.length) return $sib.attr('data-cid');
      $sib = $cur.prevAll('.conversacion-card:not(.hidden)').first();
      if ($sib.length) return $sib.attr('data-cid');
      return _nextVisibleConversationId(currentId);
    })(conversacionIdEliminar);

    const $card = cardById(conversacionIdEliminar);
    const $modal = $('#modalEliminar');
    const $primary = $modal.find('.modal-btn.primary');

    _opsLock.set(conversacionIdEliminar, true);
    $primary.prop('disabled', true).attr('aria-busy', 'true').html('Eliminando…');

    $.ajax({
      url: 'acciones_conversacion.php',
      type: 'POST',
      dataType: 'text',
      data: { accion: 'eliminar', conversacion_id: conversacionIdEliminar },
      timeout: 12000
    })
    .done(function (raw, textStatus, jqXHR) {
      let ok = false;
      try {
        const maybe = (raw && (raw.trim().startsWith('{') || raw.trim().startsWith('['))) ? JSON.parse(raw) : raw;
        ok = respOk(maybe);
      } catch (_) { ok = false; }
      if (!ok) ok = (jqXHR && jqXHR.status >= 200 && jqXHR.status < 300);

      if (!ok) {
        if (!$card.length) { cerrarModal(); toast('Conversación eliminada.', 'success'); return; }
        toast('No se pudo eliminar la conversación.','error'); return;
      }

      cerrarModal();
      $card.css('pointer-events', 'none')
        .animate({ opacity: 0, height: 0, marginTop: 0, marginBottom: 0, paddingTop: 0, paddingBottom: 0 }, 220, function () {
          $(this).remove();
          window.aplicarFiltros();
          if (isViewingThis) {
            if (nextIdCandidate) selectConversacion(nextIdCandidate);
            else window.location.href = 'chat.php';
          }
        });

      toast('Conversación eliminada.', 'success');
    })
    .fail(function () {
      toast('Error de conexión al eliminar.', 'error');
    })
    .always(function () {
      _opsLock.delete(conversacionIdEliminar);
      $primary.prop('disabled', false).attr('aria-busy', 'false').html('Eliminar');
      conversacionIdEliminar = 0;
    });
  };

  // Al abrir conversación, limpiar no leídos de esa card
  (function zeroNoLeidosAlAbrir(){
    if (!conversacionId) return;
    const $card = cardById(conversacionId);
    if ($card.length){
      $card.attr('data-no-leidos','0');
      syncNoLeidosUI($card);
    }
  })();

  $('#modalEliminar').on('click', function(e){ if (e.target===this) cerrarModal(); });

  (function wireResponsive(){
    const mq = window.matchMedia('(max-width: 768px)');
    function applyState(){
      const isMobile = mq.matches;
      const nav = document.getElementById('mobileNav');
      if (!isMobile){
        document.body.classList.remove('mobile-show-chat');
        const chatMain = document.getElementById('chatMain'); if (chatMain) chatMain.style.removeProperty('display');
        const side    = document.getElementById('conversacionesSidebar'); if (side) side.style.removeProperty('display');
        if (nav) nav.setAttribute('data-title','Mensajes');
        // reajusta y asegura scroll
        setTimeout(()=>scrollToBottom(false, true), 60);
        return;
      }
      const conversacionIdPHP = <?php echo $conversacion_id ? $conversacion_id : 0; ?>;
      const conversacionActivaPHP = <?php echo $conversacion_activa ? 'true' : 'false'; ?>;
      if (isMobile && conversacionActivaPHP && conversacionIdPHP > 0){
        document.body.classList.add('mobile-show-chat');
      }
      if (nav) nav.setAttribute('data-title','Mensajes');
      setTimeout(()=>scrollToBottom(false, true), 60);
    }
    applyState();
    if (typeof mq.addEventListener === 'function') mq.addEventListener('change', applyState);
    else mq.addListener(applyState);
    window.addEventListener('resize', applyState);
  })();

  $(function(){
    indexCardsById();
    wireFiltros();
    hydrateFromDOM();
     
    // === FIX JS: Lógica Responsive Robusta ===
    function handleResponsiveLayout() {
        const isMobile = window.innerWidth <= 768;
        const $contenedor = $('.contenedor-principal');
        
        if (isMobile) {
            // En móvil: Limpiar estilos inline para que el CSS !important tome el control
            $contenedor.removeAttr('style'); 
        } else {
            // En Desktop: Si no hay estilos, poner los por defecto
            if (!$contenedor.attr('style')) {
                $contenedor.css({
                    'left': '80px',
                    'width': 'calc(100% - 80px)'
                });
            }
        }
    }

    $(window).on('resize', handleResponsiveLayout);
    handleResponsiveLayout(); // Ejecutar al inicio

    // Hover Sidebar: Solo actúa si NO es móvil
    $('.sidebar').hover(
        function () {
            if (window.innerWidth > 768) {
                $('.contenedor-principal').css({
                    'left': '250px',
                    'width': 'calc(100% - 250px)'
                });
            }
        },
        function () {
            if (window.innerWidth > 768) {
                $('.contenedor-principal').css({
                    'left': '80px',
                    'width': 'calc(100% - 80px)'
                });
            }
        }
    );
    // === FIN FIX JS ===

    // Normaliza tooltips/aria y ordena
    $('.conversacion-card').each(function(){
      const $c = $(this);
      const isFav  = getFlag($c, 'data-favorito');
      const isArch = getFlag($c, 'data-archivado');
      $c.find('.action-btn.favorito')
        .attr('title', isFav ? 'Quitar de favoritos' : 'Agregar a favoritos')
        .attr('aria-pressed', isFav ? 'true' : 'false')
        .toggleClass('active', isFav);
      $c.find('.action-btn.archivar')
        .attr('title', isArch ? 'Desarchivar' : 'Archivar')
        .attr('aria-pressed', isArch ? 'true' : 'false')
        .toggleClass('active', isArch);
      syncNoLeidosUI($c);
      placeCard($c);
    });
    window.aplicarFiltros();

    // Scroll al final asegurado en carga
    setTimeout(()=> scrollToBottom(false, true), 80);

    // Reajuste por viewport/fuentes
    ['load','resize'].forEach(evt => window.addEventListener(evt, () => scrollToBottom(false, true)));
    if (document.fonts && document.fonts.addEventListener) {
      document.fonts.addEventListener('loadingdone', () => scrollToBottom(false, true));
    }

    if (conversacionActiva && conversacionId > 0){
      wireEnviar();
      start();
      document.addEventListener('visibilitychange', function(){ if (document.hidden){ stop(); } else { start(); fetchNow(); }});
      window.addEventListener('offline', function(){ stop(); });
      window.addEventListener('online', function(){ start(); fetchNow(); });
      window.addEventListener('beforeunload', stop);
    }
  });
})(jQuery);
</script>
</body>
</html>
<?php $conexion->close(); ?>