<?php
session_start();
require_once 'functions.php';

// Verificar que sea una petición POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: login-unificado.php");
    exit();
}

// Obtener datos del formulario
$usuario = trim($_POST['usuario'] ?? '');
$contraseña = trim($_POST['contraseña'] ?? '');
$tipo_usuario = $_POST['tipo_usuario'] ?? 'admin';

// Validar que los campos no estén vacíos
if (empty($usuario) || empty($contraseña)) {
    $_SESSION['error_login'] = 'Por favor, complete todos los campos';
    header("Location: login-unificado.php");
    exit();
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_login'] = 'Error de conexión a la base de datos';
    header("Location: login-unificado.php");
    exit();
}

// Configurar la tabla y campos según el tipo de usuario
$tabla = '';
$redirect_success = '';
$session_prefix = '';
$query = '';

switch($tipo_usuario) {
    case 'admin':
        $tabla = 'administradores';
        $redirect_success = 'panel-admin.php';
        $session_prefix = 'admin';
        $query = "SELECT id, usuario, contraseña, email, nombre_completo, estado FROM administradores WHERE usuario = ? AND estado = 'activo'";
        break;
    
    case 'blogger':
        $tabla = 'bloggers';
        $redirect_success = 'mis-blogs.php';
        $session_prefix = 'blogger';
        $query = "SELECT id, usuario, contraseña, email, nombre, apellido, bio, foto_perfil, estado FROM bloggers WHERE usuario = ? AND estado = 'activo'";
        break;
    
    case 'manager':
        $tabla = 'managers';
        $redirect_success = 'manager-panel.php';
        $session_prefix = 'manager';
        $query = "SELECT id, usuario, contraseña, email, nombre_completo, estado FROM managers WHERE usuario = ? AND estado = 'activo'";
        break;
    
    default:
        $_SESSION['error_login'] = 'Tipo de usuario no válido';
        $conexion->close();
        header("Location: login-unificado.php");
        exit();
}

// Buscar el usuario en la tabla correspondiente
$stmt = $conexion->prepare($query);

if (!$stmt) {
    $_SESSION['error_login'] = 'Error en la consulta a la base de datos';
    $conexion->close();
    header("Location: login-unificado.php");
    exit();
}

$stmt->bind_param("s", $usuario);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_login'] = 'Usuario no encontrado o cuenta inactiva';
    $stmt->close();
    $conexion->close();
    header("Location: login-unificado.php");
    exit();
}

$user = $resultado->fetch_assoc();
$stmt->close();

// Verificar la contraseña (comparación directa en texto plano)
if ($contraseña !== $user['contraseña']) {
    $_SESSION['error_login'] = 'Contraseña incorrecta';
    $conexion->close();
    header("Location: login-unificado.php");
    exit();
}

// Actualizar último acceso
$updateQuery = "UPDATE $tabla SET ultimo_acceso = NOW() WHERE id = ?";
$updateStmt = $conexion->prepare($updateQuery);
if ($updateStmt) {
    $updateStmt->bind_param("i", $user['id']);
    $updateStmt->execute();
    $updateStmt->close();
}

$conexion->close();

// Establecer variables de sesión según el tipo de usuario
$_SESSION[$session_prefix . '_id'] = $user['id'];
$_SESSION[$session_prefix . '_usuario'] = $user['usuario'];
$_SESSION[$session_prefix . '_email'] = $user['email'];

// Manejar campos específicos según el tipo de usuario
if ($tipo_usuario === 'blogger') {
    $_SESSION['blogger_nombre'] = $user['nombre'] . ' ' . $user['apellido'];
    $_SESSION['blogger_bio'] = $user['bio'];
    $_SESSION['blogger_foto_perfil'] = $user['foto_perfil'];
} else {
    $_SESSION[$session_prefix . '_nombre'] = $user['nombre_completo'];
}

$_SESSION[$session_prefix . '_login_time'] = date('Y-m-d H:i:s');

// Limpiar errores previos
if (isset($_SESSION['error_login'])) {
    unset($_SESSION['error_login']);
}

// Redirigir al panel correspondiente
header("Location: $redirect_success");
exit();
?>