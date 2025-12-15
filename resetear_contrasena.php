<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php'; // Asegúrate de que este archivo esté configurado para el dominio

// URL base del dominio
define('BASE_URL', 'https://yopracticando.com/');

try {
    // Verificar si se proporcionó un token
    if (!isset($_GET['token']) || empty(trim($_GET['token']))) {
        header('Location: ' . BASE_URL . 'index.php?tab=recover&error=token_invalido');
        exit;
    }

    $token = trim($_GET['token']);

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Verificar el token
    $query = "SELECT usuario_id, fecha_expiracion, usado FROM recuperacion_contrasena WHERE token = ? AND usado = 0";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar token): ' . $conexion->error);
    }
    $stmt->bind_param("s", $token);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar token): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        $conexion->close();
        header('Location: ' . BASE_URL . 'index.php?tab=recover&error=token_invalido');
        exit;
    }

    $token_data = $result->fetch_assoc();
    $usuario_id = $token_data['usuario_id'];
    $fecha_expiracion = strtotime($token_data['fecha_expiracion']);
    $stmt->close();

    // Verificar si el token ha expirado
    if (time() > $fecha_expiracion) {
        $conexion->close();
        header('Location: ' . BASE_URL . 'index.php?tab=recover&error=token_expirado');
        exit;
    }

    // Obtener el correo del usuario
    $query = "SELECT email FROM registro_usuarios WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (obtener email): ' . $conexion->error);
    }
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (obtener email): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        $conexion->close();
        header('Location: ' . BASE_URL . 'index.php?tab=recover&error=usuario_no_encontrado');
        exit;
    }
    $usuario = $result->fetch_assoc();
    $email = $usuario['email'];
    $stmt->close();

    // Procesar el formulario
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_POST['new_password']) || empty(trim($_POST['new_password']))) {
            $error_message = 'Por favor, ingresa una nueva contraseña.';
        } else {
            $new_password = trim($_POST['new_password']);

            // Actualizar la contraseña (sin restricciones adicionales)
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $query = "UPDATE registro_usuarios SET password = ? WHERE id = ?";
            $stmt = $conexion->prepare($query);
            if (!$stmt) {
                throw new Exception('Error al preparar la consulta (actualizar contraseña): ' . $conexion->error);
            }
            $stmt->bind_param("si", $hashed_password, $usuario_id);
            if (!$stmt->execute()) {
                throw new Exception('Error al ejecutar la consulta (actualizar contraseña): ' . $stmt->error);
            }
            $stmt->close();

            // Marcar el token como usado
            $query = "UPDATE recuperacion_contrasena SET usado = 1 WHERE token = ?";
            $stmt = $conexion->prepare($query);
            if (!$stmt) {
                throw new Exception('Error al preparar la consulta (marcar token como usado): ' . $conexion->error);
            }
            $stmt->bind_param("s", $token);
            if (!$stmt->execute()) {
                throw new Exception('Error al ejecutar la consulta (marcar token como usado): ' . $stmt->error);
            }
            $stmt->close();

            // Enviar correo de notificación
            $asunto = "Tu Contraseña Ha Sido Restablecida - YoPracticando";
            $cuerpo = "<h2>Hola $email,</h2>
                       <p>Tu contraseña en YoPracticando ha sido restablecida exitosamente.</p>
                       <p><strong>Correo:</strong> $email</p>
                       <p><strong>Nueva Contraseña:</strong> $new_password</p>
                       <p>Por razones de seguridad, te recomendamos cambiar esta contraseña después de iniciar sesión.</p>
                       <p>Si no realizaste este cambio, por favor contacta a nuestro equipo de soporte inmediatamente.</p>
                       <p>Saludos,<br>Equipo de YoPracticando</p>";

            if (!enviarCorreo($email, $asunto, $cuerpo)) {
                error_log("No se pudo enviar el correo de notificación a $email después de restablecer la contraseña");
            }

            $conexion->close();
            header('Location: ' . BASE_URL . 'index.php?tab=login&success=contrasena_actualizada');
            exit;
        }
    }

    $conexion->close();

} catch (Exception $e) {
    error_log("Error en resetear_contrasena.php: " . $e->getMessage());
    header('Location: ' . BASE_URL . 'index.php?tab=recover&error=error_general');
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restablecer Contraseña</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Estilos mantenidos como en tu código original */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: "-apple-system", BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        body {
            min-height: 100vh;
            background: rgb(245, 245, 245);
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 1rem;
        }
        .formulario-contenedor {
            max-width: 30rem;
            width: 100%;
            margin: 0 auto;
            padding: 2rem;
            background: white;
            border-radius: 16px;
            box-shadow: 0 5px 7px 4px rgba(0, 0, 0, 0.1);
        }
        h1 {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.45rem;
            color: #1f2937;
        }
        .subtitulo {
            color: #6b7280;
            margin-bottom: 2rem;
            font-size: 0.875rem;
        }
        .grupo-formulario {
            margin-bottom: 1rem;
        }
        label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            color: #374151;
            margin-bottom: 0.25rem;
        }
        input[type="password"] {
            width: 100%;
            padding: 0.5rem 0.75rem;
            border: 1px solid #d1d5db;
            border-radius: 0.375rem;
            font-size: 0.875rem;
            transition: border-color 0.2s;
        }
        input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
        }
        .boton-ingresar {
            width: 100%;
            background: #2563eb;
            color: white;
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 0.375rem;
            font-size: 0.875rem;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .boton-ingresar:hover {
            background: #1d4ed8;
        }
        .error-message {
            text-align: center;
            margin-top: 0.5rem;
            margin-bottom: 0.5rem;
            font-size: 0.875rem;
            color: #ef4444;
        }
    </style>
</head>
<body>
    <div class="formulario-contenedor">
        <h1>Restablecer Contraseña</h1>
        <p class="subtitulo">Ingresa tu nueva contraseña.</p>

        <form method="POST" action="">
            <div class="grupo-formulario">
                <label>Nueva Contraseña <span style="color: #ef4444;">*</span></label>
                <input type="password" name="new_password" required placeholder="••••">
            </div>

            <button type="submit" class="boton-ingresar">Restablecer Contraseña</button>

            <?php if (isset($error_message)): ?>
                <div class="error-message"><?php echo htmlspecialchars($error_message); ?></div>
            <?php endif; ?>
        </form>
    </div>
</body>
</html>