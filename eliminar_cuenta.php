<?php
// eliminar_cuenta.php

// Habilitar la visualización de errores (para desarrollo)
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

// Iniciar sesión
session_start();

// Verificar la existencia de los archivos requeridos
if (!file_exists('functions.php')) {
    error_log("Error: El archivo functions.php no se encuentra.");
    header("Location: index.php?error=archivo_no_encontrado");
    exit();
}
if (!file_exists('enviar_correo.php')) {
    error_log("Error: El archivo enviar_correo.php no se encuentra.");
    header("Location: index.php?error=archivo_no_encontrado");
    exit();
}

// Incluir archivos necesarios
require_once 'functions.php';
require_once 'enviar_correo.php';

// Verificar si el usuario está autenticado
if (!isset($_SESSION['usuario_id'])) {
    error_log("Error: Sesión no iniciada. usuario_id no está definido.");
    header("Location: index.php?error=sesion_no_iniciada");
    exit();
}

// Sanitizar el ID del usuario
$usuario_id = filter_var($_SESSION['usuario_id'], FILTER_VALIDATE_INT);
if ($usuario_id === false || $usuario_id <= 0) {
    error_log("Error: usuario_id inválido: " . $_SESSION['usuario_id']);
    header("Location: index.php?error=usuario_invalido");
    exit();
}

try {
    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos: ' . mysqli_connect_error());
    }

    // Iniciar una transacción para asegurar la integridad de los datos
    $conexion->begin_transaction();

    // Obtener el tipo de usuario y el correo electrónico
    $stmt = $conexion->prepare("SELECT tipo_usuario, email FROM registro_usuarios WHERE id = ?");
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (tipo_usuario y email): ' . $conexion->error);
    }
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $resultado = $stmt->get_result();

    if ($resultado->num_rows === 0) {
        $stmt->close();
        $conexion->close();
        error_log("Error: No se encontró el usuario con ID: $usuario_id");
        header("Location: index.php?error=usuario_no_encontrado");
        exit();
    }

    $row = $resultado->fetch_assoc();
    $tipo_usuario = $row['tipo_usuario'];
    $email_usuario = $row['email'];
    $stmt->close();

    // Función para normalizar y eliminar archivos físicos
    function eliminarArchivo($ruta) {
        if (empty($ruta)) {
            return false;
        }

        // Si la ruta incluye un dominio (como http://localhost/...), extraer la parte local
        if (preg_match('/^https?:\/\//', $ruta)) {
            $ruta = parse_url($ruta, PHP_URL_PATH);
            $ruta = ltrim($ruta, '/');
        }

        // Asumimos que los archivos están en el directorio "uploads/"
        $ruta_completa = __DIR__ . '/uploads/' . basename($ruta);

        // Verificar si el archivo existe y es escribible
        if (file_exists($ruta_completa)) {
            if (!is_writable($ruta_completa)) {
                error_log("Error: No se tienen permisos para eliminar el archivo: $ruta_completa");
                return false;
            }
            if (unlink($ruta_completa)) {
                error_log("Archivo eliminado correctamente: $ruta_completa");
                return true;
            } else {
                error_log("Error al eliminar el archivo: $ruta_completa - " . error_get_last()['message']);
                return false;
            }
        } else {
            error_log("Archivo no encontrado: $ruta_completa");
            return false;
        }
    }

    // Eliminar archivos físicos y registros según el tipo de usuario
    if ($tipo_usuario === 'alumno') {
        // Obtener y eliminar archivos físicos (foto y CV) si existen
        $stmt = $conexion->prepare("SELECT foto, cv FROM perfil_infob WHERE usuario_id = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la consulta (perfil_infob): ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if ($resultado->num_rows > 0) {
            $perfil = $resultado->fetch_assoc();
            // Eliminar foto
            if (!empty($perfil['foto'])) {
                eliminarArchivo($perfil['foto']);
            }
            // Eliminar CV
            if (!empty($perfil['cv'])) {
                eliminarArchivo($perfil['cv']);
            }
        }
        $stmt->close();

        // Eliminar registros de perfil_infob
        $stmt = $conexion->prepare("DELETE FROM perfil_infob WHERE usuario_id = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la eliminación (perfil_infob): ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario_id);
        if (!$stmt->execute()) {
            throw new Exception('Error al eliminar registros de perfil_infob: ' . $stmt->error);
        }
        $stmt->close();

    } elseif ($tipo_usuario === 'empresa') {
        // Obtener y eliminar el logo de la empresa si existe
        $stmt = $conexion->prepare("SELECT logo FROM empresas WHERE usuario_id = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la consulta (empresas): ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if ($resultado->num_rows > 0) {
            $empresa = $resultado->fetch_assoc();
            // Eliminar logo
            if (!empty($empresa['logo'])) {
                eliminarArchivo($empresa['logo']);
            }
        }
        $stmt->close();

        // Eliminar registros de la tabla dashboard (usando el email)
        $stmt = $conexion->prepare("DELETE FROM dashboard WHERE email = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la eliminación (dashboard): ' . $conexion->error);
        }
        $stmt->bind_param("s", $email_usuario);
        if (!$stmt->execute()) {
            throw new Exception('Error al eliminar registros de dashboard: ' . $stmt->error);
        }
        $stmt->close();

        // Eliminar registros de la tabla empresas
        $stmt = $conexion->prepare("DELETE FROM empresas WHERE usuario_id = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la eliminación (empresas): ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario_id);
        if (!$stmt->execute()) {
            throw new Exception('Error al eliminar registros de empresas: ' . $stmt->error);
        }
        $stmt->close();
    }

    // Eliminar el usuario de la tabla registro_usuarios
    $stmt = $conexion->prepare("DELETE FROM registro_usuarios WHERE id = ?");
    if (!$stmt) {
        throw new Exception('Error al preparar la eliminación (registro_usuarios): ' . $conexion->error);
    }
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al eliminar usuario de registro_usuarios: ' . $stmt->error);
    }
    $stmt->close();

    // Confirmar la transacción
    $conexion->commit();

    // Enviar correo de confirmación al usuario
    $asunto = "Confirmación de Eliminación de Cuenta - YoPracticando";
    $cuerpo = "<h2>Hola,</h2>
               <p>Te informamos que tu cuenta en YoPracticando ha sido eliminada exitosamente.</p>
               <p>Todos tus datos asociados han sido eliminados de nuestro sistema, incluyendo " . 
               ($tipo_usuario === 'alumno' ? "tu perfil, foto y CV." : "los datos de tu empresa, logo y registros de suscripción.") . "</p>
               <p>Si no solicitaste esta acción o tienes alguna duda, por favor contáctanos.</p>
               <p>Gracias por haber sido parte de nuestra comunidad.</p>
               <p>Saludos,<br>Equipo de YoPracticando</p>";
    error_log("Preparando correo de confirmación para $email_usuario");

    if (!enviarCorreo($email_usuario, $asunto, $cuerpo)) {
        error_log("No se pudo enviar el correo de confirmación de eliminación a $email_usuario");
    } else {
        error_log("Correo de confirmación de eliminación enviado exitosamente a $email_usuario");
    }

    // Cerrar la conexión
    $conexion->close();

    // Limpiar la sesión y redirigir
    session_unset();
    session_destroy();

    header("Location: index.php?success=cuenta_eliminada");
    exit();

} catch (Exception $e) {
    // Revertir la transacción en caso de error
    if (isset($conexion) && $conexion->ping()) {
        $conexion->rollback();
        $conexion->close();
    }

    // Registrar el error con más detalles
    error_log("Error en eliminar_cuenta.php: " . $e->getMessage() . " | Línea: " . $e->getLine() . " | Archivo: " . $e->getFile());

    // Redirigir con mensaje de error
    header("Location: index.php?error=eliminacion_fallida");
    exit();
}
?>