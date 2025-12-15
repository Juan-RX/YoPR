<?php
session_start();
require_once 'functions.php';

// Habilitar la visualización de errores (para desarrollo)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Verificar que la solicitud sea POST
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    header("Location: iniciar_sesion.php?error=metodo_no_permitido");
    exit;
}

$conexion = null;
$stmt = null;

try {
    // Check if Google Sign-In token is present
    if (isset($_POST['idToken'])) {
        // Redirigir a Google login processing
        require_once 'procesar_google_login.php';
        exit;
    }

    // Obtener y sanitizar datos de login
    $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $tipo_usuario = $_POST['tipo_usuario'] ?? 'alumno';

    // Validar campos obligatorios
    if (empty($email) || empty($password)) {
        header("Location: iniciar_sesion.php?error=campos_vacios");
        exit;
    }

    // Conectar a la base de datos
    $conexion = conectarDB(); 
    if (!$conexion) {
        throw new Exception("Error al conectar a la base de datos");
    }

    // Buscar usuario con los nuevos campos
    $stmt = $conexion->prepare("
        SELECT id, password, tipo_usuario, nombre, apellido, nombre_empresa 
        FROM registro_usuarios 
        WHERE email = ? AND tipo_usuario = ?
    ");
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("ss", $email, $tipo_usuario);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $usuario = $resultado->fetch_assoc();
    $stmt->close();
    $stmt = null;

    if ($usuario && password_verify($password, $usuario['password'])) {
        // Construir nombre completo según tipo de usuario
        if ($usuario['tipo_usuario'] == 'empresa') {
            $nombre_completo = $usuario['nombre_empresa'] ?: $usuario['nombre'];
        } else {
            $nombre_completo = trim($usuario['nombre'] . ' ' . ($usuario['apellido'] ?? ''));
        }

        // Iniciar sesión
        $_SESSION['usuario_id'] = $usuario['id'];
        $_SESSION['email'] = $email;
        $_SESSION['tipo_usuario'] = $usuario['tipo_usuario'];
        $_SESSION['nombre_usuario'] = $nombre_completo; // Mantener para compatibilidad
        $_SESSION['nombre'] = $usuario['nombre'];
        $_SESSION['apellido'] = $usuario['apellido'];
        
        $redirect_url = '';
        $success_message = '¡Tu sesión se ha iniciado con éxito! Redirigiendo...'; 
        
        // Lógica de Empresa: buscar nombre_empresa
        if ($usuario['tipo_usuario'] == 'empresa') {
            $_SESSION['nombre_empresa'] = $usuario['nombre_empresa'] ?: $usuario['nombre'];
            
            // Verificar si existe registro en tabla empresas
            $stmt = $conexion->prepare("SELECT nombre_empresa FROM empresas WHERE usuario_id = ?");
            if (!$stmt) {
                throw new Exception("Error al preparar la consulta de empresa: " . $conexion->error);
            }
            $stmt->bind_param("i", $usuario['id']);
            $stmt->execute();
            $resultado_empresa = $stmt->get_result();
            
            if ($resultado_empresa->num_rows > 0) {
                $empresa_data = $resultado_empresa->fetch_assoc();
                $_SESSION['nombre_empresa'] = $empresa_data['nombre_empresa'];
            }
            $stmt->close();
            $stmt = null;
            
            $redirect_url = 'mis-vacantes.php';
        } else {
            // Alumno
            $redirect_url = 'mis_solicitudes.php';
        }

        // Guardar mensaje de éxito y URL de redirección
        $_SESSION['success_message'] = $success_message;
        $_SESSION['redirect_url'] = $redirect_url;
        
        $conexion->close();
        $conexion = null;

        // --------------------------------------------------------
        // HTML DE REDIRECCIÓN Y ANIMACIÓN (A PARTIR DE AQUÍ)
        // --------------------------------------------------------
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bienvenido | YoPracticando</title>
    <link rel="icon" type="image/png" href="./Logooo Yp.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 50%, #e2e8f0 100%);
            font-family: "-apple-system", BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            overflow: hidden;
            position: relative;
        }
        
        /* Efecto de luz de fondo */
        .background-light {
            position: absolute;
            width: 800px;
            height: 800px;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.08) 0%, transparent 70%);
            border-radius: 50%;
            animation: pulseLight 6s ease-in-out infinite;
            pointer-events: none;
        }
        
        @keyframes pulseLight {
            0%, 100% {
                transform: scale(1);
                opacity: 0.6;
            }
            50% {
                transform: scale(1.15);
                opacity: 0.9;
            }
        }
        
        /* Grid animado de fondo */
        .grid-background {
            position: absolute;
            width: 100%;
            height: 100%;
            background-image: 
                linear-gradient(rgba(148, 163, 184, 0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(148, 163, 184, 0.05) 1px, transparent 1px);
            background-size: 40px 40px;
            animation: gridMove 25s linear infinite;
            pointer-events: none;
        }
        
        @keyframes gridMove {
            0% {
                transform: translate(0, 0);
            }
            100% {
                transform: translate(40px, 40px);
            }
        }
        
        /* Partículas flotantes suaves */
        .particles {
            position: absolute;
            width: 100%;
            height: 100%;
            overflow: hidden;
        }
        
        .particle {
            position: absolute;
            background: rgba(59, 130, 246, 0.3);
            border-radius: 50%;
            pointer-events: none;
            animation: floatParticle 25s infinite;
            box-shadow: 0 0 15px rgba(59, 130, 246, 0.4);
        }
        
        @keyframes floatParticle {
            0% {
                transform: translateY(100vh) translateX(0) scale(0);
                opacity: 0;
            }
            10% {
                opacity: 0.6;
                transform: translateY(90vh) translateX(20px) scale(1);
            }
            90% {
                opacity: 0.6;
            }
            100% {
                transform: translateY(-10vh) translateX(80px) scale(0);
                opacity: 0;
            }
        }
        
        /* Contenedor principal */
        .success-container {
            text-align: center;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 3.5rem 3rem;
            border-radius: 24px;
            box-shadow: 
                0 10px 40px rgba(0, 0, 0, 0.08),
                0 1px 3px rgba(0, 0, 0, 0.05);
            max-width: 550px;
            width: 90%;
            min-height: 400px;
            position: relative;
            z-index: 10;
            animation: containerEntrance 1s cubic-bezier(0.34, 1.56, 0.64, 1);
            border: 1px solid rgba(226, 232, 240, 0.8);
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        @keyframes containerEntrance {
            0% {
                opacity: 0;
                transform: translateY(60px) scale(0.9);
            }
            60% {
                transform: translateY(-10px) scale(1.01);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        /* Efecto de brillo superior suave */
        .success-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 50%;
            height: 2px;
            background: linear-gradient(90deg, transparent, rgba(59, 130, 246, 0.5), transparent);
            animation: topGlow 4s ease-in-out infinite;
        }
        
        @keyframes topGlow {
            0%, 100% {
                opacity: 0.4;
                width: 50%;
            }
            50% {
                opacity: 0.8;
                width: 70%;
            }
        }
        
        /* Logo central */
        .logo-container {
            width: 140px;
            height: 140px;
            margin: 0 auto 2rem;
            position: relative;
            animation: iconEntrance 0.9s cubic-bezier(0.34, 1.56, 0.64, 1) 0.3s forwards;
            transform: scale(0);
        }
        
        @keyframes iconEntrance {
            0% {
                transform: scale(0) rotate(-90deg);
                opacity: 0;
            }
            60% {
                transform: scale(1.1) rotate(5deg);
            }
            100% {
                transform: scale(1) rotate(0);
                opacity: 1;
            }
        }
        
        /* Anillos orbitales suaves */
        .orbit-ring {
            position: absolute;
            border: 2px solid rgba(59, 130, 246, 0.2);
            border-radius: 50%;
            animation: rotate 10s linear infinite;
        }
        
        .orbit-ring:nth-child(1) {
            width: 140px;
            height: 140px;
            top: 0;
            left: 0;
        }
        
        .orbit-ring:nth-child(2) {
            width: 170px;
            height: 170px;
            top: -15px;
            left: -15px;
            animation-duration: 15s;
            animation-direction: reverse;
            border-color: rgba(96, 165, 250, 0.15);
        }
        
        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        /* Círculo central con logo */
        .logo-circle {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 
                0 8px 25px rgba(59, 130, 246, 0.15),
                inset 0 2px 10px rgba(255, 255, 255, 0.8);
            animation: logoGlow 3s ease-in-out infinite;
            border: 3px solid rgba(59, 130, 246, 0.1);
        }
        
        @keyframes logoGlow {
            0%, 100% {
                box-shadow: 
                    0 8px 25px rgba(59, 130, 246, 0.15),
                    inset 0 2px 10px rgba(255, 255, 255, 0.8);
            }
            50% {
                box-shadow: 
                    0 12px 35px rgba(59, 130, 246, 0.25),
                    inset 0 2px 10px rgba(255, 255, 255, 0.8);
            }
        }
        
        /* Puntos orbitales suaves */
        .orbit-dot {
            position: absolute;
            width: 6px;
            height: 6px;
            background: #3b82f6;
            border-radius: 50%;
            box-shadow: 0 0 8px rgba(59, 130, 246, 0.6);
            animation: orbitDot 5s linear infinite;
        }
        
        .orbit-dot:nth-child(3) {
            animation-delay: 0s;
        }
        
        .orbit-dot:nth-child(4) {
            animation-delay: 2.5s;
        }
        
        @keyframes orbitDot {
            0% {
                transform: rotate(0deg) translateX(70px) rotate(0deg);
            }
            100% {
                transform: rotate(360deg) translateX(70px) rotate(-360deg);
            }
        }
        
        .logo-circle img {
            width: 85%;
            height: 85%;
            object-fit: contain;
            animation: logoBounce 0.9s ease-out 0.8s forwards;
            opacity: 0;
            z-index: 1;
        }
        
        @keyframes logoBounce {
            0% {
                opacity: 0;
                transform: scale(0) translateY(15px);
            }
            50% {
                transform: scale(1.1) translateY(-3px);
            }
            100% {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }
        
        /* Texto de bienvenida */
        .welcome-text h1 {
            font-size: 2rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 0.5rem;
            opacity: 0;
            animation: titleReveal 0.7s ease-out 1s forwards;
            letter-spacing: -0.3px;
            line-height: 1.2;
            padding: 0 1rem;
        }
        
        @keyframes titleReveal {
            0% {
                opacity: 0;
                transform: translateY(20px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Máquina de escribir */
        .typewriter-container {
            min-height: 65px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1.8rem;
            padding: 0 1rem;
            width: 100%;
        }
        
        .typewriter {
            font-size: 1.3rem;
            color: #475569;
            font-weight: 500;
            border-right: 3px solid #3b82f6;
            padding-right: 8px;
            animation: blinkCursor 0.9s step-end infinite;
            letter-spacing: 0.2px;
            text-align: center;
            max-width: 100%;
            word-wrap: break-word;
            overflow-wrap: break-word;
            display: inline;
        }
        
        @keyframes blinkCursor {
            0%, 100% { border-color: #3b82f6; }
            50% { border-color: transparent; }
        }
        
        /* Información del usuario */
        .user-info {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.08) 0%, rgba(96, 165, 250, 0.05) 100%);
            padding: 1.3rem 1.8rem;
            border-radius: 14px;
            margin-bottom: 1.8rem;
            border: 1px solid rgba(59, 130, 246, 0.15);
            opacity: 0;
            animation: infoSlideIn 0.7s ease-out 2.3s forwards;
            position: relative;
            overflow: hidden;
        }
        
        .user-info::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            animation: shimmer 3.5s infinite 2.5s;
        }
        
        @keyframes shimmer {
            0% { left: -100%; }
            100% { left: 100%; }
        }
        
        @keyframes infoSlideIn {
            0% {
                opacity: 0;
                transform: translateX(-30px);
            }
            100% {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        .user-info-item {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            color: #64748b;
            font-size: 0.95rem;
            margin: 0.4rem 0;
        }
        
        .user-info-item i {
            color: #3b82f6;
            font-size: 1.1rem;
            animation: iconPulse 2.5s ease-in-out infinite;
        }
        
        @keyframes iconPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.08); }
        }
        
        .user-info-item strong {
            color: #1e293b;
            font-weight: 600;
        }
        
        /* Barra de progreso */
        .progress-container {
            margin-top: 1.8rem;
            opacity: 0;
            animation: progressFadeIn 0.7s ease-out 2.8s forwards;
        }
        
        @keyframes progressFadeIn {
            0% {
                opacity: 0;
                transform: scale(0.95);
            }
            100% {
                opacity: 1;
                transform: scale(1);
            }
        }
        
        .progress-text {
            color: #64748b;
            font-size: 0.95rem;
            margin-bottom: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            font-weight: 500;
        }
        
        .progress-text i {
            animation: spinLoader 1.2s linear infinite;
            color: #3b82f6;
            font-size: 1rem;
        }
        
        @keyframes spinLoader {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        .progress-bar-container {
            width: 100%;
            height: 6px;
            background: rgba(226, 232, 240, 0.8);
            border-radius: 10px;
            overflow: hidden;
            position: relative;
            border: 1px solid rgba(203, 213, 225, 0.5);
        }
        
        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #3b82f6 0%, #60a5fa 100%);
            border-radius: 10px;
            width: 0%;
            animation: progressFill 2.3s cubic-bezier(0.4, 0, 0.2, 1) 2.8s forwards;
            position: relative;
            box-shadow: 0 0 12px rgba(59, 130, 246, 0.4);
        }
        
        .progress-bar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.5), transparent);
            animation: progressShimmer 1.8s infinite;
        }
        
        @keyframes progressShimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(200%); }
        }
        
        @keyframes progressFill {
            0% { width: 0%; }
            100% { width: 100%; }
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .success-container {
                padding: 3rem 2rem;
                max-width: 90%;
            }
            
            .welcome-text h1 {
                font-size: 1.6rem;
                line-height: 1.3;
            }
            
            .typewriter-container {
                min-height: 60px;
                padding: 0 0.5rem;
            }
            
            .typewriter {
                font-size: 1.1rem;
            }
            
            .logo-container {
                width: 120px;
                height: 120px;
                margin-bottom: 1.5rem;
            }
            
            .logo-circle {
                width: 120px;
                height: 120px;
            }
            
            .orbit-ring:nth-child(1) {
                width: 120px;
                height: 120px;
            }
            
            .orbit-ring:nth-child(2) {
                width: 150px;
                height: 150px;
                top: -15px;
                left: -15px;
            }
            
            .orbit-dot {
                animation: orbitDot 5s linear infinite;
            }
            
            @keyframes orbitDot {
                0% {
                    transform: rotate(0deg) translateX(60px) rotate(0deg);
                }
                100% {
                    transform: rotate(360deg) translateX(60px) rotate(-360deg);
                }
            }
        }
        
        @media (max-width: 500px) {
            .success-container {
                padding: 2rem 1.2rem;
                max-width: 95%;
                min-height: 380px;
            }
            
            .welcome-text h1 {
                font-size: 1.4rem;
                line-height: 1.3;
                margin-bottom: 0.3rem;
                padding: 0 0.5rem;
            }
            
            .typewriter-container {
                min-height: 55px;
                margin-bottom: 1.5rem;
                padding: 0 0.3rem;
            }
            
            .typewriter {
                font-size: 0.95rem;
                line-height: 1.4;
            }
            
            .logo-container {
                width: 100px;
                height: 100px;
                margin-bottom: 1.2rem;
            }
            
            .logo-circle {
                width: 100px;
                height: 100px;
            }
            
            .orbit-ring:nth-child(1) {
                width: 100px;
                height: 100px;
            }
            
            .orbit-ring:nth-child(2) {
                width: 130px;
                height: 130px;
                top: -15px;
                left: -15px;
            }
            
            .orbit-dot {
                width: 5px;
                height: 5px;
            }
            
            @keyframes orbitDot {
                0% {
                    transform: rotate(0deg) translateX(50px) rotate(0deg);
                }
                100% {
                    transform: rotate(360deg) translateX(50px) rotate(-360deg);
                }
            }
            
            .user-info {
                padding: 1rem 1.3rem;
                margin-bottom: 1.5rem;
            }
            
            .user-info-item {
                font-size: 0.85rem;
                flex-wrap: wrap;
            }
            
            .progress-text {
                font-size: 0.85rem;
            }
            
            .background-light {
                width: 500px;
                height: 500px;
            }
        }
        
        @media (max-width: 380px) {
            .success-container {
                padding: 1.8rem 1rem;
                min-height: 360px;
            }
            
            .welcome-text h1 {
                font-size: 1.2rem;
                padding: 0 0.3rem;
            }
            
            .typewriter-container {
                padding: 0 0.2rem;
            }
            
            .typewriter {
                font-size: 0.85rem;
                line-height: 1.4;
            }
            
            .logo-container {
                width: 90px;
                height: 90px;
            }
            
            .logo-circle {
                width: 90px;
                height: 90px;
            }
            
            .orbit-ring:nth-child(1) {
                width: 90px;
                height: 90px;
            }
            
            .orbit-ring:nth-child(2) {
                width: 120px;
                height: 120px;
            }
            
            .user-info-item {
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>
    <div class="grid-background"></div>
    
    <div class="background-light"></div>
    
    <div class="particles" id="particles"></div>
    
    <div class="success-container">
        <div class="logo-container">
            <div class="orbit-ring"></div>
            <div class="orbit-ring"></div>
            <div class="orbit-dot"></div>
            <div class="orbit-dot"></div>
            <div class="logo-circle">
                <img src="./logo_yopracticando.png" alt="Logo YoPracticando">
            </div>
        </div>
        
        <div class="welcome-text">
            <h1>¡Tu futuro profesional comienza aquí!</h1>
        </div>
        
        <div class="typewriter-container">
            <span class="typewriter" id="typewriter"></span>
        </div>
        
        <div class="user-info" id="userInfo" style="display: none;">
            <div class="user-info-item">
                <i class="fa-solid fa-user"></i>
                <span>Conectado como: <strong id="userName"><?php echo htmlspecialchars($nombre_completo ?? 'Usuario'); ?></strong></span>
            </div>
            <div class="user-info-item">
                <i class="fa-solid fa-briefcase"></i>
                <span>Tipo: <strong id="userType"><?php echo htmlspecialchars(ucfirst($_SESSION['tipo_usuario'] ?? 'N/A')); ?></strong></span>
            </div>
        </div>
        
        <div class="progress-container">
            <div class="progress-text">
                <i class="fa-solid fa-spinner"></i>
                <span>Redirigiendo a tu panel...</span>
            </div>
            <div class="progress-bar-container">
                <div class="progress-bar"></div>
            </div>
        </div>
    </div>

    <script>
        const successMessage = 'Bienvenido a YoPracticando';
        
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            const particleCount = 35;
            
            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                const size = Math.random() * 3 + 2;
                particle.style.width = size + 'px';
                particle.style.height = size + 'px';
                particle.style.left = Math.random() * 100 + '%';
                particle.style.animationDelay = Math.random() * 25 + 's';
                particle.style.animationDuration = (Math.random() * 20 + 20) + 's';
                particlesContainer.appendChild(particle);
            }
        }
        
        function typeWriter(text, element, speed = 70) {
            let i = 0;
            element.textContent = '';
            
            function type() {
                if (i < text.length) {
                    element.textContent += text.charAt(i);
                    i++;
                    setTimeout(type, speed);
                } else {
                    setTimeout(() => {
                        const userInfo = document.getElementById('userInfo');
                        userInfo.style.display = 'block';
                    }, 400);
                }
            }
            
            type();
        }
        
        window.addEventListener('load', function() {
            createParticles();
            
            setTimeout(() => {
                typeWriter(successMessage, document.getElementById('typewriter'), 70);
            }, 1800);
            
            setTimeout(() => {
                window.location.href = '<?php echo htmlspecialchars($_SESSION['redirect_url'] ?? 'mis_solicitudes.php'); ?>';
            }, 5200);
        });
    </script>
</body>
</html>
<?php
    } else {
        // --------------------------------------------------------
        // FALLO DE AUTENTICACIÓN: REDIRIGIR CON ERROR
        // --------------------------------------------------------
        if ($stmt !== null) {
            $stmt->close();
        }
        if ($conexion !== null) {
            $conexion->close();
        }
        
        // Error genérico por seguridad
        header("Location: iniciar_sesion.php?error=credenciales_invalidas");
        exit;
    }

} catch (Exception $e) {
    // --------------------------------------------------------
    // MANEJO DE EXCEPCIONES/ERRORES DE DB
    // --------------------------------------------------------
    if ($stmt !== null) {
        $stmt->close();
    }
    if ($conexion !== null) {
        $conexion->close();
    }
    
    // Para desarrollo, registrar el error
    error_log("Error de login: " . $e->getMessage());
    header("Location: iniciar_sesion.php?error=error_del_servidor");
    exit;
}
?>