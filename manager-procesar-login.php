<?php
session_start();
require_once 'functions.php';

// Verificar que sea una petición POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: manager-login.php");
    exit();
}

// Obtener datos del formulario
$usuario = trim($_POST['usuario'] ?? '');
$contrasena = $_POST['contraseña'] ?? '';

// Validar que los campos no estén vacíos
if (empty($usuario) || empty($contrasena)) {
    $_SESSION['error_login_manager'] = 'Por favor, complete todos los campos';
    header("Location: manager-login.php");
    exit();
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_login_manager'] = 'Error de conexión a la base de datos';
    header("Location: manager-login.php");
    exit();
}

// Buscar el manager en la base de datos
$stmt = $conexion->prepare("SELECT id, usuario, contraseña, email, nombre_completo, estado FROM managers WHERE usuario = ?");
$stmt->bind_param("s", $usuario);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_login_manager'] = 'Usuario o contraseña incorrectos';
    $stmt->close();
    $conexion->close();
    header("Location: manager-login.php");
    exit();
}

$manager = $resultado->fetch_assoc();
$stmt->close();

// Verificar que el manager esté activo
if ($manager['estado'] !== 'activo') {
    $_SESSION['error_login_manager'] = 'Esta cuenta está inactiva. Contacte al administrador';
    $conexion->close();
    header("Location: manager-login.php");
    exit();
}

// Verificar la contraseña (comparación directa ya que está en texto plano en la BD)
if ($contrasena !== $manager['contraseña']) {
    $_SESSION['error_login_manager'] = 'Usuario o contraseña incorrectos';
    $conexion->close();
    header("Location: manager-login.php");
    exit();
}

// Actualizar último acceso
$stmt = $conexion->prepare("UPDATE managers SET ultimo_acceso = NOW() WHERE id = ?");
$stmt->bind_param("i", $manager['id']);
$stmt->execute();
$stmt->close();
$conexion->close();

// Establecer variables de sesión
$_SESSION['manager_id'] = $manager['id'];
$_SESSION['manager_usuario'] = $manager['usuario'];
$_SESSION['manager_nombre'] = $manager['nombre_completo'];
$_SESSION['manager_email'] = $manager['email'];

// Redirigir al panel de manager
header("Location: manager-panel.php");
exit();
?>