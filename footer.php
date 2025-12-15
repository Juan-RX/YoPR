<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }

/**
 * Devuelve la "home" según el rol del usuario.
 * Normalizamos el rol a minúsculas para aceptar 'Alumno' o 'alumno', etc.
 */
function home_for_role(string $role): string {
  $r = strtolower(trim($role));
  switch ($r) {
    case 'alumno':
      return '/perfil.php';
    case 'empresa':
      // cámbialo a '/mi-empresa.php' si prefieres que empresa vaya ahí
      return '/dashboard.php';
    case 'admin':
      return '/panel-admin.php';
    case 'blogger':
      return '/mis-blogs.php';
    default:
      return '/dashboard.php';
  }
}

$isLogged = !empty($_SESSION['usuario_id']);
$role     = $_SESSION['tipo_usuario'] ?? '';
$hrefRegistro = $isLogged ? home_for_role($role) : '/registro.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Componente de Footer</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="./assets/css/common/footer.css"/>
</head>
<body>
  <footer class="footer">
    <div class="footer-container">
      <div class="footer-column">
        <h3>Links de Interés</h3>
        <ul>
          <li><a href="/acerca_de_nosotros.php">Acerca de Nosotros</a></li>
          <li><a href="/terminos_y_condiciones.php">Términos y Condiciones</a></li>
          <li><a href="/contacto-formulario.php">Contáctanos</a></li>
          <li><a href="/aviso_de_privacidad.php">Política de Privacidad</a></li>
        </ul>
      </div>

      <div class="footer-column">
        <h3>Para Alumnos</h3>
        <ul>
          <li><a href="<?= htmlspecialchars($hrefRegistro, ENT_QUOTES, 'UTF-8') ?>">Regístrate como Alumno</a></li>
          <li><a href="/vacantes.php">Explorar Vacantes</a></li>
          <li><a href="/listado_empresas.php">Explorar Empresas</a></li>
        </ul>
      </div>

      <div class="footer-column">
        <h3>Para Empresas</h3>
        <ul>
          <li><a href="<?= htmlspecialchars($hrefRegistro, ENT_QUOTES, 'UTF-8') ?>">Regístrate como Empresa</a></li>
          <li><a href="/mis-vacantes.php">Publicar Ofertas</a></li>
          <li><a href="/mis-vacantes.php">Mis Vacantes</a></li>
          <li><a href="/dashboard.php">Dashboard</a></li>
          <li><a href="/precios_planes">Precios y Características</a></li>
        </ul>
      </div>

      <div class="footer-column">
        <h3>Redes Sociales</h3>
        <div class="social-icons">
          <a href="https://www.instagram.com/yopracticando?igsh=MW90NDEyMnNhYjg3eQ%3D%3D&utm_source=qr" target="_blank" class="social-icon" title="Instagram"><i class="fab fa-instagram"></i></a>
          <a href="https://www.facebook.com/share/17Aqv4h36h/?mibextid=wwXIfr" target="_blank" class="social-icon" title="Facebook"><i class="fab fa-facebook-f"></i></a>
          <a href="https://www.tiktok.com/@yo.practicando?_t=ZS-90AYbbIUY6x&_r=1" target="_blank" class="social-icon" title="TikTok"><i class="fab fa-tiktok"></i></a>
          <a href="https://x.com/yopracticando?s=21&t=msW9HDjRvx8EjQFSnk22WA" target="_blank" class="social-icon" title="X"><span class="x-icon">𝕏</span></a>
          <a href="https://youtube.com/@yo-practicando?si=IzZwwxeIHeQdwTfV" target="_blank" class="social-icon" title="YouTube"><i class="fab fa-youtube"></i></a>
        </div>
      </div>
    </div>

    <div class="footer-container footer-bottom">
      <div class="copyright">
        &copy; 2025 YoPracticando. Todos los derechos reservados.
      </div>
    </div>
  </footer>
</body>
</html>
