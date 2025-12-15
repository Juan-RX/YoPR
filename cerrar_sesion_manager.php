<?php
session_start();

// Destruir todas las variables de sesión del manager
unset($_SESSION['manager_id']);
unset($_SESSION['manager_usuario']);
unset($_SESSION['manager_nombre']);
unset($_SESSION['manager_email']);

// Destruir la sesión
session_destroy();

// Redirigir al login de manager
header("Location: lo.php");
exit;
?>