<?php
session_start();
require_once './functions.php';

// Verificar que el usuario haya iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    $_SESSION['error_message'] = "Debes iniciar sesión para cambiar tu contraseña.";
    header("Location: index.php");
    exit;
}

// Verificar que la petición sea POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ajustes.php");
    exit;
}

// Obtener y validar los datos del formulario
$password_actual = $_POST['password_actual'] ?? '';
$nueva_password = $_POST['nueva_password'] ?? '';
$confirmar_password = $_POST['confirmar_password'] ?? '';
$usuario_id = $_SESSION['usuario_id'];

// Validaciones
if (empty($password_actual) || empty($nueva_password) || empty($confirmar_password)) {
    $_SESSION['error_message'] = "Todos los campos son obligatorios.";
    header("Location: ajustes.php");
    exit;
}

if ($nueva_password !== $confirmar_password) {
    $_SESSION['error_message'] = "Las contraseñas nuevas no coinciden.";
    header("Location: ajustes.php");
    exit;
}

if (strlen($nueva_password) < 6) {
    $_SESSION['error_message'] = "La nueva contraseña debe tener al menos 6 caracteres.";
    header("Location: ajustes.php");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_message'] = "Error de conexión a la base de datos.";
    header("Location: ajustes.php");
    exit;
}

// Obtener la contraseña actual del usuario
$query = "SELECT password FROM registro_usuarios WHERE id = ?";
$stmt = $conexion->prepare($query);

if (!$stmt) {
    $_SESSION['error_message'] = "Error al preparar la consulta.";
    $conexion->close();
    header("Location: ajustes.php");
    exit;
}

$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_message'] = "Usuario no encontrado.";
    $stmt->close();
    $conexion->close();
    header("Location: ajustes.php");
    exit;
}

$usuario = $resultado->fetch_assoc();
$stmt->close();

// Verificar que la contraseña actual sea correcta
if (!password_verify($password_actual, $usuario['password'])) {
    $_SESSION['error_message'] = "La contraseña actual es incorrecta.";
    $conexion->close();
    header("Location: ajustes.php");
    exit;
}

// Hash de la nueva contraseña
$nueva_password_hash = password_hash($nueva_password, PASSWORD_DEFAULT);

// Actualizar la contraseña en la base de datos
$query_update = "UPDATE registro_usuarios SET password = ? WHERE id = ?";
$stmt = $conexion->prepare($query_update);

if (!$stmt) {
    $_SESSION['error_message'] = "Error al preparar la actualización.";
    $conexion->close();
    header("Location: ajustes.php");
    exit;
}

$stmt->bind_param("si", $nueva_password_hash, $usuario_id);

if ($stmt->execute()) {
    // Crear notificación de cambio de contraseña
    crearNotificacion(
        $usuario_id,
        'cambio_contraseña',
        'Contraseña actualizada',
        'Tu contraseña ha sido cambiada exitosamente.',
        'ajustes.php'
    );
    
    $_SESSION['success_message'] = "Contraseña actualizada correctamente.";
    $stmt->close();
    $conexion->close();
    header("Location: ajustes.php");
    exit;
} else {
    $_SESSION['error_message'] = "Error al actualizar la contraseña.";
    $stmt->close();
    $conexion->close();
    header("Location: ajustes.php");
    exit;
}
?>