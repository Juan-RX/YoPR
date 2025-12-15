<?php
session_start();
require_once 'functions.php';

// Verificar si el formulario fue enviado
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    header("Location: login-blogger.php");
    exit;
}

// Obtener datos del formulario
$usuario = trim($_POST['usuario'] ?? '');
$contraseña = trim($_POST['contraseña'] ?? '');

// Validar campos vacíos
if (empty($usuario) || empty($contraseña)) {
    $_SESSION['error_login_blogger'] = "Por favor, completa todos los campos.";
    header("Location: login-blogger.php");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_login_blogger'] = "Error de conexión a la base de datos.";
    header("Location: login-blogger.php");
    exit;
}

// Buscar el blogger en la base de datos
$query = "SELECT id, usuario, contraseña, email, nombre, apellido, bio, foto_perfil, estado FROM bloggers WHERE usuario = ? AND estado = 'activo'";
$stmt = $conexion->prepare($query);

if (!$stmt) {
    $_SESSION['error_login_blogger'] = "Error en la consulta a la base de datos.";
    $conexion->close();
    header("Location: login-blogger.php");
    exit;
}

$stmt->bind_param("s", $usuario);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_login_blogger'] = "Usuario no encontrado o cuenta inactiva.";
    $stmt->close();
    $conexion->close();
    header("Location: login-blogger.php");
    exit;
}

$blogger = $resultado->fetch_assoc();

// Verificar la contraseña (en texto plano como solicitaste)
if ($contraseña !== $blogger['contraseña']) {
    $_SESSION['error_login_blogger'] = "Contraseña incorrecta.";
    $stmt->close();
    $conexion->close();
    header("Location: login-blogger.php");
    exit;
}

// Login exitoso - crear sesión de blogger
$_SESSION['blogger_id'] = $blogger['id'];
$_SESSION['blogger_usuario'] = $blogger['usuario'];
$_SESSION['blogger_email'] = $blogger['email'];
$_SESSION['blogger_nombre'] = $blogger['nombre'] . ' ' . $blogger['apellido'];
$_SESSION['blogger_bio'] = $blogger['bio'];
$_SESSION['blogger_foto_perfil'] = $blogger['foto_perfil'];
$_SESSION['blogger_login_time'] = date('Y-m-d H:i:s');

// Actualizar último acceso
$updateQuery = "UPDATE bloggers SET ultimo_acceso = NOW() WHERE id = ?";
$updateStmt = $conexion->prepare($updateQuery);
if ($updateStmt) {
    $updateStmt->bind_param("i", $blogger['id']);
    $updateStmt->execute();
    $updateStmt->close();
}

$stmt->close();
$conexion->close();

// Limpiar errores previos
if (isset($_SESSION['error_login_blogger'])) {
    unset($_SESSION['error_login_blogger']);
}

// Redirigir al panel de blogs
header("Location: mis-blogs.php");
exit;
?>