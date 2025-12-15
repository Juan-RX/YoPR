<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';

// URL base del dominio
define('BASE_URL', 'https://yopracticando.com/');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Contraseña | YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" href="./Logooo Yp.png" type="image/png">
    <style>
        * {
            box-sizing: border-box;
        }
        
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #e0e7ff 0%, #f8fafc 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: "-apple-system", BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin: 0;
            position: relative;
            overflow-x: hidden;
        }
        
        .glass-container {
            background: rgba(255,255,255,0.25);
            border-radius: 24px;
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.18);
            backdrop-filter: blur(16px) saturate(180%);
            -webkit-backdrop-filter: blur(16px) saturate(180%);
            border: 1.5px solid rgba(255,255,255,0.35);
            padding: 2.5rem 2rem;
            max-width: 400px;
            width: 90%;
            text-align: center;
            animation: slideInUp 0.6s ease-out;
        }
        
        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .glass-container h1 {
            font-size: 1.6rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: #1e293b;
        }
        
        .glass-container .subtitulo {
            color: #64748b;
            margin-bottom: 2rem;
            font-size: 1rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
            text-align: left;
        }
        
        label {
            display: block;
            font-size: 0.95rem;
            font-weight: 500;
            color: #374151;
            margin-bottom: 0.3rem;
        }
        
        input[type="email"] {
            width: 100%;
            padding: 0.6rem 0.8rem;
            border: 1px solid #d1d5db;
            border-radius: 0.5rem;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        
        input[type="email"]:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,0.15);
            transform: translateY(-2px);
        }
        
        .btn-enviar {
            width: 100%;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 50%, #1d4ed8 100%);
            background-size: 200% 200%;
            color: white;
            padding: 0.85rem 1rem;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            margin-top: 0.5rem;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        /* Efecto de brillo animado */
        .btn-enviar::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            transition: left 0.5s;
        }
        
        .btn-enviar:hover::before {
            left: 100%;
        }
        
        /* Efecto de borde animado */
        .btn-enviar::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: 12px;
            padding: 2px;
            background: linear-gradient(45deg, #60a5fa, #3b82f6, #2563eb, #1d4ed8);
            -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            -webkit-mask-composite: xor;
            mask-composite: exclude;
            opacity: 0;
            transition: opacity 0.3s;
        }
        
        .btn-enviar:hover {
            background-position: 100% 0;
            transform: translateY(-3px) scale(1.02);
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.5), 0 0 20px rgba(59, 130, 246, 0.3);
        }
        
        .btn-enviar:hover::after {
            opacity: 1;
            animation: rotateBorder 2s linear infinite;
        }
        
        @keyframes rotateBorder {
            0% { filter: hue-rotate(0deg); }
            100% { filter: hue-rotate(360deg); }
        }
        
        .btn-enviar:active {
            transform: translateY(-1px) scale(0.98);
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.4);
        }
        
        /* Icono del botón */
        .btn-enviar i {
            transition: transform 0.4s ease;
            font-size: 1.1rem;
        }
        
        .btn-enviar:hover i {
            transform: translateX(4px);
            animation: pulse 1s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: translateX(4px) scale(1); }
            50% { transform: translateX(4px) scale(1.1); }
        }
        
        /* Estado de carga */
        .btn-enviar.loading {
            pointer-events: none;
            opacity: 0.8;
        }
        
        .btn-enviar.loading i {
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        /* Estado de éxito */
        .btn-enviar.success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            pointer-events: none;
            animation: successPulse 0.6s ease-out;
        }
        
        .btn-enviar.success::after {
            opacity: 0;
        }
        
        @keyframes successPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); box-shadow: 0 0 30px rgba(16, 185, 129, 0.6); }
            100% { transform: scale(1); }
        }
        
        .btn-enviar.success span {
            animation: fadeOutText 0.3s forwards;
        }
        
        .btn-enviar.success i {
            animation: morphToCheck 0.5s ease-out 0.3s forwards;
            font-size: 1.8rem;
        }
        
        @keyframes fadeOutText {
            to {
                opacity: 0;
                transform: translateX(-20px);
            }
        }
        
        @keyframes morphToCheck {
            0% {
                transform: scale(0) rotate(-180deg);
                opacity: 0;
            }
            60% {
                transform: scale(1.3) rotate(10deg);
            }
            100% {
                transform: scale(1) rotate(0deg);
                opacity: 1;
            }
        }
        
        /* Estado de error */
        .btn-enviar.error {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            pointer-events: none;
            animation: errorShake 0.5s ease-out;
        }
        
        .btn-enviar.error::after {
            opacity: 0;
        }
        
        @keyframes errorShake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-8px); }
            20%, 40%, 60%, 80% { transform: translateX(8px); }
        }
        
        .btn-enviar.error span {
            animation: fadeOutText 0.3s forwards;
        }
        
        .btn-enviar.error i {
            animation: morphToX 0.5s ease-out 0.3s forwards;
            font-size: 1.8rem;
        }
        
        @keyframes morphToX {
            0% {
                transform: scale(0) rotate(180deg);
                opacity: 0;
            }
            60% {
                transform: scale(1.3) rotate(-10deg);
            }
            100% {
                transform: scale(1) rotate(0deg);
                opacity: 1;
            }
        }
        
        /* Contenedor de notificaciones mejorado */
        .mensaje-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            max-width: 400px;
        }
        
        .mensaje {
            padding: 16px 20px;
            border-radius: 12px;
            font-size: 0.95rem;
            font-weight: 500;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            opacity: 0;
            transform: translateX(400px) scale(0.8);
            transition: all 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
            overflow: hidden;
        }
        
        /* Barra de progreso animada */
        .mensaje::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            height: 3px;
            background: currentColor;
            width: 100%;
            animation: progressBar 5s linear;
        }
        
        @keyframes progressBar {
            from { width: 100%; }
            to { width: 0%; }
        }
        
        .mensaje.visible {
            opacity: 1;
            transform: translateX(0) scale(1);
        }
        
        .mensaje.saliendo {
            opacity: 0;
            transform: translateX(400px) scale(0.8);
        }
        
        /* Icono animado */
        .mensaje-icon {
            font-size: 1.5rem;
            flex-shrink: 0;
            animation: iconPop 0.6s cubic-bezier(0.68, -0.55, 0.265, 1.55);
        }
        
        @keyframes iconPop {
            0% { transform: scale(0) rotate(-180deg); }
            50% { transform: scale(1.2) rotate(10deg); }
            100% { transform: scale(1) rotate(0deg); }
        }
        
        .mensaje-texto {
            flex: 1;
            line-height: 1.4;
        }
        
        /* Estilos específicos para éxito */
        .mensaje.exito {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border: 2px solid rgba(255,255,255,0.3);
        }
        
        .mensaje.exito::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.1), transparent);
            animation: shine 3s infinite;
        }
        
        @keyframes shine {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }
        
        /* Estilos específicos para error */
        .mensaje.error {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border: 2px solid rgba(255,255,255,0.3);
            animation: shake 0.5s;
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0) scale(1); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px) scale(1); }
            20%, 40%, 60%, 80% { transform: translateX(5px) scale(1); }
        }
        
        .mensaje a {
            color: rgba(255,255,255,0.9);
            text-decoration: underline;
            font-weight: 600;
            transition: all 0.2s;
        }
        
        .mensaje a:hover {
            color: white;
            text-shadow: 0 0 8px rgba(255,255,255,0.5);
        }
        
        /* Botón de cerrar */
        .mensaje-close {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            flex-shrink: 0;
        }
        
        .mensaje-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }
        
        /* Leyenda fija de información */
        .leyenda-info {
            margin-top: 1.5rem;
            padding: 16px 20px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.15) 0%, rgba(5, 150, 105, 0.1) 100%);
            border: 2px solid rgba(16, 185, 129, 0.3);
            border-radius: 12px;
            text-align: left;
            opacity: 0;
            transform: translateY(20px);
            animation: slideInInfo 0.6s ease-out 0.3s forwards;
            position: relative;
            overflow: hidden;
        }
        
        @keyframes slideInInfo {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Efecto de brillo sutil en la leyenda */
        .leyenda-info::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.1), transparent);
            animation: shineInfo 4s infinite;
        }
        
        @keyframes shineInfo {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }
        
        .leyenda-info-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
            position: relative;
            z-index: 1;
        }
        
        .leyenda-info-icon {
            width: 28px;
            height: 28px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.9rem;
            flex-shrink: 0;
            box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
            animation: iconBounce 2s ease-in-out infinite;
        }
        
        @keyframes iconBounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-3px); }
        }
        
        .leyenda-info-title {
            font-weight: 600;
            color: #047857;
            font-size: 0.95rem;
        }
        
        .leyenda-info-content {
            color: #065f46;
            font-size: 0.9rem;
            line-height: 1.5;
            position: relative;
            z-index: 1;
        }
        
        .leyenda-info-content a {
            color: #2563eb;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.2s;
            border-bottom: 1px solid transparent;
        }
        
        .leyenda-info-content a:hover {
            color: #1d4ed8;
            border-bottom-color: #1d4ed8;
        }
        
        /* Variante oculta por defecto */
        .leyenda-info.hidden {
            display: none;
        }
        
        @media (max-width: 500px) {
            .glass-container {
                padding: 1.5rem 1rem;
                width: 95%;
            }
            
            .mensaje-container {
                right: 10px;
                left: 10px;
                max-width: none;
            }
            
            .mensaje {
                font-size: 0.9rem;
                padding: 14px 16px;
            }
            
            .leyenda-info {
                padding: 14px 16px;
                font-size: 0.85rem;
            }
            
            .leyenda-info-icon {
                width: 24px;
                height: 24px;
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>
    <div class="glass-container">
        <h1>Recuperar Contraseña</h1>
        <div class="subtitulo">
            Ingresa tu correo electrónico y te enviaremos un enlace para restablecer tu contraseña.
        </div>
        <form method="POST" action="procesar_recuperacion.php" id="recoveryForm">
            <div class="form-group">
                <label for="email"><i class="fa-solid fa-envelope"></i> Correo electrónico <span style="color:#ef4444">*</span></label>
                <input type="email" name="email" id="email" required placeholder="tucorreo@ejemplo.com" value="<?php echo isset($_GET['email']) ? htmlspecialchars(urldecode($_GET['email'])) : ''; ?>">
            </div>
            <button type="submit" class="btn-enviar">
                <span>Enviar enlace</span>
                <i class="fa-solid fa-paper-plane"></i>
            </button>
        </form>
        
        <!-- Leyenda de información (se muestra después del éxito) -->
        <div class="leyenda-info hidden" id="leyendaInfo">
            <div class="leyenda-info-header">
                <div class="leyenda-info-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div class="leyenda-info-title">¡Revisa tu correo!</div>
            </div>
            <div class="leyenda-info-content">
                Te hemos enviado un enlace para restablecer tu contraseña.
                Una vez restablecida, puedes <a href="https://yopracticando.com/iniciar_sesion.php">iniciar sesión aquí</a>.
            </div>
        </div>
    </div>

    <div class="mensaje-container" id="mensajeContainer"></div>

    <script>
        let timeoutId;
        let buttonResetTimeout;
        
        function resetButton(button) {
            const icon = button.querySelector('i');
            const span = button.querySelector('span');
            
            button.classList.remove('loading', 'success', 'error');
            icon.className = 'fa-solid fa-paper-plane';
            span.style.opacity = '1';
            span.style.transform = 'translateX(0)';
        }
        
        function mostrarMensaje(tipo, texto) {
            const container = document.getElementById('mensajeContainer');
            
            // Crear el elemento del mensaje
            const mensajeDiv = document.createElement('div');
            mensajeDiv.className = `mensaje ${tipo}`;
            
            // Icono según el tipo
            const icono = tipo === 'exito' 
                ? '<i class="fa-solid fa-circle-check"></i>' 
                : '<i class="fa-solid fa-circle-exclamation"></i>';
            
            mensajeDiv.innerHTML = `
                <div class="mensaje-icon">${icono}</div>
                <div class="mensaje-texto">${texto}</div>
                <button class="mensaje-close" onclick="cerrarMensaje(this)">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            `;
            
            container.appendChild(mensajeDiv);
            
            // Activar animación de entrada
            setTimeout(() => {
                mensajeDiv.classList.add('visible');
            }, 10);
            
            // Auto-ocultar después de 5 segundos
            timeoutId = setTimeout(() => {
                cerrarMensaje(mensajeDiv.querySelector('.mensaje-close'));
            }, 5000);
        }
        
        function cerrarMensaje(button) {
            const mensajeDiv = button.closest('.mensaje');
            mensajeDiv.classList.add('saliendo');
            
            setTimeout(() => {
                mensajeDiv.remove();
            }, 500);
            
            clearTimeout(timeoutId);
        }
        
        // Manejar animación del botón al enviar
        document.getElementById('recoveryForm').addEventListener('submit', function(e) {
            const button = this.querySelector('.btn-enviar');
            const icon = button.querySelector('i');
            
            // Limpiar timeout anterior si existe
            if (buttonResetTimeout) {
                clearTimeout(buttonResetTimeout);
            }
            
            // Mostrar estado de carga
            button.classList.remove('success', 'error');
            button.classList.add('loading');
            icon.className = 'fa-solid fa-spinner';
            
            // El formulario se enviará normalmente al servidor
        });
        
        // Detectar parámetros URL al cargar
        window.addEventListener('load', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const email = urlParams.get('email');
            
            if (email) {
                document.getElementById('email').value = decodeURIComponent(email);
            }

            if (urlParams.has('success') && urlParams.get('success') === 'correo_enviado') {
                const button = document.querySelector('.btn-enviar');
                const icon = button.querySelector('i');
                
                // Animación de éxito en el botón
                button.classList.add('success');
                icon.className = 'fa-solid fa-circle-check';
                
                // Mostrar notificación y leyenda
                mostrarMensaje('exito', '¡Revisa tu correo! Te hemos enviado un enlace para restablecer tu contraseña.');
                const leyenda = document.getElementById('leyendaInfo');
                leyenda.classList.remove('hidden');
                
                // Resetear el botón después de 3 segundos
                buttonResetTimeout = setTimeout(() => {
                    resetButton(button);
                }, 3000);
                
            } else if (urlParams.has('error')) {
                const button = document.querySelector('.btn-enviar');
                const icon = button.querySelector('i');
                
                // Animación de error en el botón
                button.classList.add('error');
                icon.className = 'fa-solid fa-circle-xmark';
                
                const error = urlParams.get('error');
                let texto = '';
                switch (error) {
                    case 'campos_vacios':
                        texto = 'Por favor, ingresa un correo electrónico. <strong>Intente de nuevo.</strong>';
                        break;
                    case 'email_invalido':
                        texto = 'El formato del correo no es válido. <strong>Intente de nuevo.</strong>';
                        break;
                    case 'email_no_encontrado':
                        texto = 'El correo no está registrado. <strong>Intente de nuevo.</strong>';
                        break;
                    case 'error_envio':
                        texto = 'No se pudo enviar el correo. <strong>Intente de nuevo.</strong>';
                        break;
                    default:
                        texto = 'Ocurrió un error inesperado. <strong>Intente de nuevo.</strong>';
                }
                mostrarMensaje('error', texto);
                
                // Ocultar leyenda si estaba visible
                const leyenda = document.getElementById('leyendaInfo');
                leyenda.classList.add('hidden');
                
                // Resetear el botón después de 3 segundos
                buttonResetTimeout = setTimeout(() => {
                    resetButton(button);
                }, 3000);
            }

            // Limpiar URL después de procesar
            if (urlParams.toString()) {
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        });
    </script>
</body>
</html>