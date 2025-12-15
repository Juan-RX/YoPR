<?php
session_start();
require_once './functions.php';

// Verificar que el manager haya iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    $_SESSION['error_message'] = "Debes iniciar sesión para cambiar tu contraseña.";
    header("Location: manager-login.php");
    exit;
}

// Verificar que la petición sea POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: manager-ajustes.php");
    exit;
}

// Obtener y validar los datos del formulario
$password_actual = $_POST['password_actual'] ?? '';
$nueva_password = $_POST['nueva_password'] ?? '';
$confirmar_password = $_POST['confirmar_password'] ?? '';
$manager_id = $_SESSION['manager_id'];

// Validaciones
if (empty($password_actual) || empty($nueva_password) || empty($confirmar_password)) {
    $_SESSION['error_message'] = "Todos los campos son obligatorios.";
    header("Location: manager-ajustes.php");
    exit;
}

if ($nueva_password !== $confirmar_password) {
    $_SESSION['error_message'] = "Las contraseñas nuevas no coinciden.";
    header("Location: manager-ajustes.php");
    exit;
}

if (strlen($nueva_password) < 6) {
    $_SESSION['error_message'] = "La nueva contraseña debe tener al menos 6 caracteres.";
    header("Location: manager-ajustes.php");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_message'] = "Error de conexión a la base de datos.";
    header("Location: manager-ajustes.php");
    exit;
}

// Obtener la contraseña actual del manager
$query = "SELECT password FROM manager WHERE id = ?";
$stmt = $conexion->prepare($query);

if (!$stmt) {
    $_SESSION['error_message'] = "Error al preparar la consulta.";
    $conexion->close();
    header("Location: manager-ajustes.php");
    exit;
}

$stmt->bind_param("i", $manager_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_message'] = "Manager no encontrado.";
    $stmt->close();
    $conexion->close();
    header("Location: manager-ajustes.php");
    exit;
}

$manager = $resultado->fetch_assoc();
$stmt->close();

// Verificar que la contraseña actual sea correcta
if (!password_verify($password_actual, $manager['password'])) {
    $_SESSION['error_message'] = "La contraseña actual es incorrecta.";
    $conexion->close();
    header("Location: manager-ajustes.php");
    exit;
}

// Hash de la nueva contraseña
$nueva_password_hash = password_hash($nueva_password, PASSWORD_DEFAULT);

// Actualizar la contraseña en la base de datos
$query_update = "UPDATE manager SET password = ? WHERE id = ?";
$stmt = $conexion->prepare($query_update);

if (!$stmt) {
    $_SESSION['error_message'] = "Error al preparar la actualización.";
    $conexion->close();
    header("Location: manager-ajustes.php");
    exit;
}

$stmt->bind_param("si", $nueva_password_hash, $manager_id);

if ($stmt->execute()) {
    $_SESSION['success_message'] = "Contraseña actualizada correctamente.";
    $stmt->close();
    $conexion->close();
    header("Location: manager-ajustes.php");
    exit;
} else {
    $_SESSION['error_message'] = "Error al actualizar la contraseña.";
    $stmt->close();
    $conexion->close();
    header("Location: manager-ajustes.php");
    exit;
}
?>