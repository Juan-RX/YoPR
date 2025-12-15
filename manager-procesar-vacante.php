<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION["manager_id"])) {
    header("Location: manager-login.php");
    exit;
}

// Habilitar depuración
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Configurar el registro de errores
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/debug_vacante.log');

// Función para logging
function logDebug($message) {
    $timestamp = date('Y-m-d H:i:s');
    error_log("[$timestamp] $message\n", 3, __DIR__ . '/debug_vacante.log');
}

logDebug("=== INICIO PROCESAMIENTO VACANTE ===");

// Establecer la zona horaria
date_default_timezone_set('America/Mexico_City');

// Verificar si la solicitud es POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    logDebug("ERROR: Método no permitido: " . $_SERVER['REQUEST_METHOD']);
    header("Location: manager-crear-vacante.php?error=metodo_no_permitido");
    exit;
}

// Función actualizada para sanitizar HTML permitiendo más etiquetas
function sanitize_html_input($html) {
    $allowed_tags = '<p><br><ul><ol><li><strong><em><u><b><i><a><h1><h2><h3><h4><h5><h6><blockquote><code><pre><hr><table><tr><td><th><thead><tbody><span><div><img>';
    $html = strip_tags($html, $allowed_tags);
    $html = preg_replace('/<a\s[^>]*href\s*=\s*["\']javascript:.*?["\']/i', '<a>', $html);
    return $html;
}

// Obtener y sanitizar datos del formulario
$titulo = isset($_POST['titulo']) ? trim(htmlspecialchars($_POST['titulo'], ENT_QUOTES, 'UTF-8')) : '';
$categoria = isset($_POST['categoria']) ? trim(htmlspecialchars($_POST['categoria'], ENT_QUOTES, 'UTF-8')) : '';
$tipo = isset($_POST['tipo']) ? trim(htmlspecialchars($_POST['tipo'], ENT_QUOTES, 'UTF-8')) : '';
$carrera = isset($_POST['carrera']) ? trim(htmlspecialchars($_POST['carrera'], ENT_QUOTES, 'UTF-8')) : '';
$estado = isset($_POST['estado']) ? trim(htmlspecialchars($_POST['estado'], ENT_QUOTES, 'UTF-8')) : '';
$ciudad = isset($_POST['ciudad']) ? trim(htmlspecialchars($_POST['ciudad'], ENT_QUOTES, 'UTF-8')) : '';
$modalidad = isset($_POST['modalidad']) ? trim(htmlspecialchars($_POST['modalidad'], ENT_QUOTES, 'UTF-8')) : '';
$descripcion = isset($_POST['descripcion']) ? sanitize_html_input($_POST['descripcion']) : '';
$cantidad = filter_input(INPUT_POST, 'cantidad', FILTER_VALIDATE_INT) ?: null;
$dias_cierre = filter_input(INPUT_POST, 'dias_cierre', FILTER_VALIDATE_INT) ?: 0;
$tipo_pago = isset($_POST['tipo_pago']) ? trim(htmlspecialchars($_POST['tipo_pago'], ENT_QUOTES, 'UTF-8')) : '';
$moneda = isset($_POST['moneda']) ? trim(htmlspecialchars($_POST['moneda'], ENT_QUOTES, 'UTF-8')) : '';
$salario_minimo = filter_input(INPUT_POST, 'salario_minimo', FILTER_VALIDATE_FLOAT) ?: null;
$salario_maximo = filter_input(INPUT_POST, 'salario_maximo', FILTER_VALIDATE_FLOAT) ?: null;

// Modificación para permitir que salario_fijo pueda ser 0
$salario_fijo_tmp = filter_input(INPUT_POST, 'salario_fijo', FILTER_VALIDATE_FLOAT);
$salario_fijo = ($salario_fijo_tmp !== false) ? $salario_fijo_tmp : null;

$tipo_tarifa = isset($_POST['tipo_tarifa']) ? trim(htmlspecialchars($_POST['tipo_tarifa'], ENT_QUOTES, 'UTF-8')) : '';
$fecha_expiracion = isset($_POST['fecha_expiracion']) ? trim(htmlspecialchars($_POST['fecha_expiracion'], ENT_QUOTES, 'UTF-8')) : '';

// Obtener datos de evaluación
$tiene_evaluacion = isset($_POST['tiene_evaluacion']) ? trim(htmlspecialchars($_POST['tiene_evaluacion'], ENT_QUOTES, 'UTF-8')) : 'no';
$preguntas_evaluacion_json = isset($_POST['preguntas_evaluacion']) ? trim($_POST['preguntas_evaluacion']) : '';

logDebug("Tiene evaluación: $tiene_evaluacion");
logDebug("JSON evaluación: " . substr($preguntas_evaluacion_json, 0, 200) . "...");

// Obtener es_remunerada
$es_remunerada_post = isset($_POST['es_remunerada']) ? trim(htmlspecialchars($_POST['es_remunerada'], ENT_QUOTES, 'UTF-8')) : '';
$es_remunerada = ($es_remunerada_post === 'si') ? 1 : 0;

// Determinar si la vacante requiere campos de remuneración
$requiere_remuneracion = false;
if ($tipo === 'Prácticas' && $es_remunerada === 1) {
    $requiere_remuneracion = true;
}

// Validar datos obligatorios según el tipo de vacante
if ($requiere_remuneracion) {
    $required_fields = [
        'titulo' => $titulo,
        'categoria' => $categoria,
        'tipo' => $tipo,
        'estado' => $estado,
        'ciudad' => $ciudad,
        'modalidad' => $modalidad,
        'descripcion' => $descripcion,
        'dias_cierre' => $dias_cierre,
        'moneda' => $moneda,
        'tipo_tarifa' => $tipo_tarifa,
        'fecha_expiracion' => $fecha_expiracion
    ];
} else {
    $required_fields = [
        'titulo' => $titulo,
        'categoria' => $categoria,
        'tipo' => $tipo,
        'estado' => $estado,
        'ciudad' => $ciudad,
        'modalidad' => $modalidad,
        'descripcion' => $descripcion,
        'dias_cierre' => $dias_cierre,
        'fecha_expiracion' => $fecha_expiracion
    ];
}

foreach ($required_fields as $field => $value) {
    if (empty($value) || ($field === 'dias_cierre' && $value <= 0)) {
        logDebug("ERROR: Campo obligatorio faltante o inválido: $field");
        header("Location: manager-crear-vacante.php?error=campos_obligatorios_faltantes&campo=$field");
        exit;
    }
}

// Validar salarios según el tipo de pago - SOLO para vacantes remuneradas
if ($requiere_remuneracion) {
    if ($tipo_pago === 'rango') {
        if ($salario_minimo === null || $salario_maximo === null || $salario_minimo < 0 || $salario_maximo < 0 || $salario_minimo > $salario_maximo) {
            logDebug("ERROR: Rango de salario inválido: salario_minimo=$salario_minimo, salario_maximo=$salario_maximo");
            header("Location: manager-crear-vacante.php?error=rango_salario_invalido");
            exit;
        }
    } elseif ($tipo_pago === 'fijo') {
        if ($salario_fijo === null || $salario_fijo < 0) {
            logDebug("ERROR: Salario fijo inválido: salario_fijo=$salario_fijo");
            header("Location: manager-crear-vacante.php?error=salario_fijo_invalido");
            exit;
        }
    }
}

// PRIMERO: Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    logDebug("ERROR: No se pudo conectar a la base de datos: " . mysqli_connect_error());
    header("Location: manager-crear-vacante.php?error=error_conexion_db");
    exit;
}

logDebug("Conexión a BD exitosa");

// SEGUNDO: Obtener datos de la empresa
// Para manager, necesitamos obtener el usuario_id de la empresa
// Primero verificamos que venga el empresa_id en el POST
if (!isset($_POST["empresa_id"]) || empty($_POST["empresa_id"])) {
    logDebug("ERROR: No se proporcionó empresa_id");
    header("Location: manager-crear-vacante.php?error=empresa_id_faltante");
    exit;
}
$empresa_id_post = (int)$_POST["empresa_id"];

// Obtener el usuario_id de la empresa
$query_empresa = "SELECT usuario_id FROM empresas WHERE id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
if (!$stmt_empresa) {
    logDebug("ERROR: No se pudo preparar consulta para obtener usuario_id: " . $conexion->error);
    header("Location: manager-crear-vacante.php?error=error_preparar_consulta");
    exit;
}
$stmt_empresa->bind_param("i", $empresa_id_post);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
if ($result_empresa->num_rows === 0) {
    logDebug("ERROR: Empresa no encontrada");
    header("Location: manager-crear-vacante.php?error=empresa_no_encontrada");
    exit;
}
$empresa_data = $result_empresa->fetch_assoc();
$usuario_id = (int)$empresa_data["usuario_id"];
$stmt_empresa->close();

logDebug("Usuario ID obtenido de empresa: $usuario_id");

// Obtener datos completos de la empresa
$query = "SELECT id, email, nombre_empresa FROM empresas WHERE usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    logDebug("ERROR: No se pudo preparar consulta (obtener empresa): " . $conexion->error);
    header("Location: manager-crear-vacante.php?error=error_preparar_consulta");
    exit;
}
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    logDebug("ERROR: No se encontró la empresa para usuario_id: $usuario_id");
    header("Location: manager-crear-vacante.php?error=empresa_no_encontrada");
    exit;
}
$empresa = $result->fetch_assoc();
$empresa_id = $empresa['id'];
$email_empresa = $empresa['email'];
$nombre_empresa = $empresa['nombre_empresa'];
$stmt->close();

logDebug("Empresa encontrada: ID=$empresa_id, nombre=$nombre_empresa");

// Calcular fecha de publicación
$fecha_publicacion = date('Y-m-d');

// Validar fecha de expiración
$fecha_expiracion_timestamp = strtotime($fecha_expiracion);
$fecha_publicacion_timestamp = strtotime($fecha_publicacion);
if ($fecha_expiracion_timestamp === false || $fecha_expiracion_timestamp <= $fecha_publicacion_timestamp) {
    logDebug("ERROR: Fecha de expiración inválida: $fecha_expiracion");
    header("Location: manager-crear-vacante.php?error=fecha_expiracion_invalida");
    exit;
}

// Para vacantes NO remuneradas, establecer valores por defecto en campos de remuneración
if (!$requiere_remuneracion) {
    $tipo_pago = 'no_aplica';
    $moneda = 'MXN';
    $salario_minimo = 0.00;
    $salario_maximo = 0.00;
    $salario_fijo = 0.00;
    $tipo_tarifa = 'no_aplica';
}

// Iniciar transacción
$conexion->begin_transaction();

try {
    // Inicializar variable para el ID de la evaluación
    $evaluacion_id = null;
    
    // Procesar evaluación si existe
    if ($tiene_evaluacion === 'si' && !empty($preguntas_evaluacion_json)) {
        logDebug("Procesando evaluación...");
        
        $datos_evaluacion = json_decode($preguntas_evaluacion_json, true);
        
        if (!$datos_evaluacion || !isset($datos_evaluacion['preguntas']) || !is_array($datos_evaluacion['preguntas'])) {
            throw new Exception("Formato de evaluación inválido");
        }
        
        // Determinar si es plantilla o personalizado
        $tipo_evaluacion = isset($datos_evaluacion['tipo']) ? $datos_evaluacion['tipo'] : 'personalizado';
        $plantilla_id = isset($datos_evaluacion['plantilla_id']) ? (int)$datos_evaluacion['plantilla_id'] : null;
        
        logDebug("Tipo de evaluación: $tipo_evaluacion, Plantilla ID: " . ($plantilla_id ?? 'NULL'));
        
        if ($tipo_evaluacion === 'plantilla' && $plantilla_id) {
            // Usar plantilla existente
            logDebug("Usando plantilla ID: $plantilla_id");
            $evaluacion_id = $plantilla_id;
        } else {
            // Crear nueva evaluación personalizada
            logDebug("Creando evaluación personalizada");
            
            // Generar nombre de evaluación
            $nombre_evaluacion = "Evaluación para: " . substr($titulo, 0, 50);
            $descripcion_evaluacion = "Evaluación personalizada para la vacante: $titulo";
            
            // Insertar evaluación
            $query_eval = "INSERT INTO evaluaciones (nombre, descripcion, empresa_id, tipo, activo, fecha_creacion) 
                          VALUES (?, ?, ?, 'personalizado', 1, NOW())";
            $stmt_eval = $conexion->prepare($query_eval);
            
            if (!$stmt_eval) {
                throw new Exception("Error preparando inserción de evaluación: " . $conexion->error);
            }
            
            $stmt_eval->bind_param("ssi", $nombre_evaluacion, $descripcion_evaluacion, $empresa_id);
            
            if (!$stmt_eval->execute()) {
                throw new Exception("Error ejecutando inserción de evaluación: " . $stmt_eval->error);
            }
            
            $evaluacion_id = $stmt_eval->insert_id;
            $stmt_eval->close();
            
            logDebug("Evaluación creada con ID: $evaluacion_id");
            
            // Insertar preguntas
            if (count($datos_evaluacion['preguntas']) > 0) {
                $orden = 1;
                
                foreach ($datos_evaluacion['preguntas'] as $pregunta) {
                    $pregunta_texto = $pregunta['pregunta'];
                    $tipo_pregunta = $pregunta['tipo'];
                    
                    logDebug("Insertando pregunta $orden: " . substr($pregunta_texto, 0, 50) . "...");
                    
                    $query_pregunta = "INSERT INTO preguntas_evaluacion (evaluacion_id, pregunta, tipo, orden, puntos, fecha_creacion) 
                                      VALUES (?, ?, ?, ?, 2.00, NOW())";
                    $stmt_pregunta = $conexion->prepare($query_pregunta);
                    
                    if (!$stmt_pregunta) {
                        throw new Exception("Error preparando inserción de pregunta: " . $conexion->error);
                    }
                    
                    $stmt_pregunta->bind_param("issi", $evaluacion_id, $pregunta_texto, $tipo_pregunta, $orden);
                    
                    if (!$stmt_pregunta->execute()) {
                        throw new Exception("Error ejecutando inserción de pregunta: " . $stmt_pregunta->error);
                    }
                    
                    $pregunta_id = $stmt_pregunta->insert_id;
                    $stmt_pregunta->close();
                    
                    logDebug("Pregunta creada con ID: $pregunta_id");
                    
                    // Si es de opción múltiple, insertar opciones
                    if ($tipo_pregunta === 'multiple' && isset($pregunta['opciones'])) {
                        $orden_opcion = 0;
                        logDebug("Insertando " . count($pregunta['opciones']) . " opciones para pregunta $pregunta_id");
                        
                        foreach ($pregunta['opciones'] as $opcion_texto) {
                            $es_correcta = ($pregunta['respuesta_correcta'] == $orden_opcion) ? 1 : 0;
                            
                            $query_opcion = "INSERT INTO opciones_respuesta (pregunta_id, opcion, es_correcta, orden, fecha_creacion) 
                                           VALUES (?, ?, ?, ?, NOW())";
                            $stmt_opcion = $conexion->prepare($query_opcion);
                            
                            if (!$stmt_opcion) {
                                throw new Exception("Error preparando inserción de opción: " . $conexion->error);
                            }
                            
                            $stmt_opcion->bind_param("isii", $pregunta_id, $opcion_texto, $es_correcta, $orden_opcion);
                            
                            if (!$stmt_opcion->execute()) {
                                throw new Exception("Error ejecutando inserción de opción: " . $stmt_opcion->error);
                            }
                            
                            $stmt_opcion->close();
                            $orden_opcion++;
                        }
                        logDebug("Opciones creadas para pregunta ID: $pregunta_id");
                    }
                    
                    $orden++;
                }
            }
        }
    }

    logDebug("Evaluacion ID final antes de insertar vacante: " . ($evaluacion_id ?? 'NULL'));

    // Insertar la vacante en la base de datos
    $query = "INSERT INTO vacantes (
        empresa_id, usuario_id, titulo, categoria, tipo, carrera, estado_ubicacion, ciudad, modalidad, descripcion, 
        cantidad, dias_cierre, fecha_publicacion, fecha_expiracion, tipo_pago, moneda, 
        salario_minimo, salario_maximo, salario_fijo, tipo_tarifa, estado, evaluacion_id
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activa', ?)";

    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar consulta (insertar vacante): " . $conexion->error);
    }

    $stmt->bind_param(
        "iissssssssiissssdddsi",
        $empresa_id, 
        $usuario_id, 
        $titulo, 
        $categoria, 
        $tipo, 
        $carrera, 
        $estado, 
        $ciudad, 
        $modalidad, 
        $descripcion,
        $cantidad, 
        $dias_cierre, 
        $fecha_publicacion, 
        $fecha_expiracion, 
        $tipo_pago, 
        $moneda,
        $salario_minimo, 
        $salario_maximo, 
        $salario_fijo, 
        $tipo_tarifa,
        $evaluacion_id
    );

    if (!$stmt->execute()) {
        throw new Exception("Error al insertar vacante: " . $stmt->error);
    }

    $vacante_id = $stmt->insert_id;
    $stmt->close();

    logDebug("Vacante creada con ID: $vacante_id");

    // Si se creó una evaluación personalizada, actualizar el campo vacante_id
    if ($evaluacion_id && $tiene_evaluacion === 'si' && !empty($preguntas_evaluacion_json)) {
        $datos_evaluacion = json_decode($preguntas_evaluacion_json, true);
        
        // Solo actualizar si es una evaluación personalizada (no plantilla)
        if ($datos_evaluacion && $datos_evaluacion['tipo'] === 'personalizado') {
            logDebug("Actualizando evaluación personalizada con vacante_id: $vacante_id");
            
            $query_update_eval = "UPDATE evaluaciones SET vacante_id = ? WHERE id = ?";
            $stmt_update_eval = $conexion->prepare($query_update_eval);
            
            if (!$stmt_update_eval) {
                throw new Exception("Error preparando actualización de evaluación: " . $conexion->error);
            }
            
            $stmt_update_eval->bind_param("ii", $vacante_id, $evaluacion_id);
            
            if (!$stmt_update_eval->execute()) {
                throw new Exception("Error ejecutando actualización de evaluación: " . $stmt_update_eval->error);
            }
            
            $stmt_update_eval->close();
            logDebug("Evaluación actualizada correctamente");
        }
    }

    // Confirmar transacción
    $conexion->commit();
    logDebug("Transacción confirmada exitosamente");

    $_SESSION['success_message'] = "La vacante ha sido creada correctamente.";
    logDebug("=== FIN PROCESAMIENTO EXITOSO ===");

    // Enviar correo de confirmación
    $asunto = "Vacante creada exitosamente: $titulo";
    $evaluacion_info = '';
    if ($tiene_evaluacion === 'si' && $evaluacion_id) {
        $evaluacion_info = '<li><strong>Evaluación:</strong> Sí (incluida)</li>';
    }
    
    $cuerpo = "
        <h2>Hola, $nombre_empresa</h2>
        <p>Nos complace informarte que la vacante <strong>$titulo</strong> ha sido creada exitosamente.</p>
        <p>Detalles de la vacante:</p>
        <ul>
            <li><strong>Categoría:</strong> $categoria</li>
            <li><strong>Tipo:</strong> $tipo</li>
            <li><strong>Estado:</strong> $estado</li>
            <li><strong>Ciudad:</strong> $ciudad</li>
            <li><strong>Modalidad:</strong> $modalidad</li>
            <li><strong>Cierre:</strong> $dias_cierre días</li>
            <li><strong>Fecha de expiración:</strong> $fecha_expiracion</li>
            $evaluacion_info
        </ul>
        <p>Puedes gestionar tus vacantes desde tu panel de control.</p>
        <p>¡Gracias por utilizar YoPracticando!</p>
    ";

    enviarCorreo($email_empresa, $asunto, $cuerpo);

} catch (Exception $e) {
    // Revertir transacción en caso de error
    $conexion->rollback();
    $error_msg = $e->getMessage();
    logDebug("ERROR EN TRANSACCIÓN: $error_msg");
    logDebug("=== FIN PROCESAMIENTO CON ERROR ===");
    
    // Guardar el error en la sesión para mostrarlo
    $_SESSION['error_message'] = "Error al crear la vacante: " . $error_msg;
    
    header("Location: manager-crear-vacante.php?error=error_crear_vacante&detalle=" . urlencode(substr($error_msg, 0, 100)));
    exit;
}

$conexion->close();

// Redirigir a la página de vacantes
header("Location: manager-listado-empresas.php");
exit;
?>