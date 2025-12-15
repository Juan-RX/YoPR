<?php 
session_start();
require_once 'functions.php';

if (!isset($_SESSION['usuario_id']) || empty($_SESSION['usuario_id'])) {
    // Evita caching para seguridad
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    header('Location: /index.php');
    exit;
}

// ======================= CÓDIGO NUEVO: OBTENER INFO DEL PLAN ACTUAL =======================
$current_plan = 'gratis';
$plan_info = null;
$hasActivePlan = false;
$current_stripe_sub_id = null;
$subscription_pending_cancel = false;
$subscription_cancel_date = null;

$conexion = conectarDB();
if ($conexion) {
    $usuario_id = $_SESSION['usuario_id'];
    
    // Consulta para obtener la última membresía activa
    $query = "SELECT sub_id, customer_id, plan, period, created_at, amount, status, cancel_at 
              FROM membresias 
              WHERE user_id = ? AND status = 'active' 
              ORDER BY created_at DESC 
              LIMIT 1";
    
    $stmt = $conexion->prepare($query);
    
    if ($stmt) {
        $stmt->bind_param("i", $usuario_id);
        
        if ($stmt->execute()) {
            $resultado = $stmt->get_result();
            
            if ($resultado->num_rows > 0) {
                $plan_info = $resultado->fetch_assoc();
                $hasActivePlan = true;
                $current_stripe_sub_id = $plan_info['sub_id'] ?? null;
                $current_stripe_customer_id = $plan_info['customer_id'] ?? null;
                $subscription_pending_cancel = $plan_info['cancel_at'] !== NULL;
                $subscription_cancel_date = $subscription_pending_cancel ? date('d/m/Y', strtotime($plan_info['cancel_at'])) : null;
                $current_plan = $plan_info['plan'];
            }
        }
        $stmt->close();
    }
    
    // Fallback a tabla empresas si no hay membresía activa
    if ($current_plan === 'gratis') {
        $query = "SELECT plan FROM empresas WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        
        if ($stmt) {
            $stmt->bind_param("i", $usuario_id);
            
            if ($stmt->execute()) {
                $resultado = $stmt->get_result();
                
                if ($resultado->num_rows > 0) {
                    $datos = $resultado->fetch_assoc();
                    $current_plan = $datos['plan'] ?? 'gratis';
                    $hasActivePlan = ($current_plan !== 'gratis');
                }
            }
            $stmt->close();
        }
    }
    
    $conexion->close();
}
// ======================= FIN CÓDIGO NUEVO =======================
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajustes de Cuenta</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <?php include './userbar.php'; ?>
    
    <style>
        /* Estilos base unificados del dashboard */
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
            left: 70px; /* Base del sidebar colapsado */
            right: 0;
            transition: left 0.3s ease-in-out;
            min-height: 100vh;
            padding: 20px;
            width: auto;
            overflow-x: hidden;
        }

        .sidebar:hover + .contenedor-principal {
            left: 250px;
        }

        .contenido {
            max-width: 1000px; /* Ancho máximo de referencia del archivo anterior */
            margin: 0 auto;
        }

        /* Estilo del Header de la Sección (similar al de Mis Vacantes) */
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

        /* Estilos de las Tarjetas de Contenido (Section Card) */
        .section-card {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 25px 30px; /* Padding unificado */
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
            /* Se añade Flexbox para la tarjeta, permitiendo la alineación del botón de eliminar */
            display: flex;
            flex-direction: column; 
        }

        .section-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        .section-title {
            color: #1a1a1a;
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e0e7ff;
        }
        
        /* ======================= INICIO: CSS NUEVO ======================= */
        /* --- ESTILOS PARA LA SECCIÓN DE GESTIÓN DE SUSCRIPCIÓN --- */
        .current-plan-banner {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border: 2px solid #b6e0fe;
            border-radius: 15px;
            padding: 20px 24px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 20px;
            box-shadow: 0 5px 15px rgba(0, 102, 255, 0.1);
            animation: fadeInUp 0.8s ease-out;
        }

        .current-plan-banner.pending-cancel {
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
            border-color: #fde68a;
        }

        .current-plan-info {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-grow: 1;
        }

        .current-plan-info i {
            font-size: 28px;
            color: #0066ff;
            width: 44px;
            height: 44px;
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pending-cancel .current-plan-info i {
            color: #f59e0b;
        }

        .current-plan-info div {
            display: flex;
            flex-direction: column;
        }

        .current-plan-info strong {
            font-size: 16px;
            font-weight: 700;
            color: #2a2a5a;
        }

        .pending-cancel .current-plan-info strong {
            color: #92400e;
        }

        .current-plan-info span {
            font-size: 14px;
            color: #4b5563;
        }

        .plan-button.cancel-button {
            background: #ffebee;
            color: #ef4444;
            font-weight: 600;
            border: 2px solid #fecaca;
            box-shadow: none;
            flex-shrink: 0;
            padding: 12px 20px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 14px;
        }

        .plan-button.cancel-button:hover {
            background: #ef4444;
            color: white;
            border-color: #ef4444;
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.3);
        }

        .plan-button.cancel-button:disabled {
            background: #e0e0e0;
            color: #9e9e9e;
            border-color: #e0e0e0;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .cancel-status-message {
            width: 100%;
            font-size: 13px;
            font-weight: 500;
            padding: 8px 12px;
            border-radius: 8px;
            margin-top: -10px;
        }
        .cancel-status-message.success {
            background: #d1fae5;
            color: #065f46;
        }
        .cancel-status-message.error {
            background: #fef2f2;
            color: #991b1b;
        }

        @media (max-width: 768px) {
            .current-plan-banner {
                flex-direction: column;
                align-items: flex-start;
                padding: 20px;
            }
            .plan-button.cancel-button {
                width: 100%;
            }
        }
        /* --- FIN DE ESTILOS NUEVOS --- */
        /* ======================== FIN: CSS NUEVO ======================== */
        
        /* Estilos de Formulario (inputs, labels) */
        .formulario-grupos {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }

        @media (min-width: 769px) {
            .formulario-grupos {
                grid-template-columns: 1fr 1fr; /* 2 columnas en desktop */
            }
            .section-card {
                padding: 40px;
            }
            .header-seccion {
                padding: 30px 40px;
            }
        }
        
        .grupo-formulario {
            margin-bottom: 20px;
            position: relative;
        }

        label {
            display: block;
            font-size: 0.9rem;
            font-weight: 500;
            color: #000000;
            margin-bottom: 8px;
        }

        .input-password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        input[type="password"],
        input[type="text"] {
            width: 100%;
            padding: 12px 45px 12px 15px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            font-size: 14px;
            background-color: #f8fafc;
            color: #000000;
            transition: all 0.3s ease;
        }

        input[type="password"]:focus,
        input[type="text"]:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6b7280;
            transition: color 0.3s ease;
            z-index: 10;
        }

        .toggle-password:hover {
            color: #2563eb;
        }
        
        /* Botones de acción */
        .botones {
            margin-top: 10px;
            display: flex;
            justify-content: flex-end; /* A la derecha en desktop */
        }
        
        .boton-guardar {
            width: 100%; /* Ocupar todo el ancho en móvil */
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
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.25s;
            box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
        }

        .boton-guardar:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 6px 10px rgba(37, 99, 235, 0.4);
        }
        
        @media (min-width: 769px) {
            .boton-guardar {
                width: auto;
                min-width: 180px;
            }
        }
        
        /* Mensajes de éxito y error (unificado con Mis Vacantes) */
        .mensaje-alerta {
            max-width: 1000px;
            margin: 0 auto 25px;
            padding: 15px 20px;
            border-radius: 10px;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.3s ease-out;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .mensaje-exito {
            background-color: #d1fae5;
            color: #065f46;
            border: 1.5px solid #6ee7b7;
        }

        .mensaje-error {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1.5px solid #fecaca;
        }
        
        /* Estilos de Eliminar Cuenta */
        .advertencia {
            color: #991b1b;
            font-size: 0.9rem;
            margin-bottom: 20px;
            padding: 15px;
            background: #fef2f2;
            border-radius: 10px;
            border: 1.5px solid #fecaca;
            line-height: 1.6;
            
            /* Ocultar por defecto */
            display: none; 
            opacity: 0;
            transition: opacity 0.4s ease, max-height 0.4s ease;
            max-height: 0;
            overflow: hidden;
        }
        
        /* Estilo para mostrar la advertencia */
        .advertencia.visible {
            display: block; 
            opacity: 1;
            max-height: 200px; /* Suficiente altura para el contenido */
        }

        .soporte-contacto {
            background: #f0f9ff;
            border: 1.5px solid #bae6fd;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between; 
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .soporte-contacto i {
            color: #0284c7;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .soporte-texto {
            flex: 1; 
            min-width: 150px;
            display: flex; 
            align-items: center;
            gap: 10px;
        }

        .soporte-texto p {
            margin: 0;
            color: #0c4a6e;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .boton-whatsapp {
            background: #25d366;
            color: white;
            padding: 10px 16px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.9rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            white-space: nowrap;
            flex-shrink: 0;
            transition: background 0.2s;
        }

        .boton-whatsapp:hover {
            background: #1fb855;
        }

        .boton-whatsapp i {
            font-size: 1rem;
            color: white;
        }

        .boton-eliminar {
            width: 100%;
            background: #dc2626;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.3s ease;
            margin-top: 25px; 
        }

        .boton-eliminar:hover {
            background: #b91c1c;
        }

        .boton-eliminar:disabled {
            background: #e5e7eb;
            color: #6b7280;
            cursor: not-allowed;
        }

        @media (min-width: 769px) {
            .boton-eliminar {
                width: auto;
                min-width: 180px;
                margin-top: 25px;
                /* CAMBIO CLAVE: Usa margen automático para empujar a la derecha */
                margin-left: auto; 
            }
            .soporte-contacto {
                justify-content: space-between; 
                gap: 25px;
            }
            .soporte-texto {
                flex-grow: 1; 
                justify-content: flex-start;
            }
            .soporte-contacto > i {
                display: none; 
            }
            .soporte-texto i {
                display: none; 
            }
        }
        
        /* Animaciones para la eliminación de cuenta */
        #console-log {
            display: none;
            margin-top: 15px;
            padding: 15px;
            border-radius: 10px;
            background-color: #f8fafc;
            color: #1f2937;
            font-size: 0.9rem;
            border: 1px solid #e0e7ff;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            position: relative;
            overflow: hidden;
        }

        .console-animation {
            animation: slideIn 0.5s ease-in-out;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .loader {
            border: 4px solid #e0e7ff;
            border-top: 4px solid #2563eb;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            animation: spin 1s linear infinite;
            margin: 0;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .console-content {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .console-content p {
            margin: 0;
            font-size: 0.9rem;
            color: #1f2937;
        }
        
        /* Media Queries Móvil */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 15px 10px;
                width: 100%;
            }
            /* ... (resto de estilos de móvil sin cambios significativos en el botón) ... */
            .soporte-texto i {
                display: inline;
                color: #0284c7;
                font-size: 1.2rem;
                margin-right: 5px;
            }
            .soporte-contacto > i {
                display: none;
            }
        }

    </style>
</head>

<body>
    <?php include './sidebar.php'; ?>
    
    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <h1 class="titulo">Ajustes de Cuenta</h1>
            </div>

            <?php
            // Mostrar mensaje de éxito
            if (isset($_SESSION['success_message'])) {
                echo '<div class="mensaje-alerta mensaje-exito">
                        <i class="fas fa-check-circle"></i>
                        <span>' . htmlspecialchars($_SESSION['success_message']) . '</span>
                    </div>';
                unset($_SESSION['success_message']);
            }

            // Mostrar mensaje de error
            if (isset($_SESSION['error_message'])) {
                echo '<div class="mensaje-alerta mensaje-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <span>' . htmlspecialchars($_SESSION['error_message']) . '</span>
                    </div>';
                unset($_SESSION['error_message']);
            }
            ?>

            <!-- ======================= INICIO: SECCIÓN NUEVA ======================= -->
            <?php if ($hasActivePlan && !empty($current_stripe_sub_id)): ?>
                <div class="section-card">
                    <h2 class="section-title">Gestión de Suscripción</h2>
                    
                    <?php if ($subscription_pending_cancel): ?>
                        <div class="current-plan-banner pending-cancel">
                            <div class="current-plan-info">
                                <i class="fas fa-info-circle"></i>
                                <div>
                                    <strong>Tu renovación está cancelada.</strong>
                                    <span>Tu plan <?php echo ucfirst($plan_info['plan']); ?> (<?php echo ucfirst($plan_info['period']); ?>) seguirá activo hasta el <?php echo $subscription_cancel_date; ?>.</span>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="current-plan-banner">
                            <div class="current-plan-info">
                                <i class="fas fa-user-check"></i>
                                <div>
                                    <strong>Tu Plan Actual:</strong>
                                    <span><?php echo ucfirst($plan_info['plan']); ?> (<?php echo ucfirst($plan_info['period']); ?>)</span>
                                </div>
                            </div>
                            <button class="plan-button cancel-button" id="cancel-sub-btn" data-sub-id="<?php echo htmlspecialchars($current_stripe_sub_id); ?>">
                                <i class="fas fa-times-circle"></i> Cancelar Renovación
                            </button>
                            <div id="cancel-status" class="cancel-status-message" style="display:none;"></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <!-- ======================== FIN: SECCIÓN NUEVA ======================== -->

            <div class="section-card">
                <h2 class="section-title">Cambiar contraseña</h2>
                <form method="POST" action="./procesar_cambio_contraseña.php">
                    <div class="formulario-contenedor">
                        <div class="formulario-grupos">
                            <div class="grupo-formulario">
                                <label>Contraseña actual</label>
                                <div class="input-password-wrapper">
                                    <input type="password" id="password_actual" name="password_actual" required placeholder="Introduce la contraseña actual">
                                    <i class="fas fa-eye toggle-password" onclick="togglePassword('password_actual')"></i>
                                </div>
                            </div>
                            <div class="grupo-formulario">
                                <label>Nueva contraseña</label>
                                <div class="input-password-wrapper">
                                    <input type="password" id="nueva_password" name="nueva_password" required placeholder="Introduce nueva contraseña (mínimo 6 caracteres)">
                                    <i class="fas fa-eye toggle-password" onclick="togglePassword('nueva_password')"></i>
                                </div>
                            </div>
                            <div class="grupo-formulario">
                                <label>Confirmar nueva contraseña</label>
                                <div class="input-password-wrapper">
                                    <input type="password" id="confirmar_password" name="confirmar_password" required placeholder="Confirma la nueva contraseña">
                                    <i class="fas fa-eye toggle-password" onclick="togglePassword('confirmar_password')"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="botones">
                        <button type="submit" class="boton-guardar">Guardar cambios</button>
                    </div>
                </form>
            </div>

            <div class="section-card">
                <h2 class="section-title">Eliminar cuenta</h2>
                
                <div class="soporte-contacto">
                    <i class="fas fa-headset"></i> 
                    <div class="soporte-texto">
                        <i class="fas fa-headset"></i> 
                        <p>¿Necesitas ayuda? Contacta a soporte</p>
                    </div>
                    <a href="https://wa.me/5216624043398" target="_blank" class="boton-whatsapp">
                        <i class="fab fa-whatsapp"></i>
                        <span>WhatsApp</span>
                    </a>
                </div>

                <p class="advertencia" id="advertencia-eliminacion">
                    Esta acción es irreversible. Tu cuenta y todos tus datos serán eliminados permanentemente.
                </p>
                <button type="button" class="boton-eliminar" id="boton-eliminar">
                    Eliminar cuenta
                </button>
                <div id="console-log"></div>
            </div>
        </div>
    </div>

    <script>
        // ======================= INICIO: CÓDIGO NUEVO =======================
        // Función para manejar la cancelación de suscripción
        function handleCancelSubscription(event) {
            const button = event.currentTarget;
            const subId = button.dataset.subId;
            const statusMessage = document.getElementById('cancel-status');
            const banner = button.closest('.current-plan-banner');

            if (!confirm('¿Estás seguro de que deseas cancelar la renovación automática?\n\nTu plan seguirá activo hasta el final del ciclo de facturación actual.')) {
                return;
            }

            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Cancelando...';
            statusMessage.style.display = 'none';

            fetch('cancelar_suscripcion.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    sub_id: subId
                })
            })
            .then(response => {
                if (!response.ok) {
                    return response.json().then(errData => {
                        throw new Error(errData.error || `Error ${response.status}`);
                    });
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Éxito: transformar el banner
                    banner.classList.add('pending-cancel');
                    const infoDiv = banner.querySelector('.current-plan-info');
                    infoDiv.innerHTML = `
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Tu renovación está cancelada.</strong>
                            <span>Tu plan seguirá activo hasta el ${data.cancel_at_date}.</span>
                        </div>`;
                    button.remove(); // Eliminar el botón
                    statusMessage.remove(); // Eliminar el contenedor de mensajes
                    
                    // Mostrar mensaje de éxito
                    showTemporaryMessage('La renovación de tu suscripción ha sido cancelada exitosamente.', 'success');
                } else {
                    throw new Error(data.error || 'Ocurrió un error desconocido.');
                }
            })
            .catch(error => {
                button.disabled = false;
                button.innerHTML = '<i class="fas fa-times-circle"></i> Cancelar Renovación';
                statusMessage.textContent = `Error: ${error.message}`;
                statusMessage.className = 'cancel-status-message error';
                statusMessage.style.display = 'block';
                console.error('Error al cancelar:', error);
                
                // Mostrar mensaje de error
                showTemporaryMessage('Error al cancelar la suscripción: ' + error.message, 'error');
            });
        }

        // Función para mostrar mensaje temporal
        function showTemporaryMessage(message, type = 'success') {
            const alertDiv = document.createElement('div');
            alertDiv.className = `mensaje-alerta ${type === 'success' ? 'mensaje-exito' : 'mensaje-error'}`;
            alertDiv.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`;
            
            // Insertar después del header
            const header = document.querySelector('.header-seccion');
            header.parentNode.insertBefore(alertDiv, header.nextSibling);

            setTimeout(() => {
                alertDiv.style.transition = 'opacity 0.5s ease';
                alertDiv.style.opacity = '0';
                setTimeout(() => {
                    alertDiv.remove();
                }, 500);
            }, 5000);
        }
        // ======================== FIN: CÓDIGO NUEVO =========================

        // Función para alternar visibilidad de contraseña
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.nextElementSibling;
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Lógica para mostrar advertencia y luego confirmar eliminación
        document.getElementById('boton-eliminar').addEventListener('click', function() {
            const advertencia = document.getElementById('advertencia-eliminacion');
            const botonEliminar = this;

            // Si la advertencia no está visible, la mostramos
            if (!advertencia.classList.contains('visible')) {
                advertencia.classList.add('visible');
                // Cambiar texto y estilo para el paso de confirmación
                botonEliminar.textContent = 'Confirmar eliminación';
                botonEliminar.style.backgroundColor = '#f59e0b'; // Naranja
                botonEliminar.style.boxShadow = '0 4px 6px rgba(245, 158, 11, 0.3)';
            } else {
                // Si ya está visible, procedemos a la eliminación con SweetAlert2
                confirmarEliminacionSweetAlert();
            }
        });
        
        // Función SweetAlert2 para la confirmación final
        function confirmarEliminacionSweetAlert() {
            const botonEliminar = document.getElementById('boton-eliminar');

            Swal.fire({
                title: 'Confirmación final',
                text: "Estás a punto de eliminar tu cuenta. ¿Estás absolutamente seguro?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Sí, eliminar permanentemente',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    botonEliminar.disabled = true;

                    // Mostrar mensaje de carga personalizado
                    Swal.fire({
                        title: 'Eliminando cuenta...',
                        html: '<div class="loader-container"><div class="loader"></div><p style="margin-top:15px;">Por favor espera, estamos procesando tu solicitud.</p></div>',
                        showConfirmButton: false,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    // Simular un tiempo de procesamiento antes de redirigir
                    setTimeout(() => {
                        window.location.href = './eliminar_cuenta.php';
                    }, 2000);
                } else {
                    // Si cancela, volvemos el botón a su estado inicial
                    const advertencia = document.getElementById('advertencia-eliminacion');
                    advertencia.classList.remove('visible');
                    botonEliminar.textContent = 'Eliminar cuenta';
                    botonEliminar.style.backgroundColor = '#dc2626'; // Rojo
                    botonEliminar.style.boxShadow = '0 4px 6px rgba(220, 38, 38, 0.3)';
                }
            });
        }
        
        // ======================= INICIO: CÓDIGO NUEVO =======================
        // Inicializar el evento para el botón de cancelar suscripción
        document.addEventListener('DOMContentLoaded', () => {
            const cancelButton = document.getElementById('cancel-sub-btn');
            if (cancelButton) {
                cancelButton.addEventListener('click', handleCancelSubscription);
            }
        });
        // ======================== FIN: CÓDIGO NUEVO =========================

        // Función de JS para el sidebar, traída del código anterior
        $(document).ready(function () {
            // Detectar si estamos en móvil
            const isMobile = window.innerWidth <= 768;

            // Mover a la derecha cuando el sidebar se abra
            $('.sidebar').hover(
                function () {
                    // Solo se activa en desktop
                    if (!isMobile) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function () {
                    // Solo se activa en desktop
                    if (!isMobile) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );
        });

    </script>
</body>
</html>