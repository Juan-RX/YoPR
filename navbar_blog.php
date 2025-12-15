<?php require_once __DIR__.'/cache_buster.php';

// Verificar si hay una sesión activa
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Preparar variable para usarla después en el HTML
$botones_auth = '';
if (isset($_SESSION['usuario_id'])) {
    ob_start();
    include 'userbar.php';
    $botones_auth = ob_get_clean();
} else {
    $botones_auth = '
        <a href="./iniciar_sesion.php" class="login-button">Iniciar Sesión</a>
        <a href="./registro.php" class="create-button">Registrarse</a>
    ';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="icon" href="./Logooo Yp.png" type="image/png">

<style>
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
        font-family: "-apple-system", BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }

    /* --- ESTILOS DE ESCRITORIO (ORIGINALES) --- */
    .navbar {
        position: sticky;
        top: 0;
        width: 100%;
        background-color: white;
        z-index: 100;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05); /* Agregué una sombra sutil para mejor estética */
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
        color: rgb(0, 0, 0);
        font-weight: 500;
    }

    .nav-links a:hover {
        color: #2563eb;
    }

    .nav-right {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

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

    /* --- ESTILOS PARA EL NAVBAR MÓVIL (NUEVO) --- */
    
    /* Por defecto oculto en escritorio */
    .mobile-navbar {
        display: none; 
    }

    /* MEDIA QUERY PARA MÓVILES */
    @media (max-width: 768px) {
        /* 1. Ocultamos el navbar de escritorio completo */
        .navbar {
            display: none !important;
        }

        /* 2. Mostramos y estilizamos el navbar móvil */
        .mobile-navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: white;
            padding: 10px 20px;
            position: sticky;
            top: 0;
            z-index: 1000;
            width: 100%;
            height: 60px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .mobile-menu-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #333;
            cursor: pointer;
            padding: 5px;
            display: flex;
            align-items: center;
        }

        .mobile-logo {
            height: 35px; /* Tamaño ajustado para móvil */
            width: auto;
            object-fit: contain;
        }

        /* Espaciador para asegurar que el logo quede perfectamente centrado */
        .mobile-spacer {
            width: 32px; 
        }
    }
</style>
</head>
<body>

    <div class="mobile-navbar">
        <button class="mobile-menu-btn" id="mobile-menu-trigger">
            <i class="fas fa-bars"></i>
        </button>
        
        <a href="./index.php">
            <img src="./logo_yopracticando.png" alt="Logo" class="mobile-logo">
        </a>

        <div class="mobile-spacer"></div>
    </div>

    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-left">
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

    <script>
        document.getElementById('mobile-menu-trigger').addEventListener('click', function() {
            console.log('Menú hamburguesa clickeado');
        });
    </script>
</body>
</html>