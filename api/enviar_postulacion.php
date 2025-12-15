<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Manejar preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include("../functions.php"); // Ajusta la ruta si es diferente
require_once "../enviar_correo.php"; // Ajusta la ruta si es diferente

try {
    // Verificar que sea método POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido. Solo se acepta POST");
    }

    // Obtener y decodificar datos JSON
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Error al decodificar JSON: ' . json_last_error_msg());
    }

    // Validar campos requeridos
    $missing_fields = [];
    if (!isset($data['vacante_id']) || empty($data['vacante_id'])) {
        $missing_fields[] = 'vacante_id';
    }
    if (!isset($data['usuario_id']) || empty($data['usuario_id'])) {
        $missing_fields[] = 'usuario_id';
    }

    if (!empty($missing_fields)) {
        throw new Exception('Datos incompletos. Faltan los siguientes campos: ' . implode(', ', $missing_fields));
    }

    $vacante_id = $data['vacante_id'];
    $usuario_id = $data['usuario_id'];

    // Validar que los IDs sean numéricos
    if (!is_numeric($vacante_id) || !is_numeric($usuario_id)) {
        throw new Exception('Los IDs deben ser numéricos');
    }

    // Conectar a la base de datos
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Verificar si la vacante existe y obtener datos de la empresa
    $query = "SELECT v.id, v.titulo, v.estado, v.fecha_expiracion, e.email, e.nombre_empresa, e.usuario_id as empresa_usuario_id
              FROM vacantes v 
              INNER JOIN empresas e ON v.empresa_id = e.id 
              WHERE v.id = ?";
    
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta de vacante: ' . $conexion->error);
    }
    
    $stmt->bind_param("i", $vacante_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta de vacante: ' . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        throw new Exception('La vacante no existe');
    }
    
    $vacante = $result->fetch_assoc();
    $stmt->close();

    // Verificar que la vacante esté activa y no haya expirado
    if ($vacante['estado'] !== 'activa') {
        throw new Exception('La vacante no está activa');
    }
    
    if (strtotime($vacante['fecha_expiracion']) < time()) {
        throw new Exception('La vacante ha expirado');
    }

    // Verificar datos de la empresa
    if (empty($vacante['email']) || empty($vacante['nombre_empresa'])) {
        throw new Exception('Datos de la empresa incompletos');
    }

    // Obtener el perfil del alumno
    $query = "SELECT id, nombre, apellido FROM perfil_infob WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta de perfil: ' . $conexion->error);
    }
    
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta de perfil: ' . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        throw new Exception('No puedes postularte porque no tienes un perfil de alumno registrado. Por favor, completa tu perfil para poder postularte.');
    }
    
    $perfil = $result->fetch_assoc();
    $perfil_id = $perfil['id'];
    $nombre_completo = $perfil['nombre'] . ' ' . ($perfil['apellido'] ?? '');
    $stmt->close();

    // Verificar si ya se postuló a esta vacante
    $query = "SELECT id FROM postulaciones WHERE perfil_id = ? AND vacante_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta de verificación: ' . $conexion->error);
    }
    
    $stmt->bind_param("ii", $perfil_id, $vacante_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta de verificación: ' . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        echo json_encode([
            "success" => false,
            "message" => "Ya te has postulado a esta vacante"
        ]);
        $stmt->close();
        $conexion->close();
        exit();
    }
    $stmt->close();

    // Insertar la postulación
    $fecha_postulacion = date('Y-m-d H:i:s');
    $query = "INSERT INTO postulaciones (perfil_id, vacante_id, fecha_postulacion) VALUES (?, ?, ?)";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la inserción de postulación: ' . $conexion->error);
    }
    
    $stmt->bind_param("iis", $perfil_id, $vacante_id, $fecha_postulacion);
    if (!$stmt->execute()) {
        throw new Exception('Error al insertar la postulación: ' . $stmt->error);
    }
    $postulacion_id = $conexion->insert_id;
    $stmt->close();

    // Crear notificación para la empresa
    $tipo = 'nueva_postulacion';
    $titulo = 'Nueva postulación recibida';
    $mensaje = "$nombre_completo se ha postulado a tu vacante '{$vacante['titulo']}'.";

    $enlace = "solicitudes_de_alumnos.php?vacante_id=$vacante_id";
    $datos_adicionales = json_encode([
        'vacante_id' => $vacante_id,
        'perfil_id' => $perfil_id,
        'alumno_nombre' => $nombre_completo,
        'vacante_titulo' => $vacante['titulo'],
        'postulacion_id' => $postulacion_id
    ]);

    $query = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, datos_adicionales) 
              VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($query);
    if ($stmt) {
        $stmt->bind_param("isssss", $vacante['empresa_usuario_id'], $tipo, $titulo, $mensaje, $enlace, $datos_adicionales);
        if (!$stmt->execute()) {
            error_log("Error al crear notificación: " . $stmt->error);
        }
        $stmt->close();
    }

    // Enviar correo a la empresa
    try {
        $subject = "Nueva postulación recibida para todos {$vacante['titulo']}";

        // URL de la vacante específica
        $link_vacante = "https://yopracticando.com/solicitudes_de_alumnos?vacante_id={$vacante_id}";

        // Cuerpo del correo con el link
        $body = "<h2>Hola, {$vacante['nombre_empresa']}</h2>
                 <p>Has recibido una nueva postulación para la vacante <strong>{$vacante['titulo']}</strong>.</p>
                 <p><strong>Postulante:</strong> $nombre_completo</p>
                 <p>Puedes ver los detalles de la vacante y las solicitudes aquí:</p>
                 <p><a href='$link_vacante' style='background-color:#007BFF;color:#fff;padding:10px 15px;text-decoration:none;border-radius:5px;'>Ver vacante</a></p>
                 <p>O accede directamente a tu panel de control desde YoPracticando.</p>
                 <p>Saludos,<br>Equipo de YoPracticando</p>";

        if (!enviarCorreo($vacante['email'], $subject, $body)) {
            error_log("No se pudo enviar el correo a la empresa {$vacante['email']} para la vacante $vacante_id");
        }
    } catch (Exception $e) {
        error_log("Error al enviar correo: " . $e->getMessage());
    }

    // Respuesta exitosa
    echo json_encode([
        "success" => true,
        "message" => "Postulación enviada exitosamente",
        "data" => [
            "postulacion_id" => $postulacion_id,
            "vacante_id" => $vacante_id,
            "vacante_titulo" => $vacante['titulo'],
            "fecha_postulacion" => $fecha_postulacion
        ]
    ]);

    $conexion->close();

} catch (Exception $e) {
    error_log("Error en enviar_postulacion.php: " . $e->getMessage());
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
?>
