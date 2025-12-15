<?php
// Asegúrate de que la sesión esté iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verifica que las variables de sesión de blogger existan antes de usarlas
$nombre_blogger = isset($_SESSION['blogger_nombre']) ? $_SESSION['blogger_nombre'] : 'Blogger';
$blogger_id = isset($_SESSION['blogger_id']) ? $_SESSION['blogger_id'] : '';
$blogger_foto_perfil = isset($_SESSION['blogger_foto_perfil']) ? $_SESSION['blogger_foto_perfil'] : '';

// Variable para guardar la ruta de la foto de perfil
$foto_perfil_path = '';

// Si es blogger, verificar foto de perfil
if (!empty($blogger_id)) {
    if (!empty($blogger_foto_perfil)) {
        $foto_perfil_path = $blogger_foto_perfil;
    } else {
        // Si no hay en sesión, intentamos obtenerlo de la base de datos
        if (file_exists('functions.php')) {
            require_once 'functions.php';
            $conexion = conectarDB();
            if ($conexion) {
                $query = "SELECT foto_perfil FROM bloggers WHERE id = ?";
                $stmt = $conexion->prepare($query);
                $stmt->bind_param("i", $blogger_id);
                $stmt->execute();
                $resultado = $stmt->get_result();
                
                if ($resultado->num_rows > 0) {
                    $datos = $resultado->fetch_assoc();
                    if (!empty($datos['foto_perfil'])) {
                        $foto_perfil_path = $datos['foto_perfil'];
                        $_SESSION['blogger_foto_perfil'] = $foto_perfil_path;
                    }
                }
                $stmt->close();
                $conexion->close();
            }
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

        /* Blogger-specific avatar styling */
        .blogger-avatar {
            border: 2px solid #dbeafe;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
        }

        .blogger-avatar i {
            color: white;
            font-size: 18px;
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

        /* Blogger-specific role styling */
        .blogger-role {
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

        /* Blogger-specific dropdown styling */
        .blogger-dropdown-item:hover {
            background-color: #eff6ff;
        }

        .dropdown-item i {
            width: 24px;
            margin-right: 12px;
            color: #2563eb;
        }

        .blogger-dropdown-item i {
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
                <div class="user-avatar blogger-avatar">
                    <?php if (!empty($foto_perfil_path)): ?>
                        <img src="<?php echo htmlspecialchars($foto_perfil_path); ?>" alt="Foto de perfil del blogger">
                    <?php else: ?>
                        <!-- Blogger icon -->
                        <i class="fas fa-pen-nib"></i>
                    <?php endif; ?>
                </div>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($nombre_blogger); ?></div>
                    <div class="user-role blogger-role">Blogger</div>
                </div>
                
                <!-- Dropdown Menu -->
                <div class="user-dropdown">
                    <!-- Menú para blogger -->
                    <a href="mis-blogs.php" class="dropdown-item blogger-dropdown-item">
                        <i class="fas fa-blog"></i>
                        <span>Mis blogs</span>
                    </a>
                    <a href="mi-perfil-blogger.php" class="dropdown-item blogger-dropdown-item">
                        <i class="fas fa-user"></i>
                        <span>Mi perfil</span>
                    </a>
                    <a href="cerrar_sesion.php" class="dropdown-item blogger-dropdown-item">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Cerrar sesión</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>