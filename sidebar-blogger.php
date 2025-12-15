<?php
// Asegúrate de que la sesión esté iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            height: 100%;
            width: 70px;
            background: #ffffff;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            transition: width 0.3s ease-in-out;
            overflow: hidden;
            z-index: 1000;
            border-right: 1px solid #e0e7ff;
        }

        .sidebar:hover {
            width: 250px;
        }

        .sidebar.pinned {
            width: 250px;
        }

        .logo-section {
            padding: 20px;
            border-bottom: 1px solid #e0e7ff;
            display: flex;
            align-items: center;
            height: 70px;
            position: relative;
        }

        .logo {
            width: 32px;
            height: 32px;
        }

        .logo-text {
            margin-left: 14px;
            white-space: nowrap;
            opacity: 0;
            transform: translateX(-10px);
            transition: all 0.3s;
            font-size: 16px;
            font-weight: 600;
            color: #000000;
        }

        .sidebar:hover .logo-text,
        .sidebar.pinned .logo-text {
            opacity: 1;
            transform: translateX(0);
        }

        .pin-sidebar {
            position: absolute;
            top: 15px;
            right: 15px;
            width: 30px;
            height: 30px;
            background-color: #f0f5ff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
            opacity: 0;
            transform: translateX(10px);
            color: #2563eb;
            border: 1px solid #e0e7ff;
        }

        .sidebar:hover .pin-sidebar,
        .sidebar.pinned .pin-sidebar {
            opacity: 1;
            transform: translateX(0);
        }

        .pin-sidebar:hover {
            background-color: #e0e7ff;
        }

        .pin-sidebar.active {
            background-color: #2563eb;
            color: white;
            border-color: #2563eb;
        }

        .nav-section {
            margin-top: 20px;
            display: flex;
            flex-direction: column;
            gap: 5px;
            padding: 0 10px;
        }

        .nav-item {
            position: relative;
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s;
            color: #000000;
            text-decoration: none;
            overflow: hidden;
        }

        .nav-item:hover {
            background-color: #e0e7ff;
            color: #2563eb;
        }

        .nav-icon {
            min-width: 30px;
            height: 20px;
            display: flex;
            justify-content: flex-start;
            align-items: center;
            font-size: 18px;
            color: #000000;
            transition: color 0.2s;
        }

        .nav-item:hover .nav-icon {
            color: #2563eb;
        }

        .nav-text {
            margin-left: 14px;
            white-space: nowrap;
            opacity: 0;
            transform: translateX(-10px);
            transition: all 0.3s;
            font-size: 14px;
            font-weight: 500;
            color: #000000;
        }

        .sidebar:hover .nav-text,
        .sidebar.pinned .nav-text {
            opacity: 1;
            transform: translateX(0);
        }

        /* Section for logout at bottom */
        .nav-section-bottom {
            margin-top: auto;
            padding: 10px;
            position: absolute;
            bottom: 20px;
            width: 100%;
        }

        /* Mobile styles */
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            top: 15px;
            left: 15px;
            width: 40px;
            height: 40px;
            background-color: #2563eb;
            color: white;
            border-radius: 50%;
            z-index: 1010;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        /* Media query for mobile */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                width: 250px;
                transition: transform 0.3s ease;
            }

            .sidebar.mobile-active {
                transform: translateX(0);
            }

            .sidebar .logo-text,
            .sidebar .nav-text {
                opacity: 1;
                transform: translateX(0);
            }

            .mobile-menu-toggle {
                display: flex;
            }

            .nav-section-bottom {
                display: none;
            }

            .pin-sidebar {
                display: none;
            }

            /* Overlay for when mobile menu is open */
            .mobile-overlay {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.5);
                z-index: 999;
            }

            .mobile-overlay.active {
                display: block;
            }

            /* Adjust content area */
            .contenedor-principal {
                left: 0 !important;
                padding-bottom: 20px !important;
            }
        }
    </style>
</head>
<body>
    <!-- Mobile menu toggle -->
    <div class="mobile-menu-toggle" id="mobileMenuToggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Mobile overlay for when sidebar is open -->
    <div class="mobile-overlay" id="mobileOverlay"></div>

    <div class="sidebar" id="sidebar">
        <div class="logo-section">
            <a href="mis-blogs.php" style="display: flex; align-items: center; text-decoration: none;">
                <img src="./Logooo Yp.png" alt="Logo" class="logo">
                <span class="logo-text">YoPracticando</span>
            </a>
            <div class="pin-sidebar" id="pinSidebar" title="Fijar sidebar">
                <i class="fas fa-thumbtack"></i>
            </div>
        </div>

        <nav class="nav-section">
            <!-- Mis blogs -->
            <a href="mis-blogs.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-blog"></i>
                </div>
                <span class="nav-text">Mis blogs</span>
            </a>

            <!-- Mi perfil -->
            <a href="mi-perfil-blogger.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-user"></i>
                </div>
                <span class="nav-text">Mi perfil</span>
            </a>
        </nav>

        <!-- Bottom section for logout -->
        <div class="nav-section-bottom">
            <a href="./cerrar_sesion.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-sign-out-alt"></i>
                </div>
                <span class="nav-text">Cerrar sesión</span>
            </a>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sidebar');
            const pinButton = document.getElementById('pinSidebar');
            const mobileMenuToggle = document.getElementById('mobileMenuToggle');
            const mobileOverlay = document.getElementById('mobileOverlay');
            
            // Check if we're on mobile
            const isMobile = window.innerWidth <= 768;
            
            // Load sidebar state from localStorage (only for desktop)
            if (!isMobile) {
                const isPinned = localStorage.getItem('sidebarBloggerPinned') === 'true';
                
                if (isPinned) {
                    sidebar.classList.add('pinned');
                    pinButton.classList.add('active');
                }
            }
            
            // Handle pin button click (desktop only)
            pinButton.addEventListener('click', function() {
                sidebar.classList.toggle('pinned');
                pinButton.classList.toggle('active');
                
                // Save state to localStorage
                const newPinnedState = sidebar.classList.contains('pinned');
                localStorage.setItem('sidebarBloggerPinned', newPinnedState);
                
                // Adjust main container
                const contenedorPrincipal = document.querySelector('.contenedor-principal');
                if (contenedorPrincipal) {
                    if (newPinnedState) {
                        contenedorPrincipal.style.left = '250px';
                    } else {
                        contenedorPrincipal.style.left = '70px';
                    }
                }
            });
            
            // Mobile menu toggle
            mobileMenuToggle.addEventListener('click', function() {
                sidebar.classList.toggle('mobile-active');
                mobileOverlay.classList.toggle('active');
                
                // Change icon based on state
                const icon = mobileMenuToggle.querySelector('i');
                if (sidebar.classList.contains('mobile-active')) {
                    icon.classList.remove('fa-bars');
                    icon.classList.add('fa-times');
                } else {
                    icon.classList.remove('fa-times');
                    icon.classList.add('fa-bars');
                }
            });
            
            // Close mobile menu when clicking overlay
            mobileOverlay.addEventListener('click', function() {
                sidebar.classList.remove('mobile-active');
                mobileOverlay.classList.remove('active');
                
                const icon = mobileMenuToggle.querySelector('i');
                icon.classList.remove('fa-times');
                icon.classList.add('fa-bars');
            });
            
            // Handle window resize
            window.addEventListener('resize', function() {
                const currentIsMobile = window.innerWidth <= 768;
                
                // If switching between mobile and desktop, adjust accordingly
                if (currentIsMobile !== isMobile) {
                    location.reload(); // Simple way to handle the transition
                }
            });
            
            // If the sidebar is pinned and we're on desktop, adjust main container initially
            if (!isMobile && sidebar.classList.contains('pinned')) {
                const contenedorPrincipal = document.querySelector('.contenedor-principal');
                if (contenedorPrincipal) {
                    contenedorPrincipal.style.left = '250px';
                }
            }
            
            // Close mobile sidebar when a nav item is clicked
            document.querySelectorAll('.nav-item').forEach(item => {
                item.addEventListener('click', function() {
                    if (isMobile) {
                        sidebar.classList.remove('mobile-active');
                        mobileOverlay.classList.remove('active');
                        
                        const icon = mobileMenuToggle.querySelector('i');
                        icon.classList.remove('fa-times');
                        icon.classList.add('fa-bars');
                    }
                });
            });
        });
    </script>
</body>
</html>