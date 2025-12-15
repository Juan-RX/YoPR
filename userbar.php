<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
$nombre_usuario = $_SESSION['nombre'] ?? 'Usuario';
$tipo_usuario   = $_SESSION['tipo_usuario'] ?? '';
$role           = ($tipo_usuario == 'empresa') ? 'Empresa' : 'Estudiante';

// Logo empresa (si aplica)
$logo_path = $_SESSION['logo_path'] ?? '';
if ($tipo_usuario == 'empresa' && empty($logo_path) && isset($_SESSION['usuario_id'])) {
    require_once 'functions.php';
    if ($cn = conectarDB()) {
        $stmt = $cn->prepare("SELECT logo FROM empresas WHERE usuario_id = ?");
        $stmt->bind_param("i", $_SESSION['usuario_id']);
        $stmt->execute();
        $rs = $stmt->get_result();
        if ($rs->num_rows > 0) {
            $logo_path = $rs->fetch_assoc()['logo'] ?? '';
            if (!empty($logo_path)) $_SESSION['logo_path'] = $logo_path;
        }
        $stmt->close(); $cn->close();
    }
}

// Foto alumno (si aplica)
$foto_perfil = $_SESSION['foto_perfil'] ?? '';
if ($tipo_usuario != 'empresa' && empty($foto_perfil) && isset($_SESSION['usuario_id'])) {
    require_once 'functions.php';
    if ($cn = conectarDB()) {
        $stmt = $cn->prepare("SELECT foto FROM perfil_infob WHERE usuario_id = ?");
        $stmt->bind_param("i", $_SESSION['usuario_id']);
        $stmt->execute();
        $rs = $stmt->get_result();
        if ($rs->num_rows > 0) {
            $foto = $rs->fetch_assoc()['foto'] ?? '';
            if (!empty($foto)) {
                if (strpos($foto, 'cv_y_fotos/') !== 0) $foto = 'cv_y_fotos/' . $foto;
                $foto_perfil = $foto;
                $_SESSION['foto_perfil'] = $foto_perfil;
            }
        }
        $stmt->close(); $cn->close();
    }
}
?>

<?php if (!defined('USERBAR_STYLES_EMBEDDED')): define('USERBAR_STYLES_EMBEDDED', true); ?>
<style>
.userbar-container { 
    display: flex; 
    justify-content: flex-end; 
    width: 100%; 
    margin: 0; 
    padding: 20px 30px 0; 
    position: relative; 
    z-index: 500; 
}

.userbar { 
    display: flex; 
    align-items: center; 
    gap: 15px; 
}

.notification-icon { 
    position: relative; 
    width: 40px; 
    height: 40px; 
    border-radius: 50%; 
    background-color: #f0f5ff; 
    display: flex; 
    align-items: center; 
    justify-content: center; 
    cursor: pointer; 
    transition: all 0.2s; 
    border: 1px solid #e0e7ff;
}

.notification-icon:hover { 
    background-color: #e0e7ff; 
}

.notification-icon i { 
    color: #2563eb; 
    font-size: 16px; 
}

.notification-badge { 
    position: absolute; 
    top: -5px; 
    right: -5px; 
    width: 18px; 
    height: 18px; 
    background: #ef4444; 
    border-radius: 50%; 
    color: #fff; 
    font-size: 10px; 
    display: flex; 
    align-items: center; 
    justify-content: center; 
    font-weight: 600; 
    border: 2px solid #fff; 
}

.user-profile { 
    display: flex; 
    align-items: center; 
    gap: 12px; 
    cursor: pointer; 
    position: relative; 
    padding: 5px 12px;
    border-radius: 10px;
    transition: all 0.2s;
}

.user-profile:hover {
    background-color: #f0f5ff;
}

.user-avatar { 
    width: 40px; 
    height: 40px; 
    border-radius: 50%; 
    overflow: hidden; 
    border: 2px solid #e0e7ff; 
    background: #f8fafc; 
    display: flex; 
    align-items: center; 
    justify-content: center; 
}

.user-avatar img { 
    width: 100%; 
    height: 100%; 
    object-fit: cover; 
}

.user-info { 
    display: flex; 
    flex-direction: column; 
}

.user-name { 
    font-weight: 600; 
    font-size: 14px; 
    color: #000000; 
}

.user-role { 
    font-size: 12px; 
    color: #6b7280; 
}

.user-dropdown {
    position: absolute; 
    top: calc(100% + 5px); 
    right: 0; 
    width: 220px; 
    background: #ffffff; 
    border-radius: 10px;
    box-shadow: 0 0 20px rgba(0, 0, 0, 0.1); 
    margin-top: 5px; 
    opacity: 0; 
    visibility: hidden; 
    overflow: hidden; 
    z-index: 6000;
    transition: all 0.3s ease; 
    transform: translateY(-10px);
    border: 1px solid #e0e7ff;
}

.dropdown-item { 
    display: flex; 
    align-items: center; 
    padding: 12px 15px; 
    transition: all 0.2s; 
    color: #000000; 
    text-decoration: none; 
    cursor: pointer; 
    position: relative;
    font-weight: 500;
}

.dropdown-item:hover { 
    background-color: #e0e7ff;
    color: #2563eb;
}

.dropdown-item i { 
    width: 24px; 
    margin-right: 12px; 
    color: #2563eb; 
    font-size: 16px;
}

.dropdown-item span { 
    font-size: 14px; 
}

.user-profile:hover .user-dropdown { 
    opacity: 1; 
    visibility: visible; 
    transform: translateY(0); 
}

.user-profile::after { 
    content: ''; 
    position: absolute; 
    height: 20px; 
    width: 100%; 
    bottom: -20px; 
    left: 0; 
}

.notification-dropdown {
    position: absolute; 
    top: calc(100% + 5px); 
    right: -80px; 
    width: 350px; 
    background: #ffffff; 
    border-radius: 10px; 
    box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
    margin-top: 5px; 
    opacity: 0; 
    visibility: hidden; 
    overflow: hidden; 
    z-index: 6000; 
    transition: all 0.3s ease; 
    transform: translateY(-10px);
    border: 1px solid #e0e7ff;
}

@media (hover: hover) {
    .notification-icon:hover .notification-dropdown { 
        opacity: 1; 
        visibility: visible; 
        transform: translateY(0); 
    }
}

.notification-icon.active .notification-dropdown { 
    opacity: 1; 
    visibility: visible; 
    transform: translateY(0); 
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column; /* Apila los elementos verticalmente */
        align-items: flex-start; /* Alinea todo a la izquierda */
        gap: 15px; /* Espacio entre el título y el botón */
    }

    .page-header__left {
        width: 100%;
        flex-direction: column; /* Apila Título, Badge y Contador */
        align-items: flex-start;
        gap: 10px;
    }

    .btn-create {
        width: 100%; /* Botón ancho completo para fácil clic */
        justify-content: center;
        margin-top: 5px;
    }
    
    /* Ajuste extra para que el badge no se vea gigante */
    .plan-badge {
        align-self: flex-start;
    }
}
.notification-header { 
    padding: 15px; 
    border-bottom: 1px solid #e0e7ff; 
    display: flex; 
    justify-content: space-between; 
    align-items: center; 
}

.notification-header span { 
    font-weight: 600; 
    color: #2563eb; 
    font-size: 14px;
}

.mark-all-read { 
    font-size: 12px; 
    color: #6b7280; 
    text-decoration: none; 
    cursor: pointer; 
    transition: color 0.2s;
}

.mark-all-read:hover { 
    text-decoration: underline; 
    color: #2563eb; 
}

.notification-body { 
    max-height: 300px; 
    overflow-y: auto; 
}

.notification-item { 
    padding: 12px 15px; 
    border-bottom: 1px solid #f3f4f6; 
    cursor: pointer; 
    transition: all 0.2s; 
    display: flex; 
    gap: 10px; 
    align-items: flex-start; 
}

.notification-item:last-child { 
    border-bottom: none; 
}

.notification-item:hover { 
    background-color: #f9fafb; 
}

.notification-item.unread { 
    background-color: #eff6ff; 
}

.notification-dot { 
    width: 8px; 
    height: 8px; 
    background-color: #2563eb; 
    border-radius: 50%; 
    margin-top: 6px; 
    flex-shrink: 0; 
}

.notification-content { 
    flex: 1; 
    min-width: 0; 
}

#notification-list .notification-title { 
    font-weight: 600; 
    font-size: 13px; 
    color: #1f2937; 
    margin-bottom: 4px; 
}

.notification-message { 
    font-size: 12px; 
    color: #6b7280; 
    line-height: 1.4; 
    margin-bottom: 4px; 
    overflow: hidden; 
    text-overflow: ellipsis; 
    display: -webkit-box; 
    -webkit-line-clamp: 2; 
    -webkit-box-orient: vertical; 
}

.notification-time { 
    font-size: 11px; 
    color: #9ca3af; 
}

.delete-notification { 
    width: 24px; 
    height: 24px; 
    border-radius: 4px; 
    display: flex; 
    align-items: center; 
    justify-content: center; 
    background: transparent; 
    color: #9ca3af; 
    transition: all 0.2s; 
    cursor: pointer; 
    flex-shrink: 0; 
    border: none; 
    margin-top: 6px; 
}

.delete-notification:hover { 
    background-color: #fee2e2; 
    color: #ef4444; 
}

.notification-footer { 
    padding: 12px 15px; 
    border-top: 1px solid #e0e7ff; 
    text-align: center; 
}

.notification-footer a { 
    font-size: 13px; 
    color: #2563eb; 
    text-decoration: none; 
    font-weight: 500; 
}

.notification-footer a:hover { 
    text-decoration: underline; 
}

.loading-notifications, 
.no-notifications { 
    padding: 20px; 
    text-align: center; 
    color: #6b7280; 
    font-size: 12px; 
}

@media (max-width: 768px) { 
    .user-info { 
        display: none; 
    } 
    
    .user-dropdown { 
        right: -20px; 
    } 
    
    .notification-dropdown { 
        width: 290px; 
        right: -20px; 
    }
    
    .userbar-container {
        padding: 15px 20px 0;
    }
}
</style>
<?php endif; ?>

<div class="userbar-container">
    <div class="userbar">
        <div class="notification-icon" id="notification-icon">
            <i class="fas fa-bell"></i>
            <div class="notification-badge" id="notification-badge" style="display: none;">0</div>
            <div class="notification-dropdown">
                <div class="notification-header">
                    <span>Notificaciones</span>
                    <a href="#" id="mark-all-read" class="mark-all-read">Marcar todo como leído</a>
                </div>
                <div class="notification-body" id="notification-list">
                    <div class="loading-notifications">Cargando...</div>
                </div>
                <div class="notification-footer">
                    <a href="ver_todas_las_notificaciones.php">Ver todas las notificaciones</a>
                </div>
            </div>
        </div>

        <div class="user-profile">
            <div class="user-avatar">
                <?php if ($tipo_usuario == 'empresa' && !empty($logo_path)): ?>
                    <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo de la empresa">
                <?php elseif (!empty($foto_perfil)): ?>
                    <img src="<?php echo htmlspecialchars($foto_perfil); ?>" alt="Foto de perfil">
                <?php else: ?>
                    <i class="fas fa-user-circle" style="font-size: 40px; color: #ccc;"></i>
                <?php endif; ?>
            </div>
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($nombre_usuario); ?></div>
                <div class="user-role"><?php echo htmlspecialchars($role); ?></div>
            </div>

            <div class="user-dropdown">
                <?php if ($tipo_usuario == 'empresa'): ?>
                    <a href="dashboard.php" class="dropdown-item">
                        <i class="fas fa-chart-line"></i>
                        <span>Dashboard</span>
                    </a>
                    <a href="chat.php" class="dropdown-item">
                        <i class="fas fa-comments"></i>
                        <span>Mensajes</span>
                    </a>
                    <a href="mis-vacantes.php" class="dropdown-item">
                        <i class="fas fa-briefcase"></i>
                        <span>Mis vacantes</span>
                    </a>
                    <a href="mis_evaluaciones.php" class="dropdown-item">
                        <i class="fas fa-clipboard-list"></i>
                        <span>Evaluaciones</span>
                    </a>
                    <a href="mi-empresa.php" class="dropdown-item">
                        <i class="fas fa-building"></i>
                        <span>Mi empresa</span>
                    </a>
                    <a href="planes.php" class="dropdown-item">
                        <i class="fas fa-star"></i>
                        <span>Planes</span>
                    </a>
                    <a href="historial-pagos.php" class="dropdown-item">
                        <i class="fas fa-receipt"></i>
                        <span>Facturación</span>
                    </a>
                    <a href="ajustes.php" class="dropdown-item">
                        <i class="fas fa-cog"></i>
                        <span>Ajustes</span>
                    </a>
                    <a href="cerrar_sesion.php" class="dropdown-item">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Cerrar sesión</span>
                    </a>
                <?php else: ?>
                    <a href="perfil.php" class="dropdown-item">
                        <i class="fas fa-user"></i>
                        <span>Perfil</span>
                    </a>
                    <a href="mis_solicitudes.php" class="dropdown-item">
                        <i class="fas fa-file-alt"></i>
                        <span>Mis solicitudes</span>
                    </a>
                    <a href="favoritos.php" class="dropdown-item">
                        <i class="fas fa-heart"></i>
                        <span>Favoritos</span>
                    </a>
                    <a href="chat.php" class="dropdown-item">
                        <i class="fas fa-comments"></i>
                        <span>Mensajes</span>
                    </a>
                    <a href="ajustes.php" class="dropdown-item">
                        <i class="fas fa-cog"></i>
                        <span>Ajustes</span>
                    </a>
                    <a href="cerrar_sesion.php" class="dropdown-item">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Cerrar sesión</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function cargarNotificaciones() {
        fetch('obtener_notificaciones.php')
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    actualizarBadge(data.no_leidas);
                    mostrarNotificaciones(data.notificaciones || []);
                }
            })
            .catch(console.error);
    }

    function actualizarBadge(cantidad) {
        const badge = document.getElementById('notification-badge');
        if (cantidad > 0) { 
            badge.textContent = cantidad; 
            badge.style.display = 'flex'; 
        } else { 
            badge.style.display = 'none'; 
        }
    }

    function mostrarNotificaciones(notificaciones) {
    const lista = document.getElementById('notification-list');
    lista.innerHTML = '';
    if (!notificaciones.length) {
        lista.innerHTML = '<div class="no-notifications">No tienes notificaciones</div>';
        return;
    }
    notificaciones.forEach(notif => {
        const fecha = new Date(notif.fecha_creacion);
        const item = document.createElement('div');
        item.id = `notificacion-${notif.id}`;
        item.className = `notification-item ${notif.leida == 0 ? 'unread' : ''}`;
        item.dataset.id = notif.id;
        item.dataset.link = notif.enlace || '';
        item.innerHTML = `
            ${notif.leida == 0 ? '<div class="notification-dot"></div>' : '<div style="width: 8px; margin-right: 10px;"></div>'}
            <div class="notification-content">
                <div class="notification-title">${notif.titulo || ''}</div>
                <div class="notification-message">${notif.mensaje || ''}</div>
                <div class="notification-time">${obtenerTiempoTranscurrido(fecha)}</div>
            </div>
            <button class="delete-notification" data-id="${notif.id}" title="Eliminar notificación">
                <i class="fas fa-trash"></i>
            </button>
        `;
        item.querySelector('.notification-content').addEventListener('click', function() {
            marcarComoLeida(notif.id);
            if (notif.enlace) window.location.href = notif.enlace;
        });
        item.querySelector('.delete-notification').addEventListener('click', function(e) {
            e.stopPropagation();
            eliminarNotificacion(notif.id);
        });
        lista.appendChild(item);
    });
}

    function obtenerTiempoTranscurrido(fecha) {
        const ahora = new Date(); 
        const diff = Math.floor((ahora - fecha) / 1000);
        if (diff < 60) return 'Hace un momento';
        if (diff < 3600) { 
            const m = Math.floor(diff / 60); 
            return `Hace ${m} ${m === 1 ? 'minuto' : 'minutos'}`; 
        }
        if (diff < 86400) { 
            const h = Math.floor(diff / 3600); 
            return `Hace ${h} ${h === 1 ? 'hora' : 'horas'}`; 
        }
        if (diff < 604800) { 
            const d = Math.floor(diff / 86400); 
            return `Hace ${d} ${d === 1 ? 'día' : 'días'}`; 
        }
        return fecha.toLocaleDateString();
    }

    function marcarComoLeida(id) {
     const fd = new FormData(); 
     fd.append('notificacion_id', id);
     fetch('marcar_notificacion_leida.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(data => {
         if (data.success) {
             cargarNotificaciones();
         } else {
           console.error('Error al marcar como leída:', data.message);
          }
        })
        .catch(console.error);
    }

    function eliminarNotificacion(id) {
    const elemento = document.getElementById(`notificacion-${id}`);
    const fd = new FormData();
    fd.append('notificacion_id', id);
    fetch('eliminar_notificacion.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                if (elemento) {
                    elemento.remove();
                    const badge = document.getElementById('notification-badge');
                    let cantidad = parseInt(badge.textContent) || 0;
                    if (cantidad > 0) {
                        actualizarBadge(cantidad - 1);
                    }
                    const lista = document.getElementById('notification-list');
                    if (lista.children.length === 0) {
                        lista.innerHTML = '<div class="no-notifications">No tienes notificaciones</div>';
                    }
                }
            } else {
                console.error(data.message);
            }
        })
        .catch(console.error);
}

    document.getElementById('mark-all-read').addEventListener('click', function(e) {
        e.preventDefault();
        const fd = new FormData(); 
        fd.append('todas', 1);
        fetch('marcar_notificacion_leida.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                     cargarNotificaciones();
                } else {
                    console.error('Error al marcar todas:', data.message);
               }
             })
            .catch(console.error);
});

// 1. Referencia al icono
    const notifIcon = document.getElementById('notification-icon');

    // 2. Evento click en la campana
    notifIcon.addEventListener('click', function(e) {
        // Si el clic fue dentro del dropdown (ej. borrar notificación), no hacemos toggle
        if (e.target.closest('.notification-dropdown')) return;

        e.preventDefault(); 
        e.stopPropagation(); // Evita que se cierre inmediatamente
        this.classList.toggle('active'); // Pone o quita la clase 'active'
    });

    // 3. Cerrar al hacer click en cualquier otra parte de la pantalla
    document.addEventListener('click', function(e) {
        if (!notifIcon.contains(e.target)) {
            notifIcon.classList.remove('active');
        }
    });



    cargarNotificaciones();
    setInterval(cargarNotificaciones, 60000);
});
</script>