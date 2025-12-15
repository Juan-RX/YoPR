<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// Manejar solicitudes OPTIONS (preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Configurar logging de errores
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

// Verificar la existencia de archivos requeridos
if (!file_exists('../functions.php')) {
    error_log("Error: El archivo functions.php no se encuentra.");
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Error interno del servidor: Archivo de funciones no encontrado",
        "error_code" => "MISSING_FUNCTIONS"
    ]);
    exit();
}

// Incluir archivos necesarios
require_once '../functions.php';

// Incluir enviar_correo.php si existe (opcional)
$enviar_correo_disponible = false;
if (file_exists('../enviar_correo.php')) {
    require_once '../enviar_correo.php';
    $enviar_correo_disponible = true;
}

try {
    // Solo aceptar método POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido. Solo se acepta POST.");
    }

    // Obtener datos JSON del cuerpo de la petición
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("JSON inválido en la petición");
    }

    // Verificar que se proporcionó el parámetro requerido
    if (!isset($data['usuario_id'])) {
        throw new Exception("Falta parámetro requerido: usuario_id");
    }

    // Sanitizar el ID del usuario
    $usuario_id = filter_var($data['usuario_id'], FILTER_VALIDATE_INT);
    if ($usuario_id === false || $usuario_id <= 0) {
        throw new Exception("ID de usuario inválido");
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos: ' . mysqli_connect_error());
    }

    // Iniciar una transacción para asegurar la integridad de los datos
    $conexion->begin_transaction();

    // Obtener el tipo de usuario y el correo electrónico
    $stmt = $conexion->prepare("SELECT tipo_usuario, email, nombre_usuario FROM registro_usuarios WHERE id = ?");
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta de usuario: ' . $conexion->error);
    }
    
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta de usuario: ' . $stmt->error);
    }
    
    $resultado = $stmt->get_result();
    if ($resultado->num_rows === 0) {
        $stmt->close();
        throw new Exception("Usuario no encontrado");
    }

    $usuario = $resultado->fetch_assoc();
    $tipo_usuario = $usuario['tipo_usuario'];
    $email_usuario = $usuario['email'];
    $nombre_usuario = $usuario['nombre_usuario'];
    $stmt->close();

    // Función para eliminar archivos físicos
    function eliminarArchivo($ruta) {
        if (empty($ruta)) {
            return false;
        }

        // Si la ruta incluye un dominio, extraer la parte local
        if (preg_match('/^https?:\/\//', $ruta)) {
            $ruta = parse_url($ruta, PHP_URL_PATH);
            $ruta = ltrim($ruta, '/');
        }

        // Rutas posibles para archivos
        $rutas_posibles = [
            __DIR__ . '/../uploads/' . basename($ruta),
            __DIR__ . '/../cv_y_fotos/' . basename($ruta),
            __DIR__ . '/../' . $ruta,
            __DIR__ . '/' . basename($ruta)
        ];

        foreach ($rutas_posibles as $ruta_completa) {
            if (file_exists($ruta_completa)) {
                if (!is_writable($ruta_completa)) {
                    error_log("Error: No se tienen permisos para eliminar el archivo: $ruta_completa");
                    continue;
                }
                if (unlink($ruta_completa)) {
                    error_log("Archivo eliminado correctamente: $ruta_completa");
                    return true;
                } else {
                    error_log("Error al eliminar el archivo: $ruta_completa");
                }
            }
        }
        
        error_log("Archivo no encontrado en ninguna ruta: $ruta");
        return false;
    }

    $archivos_eliminados = [];
    $registros_eliminados = [];

    // Eliminar archivos físicos y registros según el tipo de usuario
    if ($tipo_usuario === 'alumno') {
        // Obtener y eliminar archivos físicos (foto y CV) si existen
        $stmt = $conexion->prepare("SELECT foto, cv FROM perfil_infob WHERE usuario_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $usuario_id);
            if ($stmt->execute()) {
                $resultado = $stmt->get_result();
                if ($resultado->num_rows > 0) {
                    $perfil = $resultado->fetch_assoc();
                    
                    // Eliminar foto
                    if (!empty($perfil['foto'])) {
                        if (eliminarArchivo($perfil['foto'])) {
                            $archivos_eliminados[] = 'foto';
                        }
                    }
                    
                    // Eliminar CV
                    if (!empty($perfil['cv'])) {
                        if (eliminarArchivo($perfil['cv'])) {
                            $archivos_eliminados[] = 'cv';
                        }
                    }
                }
            }
            $stmt->close();
        }

        // Eliminar postulaciones del alumno
        $stmt = $conexion->prepare("DELETE FROM postulaciones WHERE perfil_id IN (SELECT id FROM perfil_infob WHERE usuario_id = ?)");
        if ($stmt) {
            $stmt->bind_param("i", $usuario_id);
            if ($stmt->execute()) {
                $registros_eliminados[] = "postulaciones ({$stmt->affected_rows})";
            }
            $stmt->close();
        }

        // Eliminar registros de perfil_infob
        $stmt = $conexion->prepare("DELETE FROM perfil_infob WHERE usuario_id = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la eliminación (perfil_infob): ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario_id);
        if (!$stmt->execute()) {
            throw new Exception('Error al eliminar registros de perfil_infob: ' . $stmt->error);
        }
        $registros_eliminados[] = "perfil_infob ({$stmt->affected_rows})";
        $stmt->close();

    } elseif ($tipo_usuario === 'empresa') {
        // Obtener ID de la empresa
        $empresa_id = null;
        $stmt = $conexion->prepare("SELECT id, logo FROM empresas WHERE usuario_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $usuario_id);
            if ($stmt->execute()) {
                $resultado = $stmt->get_result();
                if ($resultado->num_rows > 0) {
                    $empresa = $resultado->fetch_assoc();
                    $empresa_id = $empresa['id'];
                    
                    // Eliminar logo
                    if (!empty($empresa['logo'])) {
                        if (eliminarArchivo($empresa['logo'])) {
                            $archivos_eliminados[] = 'logo';
                        }
                    }
                }
            }
            $stmt->close();
        }

        // Eliminar postulaciones relacionadas con las vacantes de la empresa
        if ($empresa_id) {
            $stmt = $conexion->prepare("DELETE FROM postulaciones WHERE vacante_id IN (SELECT id FROM vacantes WHERE empresa_id = ?)");
            if ($stmt) {
                $stmt->bind_param("i", $empresa_id);
                if ($stmt->execute()) {
                    $registros_eliminados[] = "postulaciones ({$stmt->affected_rows})";
                }
                $stmt->close();
            }

            // Eliminar vacantes de la empresa
            $stmt = $conexion->prepare("DELETE FROM vacantes WHERE empresa_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $empresa_id);
                if ($stmt->execute()) {
                    $registros_eliminados[] = "vacantes ({$stmt->affected_rows})";
                }
                $stmt->close();
            }
        }

        // Eliminar registros de la tabla dashboard (usando el email)
        $stmt = $conexion->prepare("DELETE FROM dashboard WHERE email = ?");
        if ($stmt) {
            $stmt->bind_param("s", $email_usuario);
            if ($stmt->execute()) {
                $registros_eliminados[] = "dashboard ({$stmt->affected_rows})";
            }
            $stmt->close();
        }

        // Eliminar registros de la tabla empresas
        $stmt = $conexion->prepare("DELETE FROM empresas WHERE usuario_id = ?");
        if (!$stmt) {
            throw new Exception('Error al preparar la eliminación (empresas): ' . $conexion->error);
        }
        $stmt->bind_param("i", $usuario_id);
        if (!$stmt->execute()) {
            throw new Exception('Error al eliminar registros de empresas: ' . $stmt->error);
        }
        $registros_eliminados[] = "empresas ({$stmt->affected_rows})";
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
    $registros_eliminados[] = "registro_usuarios ({$stmt->affected_rows})";
    $stmt->close();

    // Confirmar la transacción
    $conexion->commit();

    // Enviar correo de confirmación al usuario (si está disponible)
    $correo_enviado = false;
    if ($enviar_correo_disponible && function_exists('enviarCorreo')) {
        $asunto = "Confirmación de Eliminación de Cuenta - YoPracticando";
        $cuerpo = "<h2>Hola $nombre_usuario,</h2>
                   <p>Te informamos que tu cuenta en YoPracticando ha sido eliminada exitosamente.</p>
                   <p>Todos tus datos asociados han sido eliminados de nuestro sistema, incluyendo " . 
                   ($tipo_usuario === 'alumno' ? "tu perfil, foto y CV." : "los datos de tu empresa, logo y vacantes.") . "</p>
                   <p>Si no solicitaste esta acción o tienes alguna duda, por favor contáctanos.</p>
                   <p>Gracias por haber sido parte de nuestra comunidad.</p>
                   <p>Saludos,<br>Equipo de YoPracticando</p>";
        
        error_log("Preparando correo de confirmación para $email_usuario");
        
        if (enviarCorreo($email_usuario, $asunto, $cuerpo)) {
            $correo_enviado = true;
            error_log("Correo de confirmación de eliminación enviado exitosamente a $email_usuario");
        } else {
            error_log("No se pudo enviar el correo de confirmación de eliminación a $email_usuario");
        }
    }

    // Cerrar la conexión
    $conexion->close();

    // Respuesta exitosa
    echo json_encode([
        "success" => true,
        "message" => "Cuenta eliminada exitosamente",
        "data" => [
            "usuario_id" => $usuario_id,
            "tipo_usuario" => $tipo_usuario,
            "email" => $email_usuario,
            "nombre_usuario" => $nombre_usuario,
            "archivos_eliminados" => $archivos_eliminados,
            "registros_eliminados" => $registros_eliminados,
            "correo_enviado" => $correo_enviado
        ],
        "timestamp" => date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {
    // Revertir la transacción en caso de error
    if (isset($conexion) && $conexion->ping()) {
        $conexion->rollback();
        $conexion->close();
    }

    // Registrar el error con más detalles
    error_log("Error en EliminarCuentaAPI.php: " . $e->getMessage() . " | Línea: " . $e->getLine() . " | Archivo: " . $e->getFile());

    // Respuesta de error
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "error_code" => "DELETE_ACCOUNT_ERROR",
        "timestamp" => date('Y-m-d H:i:s')
    ]);
}
?>