<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';

// Configurar manejo de errores
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

// Capturar errores fatales y warnings
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        // Solo mostrar si no se ha enviado respuesta aún
        if (!headers_sent()) {
            http_response_code(500);
            $error_msg = isset($error['message']) ? $error['message'] : 'Error desconocido';
            $error_line = isset($error['line']) ? $error['line'] : 'desconocida';
            $error_file = isset($error['file']) ? basename($error['file']) : 'desconocido';
            
            // Log completo del error
            error_log("Error fatal en procesar_evaluacion.php: " . $error_msg . " en línea " . $error_line . " del archivo " . $error_file);
            error_log("Tipo de error: " . $error['type']);
            error_log("Archivo completo: " . ($error['file'] ?? 'N/A'));
            
            // Truncar mensaje si es muy largo pero mantener información importante
            $display_msg = $error_msg;
            if (strlen($display_msg) > 200) {
                $display_msg = substr($display_msg, 0, 200) . '...';
            }
            
            echo json_encode([
                'success' => false,
                'message' => 'Error interno del servidor: ' . htmlspecialchars($display_msg, ENT_QUOTES, 'UTF-8')
            ]);
        }
    }
});

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No has iniciado sesión']);
    exit;
}

// Verificar que la solicitud es POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

// Obtener datos del formulario
$evaluacion_id = isset($_POST['evaluacion_id']) ? (int)$_POST['evaluacion_id'] : 0;
$postulacion_id = isset($_POST['postulacion_id']) ? (int)$_POST['postulacion_id'] : 0;
$vacante_id = isset($_POST['vacante_id']) ? (int)$_POST['vacante_id'] : 0;
$tipo_evaluacion = isset($_POST['tipo_evaluacion']) ? trim($_POST['tipo_evaluacion']) : '';
$alumno_id = (int)$_SESSION['usuario_id'];

// Validar datos obligatorios
if ($evaluacion_id <= 0 || empty($tipo_evaluacion)) {
    echo json_encode(['success' => false, 'message' => 'Datos inválidos: falta evaluacion_id o tipo_evaluacion']);
    exit;
}

// Si no viene postulacion_id, debe venir vacante_id
if ($postulacion_id <= 0 && $vacante_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Datos inválidos: falta postulacion_id o vacante_id']);
    exit;
}

$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error al conectar a la base de datos']);
    exit;
}

// Verificar que el usuario existe en la tabla registro_usuarios
$query_usuario = "SELECT id FROM registro_usuarios WHERE id = ?";
$stmt_usuario = $conexion->prepare($query_usuario);
$stmt_usuario->bind_param("i", $alumno_id);
$stmt_usuario->execute();
$result_usuario = $stmt_usuario->get_result();
$usuario = $result_usuario->fetch_assoc();
$stmt_usuario->close();

if (!$usuario) {
    echo json_encode(['success' => false, 'message' => 'Usuario no encontrado']);
    exit;
}

// Verificar que el alumno tiene un perfil
$query_perfil = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
$stmt_perfil = $conexion->prepare($query_perfil);
$stmt_perfil->bind_param("i", $alumno_id);
$stmt_perfil->execute();
$result_perfil = $stmt_perfil->get_result();
$perfil = $result_perfil->fetch_assoc();
$perfil_id = $perfil ? $perfil['id'] : null;
$stmt_perfil->close();

if (!$perfil_id) {
    echo json_encode(['success' => false, 'message' => 'No tienes un perfil creado']);
    exit;
}

// Verificar o crear la postulación (se moverá dentro de la transacción si es necesario)
$postulacion_creada = false;
if ($postulacion_id > 0) {
    // Si viene postulacion_id, verificar que existe y pertenece al alumno
    $query_postulacion = "SELECT p.vacante_id FROM postulaciones p 
                          WHERE p.id = ? AND p.perfil_id = ?";
    $stmt_postulacion = $conexion->prepare($query_postulacion);
    $stmt_postulacion->bind_param("ii", $postulacion_id, $perfil_id);
    $stmt_postulacion->execute();
    $result_postulacion = $stmt_postulacion->get_result();

    if ($result_postulacion->num_rows === 0) {
        $stmt_postulacion->close();
        echo json_encode(['success' => false, 'message' => 'Postulación no encontrada o no tienes permiso']);
        exit;
    }
    $postulacion = $result_postulacion->fetch_assoc();
    $vacante_id = $postulacion['vacante_id'];
    $stmt_postulacion->close();
} else {
    // Si no viene postulacion_id, verificar si ya existe postulación para esta vacante
    $query_postulacion_existente = "SELECT id FROM postulaciones WHERE perfil_id = ? AND vacante_id = ?";
    $stmt_postulacion_existente = $conexion->prepare($query_postulacion_existente);
    $stmt_postulacion_existente->bind_param("ii", $perfil_id, $vacante_id);
    $stmt_postulacion_existente->execute();
    $result_postulacion_existente = $stmt_postulacion_existente->get_result();
    
    if ($result_postulacion_existente->num_rows > 0) {
        // Ya existe postulación, usar esa
        $postulacion_existente = $result_postulacion_existente->fetch_assoc();
        $postulacion_id = $postulacion_existente['id'];
    } else {
        // No existe postulación, se creará dentro de la transacción
        $postulacion_creada = false; // Se marcará como true cuando se cree
    }
    $stmt_postulacion_existente->close();
}

// Verificar que la evaluación está asociada a esta vacante y está activa
// Buscar por vacantes.evaluacion_id (más confiable que evaluaciones.vacante_id)
$query_evaluacion = "
    SELECT e.*, e.puntaje_minimo
    FROM evaluaciones e
    INNER JOIN vacantes v ON e.id = v.evaluacion_id
    WHERE e.id = ? AND v.id = ? AND e.estado = 'activa'
    LIMIT 1
";
$stmt_evaluacion = $conexion->prepare($query_evaluacion);
$stmt_evaluacion->bind_param("ii", $evaluacion_id, $vacante_id);
$stmt_evaluacion->execute();
$result_evaluacion = $stmt_evaluacion->get_result();

if ($result_evaluacion->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Evaluación no encontrada o no está disponible']);
    exit;
}

$evaluacion = $result_evaluacion->fetch_assoc();
$puntaje_minimo = $evaluacion['puntaje_minimo'] ? (float)$evaluacion['puntaje_minimo'] : 70.0; // Por defecto 70%
$stmt_evaluacion->close();

// Verificar si el alumno ya completó esta evaluación (solo si ya tenemos postulacion_id)
// Si no tenemos postulacion_id, se verificará después de crearla dentro de la transacción
if ($postulacion_id > 0) {
    $query_resultado_existente = "SELECT id FROM resultados_evaluaciones 
                                  WHERE evaluacion_id = ? AND candidato_id = ? AND postulacion_id = ?";
    $stmt_resultado_existente = $conexion->prepare($query_resultado_existente);
    $stmt_resultado_existente->bind_param("iii", $evaluacion_id, $alumno_id, $postulacion_id);
    $stmt_resultado_existente->execute();
    $result_resultado_existente = $stmt_resultado_existente->get_result();

    if ($result_resultado_existente->num_rows > 0) {
        $stmt_resultado_existente->close();
        echo json_encode(['success' => false, 'message' => 'Ya has completado esta evaluación']);
        exit;
    }
    $stmt_resultado_existente->close();
}

// Obtener todas las preguntas de la evaluación
$query_preguntas = "SELECT id, tipo FROM preguntas_evaluacion WHERE evaluacion_id = ? ORDER BY orden ASC";
$stmt_preguntas = $conexion->prepare($query_preguntas);
$stmt_preguntas->bind_param("i", $evaluacion_id);
$stmt_preguntas->execute();
$result_preguntas = $stmt_preguntas->get_result();

$preguntas = [];
while ($row = $result_preguntas->fetch_assoc()) {
    $preguntas[] = $row;
}
$stmt_preguntas->close();

if (count($preguntas) === 0) {
    echo json_encode(['success' => false, 'message' => 'No hay preguntas en esta evaluación']);
    exit;
}

// Iniciar transacción
$conexion->begin_transaction();

try {
    // Si no existe postulación, crearla dentro de la transacción
    if ($postulacion_id <= 0) {
        $fecha_postulacion = date('Y-m-d H:i:s');
        $query_insert_postulacion = "INSERT INTO postulaciones (perfil_id, vacante_id, fecha_postulacion) VALUES (?, ?, ?)";
        $stmt_insert_postulacion = $conexion->prepare($query_insert_postulacion);
        if (!$stmt_insert_postulacion) {
            throw new Exception('Error al crear la postulación: ' . $conexion->error);
        }
        $stmt_insert_postulacion->bind_param("iis", $perfil_id, $vacante_id, $fecha_postulacion);
        if (!$stmt_insert_postulacion->execute()) {
            $stmt_insert_postulacion->close();
            throw new Exception('Error al crear la postulación: ' . $stmt_insert_postulacion->error);
        }
        $postulacion_id = $conexion->insert_id;
        $stmt_insert_postulacion->close();
        error_log("Postulación creada dentro de la transacción con ID: " . $postulacion_id);
    }
    
    // Verificar que la postulación existe antes de continuar
    $query_verificar_postulacion = "SELECT id FROM postulaciones WHERE id = ?";
    $stmt_verificar_postulacion = $conexion->prepare($query_verificar_postulacion);
    if (!$stmt_verificar_postulacion) {
        throw new Exception('Error al verificar postulación: ' . $conexion->error);
    }
    $stmt_verificar_postulacion->bind_param("i", $postulacion_id);
    $stmt_verificar_postulacion->execute();
    $result_verificar_postulacion = $stmt_verificar_postulacion->get_result();
    if ($result_verificar_postulacion->num_rows === 0) {
        $stmt_verificar_postulacion->close();
        throw new Exception('Error: La postulación con ID ' . $postulacion_id . ' no existe en la base de datos');
    }
    $stmt_verificar_postulacion->close();
    
    // Guardar la fecha de inicio (puede ser NULL si no se guarda)
    $fecha_inicio = date('Y-m-d H:i:s');
    $fecha_finalizacion = date('Y-m-d H:i:s');
    
    // Calcular resultados según el tipo de evaluación
    $puntaje_total = 0;
    $puntaje_maximo = 0;
    $respuestas_correctas = 0;
    $total_preguntas = 0; // Se calculará después, solo contando preguntas de opción múltiple

    // Obtener todas las opciones de todas las preguntas para cálculo
    $opciones_data = [];
    $preguntas_multiple = 0;
    
    foreach ($preguntas as $pregunta) {
        if ($pregunta['tipo'] === 'multiple') {
            $preguntas_multiple++;
            $query_opciones = "SELECT id, es_correcta, valor_puntuacion 
                              FROM opciones_respuesta 
                              WHERE pregunta_id = ?";
            $stmt_opciones = $conexion->prepare($query_opciones);
            $stmt_opciones->bind_param("i", $pregunta['id']);
            $stmt_opciones->execute();
            $result_opciones = $stmt_opciones->get_result();
            
            $max_valor_pregunta = 0;
            
            while ($opcion = $result_opciones->fetch_assoc()) {
                $opciones_data[$opcion['id']] = $opcion;
                
                // Para confianza: encontrar el valor máximo entre todas las opciones de esta pregunta
                if ($tipo_evaluacion === 'confianza' && isset($opcion['valor_puntuacion'])) {
                    $valor_opcion = (int)$opcion['valor_puntuacion'];
                    if ($valor_opcion > $max_valor_pregunta) {
                        $max_valor_pregunta = $valor_opcion;
                    }
                }
            }
            $stmt_opciones->close();
            
            // Calcular puntaje máximo según el tipo
            if ($tipo_evaluacion === 'confianza') {
                // Para confianza: suma el valor máximo de cada pregunta (máximo valor_puntuacion encontrado)
                $puntaje_maximo += $max_valor_pregunta > 0 ? $max_valor_pregunta : 5; // Por defecto 5 si no hay valores
            } elseif ($tipo_evaluacion === 'psicometrico') {
                // Para psicométrica: cada pregunta vale 1 punto si es correcta
                $puntaje_maximo += 1;
            } else {
                // Para personalizado, usar es_correcta como psicométrica
                $puntaje_maximo += 1;
            }
        } else {
            // Para preguntas abiertas, no se califican automáticamente
            $puntaje_maximo += 0;
        }
    }

    // Asignar total_preguntas con el conteo de preguntas de opción múltiple
    $total_preguntas = $preguntas_multiple;

    // Validación: asegurar que el máximo no sea 0
    if ($puntaje_maximo == 0) {
        if ($tipo_evaluacion === 'psicometrico' || $tipo_evaluacion === 'personalizado') {
            $puntaje_maximo = $preguntas_multiple;
        } elseif ($tipo_evaluacion === 'confianza') {
            $puntaje_maximo = $preguntas_multiple * 5; // Por defecto 5 puntos por pregunta
        }
    }

    // Procesar respuestas del formulario
    foreach ($preguntas as $pregunta) {
        $pregunta_key = 'pregunta_' . $pregunta['id'];
        
        if ($pregunta['tipo'] === 'multiple') {
            // Respuesta de opción múltiple
            if (!isset($_POST[$pregunta_key])) {
                throw new Exception("Falta la respuesta para la pregunta " . $pregunta['id']);
            }
            
            $opcion_seleccionada_id = (int)$_POST[$pregunta_key];
            
            if (!isset($opciones_data[$opcion_seleccionada_id])) {
                throw new Exception("Opción no válida para la pregunta " . $pregunta['id']);
            }
            
            $opcion_seleccionada = $opciones_data[$opcion_seleccionada_id];
            
            // Calcular puntaje según el tipo de evaluación
            if ($tipo_evaluacion === 'confianza') {
                // Para confianza: sumar el valor_puntuacion de la opción seleccionada
                $puntos_pregunta = isset($opcion_seleccionada['valor_puntuacion']) ? (int)$opcion_seleccionada['valor_puntuacion'] : 0;
                $puntaje_total += $puntos_pregunta;
            } elseif ($tipo_evaluacion === 'psicometrico') {
                // Para psicométrica: 1 punto si es correcta, 0 si no
                if ($opcion_seleccionada['es_correcta']) {
                    $puntaje_total += 1;
                    $respuestas_correctas++;
                }
            } else {
                // Para personalizado, usar es_correcta como psicométrica
                if ($opcion_seleccionada['es_correcta']) {
                    $puntaje_total += 1;
                    $respuestas_correctas++;
                }
            }
            
            // Guardar respuesta en respuestas_candidatos
            $query_insert_respuesta = "INSERT INTO respuestas_candidatos 
                                      (evaluacion_id, candidato_id, pregunta_id, opcion_id, puntaje_obtenido, fecha_respuesta) 
                                      VALUES (?, ?, ?, ?, ?, NOW())";
            $stmt_insert_respuesta = $conexion->prepare($query_insert_respuesta);
            $puntos_respuesta = ($tipo_evaluacion === 'confianza' && isset($opcion_seleccionada['valor_puntuacion'])) 
                              ? (float)$opcion_seleccionada['valor_puntuacion'] 
                              : ($opcion_seleccionada['es_correcta'] ? 1.0 : 0.0);
            $stmt_insert_respuesta->bind_param("iiiid", $evaluacion_id, $alumno_id, $pregunta['id'], $opcion_seleccionada_id, $puntos_respuesta);
            $stmt_insert_respuesta->execute();
            $stmt_insert_respuesta->close();
            
        } else {
            // Respuesta abierta
            $respuesta_texto = isset($_POST[$pregunta_key]) ? trim($_POST[$pregunta_key]) : '';
            
            if (empty($respuesta_texto)) {
                throw new Exception("La respuesta para la pregunta " . $pregunta['id'] . " no puede estar vacía");
            }
            
            // Guardar respuesta abierta (no se califica automáticamente)
            $query_insert_respuesta = "INSERT INTO respuestas_candidatos 
                                      (evaluacion_id, candidato_id, pregunta_id, respuesta_abierta, fecha_respuesta) 
                                      VALUES (?, ?, ?, ?, NOW())";
            $stmt_insert_respuesta = $conexion->prepare($query_insert_respuesta);
            $stmt_insert_respuesta->bind_param("iiis", $evaluacion_id, $alumno_id, $pregunta['id'], $respuesta_texto);
            $stmt_insert_respuesta->execute();
            $stmt_insert_respuesta->close();
        }
    }

    // Calcular porcentaje
    if ($puntaje_maximo > 0) {
        $porcentaje = ($puntaje_total / $puntaje_maximo) * 100;
    } else {
        $porcentaje = 0;
    }
    
    // Determinar si aprobó (usando puntaje_minimo de la evaluación o 70% por defecto)
    $aprobado = ($porcentaje >= $puntaje_minimo) ? 1 : 0;
    
    // Calcular tiempo empleado (puede ser NULL si no se guarda)
    $tiempo_empleado = null; // Puedes implementar esto si guardas fecha_inicio

    // Determinar valores para respuestas_correctas y total_preguntas según el tipo de evaluación
    // Para confianza: NULL (no aplica, se usa valor_puntuacion)
    // Para psicométricas/personalizadas: valores calculados
    $respuestas_correctas_db = ($tipo_evaluacion === 'confianza') ? null : $respuestas_correctas;
    $total_preguntas_db = ($tipo_evaluacion === 'confianza') ? null : $total_preguntas;

    // Verificar que postulacion_id sea válido antes de guardar
    if ($postulacion_id <= 0) {
        throw new Exception('Error: postulacion_id no válido al guardar el resultado');
    }
    
    // Verificar que la postulación existe en la base de datos (dentro de la transacción)
    $query_verificar_postulacion = "SELECT id FROM postulaciones WHERE id = ?";
    $stmt_verificar_postulacion = $conexion->prepare($query_verificar_postulacion);
    if (!$stmt_verificar_postulacion) {
        throw new Exception('Error al verificar postulación: ' . $conexion->error);
    }
    $stmt_verificar_postulacion->bind_param("i", $postulacion_id);
    $stmt_verificar_postulacion->execute();
    $result_verificar_postulacion = $stmt_verificar_postulacion->get_result();
    if ($result_verificar_postulacion->num_rows === 0) {
        $stmt_verificar_postulacion->close();
        throw new Exception('Error: La postulación con ID ' . $postulacion_id . ' no existe en la base de datos');
    }
    $stmt_verificar_postulacion->close();
    
    // Verificar que el usuario (candidato_id) existe en la tabla registro_usuarios
    $query_verificar_usuario = "SELECT id FROM registro_usuarios WHERE id = ?";
    $stmt_verificar_usuario = $conexion->prepare($query_verificar_usuario);
    if (!$stmt_verificar_usuario) {
        throw new Exception('Error al verificar usuario: ' . $conexion->error);
    }
    $stmt_verificar_usuario->bind_param("i", $alumno_id);
    $stmt_verificar_usuario->execute();
    $result_verificar_usuario = $stmt_verificar_usuario->get_result();
    if ($result_verificar_usuario->num_rows === 0) {
        $stmt_verificar_usuario->close();
        throw new Exception('Error: El usuario con ID ' . $alumno_id . ' no existe en la tabla registro_usuarios');
    }
    $stmt_verificar_usuario->close();
    
    error_log("Verificaciones completadas - Postulacion ID: $postulacion_id, Usuario ID: $alumno_id, Evaluacion ID: $evaluacion_id");

    // Guardar resultado en resultados_evaluaciones
    // Manejar NULL correctamente usando COALESCE o consulta condicional
    if ($respuestas_correctas_db === null && $total_preguntas_db === null) {
        // Ambos son NULL (evaluación de confianza)
        $query_insert_resultado = "INSERT INTO resultados_evaluaciones 
                                  (evaluacion_id, candidato_id, postulacion_id, puntaje_total, puntaje_maximo, 
                                   respuestas_correctas, total_preguntas, porcentaje, aprobado, fecha_inicio, fecha_finalizacion, fecha_creacion) 
                                  VALUES (?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, NOW())";
        $stmt_insert_resultado = $conexion->prepare($query_insert_resultado);
        if (!$stmt_insert_resultado) {
            throw new Exception('Error al preparar la inserción de resultado: ' . $conexion->error);
        }
        $stmt_insert_resultado->bind_param("iiidddiss", 
            $evaluacion_id, 
            $alumno_id, 
            $postulacion_id, 
            $puntaje_total, 
            $puntaje_maximo, 
            $porcentaje, 
            $aprobado,
            $fecha_inicio,
            $fecha_finalizacion
        );
    } else {
        // Al menos uno tiene valor (evaluación psicométrica o personalizada)
        $query_insert_resultado = "INSERT INTO resultados_evaluaciones 
                                  (evaluacion_id, candidato_id, postulacion_id, puntaje_total, puntaje_maximo, 
                                   respuestas_correctas, total_preguntas, porcentaje, aprobado, fecha_inicio, fecha_finalizacion, fecha_creacion) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        $stmt_insert_resultado = $conexion->prepare($query_insert_resultado);
        if (!$stmt_insert_resultado) {
            throw new Exception('Error al preparar la inserción de resultado: ' . $conexion->error);
        }
        $stmt_insert_resultado->bind_param("iiiddiidiss", 
            $evaluacion_id, 
            $alumno_id, 
            $postulacion_id, 
            $puntaje_total, 
            $puntaje_maximo, 
            $respuestas_correctas_db,
            $total_preguntas_db,
            $porcentaje, 
            $aprobado,
            $fecha_inicio,
            $fecha_finalizacion
        );
    }
    
    if (!$stmt_insert_resultado->execute()) {
        $error_msg = $stmt_insert_resultado->error;
        $error_code = $stmt_insert_resultado->errno;
        $stmt_insert_resultado->close();
        error_log("Error en INSERT resultados_evaluaciones: " . $error_msg . " (Código: " . $error_code . ")");
        error_log("Query: " . $query_insert_resultado);
        error_log("Valores - Postulacion ID: " . $postulacion_id . ", Usuario ID (candidato_id): " . $alumno_id . ", Evaluacion ID: " . $evaluacion_id);
        error_log("Verificando existencia - Postulacion existe: " . ($postulacion_id > 0 ? "Sí" : "No") . ", Usuario existe: " . ($alumno_id > 0 ? "Sí" : "No"));
        throw new Exception('Error al ejecutar la inserción de resultado: ' . $error_msg . ' (Código: ' . $error_code . ')');
    }
    $stmt_insert_resultado->close();

    // Confirmar transacción
    $conexion->commit();

    // Verificar que el resultado se guardó correctamente
    $query_verificar = "SELECT id FROM resultados_evaluaciones WHERE postulacion_id = ? AND evaluacion_id = ? AND candidato_id = ?";
    $stmt_verificar = $conexion->prepare($query_verificar);
    $stmt_verificar->bind_param("iii", $postulacion_id, $evaluacion_id, $alumno_id);
    $stmt_verificar->execute();
    $result_verificar = $stmt_verificar->get_result();
    $resultado_guardado = $result_verificar->fetch_assoc();
    $stmt_verificar->close();

    echo json_encode([
        'success' => true,
        'message' => 'Evaluación completada correctamente',
        'porcentaje' => round($porcentaje, 2),
        'aprobado' => $aprobado,
        'postulacion_id' => $postulacion_id,
        'resultado_id' => $resultado_guardado ? $resultado_guardado['id'] : null
    ]);

} catch (Exception $e) {
    // Revertir transacción en caso de error
    if (isset($conexion)) {
        if (method_exists($conexion, 'in_transaction') && $conexion->in_transaction) {
            $conexion->rollback();
        } elseif (property_exists($conexion, 'in_transaction') && $conexion->in_transaction) {
            $conexion->rollback();
        }
    }
    $error_message = $e->getMessage();
    $error_line = $e->getLine();
    $error_file = basename($e->getFile());
    error_log("Excepción en procesar_evaluacion.php: " . $error_message . " en línea " . $error_line . " del archivo " . $error_file);
    error_log("Stack trace: " . $e->getTraceAsString());
    
    // Si hay un error de MySQLi, obtener más información
    if (isset($conexion) && $conexion->error) {
        error_log("Error MySQLi: " . $conexion->error);
        $error_message .= " (MySQLi: " . $conexion->error . ")";
    }
    
    echo json_encode([
        'success' => false,
        'message' => 'Error al procesar la evaluación: ' . htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8')
    ]);
}

$conexion->close();
?>

