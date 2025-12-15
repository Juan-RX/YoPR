<?php

// Destruir todas las variables de sesión
$_SESSION = array();

// Si se está usando un cookie de sesión, destruirlo también
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 42000, '/');
}

// Finalmente, destruir la sesión
session_destroy();

// Redirigir al usuario a la página de inicio de sesión
header("Location: index.php");
exit;
?>