<?php
session_start();
require_once 'functions.php';

// Verificar si el formulario fue enviado
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    header("Location: login-admin.php");
    exit;
}

// Obtener datos del formulario
$usuario = trim($_POST['usuario'] ?? '');
$contraseña = trim($_POST['contraseña'] ?? '');

// Validar campos vacíos
if (empty($usuario) || empty($contraseña)) {
    $_SESSION['error_login_admin'] = "Por favor, completa todos los campos.";
    header("Location: login-admin.php");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_login_admin'] = "Error de conexión a la base de datos.";
    header("Location: login-admin.php");
    exit;
}

// Buscar el administrador en la base de datos
$query = "SELECT id, usuario, contraseña, email, nombre_completo, estado FROM administradores WHERE usuario = ? AND estado = 'activo'";
$stmt = $conexion->prepare($query);

if (!$stmt) {
    $_SESSION['error_login_admin'] = "Error en la consulta a la base de datos.";
    $conexion->close();
    header("Location: login-admin.php");
    exit;
}

$stmt->bind_param("s", $usuario);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_login_admin'] = "Usuario no encontrado o cuenta inactiva.";
    $stmt->close();
    $conexion->close();
    header("Location: login-admin.php");
    exit;
}

$admin = $resultado->fetch_assoc();

// Verificar la contraseña (en texto plano como solicitaste)
if ($contraseña !== $admin['contraseña']) {
    $_SESSION['error_login_admin'] = "Contraseña incorrecta.";
    $stmt->close();
    $conexion->close();
    header("Location: login-admin.php");
    exit;
}

// Login exitoso - crear sesión de administrador
$_SESSION['admin_id'] = $admin['id'];
$_SESSION['admin_usuario'] = $admin['usuario'];
$_SESSION['admin_email'] = $admin['email'];
$_SESSION['admin_nombre'] = $admin['nombre_completo'];
$_SESSION['admin_login_time'] = date('Y-m-d H:i:s');

// Actualizar último acceso
$updateQuery = "UPDATE administradores SET ultimo_acceso = NOW() WHERE id = ?";
$updateStmt = $conexion->prepare($updateQuery);
if ($updateStmt) {
    $updateStmt->bind_param("i", $admin['id']);
    $updateStmt->execute();
    $updateStmt->close();
}

$stmt->close();
$conexion->close();

// Limpiar errores previos
if (isset($_SESSION['error_login_admin'])) {
    unset($_SESSION['error_login_admin']);
}

// Redirigir al panel de administración
header("Location: panel-admin.php");
exit;
?>