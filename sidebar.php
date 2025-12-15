<?php
// Asegúrate de que la sesión esté iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verifica que la variable de sesión exista antes de usarla
$tipo_usuario = isset($_SESSION['tipo_usuario']) ? $_SESSION['tipo_usuario'] : '';
?>

<?php
// Inyecta estilos una única vez, aunque el archivo se incluya en varias páginas
if (!defined('SIDEBAR_STYLES_EMBEDDED')): define('SIDEBAR_STYLES_EMBEDDED', true); ?>
<style>
    * { box-sizing: border-box; }

    .sidebar {
        position: fixed;
        left: 0;
        top: 0;
        height: 100%;
        width: 70px;
        background: #ffffff;
        box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
        transition: width 0.3s ease-in-out;
        overflow-y: auto;
        overflow-x: hidden;
        z-index: 1000;
        border-right: 1px solid #e0e7ff;
    }
    .sidebar:hover { width: 250px; }
    .sidebar.pinned { width: 250px; }

    .logo-section {
        padding: 20px;
        border-bottom: 1px solid #e0e7ff;
        display: flex;
        align-items: center;
        height: 70px;
        position: relative;
    }
    .logo { width: 32px; height: 32px; }
    .logo-text {
        margin-left: 14px; white-space: nowrap; opacity: 0;
        transform: translateX(-10px); transition: all 0.3s;
        font-size: 16px; font-weight: 600; color: #000000;
    }
    .sidebar:hover .logo-text, .sidebar.pinned .logo-text { opacity: 1; transform: translateX(0); }

    .pin-sidebar {
        position: absolute; top: 15px; right: 15px; width: 30px; height: 30px;
        background-color: #f0f5ff; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        cursor: pointer; transition: all 0.2s; opacity: 0; transform: translateX(10px);
        color: #2563eb; border: 1px solid #e0e7ff;
    }
    .sidebar:hover .pin-sidebar, .sidebar.pinned .pin-sidebar { opacity: 1; transform: translateX(0); }
    .pin-sidebar:hover { background-color: #e0e7ff; }
    .pin-sidebar.active { background-color: #2563eb; color: white; border-color: #2563eb; }

    .nav-section {
        margin-top: 20px; display: flex; flex-direction: column; gap: 5px;
        padding: 0 10px; padding-bottom: 80px;
    }
    .nav-item {
        position: relative; display: flex; align-items: center; padding: 12px 15px;
        border-radius: 10px; cursor: pointer; transition: all 0.2s;
        color: #000000; text-decoration: none; overflow: hidden;
    }
    .nav-item:hover { background-color: #e0e7ff; color: #2563eb; }
    .nav-item.active { background-color: #2563eb; color: white; }
    .nav-icon {
        min-width: 30px; height: 20px; display: flex; justify-content: flex-start;
        align-items: center; font-size: 18px; color: #000000; transition: color 0.2s;
    }
    .nav-item:hover .nav-icon { color: #2563eb; }
    .nav-item.active .nav-icon, .nav-item.active:hover .nav-icon { color: white; }
    .nav-text {
        margin-left: 14px; white-space: nowrap; opacity: 0; transform: translateX(-10px);
        transition: all 0.3s; font-size: 14px; font-weight: 500; color: #000000;
    }
    /* CORRECCIÓN: Hacer que el texto sea blanco cuando está activo */
    .nav-item.active .nav-text,
    .nav-item.active:hover .nav-text { 
        color: white; 
    }
    .sidebar:hover .nav-text, .sidebar.pinned .nav-text { opacity: 1; transform: translateX(0); }

    .nav-submenu { 
        display: none; 
        flex-direction: column; 
        margin-left: 44px; 
        border-left: 2px solid #e0e7ff; 
        padding-left: 15px; 
        margin-top: 5px; 
        margin-bottom: 10px; 
        opacity: 0; 
        transition: opacity 0.3s ease; 
    }
    .nav-submenu.show { display: flex; }
    .sidebar:hover .nav-submenu.show, 
    .sidebar.pinned .nav-submenu.show { opacity: 1; }
    .nav-submenu-item {
        display: flex; align-items: center; padding: 8px 15px; border-radius: 8px;
        cursor: pointer; transition: all 0.2s; color: #6b7280; text-decoration: none; margin-bottom: 3px; font-size: 13px;
    }
    .nav-submenu-item:hover { background-color: #f3f4f6; color: #2563eb; }
    .nav-submenu-item.active { background-color: #2563eb; color: white; }
    .nav-submenu-icon { min-width: 16px; height: 16px; display: flex; justify-content: center; align-items: center; font-size: 12px; margin-right: 10px; }

    .nav-item.has-submenu { margin-bottom: 0; }
    .nav-item.has-submenu::after {
        content: '\f107'; font-family: 'Font Awesome 6 Free'; font-weight: 900;
        position: absolute; right: 15px; font-size: 12px; opacity: 0; transition: all 0.3s; transform: rotate(0deg);
    }
    .sidebar:hover .nav-item.has-submenu::after, .sidebar.pinned .nav-item.has-submenu::after { opacity: 1; }
    .nav-item.has-submenu.submenu-open::after { transform: rotate(180deg); }

    .nav-section-bottom { margin-top: auto; padding: 10px; position: absolute; bottom: 20px; width: 100%; }

    .mobile-menu-toggle {
        display: none; position: fixed; top: 15px; left: 15px; width: 40px; height: 40px;
        background-color: #2563eb; color: white; border-radius: 50%; z-index: 1010;
        align-items: center; justify-content: center; cursor: pointer; box-shadow: 0 2px 10px rgba(0,0,0,0.2);
    }
    @media (max-width: 768px) {
        .sidebar { transform: translateX(-100%); width: 250px; transition: transform 0.3s ease; }
        .sidebar.mobile-active { transform: translateX(0); }
        .sidebar .logo-text, .sidebar .nav-text { opacity: 1; transform: translateX(0); }
        .sidebar .nav-submenu.show { display: flex; opacity: 1; }
        .sidebar .nav-item.has-submenu::after { opacity: 1; }
        .mobile-menu-toggle { display: flex; }
        .nav-section-bottom { display: none; }
        .pin-sidebar { display: none; }
        .mobile-overlay {
            display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.5); z-index: 1000;
        }
        .mobile-overlay.active { display: block; }
        .contenedor-principal { left: 0 !important; padding-bottom: 20px !important; }
    }
        
        @media (max-width: 768px) {
      /* La sidebar y el overlay deben estar por ENCIMA de cualquier header móvil */
      .sidebar {
        transform: translateX(-100%);
        width: 250px;
        transition: transform 0.3s ease;
        z-index: var(--z-sidebar, 3001); /* << subimos la capa */
      }
      .sidebar.mobile-active { transform: translateX(0); }
    
      .mobile-overlay {
        display: none;
        position: fixed; top: 0; left: 0; width: 100%; height: 100%;
        background: rgba(0,0,0,0.5);
        z-index: var(--z-overlay, 3000);  /* << por debajo de la sidebar, por encima del resto */
      }
      .mobile-overlay.active { display: block; }
    
      /* El botón hamburguesa por encima para poder cerrar/abrir */
      .mobile-menu-toggle{
        z-index: var(--z-toggle, 3002);
      }
    }
</style>
<?php endif; ?>

<!-- MARCAUP DE LA SIDEBAR -->
<div class="mobile-menu-toggle" id="mobileMenuToggle">
    <i class="fas fa-bars"></i>
</div>
<div class="mobile-overlay" id="mobileOverlay"></div>

<div class="sidebar" id="sidebar">
    <div class="logo-section">
        <a href="index.php" style="display: flex; align-items: center; text-decoration: none;">
            <img src="./Logooo Yp.png" alt="Logo" class="logo">
            <span class="logo-text">YoPracticando</span>
        </a>
        <div class="pin-sidebar" id="pinSidebar">
            <i class="fas fa-thumbtack"></i>
        </div>
    </div>

    <nav class="nav-section">
        <?php if ($tipo_usuario === 'empresa'): ?>
            <a href="dashboard.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-chart-line"></i></div>
                <span class="nav-text">Dashboard</span>
            </a>
            <a href="chat.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'chat.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-comments"></i></div>
                <span class="nav-text">Mensajes</span>
            </a>
            <a href="mis-vacantes.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-briefcase"></i></div>
                <span class="nav-text">Mis vacantes</span>
            </a>
            <a href="mi-empresa.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'mi-empresa.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-building"></i></div>
                <span class="nav-text">Mi empresa</span>
            </a>
            <a href="mis_evaluaciones.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'evaluaciones.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-clipboard-check"></i></div>
                <span class="nav-text">Evaluaciones</span>
            </a>
            <a href="planes.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'planes.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-star"></i></div>
                <span class="nav-text">Planes</span>
            </a>
            <div class="nav-item has-submenu <?php echo (basename($_SERVER['PHP_SELF']) == 'facturacion.php' || basename($_SERVER['PHP_SELF']) == 'historial-pagos.php') ? 'active' : ''; ?>" onclick="toggleSubmenu(this, event)">
                <div class="nav-icon"><i class="fas fa-file-invoice"></i></div>
                <span class="nav-text">Facturación</span>
            </div>
            <div class="nav-submenu" id="facturacion-submenu">
                <a href="historial-pagos.php" class="nav-submenu-item <?php echo basename($_SERVER['PHP_SELF']) == 'historial-pagos.php' ? 'active' : ''; ?>">
                    <div class="nav-submenu-icon"><i class="fas fa-history"></i></div>
                    <span>Historial de pagos</span>
                </a>
            </div>
            <a href="ajustes.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'ajustes.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-cog"></i></div>
                <span class="nav-text">Ajustes</span>
            </a>
        <?php else: ?>
            <a href="index.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-home"></i></div>
                <span class="nav-text">Inicio</span>
            </a>
            <a href="perfil.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'perfil.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-user"></i></div>
                <span class="nav-text">Perfil</span>
            </a>
            <a href="chat.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'chat.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-comments"></i></div>
                <span class="nav-text">Mensajes</span>
            </a>
            <a href="vacantes.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'vacantes.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-briefcase"></i></div>
                <span class="nav-text">Vacantes</span>
            </a>
            <a href="listado_empresas.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'listado_empresas.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-building"></i></div>
                <span class="nav-text">Empresas</span>
            </a>
            <a href="mis_solicitudes.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'mis_solicitudes.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-file-alt"></i></div>
                <span class="nav-text">Mis solicitudes</span>
            </a>
            <a href="favoritos.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'favoritos.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-heart"></i></div>
                <span class="nav-text">Favoritos</span>
            </a>
            <a href="ajustes.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'ajustes.php' ? 'active' : ''; ?>">
                <div class="nav-icon"><i class="fas fa-cog"></i></div>
                <span class="nav-text">Ajustes</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="nav-section-bottom">
        <a href="./cerrar_sesion.php" class="nav-item">
            <div class="nav-icon"><i class="fas fa-sign-out-alt"></i></div>
            <span class="nav-text">Cerrar sesión</span>
        </a>
    </div>
</div>

<script>
// Submenú de facturación - CORREGIDO
function toggleSubmenu(element, event) {
    if (event) { event.preventDefault(); event.stopPropagation(); }
    const submenu = document.getElementById('facturacion-submenu');
    const isOpen = submenu.classList.contains('show');
    if (isOpen) {
        submenu.classList.remove('show');
        element.classList.remove('submenu-open');
        localStorage.setItem('facturacionSubmenuOpen', 'false');
    } else {
        submenu.classList.add('show');
        element.classList.add('submenu-open');
        localStorage.setItem('facturacionSubmenuOpen', 'true');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const pinButton = document.getElementById('pinSidebar');
    const mobileMenuToggle = document.getElementById('mobileMenuToggle');
    const mobileOverlay = document.getElementById('mobileOverlay');
    let isMobile = window.innerWidth <= 768;

    // >>> NUEVO: click en el logo = dejar sidebar fija y redirigir a Home
    (function enableLogoPinAndGo(){
        // usa el <a> que ya envuelve tu PNG
        const logoLink = document.querySelector('.logo-section a');
        if (!logoLink) return;

        logoLink.addEventListener('click', function(e){
            // 1) fijar sidebar de forma persistente
            localStorage.setItem('sidebarPinned', 'true');
            if (sidebar && !sidebar.classList.contains('pinned')) {
                sidebar.classList.add('pinned');
            }
            // 2) si estás en móvil, nos aseguramos de abrirla visualmente también
            //    (no es estrictamente necesario, pero no estorba)
            if (isMobile) {
                sidebar.classList.add('mobile-active');
            }
            // 3) Redirigir a la página principal
            //    - Usa el href actual del logo (index.php), o cambia aquí a '/Principal' si ese es tu canon.
            e.preventDefault(); // evita que el browser navegue antes de guardar el localStorage
            const homeURL = logoLink.getAttribute('href') || '/Principal';
            // navigation inmediata (localStorage es síncrono, ya quedó guardado)
            window.location.assign(homeURL);
        });
    })();
    // <<< FIN NUEVO

    // Restaurar fijado (solo desktop)
    if (!isMobile && pinButton) {
        const isPinned = localStorage.getItem('sidebarPinned') === 'true';
        if (isPinned) {
            sidebar.classList.add('pinned');
            pinButton.classList.add('active');
        }
    }

    // Restaurar estado submenu
    const facturacionItem = document.querySelector('.nav-item.has-submenu');
    const submenu = document.getElementById('facturacion-submenu');
    if (facturacionItem && submenu) {
        const submenuOpen = localStorage.getItem('facturacionSubmenuOpen') === 'true';
        if (submenuOpen) {
            submenu.classList.add('show');
            facturacionItem.classList.add('submenu-open');
        }
    }

    // Fijar sidebar (desktop)
    if (pinButton) {
        pinButton.addEventListener('click', function() {
            sidebar.classList.toggle('pinned');
            pinButton.classList.toggle('active');
            const newPinnedState = sidebar.classList.contains('pinned');
            localStorage.setItem('sidebarPinned', newPinnedState);
            const contenedorPrincipal = document.querySelector('.contenedor-principal');
            if (contenedorPrincipal) {
                // mantengo tu lógica original basada en left
                contenedorPrincipal.style.left = newPinnedState ? '250px' : '70px';
            }
        });
    }

    // Mobile toggle
    if (mobileMenuToggle && mobileOverlay) {
        mobileMenuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('mobile-active');
            mobileOverlay.classList.toggle('active');
            const icon = mobileMenuToggle.querySelector('i');
            if (sidebar.classList.contains('mobile-active')) {
                icon.classList.remove('fa-bars'); icon.classList.add('fa-times');
            } else {
                icon.classList.remove('fa-times'); icon.classList.add('fa-bars');
            }
        });

        mobileOverlay.addEventListener('click', function() {
            sidebar.classList.remove('mobile-active');
            mobileOverlay.classList.remove('active');
            const icon = mobileMenuToggle.querySelector('i');
            icon.classList.remove('fa-times'); icon.classList.add('fa-bars');
        });
    }

    // Cerrar en móvil al navegar (excepto en items con submenu)
    document.querySelectorAll('.nav-item, .nav-submenu-item').forEach(item => {
        item.addEventListener('click', function(e) {
            if (item.classList.contains('has-submenu')) return;
            if (isMobile) {
                sidebar.classList.remove('mobile-active');
                mobileOverlay.classList.remove('active');
                const icon = mobileMenuToggle?.querySelector('i');
                if (icon) { icon.classList.remove('fa-times'); icon.classList.add('fa-bars'); }
            }
        });
    });

    // Recalcular móvil/desktop
    window.addEventListener('resize', function() {
        const currentIsMobile = window.innerWidth <= 768;
        if (currentIsMobile !== isMobile) {
            isMobile = currentIsMobile;
        }
    });

    // Ajustar contenedor si está fijada al cargar
    if (!isMobile && sidebar.classList.contains('pinned')) {
        const contenedorPrincipal = document.querySelector('.contenedor-principal');
        if (contenedorPrincipal) contenedorPrincipal.style.left = '250px';
    }
});
</script>