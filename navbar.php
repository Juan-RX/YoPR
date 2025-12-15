<?php require_once __DIR__.'/cache_buster.php';

// Verificar si hay una sesión activa - ESTO DEBE IR AL PRINCIPIO DEL ARCHIVO
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Preparar variable para usarla después en el HTML
$botones_auth = '';
if (isset($_SESSION['usuario_id'])) {
    // Capturamos el output del userbar en una variable
    ob_start();
    include 'userbar.php';
    $botones_auth = ob_get_clean();
} else {
    $botones_auth = '
        <a href="./iniciar_sesion.php" class="login-button">Iniciar Sesión</a>
        <a href="./registro.php" class="create-button">Registrarse</a>
    ';
}

// Preparar contenido del sidebar header para usuarios logueados
$sidebar_header_content = '';
if (isset($_SESSION['usuario_id'])) {
    // Capturamos el output del userbar para el sidebar en una variable
    ob_start();
    include 'userbar.php';
    $sidebar_header_content = ob_get_clean();
} else {
    $sidebar_header_content = '
        <div style="display: flex; flex-direction: column; gap: 10px; width: 100%;">
            <a href="./iniciar_sesion.php" style="text-decoration: none; color: #2563eb; font-weight: 500;">Iniciar Sesión</a>
            <a href="./registro.php" style="text-decoration: none; color: #2563eb; font-weight: 500;">Registrarse</a>
        </div>
    ';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" href="./Logooo Yp.png" type="image/png">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: "-apple-system", BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            
        }

        .navbar {
            position: sticky;
            top: 0;
            width: 100%;
            background-color: white;
            z-index: 100; /* Asegura que el nav esté por encima de otros elementos */
        }

        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            height: 64px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 1rem;
        }

        .nav-left {
            display: flex;
            align-items: center;
            gap: 21rem;
        }

        /* Estilos para el logo */
        .logo-container {
            width: 120px;
            height: 40px;
            display: flex;
            align-items: center;
        }

        .logo-container img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .nav-links a {
            text-decoration: none;
            font-size: 1rem;
            margin-right: 2rem;
            
        }

        .nav-links a:first-child {
            color:rgb(0, 0, 0);
            font-weight: 500;
        }

        .nav-links a:nth-child(2) {
            color:rgb(0, 0, 0);
            font-weight: 500;
        }

        .nav-links a:nth-child(3) {
            color:rgb(0, 0, 0);
            font-weight: 500;
        }

        .nav-links a:last-child {
            color:rgb(0, 0, 0);
            font-weight: 500;
        }

        .nav-links a:hover {
            color: #2563eb; /* Color azul al pasar el mouse */
        }   

        .nav-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        /* Botón de login con borde */
        .login-button {
            color: #2563eb;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border: 1px solid #2563eb;
            border-radius: 0.375rem;
            font-size: 1rem;
            font-weight: 500;
            transition: all 0.2s ease;
            background-color: transparent;
        }

        .login-button:hover {
            background-color: #2563eb;
            color: white;
        }

        /* Botón de registro (mantener el estilo original) */
        .create-button {
            background-color: #2563eb;
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            font-size: 1rem;
            font-weight: 500;
            transition: background-color 0.2s ease;
        }

        .create-button:hover {
            background-color: #1d4ed8;
        }
        



        /* Agrega estos estilos en tu sección de <style> */
        .menu-toggle {
            display: none;
            cursor: pointer;
            padding: 10px;
        }
        
        .menu-toggle span {
            display: block;
            width: 22px;
            height: 3px;
            background-color: #333;
            margin: 5px 0;
            transition: 0.3s;
        }
        
        .sidebar {
            position: fixed;
            top: 0;
            left: -100%;
            width: 250px;
            height: 100vh;
            background-color: white;
            padding: 20px;
            transition: 0.3s ease-in-out;
            z-index: 1000;
            box-shadow: 2px 0 5px rgba(0,0,0,0.1);
        }
        
        .sidebar.active {
            left: 0;
        }
        
        .sidebar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        /* Nuevos estilos para cuando el userbar esté en el sidebar */
        .sidebar-header .userbar-container {
            padding: 0;
            margin: 0;
            width: 100%;
            justify-content: flex-start;
        }
        
        .sidebar-header .userbar {
            justify-content: flex-start;
            margin-right: auto; /* Empuja el contenido hacia la izquierda */
            padding-left: 0;
            width: 80%; /* Limitar el ancho para dejar espacio para el botón cerrar */
        }
        
        .sidebar-header .notification-icon {
            margin-left: 0;
        }
        
        .sidebar-header .user-dropdown {
            left: 0;
            right: auto; /* Asegura que el dropdown se abra correctamente */
        }
        
        .close-sidebar {
            cursor: pointer;
            font-size: 35px;
            margin-left: auto; /* Empuja el botón hacia la derecha */
        }
        
        .sidebar-links {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .sidebar-links a {
            text-decoration: none;
            color: #333;
            font-size: 1rem;
            padding: 10px 0;
            transition: color 0.2s;
        }
        
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            opacity: 0;
            visibility: hidden;
            transition: 0.3s;
            z-index: 999;
        }
        
        .overlay.active {
            opacity: 1;
            visibility: visible;
        }
        
        /* Estilos para móvil (menos de 767px) */
        @media (max-width: 767px) {
            .nav-container {
                height: 64px;
                padding: 0 1rem;
                position: relative;
                justify-content: center; /* Cambiado para centrar el contenido */
                align-items: center;
            }
        
            .nav-left {
                width: auto;
                gap: 1rem;
                position: static; /* Cambio para permitir posicionamiento del menu-toggle */
            }
        
            .nav-links, .nav-right {
                display: none;
            }
        
            .logo-container {
                width: 100px;
                height: 35px;
            }
        
            .menu-toggle {
                display: block;
                position: absolute; /* Posicionamiento absoluto */
                left: 1rem; /* Fijo a la izquierda */
                top: 50%;
                transform: translateY(-50%);
            }
        }
        
        /* Estilos para todas las tablets (768px hasta 1024px) */
        @media (min-width: 768px) and (max-width: 1024px) {
            .nav-container {
                height: 64px;
                padding: 0 1rem;
                position: relative;
                justify-content: center; /* Centrar el contenido en tablets también */
            }
        
            .nav-left {
                width: auto;
                gap: 1rem;
            }
        
            .nav-links, .nav-right {
                display: none;
            }
        
            .logo-container {
                width: 100px;
                height: 35px;
            }
        
            .menu-toggle {
                display: block;
                position: absolute; /* Posicionamiento absoluto */
                left: 1rem; /* Fijo a la izquierda */
                top: 50%;
                transform: translateY(-50%);
            }
        
            /* Mantener el sidebar para tablets */
            .sidebar {
                padding-top: 10px;
            }
        
            .sidebar-header {
                padding: 10px 0;
                margin-bottom: 10px;
            }
        
            .sidebar-logo {
                width: 120px;
                height: 40px;
                margin-bottom: 15px;
            }
        
            .sidebar-buttons {
                display: flex;
                flex-direction: column;
                gap: 10px;
                margin-top: 20px;
                padding: 0 10px;
            }
        }
        
        /* Estilos para desktop (más de 1024px) */
        @media (min-width: 1025px) {
            .menu-toggle {
                display: none;
            }
        
            .nav-links {
                display: flex;
            }
        
            .nav-right {
                display: flex;
            }
        }
        
        

    </style>
</head>
<body>
    <nav class="navbar">

        <div class="nav-container">
            
            <div class="nav-left">

            <div class="menu-toggle">
    <span></span>
    <span></span>
    <span></span>
</div>

                <!-- Contenedor para el logo -->
                <div class="logo-container">
                    <a href="./index.php">
                        <img src="./logo_yopracticando.png" alt="Logo">
                    </a>
                </div>

                <div class="nav-links">
                    <a href="./index.php">Inicio</a>
                    <a href="./vacantes.php">Vacantes</a>
                    <a href="./listado_empresas.php">Empresas</a>
                    <a href="./blog.php">Blog</a>
                </div>
                
            </div>

            <div class="nav-right"
                 style="<?php echo isset($_SESSION['usuario_id']) ? 'transform:translateY(-10px);' : ''; ?>">
              <?php echo $botones_auth; ?>
            </div>

        </div>
    </nav>

    <div class="overlay"></div>
<div class="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-userbar-wrapper" style="display: flex; width: 100%; align-items: center;">
            <?php echo $sidebar_header_content; ?>
            <span class="close-sidebar">×</span>
        </div>
    </div>
    <!-- Replace the sidebar-links div in navbar.php with this code -->
<div class="sidebar-links">
    <a href="./index.php">Inicio</a>
    <a href="./vacantes.php">Vacantes</a>
    <a href="./listado_empresas.php">Empresas</a>
    <a href="./blog.php">Blog</a>
    <?php if(isset($_SESSION['usuario_id'])): ?>
        <?php if(isset($_SESSION['tipo_usuario']) && $_SESSION['tipo_usuario'] == 'empresa'): ?>
            <!-- Menú para empresas -->
            <a href="./dashboard.php">Dashboard</a>
            <a href="./mi-empresa.php">Mi empresa</a>
            <a href="./mis-vacantes.php">Mis vacantes</a>
            <a href="./ajustes.php">Ajustes</a>
            <a href="./cerrar_sesion.php">Cerrar sesión</a>
        <?php else: ?>
            <!-- Menú para alumnos -->
            <a href="./perfil.php">Perfil</a>
            <a href="./mis_solicitudes.php">Mis solicitudes</a>
            <a href="./favoritos.php">Favoritos</a>
            <a href="./ajustes.php">Ajustes</a>
            <a href="./cerrar_sesion.php">Cerrar sesión</a>
        <?php endif; ?>
    <?php endif; ?>
</div>
</div>

    <!-- Sidebar -->
<script>
    const menuToggle = document.querySelector('.menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    const overlay = document.querySelector('.overlay');
    const closeSidebar = document.querySelector('.close-sidebar');

    menuToggle.addEventListener('click', () => {
        sidebar.classList.add('active');
        overlay.classList.add('active');
    });

    function closeSidebarMenu() {
        sidebar.classList.remove('active');
        overlay.classList.remove('active');
    }

    closeSidebar.addEventListener('click', closeSidebarMenu);
    overlay.addEventListener('click', closeSidebarMenu);
</script>
</body>
</html>