<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Verificar si el usuario ha iniciado sesión como blogger, admin o manager
$tipo_usuario = '';
$usuario_id = null;

if (isset($_SESSION['blogger_id'])) {
    $tipo_usuario = 'blogger';
    $usuario_id = $_SESSION['blogger_id'];
} elseif (isset($_SESSION['admin_id'])) {
    $tipo_usuario = 'admin';
    $usuario_id = $_SESSION['admin_id'];
} elseif (isset($_SESSION['manager_id'])) {
    $tipo_usuario = 'manager';
    $usuario_id = $_SESSION['manager_id'];
} else {
    header("Location: lo.php");
    exit;
}

require_once 'functions.php';

// Verificar que se haya recibido una acción y un ID
if (!isset($_GET['accion']) || !isset($_GET['id'])) {
    $_SESSION['error_message'] = 'Solicitud inválida';
    header("Location: mis-blogs.php");
    exit;
}

$accion = $_GET['accion'];
$blog_id = (int) $_GET['id'];
$blogger_id = (int) $usuario_id;

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_message'] = 'Error al conectar a la base de datos';
    header("Location: mis-blogs.php");
    exit;
}

// Verificar que el blog existe y pertenece al blogger (solo si es blogger)
if ($tipo_usuario === 'blogger') {
    $sql_verificar = "SELECT id, imagen_portada FROM blogs WHERE id = ? AND blogger_id = ?";
    $stmt_verificar = $conexion->prepare($sql_verificar);
    $stmt_verificar->bind_param("ii", $blog_id, $blogger_id);
} else {
    // Admin y manager pueden eliminar cualquier blog
    $sql_verificar = "SELECT id, imagen_portada FROM blogs WHERE id = ?";
    $stmt_verificar = $conexion->prepare($sql_verificar);
    $stmt_verificar->bind_param("i", $blog_id);
}

$stmt_verificar->execute();
$resultado = $stmt_verificar->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_message'] = 'No tienes permiso para realizar esta acción';
    $stmt_verificar->close();
    $conexion->close();
    header("Location: mis-blogs.php");
    exit;
}

$blog = $resultado->fetch_assoc();
$stmt_verificar->close();

// Procesar la acción
switch ($accion) {
    case 'eliminar':
        // Iniciar transacción
        $conexion->begin_transaction();
        
        try {
            // Eliminar etiquetas asociadas (se eliminan automáticamente por CASCADE)
            // Pero podemos hacerlo explícitamente si queremos
            $sql_etiquetas = "DELETE FROM blog_etiquetas WHERE blog_id = ?";
            $stmt_etiquetas = $conexion->prepare($sql_etiquetas);
            $stmt_etiquetas->bind_param("i", $blog_id);
            $stmt_etiquetas->execute();
            $stmt_etiquetas->close();
            
            // Eliminar el blog
            $sql_eliminar = "DELETE FROM blogs WHERE id = ? AND blogger_id = ?";
            $stmt_eliminar = $conexion->prepare($sql_eliminar);
            $stmt_eliminar->bind_param("ii", $blog_id, $blogger_id);
            
            if ($stmt_eliminar->execute()) {
                // Eliminar imagen de portada si existe
                if (!empty($blog['imagen_portada']) && file_exists($blog['imagen_portada'])) {
                    unlink($blog['imagen_portada']);
                }
                
                // Confirmar transacción
                $conexion->commit();
                $_SESSION['success_message'] = 'Artículo eliminado exitosamente';
            } else {
                throw new Exception('Error al eliminar el artículo');
            }
            
            $stmt_eliminar->close();
            
        } catch (Exception $e) {
            // Revertir transacción en caso de error
            $conexion->rollback();
            $_SESSION['error_message'] = 'Error al eliminar el artículo: ' . $e->getMessage();
        }
        break;
        
    default:
        $_SESSION['error_message'] = 'Acción no válida';
        break;
}

$conexion->close();

// Redirigir de vuelta a mis-blogs.php
header("Location: mis-blogs.php");
exit;
?>