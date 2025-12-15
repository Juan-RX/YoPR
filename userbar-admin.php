<?php
// Asegúrate de que la sesión esté iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verifica que las variables de sesión existan antes de usarlas
$nombre_usuario = isset($_SESSION['nombre_usuario']) ? $_SESSION['nombre_usuario'] : 'Administrador';
$tipo_usuario = isset($_SESSION['tipo_usuario']) ? $_SESSION['tipo_usuario'] : '';
$admin_id = isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : '';

// Determinar el rol - priorizar admin
if (!empty($admin_id) || $tipo_usuario == 'admin') {
    $role = 'Administrador';
} else {
    $role = ($tipo_usuario == 'empresa') ? 'Empresa' : 'Estudiante';
}

// Variable para guardar la ruta del logo o avatar
$avatar_path = '';

// Si es admin, usar icono por defecto
if (!empty($admin_id) || $tipo_usuario == 'admin') {
    $avatar_path = ''; // Usar icono por defecto para admin
} else {
    // Lógica existente para empresas y estudiantes
    if (isset($_SESSION['logo_path']) && !empty($_SESSION['logo_path'])) {
        $avatar_path = $_SESSION['logo_path'];
    } else {
        // Si no hay en sesión, intentamos obtenerlo de la base de datos
        if ($tipo_usuario == 'empresa' && isset($_SESSION['usuario_id'])) {
            require_once 'functions.php';
            $conexion = conectarDB();
            $usuario_id = $_SESSION['usuario_id'];
            $query = "SELECT logo FROM empresas WHERE usuario_id = ?";
            $stmt = $conexion->prepare($query);
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $resultado = $stmt->get_result();
            
            if ($resultado->num_rows > 0) {
                $datos = $resultado->fetch_assoc();
                if (!empty($datos['logo'])) {
                    $avatar_path = $datos['logo'];
                    $_SESSION['logo_path'] = $avatar_path;
                }
            }
            $stmt->close();
            $conexion->close();
        }
    }

    // Verificar si hay foto de perfil para alumnos
    if (!isset($_SESSION['foto_perfil']) && isset($_SESSION['usuario_id']) && $tipo_usuario != 'empresa') {
        require_once 'functions.php';
        $conexion = conectarDB();
        $usuario_id = $_SESSION['usuario_id'];
        $query = "SELECT foto FROM perfil_infob WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if ($resultado->num_rows > 0) {
            $datos = $resultado->fetch_assoc();
            if (!empty($datos['foto'])) {
                $fotoPath = $datos['foto'];
                if (strpos($fotoPath, 'cv_y_fotos/') !== 0) {
                    $fotoPath = 'cv_y_fotos/' . $fotoPath;
                }
                $_SESSION['foto_perfil'] = $fotoPath;
            }
        }
        $stmt->close();
        $conexion->close();
    }

    // Asegurarse de que la foto de perfil tenga el prefijo correcto
    $foto_perfil = '';
    if (isset($_SESSION['foto_perfil']) && !empty($_SESSION['foto_perfil'])) {
        $foto_perfil = $_SESSION['foto_perfil'];
        if (strpos($foto_perfil, 'cv_y_fotos/') !== 0) {
            $foto_perfil = 'cv_y_fotos/' . $foto_perfil;
            $_SESSION['foto_perfil'] = $foto_perfil;
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
       .userbar-container {
    display: flex;
    justify-content: flex-end;
    width: 100%;
    margin: 0;
    padding: 20px 30px 0;
    position: relative;
    z-index: 900;
}

        .userbar {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            position: relative;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            overflow: hidden;
            border: 2px solid #e0e7ff;
            background-color: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Admin-specific avatar styling - Cambiado a azul */
        .admin-avatar {
            border: 2px solid #dbeafe;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
        }

        .admin-avatar i {
            color: white;
            font-size: 20px;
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

        /* Admin-specific role styling - Cambiado a azul */
        .admin-role {
            color: #2563eb;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.5px;
        }

        /* Dropdown menu styles */
        .user-dropdown {
            position: absolute;
            top: calc(100% + 5px);
            right: 0;
            width: 220px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-top: 5px;
            opacity: 0;
            visibility: hidden;
            overflow: hidden;
            z-index: 1000;
            transition: all 0.3s ease;
            transform: translateY(-10px);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            transition: background-color 0.2s;
            color: #000000;
            text-decoration: none;
            cursor: pointer;
            position: relative;
        }

        .dropdown-item:hover {
            background-color: #f0f5ff;
        }

        /* Admin-specific dropdown styling - Cambiado a azul */
        .admin-dropdown-item:hover {
            background-color: #eff6ff;
        }

        .dropdown-item i {
            width: 24px;
            margin-right: 12px;
            color: #2563eb;
        }

        .admin-dropdown-item i {
            color: #2563eb;
        }

        .dropdown-item span {
            font-size: 14px;
            font-weight: 500;
        }

        /* Show dropdown on hover */
        .user-profile:hover .user-dropdown {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        
        /* Creating a hover area to prevent menu from closing */
        .user-profile::after {
            content: '';
            position: absolute;
            height: 20px;
            width: 100%;
            bottom: -20px;
            left: 0;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .user-info {
                display: none;
            }
            
            .user-dropdown {
                right: -20px;
            }
        }
    </style>
</head>
<body>
    <div class="userbar-container">
        <div class="userbar">
            <div class="user-profile">
                <div class="user-avatar <?php echo (!empty($admin_id) || $tipo_usuario == 'admin') ? 'admin-avatar' : ''; ?>">
                    <?php if (!empty($admin_id) || $tipo_usuario == 'admin'): ?>
                        <!-- Admin icon -->
                        <i class="fas fa-shield-halved"></i>
                    <?php elseif ($tipo_usuario == 'empresa' && !empty($avatar_path)): ?>
                        <img src="<?php echo htmlspecialchars($avatar_path); ?>" alt="Logo de la empresa">
                    <?php elseif (!empty($foto_perfil)): ?>
                        <img src="<?php echo htmlspecialchars($foto_perfil); ?>" alt="Foto de perfil">
                    <?php else: ?>
                        <i class="fas fa-user-circle" style="font-size: 40px; color: #ccc;"></i>
                    <?php endif; ?>
                </div>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($nombre_usuario); ?></div>
                    <div class="user-role <?php echo (!empty($admin_id) || $tipo_usuario == 'admin') ? 'admin-role' : ''; ?>">
                        <?php echo htmlspecialchars($role); ?>
                    </div>
                </div>
                
                <!-- Dropdown Menu -->
                <div class="user-dropdown">
                    <?php if (!empty($admin_id) || $tipo_usuario == 'admin'): ?>
                        <!-- Menú para admin -->
                        <a href="panel-admin.php" class="dropdown-item admin-dropdown-item">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Panel</span>
                        </a>
                        <a href="analiticas-admin.php" class="dropdown-item admin-dropdown-item">
                            <i class="fas fa-chart-bar"></i>
                            <span>Analíticas</span>
                        </a>
                        <a href="cerrar_sesion.php" class="dropdown-item admin-dropdown-item">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Cerrar sesión</span>
                        </a>
                    <?php elseif ($tipo_usuario == 'empresa'): ?>
                        <!-- Menú para empresas -->
                        <a href="index.php" class="dropdown-item">
                            <i class="fas fa-home"></i>
                            <span>Inicio</span>
                        </a>
                        <a href="mi-empresa.php" class="dropdown-item">
                            <i class="fas fa-building"></i>
                            <span>Mi empresa</span>
                        </a>
                        <a href="mis-vacantes.php" class="dropdown-item">
                            <i class="fas fa-briefcase"></i>
                            <span>Mis vacantes</span>
                        </a>
                        <a href="ajustes.php" class="dropdown-item">
                            <i class="fas fa-cog"></i>
                            <span>Ajustes</span>
                        </a>
                        <a href="chat.php" class="dropdown-item">
                            <i class="fas fa-comments"></i>
                            <span>Mensajes</span>
                        </a>
                        <a href="cerrar_sesion.php" class="dropdown-item">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Cerrar sesión</span>
                        </a>
                    <?php else: ?>
                        <!-- Menú para alumnos -->
                        <a href="index.php" class="dropdown-item">
                            <i class="fas fa-home"></i>
                            <span>Inicio</span>
                        </a>
                        <a href="vacantes.php" class="dropdown-item">
                            <i class="fas fa-search"></i>
                            <span>Vacantes</span>
                        </a>
                        <a href="listado_empresas.php" class="dropdown-item">
                            <i class="fas fa-building"></i>
                            <span>Empresas</span>
                        </a>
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
</body>
</html>