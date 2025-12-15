<?php
session_start();
require_once 'functions.php';

// Verificar que el usuario esté autenticado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$usuario_id = (int)$_SESSION['usuario_id'];
$conexion = conectarDB();

// Obtener todas las notificaciones del usuario
$query = "SELECT * FROM notificaciones WHERE usuario_id = ? ORDER BY fecha_creacion DESC";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$result = $stmt->get_result();

$notificaciones = [];
while ($row = $result->fetch_assoc()) {
    $notificaciones[] = $row;
}

$stmt->close();
$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Todas las Notificaciones</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            background-color: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .header h1 {
            font-size: 28px;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header h1 i {
            color: #2563eb;
        }

        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 10px 20px;
            border-radius: 8px;
            border: none;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background-color: #2563eb;
            color: white;
        }

        .btn-primary:hover {
            background-color: #1d4ed8;
        }

        .btn-danger {
            background-color: #ef4444;
            color: white;
        }

        .btn-danger:hover {
            background-color: #dc2626;
        }

        .btn-secondary {
            background-color: #f1f5f9;
            color: #475569;
        }

        .btn-secondary:hover {
            background-color: #e2e8f0;
        }

        .notifications-list {
            background-color: white;
            border-radius: 15px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }

        .notification-item {
            padding: 20px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: flex-start;
            gap: 15px;
            transition: background-color 0.2s;
            cursor: pointer;
        }

        .notification-item:hover {
            background-color: #f8fafc;
        }

        .notification-item:last-child {
            border-bottom: none;
        }

        .notification-item.unread {
            background-color: #f0f5ff;
        }

        .notification-item.unread:hover {
            background-color: #e0e7ff;
        }

        .notification-dot {
            width: 10px;
            height: 10px;
            background-color: #2563eb;
            border-radius: 50%;
            margin-top: 6px;
            flex-shrink: 0;
        }

        .notification-placeholder {
            width: 10px;
            flex-shrink: 0;
        }

        .notification-icon-container {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background-color: #e0e7ff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .notification-icon-container i {
            color: #2563eb;
            font-size: 18px;
        }

        .notification-content {
            flex: 1;
        }

        .notification-title {
            font-weight: 600;
            font-size: 16px;
            color: #1e293b;
            margin-bottom: 5px;
        }

        .notification-message {
            font-size: 14px;
            color: #64748b;
            line-height: 1.5;
            margin-bottom: 8px;
        }

        .notification-time {
            font-size: 12px;
            color: #94a3b8;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .notification-time i {
            font-size: 11px;
        }

        .notification-actions {
            display: flex;
            gap: 8px;
            flex-shrink: 0;
        }

        .action-btn {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            border: none;
            background-color: transparent;
            color: #94a3b8;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .action-btn:hover {
            background-color: #f1f5f9;
            color: #475569;
        }

        .action-btn.delete:hover {
            background-color: #fee2e2;
            color: #ef4444;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #94a3b8;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            color: #cbd5e1;
        }

        .empty-state h3 {
            font-size: 20px;
            margin-bottom: 10px;
            color: #475569;
        }

        .empty-state p {
            font-size: 14px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px;
            }

            .header {
                padding: 20px;
            }

            .header h1 {
                font-size: 24px;
            }

            .header-actions {
                width: 100%;
            }

            .btn {
                flex: 1;
                justify-content: center;
                font-size: 13px;
                padding: 10px 15px;
            }

            .notification-item {
                padding: 15px;
            }

            .notification-icon-container {
                display: none;
            }
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #94a3b8;
        }

        .loading i {
            font-size: 32px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <?php include 'userbar-3.php'; ?>

    <div class="container">
        <div class="header">
            <div class="header-content">
                <h1>
                    <i class="fas fa-bell"></i>
                    Todas las Notificaciones
                </h1>
                <div class="header-actions">
                    <button class="btn btn-primary" id="mark-all-read-btn">
                        <i class="fas fa-check-double"></i>
                        Marcar todo como leído
                    </button>
                    <button class="btn btn-danger" id="delete-all-btn">
                        <i class="fas fa-trash-alt"></i>
                        Eliminar todas
                    </button>
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i>
                        Volver
                    </a>
                </div>
            </div>
        </div>

        <div class="notifications-list" id="notifications-container">
            <?php if (empty($notificaciones)): ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <h3>No tienes notificaciones</h3>
                    <p>Cuando recibas notificaciones, aparecerán aquí</p>
                </div>
            <?php else: ?>
                <?php foreach ($notificaciones as $notif): ?>
                    <div class="notification-item <?php echo $notif['leida'] == 0 ? 'unread' : ''; ?>" 
                         data-id="<?php echo $notif['id']; ?>"
                         data-link="<?php echo htmlspecialchars($notif['enlace'] ?? ''); ?>">
                        
                        <?php if ($notif['leida'] == 0): ?>
                            <div class="notification-dot"></div>
                        <?php else: ?>
                            <div class="notification-placeholder"></div>
                        <?php endif; ?>
                        
                        <div class="notification-icon-container">
                            <i class="fas fa-info-circle"></i>
                        </div>
                        
                        <div class="notification-content" onclick="abrirNotificacion(<?php echo $notif['id']; ?>, '<?php echo htmlspecialchars($notif['enlace'] ?? ''); ?>')">
                            <div class="notification-title"><?php echo htmlspecialchars($notif['titulo']); ?></div>
                            <div class="notification-message"><?php echo htmlspecialchars($notif['mensaje']); ?></div>
                            <div class="notification-time">
                                <i class="far fa-clock"></i>
                                <span class="time-text" data-date="<?php echo $notif['fecha_creacion']; ?>"></span>
                            </div>
                        </div>
                        
                        <div class="notification-actions">
                            <?php if ($notif['leida'] == 0): ?>
                                <button class="action-btn" onclick="marcarComoLeida(event, <?php echo $notif['id']; ?>)" title="Marcar como leída">
                                    <i class="fas fa-check"></i>
                                </button>
                            <?php endif; ?>
                            <button class="action-btn delete" onclick="eliminarNotificacion(event, <?php echo $notif['id']; ?>)" title="Eliminar">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Formatear tiempos transcurridos
            document.querySelectorAll('.time-text').forEach(function(element) {
                const fecha = new Date(element.dataset.date);
                element.textContent = obtenerTiempoTranscurrido(fecha);
            });
        });

        function obtenerTiempoTranscurrido(fecha) {
            const ahora = new Date();
            const diferencia = Math.floor((ahora - fecha) / 1000);
            
            if (diferencia < 60) {
                return 'Hace un momento';
            } else if (diferencia < 3600) {
                const minutos = Math.floor(diferencia / 60);
                return `Hace ${minutos} ${minutos === 1 ? 'minuto' : 'minutos'}`;
            } else if (diferencia < 86400) {
                const horas = Math.floor(diferencia / 3600);
                return `Hace ${horas} ${horas === 1 ? 'hora' : 'horas'}`;
            } else if (diferencia < 604800) {
                const dias = Math.floor(diferencia / 86400);
                return `Hace ${dias} ${dias === 1 ? 'día' : 'días'}`;
            } else if (diferencia < 2592000) {
                const semanas = Math.floor(diferencia / 604800);
                return `Hace ${semanas} ${semanas === 1 ? 'semana' : 'semanas'}`;
            } else {
                return fecha.toLocaleDateString('es-ES', { 
                    year: 'numeric', 
                    month: 'long', 
                    day: 'numeric' 
                });
            }
        }

        function abrirNotificacion(id, enlace) {
            marcarComoLeidaSinRecargar(id);
            if (enlace) {
                setTimeout(() => {
                    window.location.href = enlace;
                }, 100);
            }
        }

        function marcarComoLeida(event, id) {
            event.stopPropagation();
            
            const formData = new FormData();
            formData.append('notificacion_id', id);
            
            fetch('marcar_notificacion_leida.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                }
            })
            .catch(error => console.error('Error:', error));
        }

        function marcarComoLeidaSinRecargar(id) {
            const formData = new FormData();
            formData.append('notificacion_id', id);
            
            fetch('marcar_notificacion_leida.php', {
                method: 'POST',
                body: formData
            })
            .catch(error => console.error('Error:', error));
        }

        function eliminarNotificacion(event, id) {
            event.stopPropagation();
            
            
            const formData = new FormData();
            formData.append('notificacion_id', id);
            
            fetch('eliminar_notificacion.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert(data.message || 'Error al eliminar la notificación');
                }
            })
            .catch(error => console.error('Error:', error));
        }

        // Marcar todas como leídas
        document.getElementById('mark-all-read-btn').addEventListener('click', function() {
            const formData = new FormData();
            formData.append('todas', 1);
            
            fetch('marcar_notificacion_leida.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                }
            })
            .catch(error => console.error('Error:', error));
        });

        // Eliminar todas las notificaciones
        document.getElementById('delete-all-btn').addEventListener('click', function() {
            if (!confirm('¿Estás seguro de que deseas eliminar TODAS tus notificaciones? Esta acción no se puede deshacer.')) {
                return;
            }
            
            fetch('eliminar_todas_las_notificaciones.php', {
                method: 'POST'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert(data.message || 'Error al eliminar las notificaciones');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error al eliminar las notificaciones');
            });
        });
    </script>
</body>
</html>