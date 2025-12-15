<?php
session_start();
require_once 'functions.php';

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login_y_registro.php");
    exit;
}

// Habilitar depuración
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Configurar el registro de errores
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/debug_editar_evaluacion.log');

// Función para logging
function logDebug($message) {
    $timestamp = date('Y-m-d H:i:s');
    error_log("[$timestamp] $message\n", 3, __DIR__ . '/debug_editar_evaluacion.log');
}

logDebug("=== INICIO PROCESAMIENTO EDITAR EVALUACIÓN ===");

// Verificar si la solicitud es POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    logDebug("ERROR: Método no permitido: " . $_SERVER['REQUEST_METHOD']);
    header("Location: mis_evaluaciones.php?error=metodo_no_permitido");
    exit;
}

$usuario_id = (int)$_SESSION['usuario_id'];

// Obtener datos del formulario
$evaluacion_id = filter_input(INPUT_POST, 'evaluacion_id', FILTER_VALIDATE_INT);
$titulo = isset($_POST['titulo']) ? trim(htmlspecialchars($_POST['titulo'], ENT_QUOTES, 'UTF-8')) : '';
$descripcion = isset($_POST['descripcion']) ? trim(htmlspecialchars($_POST['descripcion'], ENT_QUOTES, 'UTF-8')) : '';
$tipo_evaluacion = isset($_POST['tipo_evaluacion']) ? trim(htmlspecialchars($_POST['tipo_evaluacion'], ENT_QUOTES, 'UTF-8')) : '';

logDebug("Evaluación ID: $evaluacion_id");
logDebug("Título: $titulo");
logDebug("Tipo: $tipo_evaluacion");

// Validar datos obligatorios
if (!$evaluacion_id || empty($titulo)) {
    logDebug("ERROR: Campos obligatorios faltantes");
    header("Location: editar_evaluacion.php?id=$evaluacion_id&error=campos_obligatorios");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    logDebug("ERROR: No se pudo conectar a la base de datos: " . mysqli_connect_error());
    header("Location: editar_evaluacion.php?id=$evaluacion_id&error=error_conexion_db");
    exit;
}

// Obtener el ID de la empresa
$query_empresa = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
$stmt_empresa->bind_param("i", $usuario_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
$empresa = $result_empresa->fetch_assoc();
$empresa_id = $empresa ? $empresa['id'] : 0;
$stmt_empresa->close();

logDebug("Empresa ID: $empresa_id");

// Verificar que la evaluación pertenece al usuario o es una plantilla predefinida (empresa_id = 1)
// y obtener tipo_evaluacion
$query_verificar = "SELECT tipo_evaluacion, empresa_id FROM evaluaciones WHERE id = ? AND (empresa_id = ? OR empresa_id = 1)";
$stmt_verificar = $conexion->prepare($query_verificar);
$stmt_verificar->bind_param("ii", $evaluacion_id, $empresa_id);
$stmt_verificar->execute();
$result_verificar = $stmt_verificar->get_result();

if ($result_verificar->num_rows === 0) {
    logDebug("ERROR: Evaluación no encontrada o no pertenece al usuario");
    header("Location: mis_evaluaciones.php?error=evaluacion_no_encontrada");
    exit;
}
$evaluacion_row = $result_verificar->fetch_assoc();
$tipo_evaluacion_db = $evaluacion_row['tipo_evaluacion'];
$evaluacion_empresa_id = $evaluacion_row['empresa_id'];
$es_confianza = ($tipo_evaluacion_db === 'confianza');
$stmt_verificar->close();

logDebug("Tipo de evaluación: $tipo_evaluacion_db (Es confianza: " . ($es_confianza ? 'Sí' : 'No') . ")");

// Iniciar transacción
$conexion->begin_transaction();
logDebug("Transacción iniciada");

try {
    // Actualizar la evaluación (permitir editar plantillas predefinidas empresa_id = 1)
    $query_update = "UPDATE evaluaciones SET titulo = ?, descripcion = ? WHERE id = ? AND (empresa_id = ? OR empresa_id = 1)";
    $stmt_update = $conexion->prepare($query_update);
    
    if (!$stmt_update) {
        throw new Exception("Error al preparar consulta de actualización: " . $conexion->error);
    }
    
    $stmt_update->bind_param("ssii", $titulo, $descripcion, $evaluacion_id, $empresa_id);
    
    if (!$stmt_update->execute()) {
        throw new Exception("Error al actualizar evaluación: " . $stmt_update->error);
    }
    $stmt_update->close();
    
    logDebug("Evaluación actualizada correctamente");
    
    // Procesar preguntas eliminadas
    if (isset($_POST['preguntas_eliminar']) && is_array($_POST['preguntas_eliminar'])) {
        logDebug("Eliminando " . count($_POST['preguntas_eliminar']) . " preguntas");
        
        foreach ($_POST['preguntas_eliminar'] as $pregunta_id) {
            $pregunta_id = (int)$pregunta_id;
            
            // Eliminar opciones primero
            $query_delete_opciones = "DELETE FROM opciones_respuesta WHERE pregunta_id = ?";
            $stmt_delete_opciones = $conexion->prepare($query_delete_opciones);
            $stmt_delete_opciones->bind_param("i", $pregunta_id);
            $stmt_delete_opciones->execute();
            $stmt_delete_opciones->close();
            
            // Eliminar pregunta
            $query_delete_pregunta = "DELETE FROM preguntas_evaluacion WHERE id = ? AND evaluacion_id = ?";
            $stmt_delete_pregunta = $conexion->prepare($query_delete_pregunta);
            $stmt_delete_pregunta->bind_param("ii", $pregunta_id, $evaluacion_id);
            $stmt_delete_pregunta->execute();
            $stmt_delete_pregunta->close();
            
            logDebug("Pregunta $pregunta_id eliminada");
        }
    }
    
    // Procesar opciones eliminadas
    if (isset($_POST['opciones_eliminar']) && is_array($_POST['opciones_eliminar'])) {
        logDebug("Eliminando " . count($_POST['opciones_eliminar']) . " opciones");
        
        foreach ($_POST['opciones_eliminar'] as $opcion_id) {
            $opcion_id = (int)$opcion_id;
            
            $query_delete_opcion = "DELETE FROM opciones_respuesta WHERE id = ?";
            $stmt_delete_opcion = $conexion->prepare($query_delete_opcion);
            $stmt_delete_opcion->bind_param("i", $opcion_id);
            $stmt_delete_opcion->execute();
            $stmt_delete_opcion->close();
            
            logDebug("Opción $opcion_id eliminada");
        }
    }
    
    // Procesar preguntas existentes actualizadas
    if (isset($_POST['preguntas']) && is_array($_POST['preguntas'])) {
        logDebug("Actualizando " . count($_POST['preguntas']) . " preguntas existentes");
        
        foreach ($_POST['preguntas'] as $pregunta_id => $pregunta_data) {
            $pregunta_id = (int)$pregunta_id;
            $pregunta_texto = trim($pregunta_data['texto']);
            
            // Actualizar texto de la pregunta
            $query_update_pregunta = "UPDATE preguntas_evaluacion SET pregunta = ? WHERE id = ? AND evaluacion_id = ?";
            $stmt_update_pregunta = $conexion->prepare($query_update_pregunta);
            $stmt_update_pregunta->bind_param("sii", $pregunta_texto, $pregunta_id, $evaluacion_id);
            $stmt_update_pregunta->execute();
            $stmt_update_pregunta->close();
            
            logDebug("Pregunta $pregunta_id actualizada");
            
            // Si tiene opciones, actualizarlas
            if (isset($pregunta_data['opciones']) && is_array($pregunta_data['opciones'])) {
                $opcion_correcta_id = isset($pregunta_data['correcta']) ? (int)$pregunta_data['correcta'] : 0;
                
                foreach ($pregunta_data['opciones'] as $opcion_id => $opcion_texto) {
                    $opcion_id = (int)$opcion_id;
                    $opcion_texto = trim($opcion_texto);
                    $es_correcta = ($opcion_id == $opcion_correcta_id) ? 1 : 0;
                    
                    // Obtener valor_puntuacion si es evaluación de confianza
                    $valor_puntuacion = null;
                    if ($es_confianza && isset($pregunta_data['valor_puntuacion'][$opcion_id])) {
                        $valor_puntuacion = (int)$pregunta_data['valor_puntuacion'][$opcion_id];
                        // Validar que esté entre 1 y 5
                        if ($valor_puntuacion < 1 || $valor_puntuacion > 5) {
                            $valor_puntuacion = null;
                        }
                    }
                    
                    // Actualizar opción existente
                    if ($es_confianza && $valor_puntuacion !== null) {
                        $query_update_opcion = "UPDATE opciones_respuesta SET opcion = ?, es_correcta = ?, valor_puntuacion = ? WHERE id = ?";
                        $stmt_update_opcion = $conexion->prepare($query_update_opcion);
                        $stmt_update_opcion->bind_param("siii", $opcion_texto, $es_correcta, $valor_puntuacion, $opcion_id);
                    } else {
                        $query_update_opcion = "UPDATE opciones_respuesta SET opcion = ?, es_correcta = ? WHERE id = ?";
                        $stmt_update_opcion = $conexion->prepare($query_update_opcion);
                        $stmt_update_opcion->bind_param("sii", $opcion_texto, $es_correcta, $opcion_id);
                    }
                    $stmt_update_opcion->execute();
                    $stmt_update_opcion->close();
                }
            }
            
            // Procesar nuevas opciones para preguntas existentes
            if (isset($pregunta_data['opciones_nuevas']) && is_array($pregunta_data['opciones_nuevas'])) {
                $opcion_correcta_id = isset($pregunta_data['correcta']) ? (int)$pregunta_data['correcta'] : 0;
                $orden = 0;
                
                // Obtener el orden máximo actual
                $query_max_orden = "SELECT COALESCE(MAX(orden), -1) as max_orden FROM opciones_respuesta WHERE pregunta_id = ?";
                $stmt_max_orden = $conexion->prepare($query_max_orden);
                $stmt_max_orden->bind_param("i", $pregunta_id);
                $stmt_max_orden->execute();
                $result_max_orden = $stmt_max_orden->get_result();
                $max_orden_row = $result_max_orden->fetch_assoc();
                $orden = $max_orden_row['max_orden'] + 1;
                $stmt_max_orden->close();
                
                foreach ($pregunta_data['opciones_nuevas'] as $temp_id => $opcion_texto) {
                    $opcion_texto = trim($opcion_texto);
                    $es_correcta = ($temp_id == $opcion_correcta_id) ? 1 : 0;
                    
                    // Obtener valor_puntuacion si es evaluación de confianza
                    $valor_puntuacion = null;
                    if ($es_confianza && isset($pregunta_data['valor_puntuacion'][$temp_id])) {
                        $valor_puntuacion = (int)$pregunta_data['valor_puntuacion'][$temp_id];
                        // Validar que esté entre 1 y 5
                        if ($valor_puntuacion < 1 || $valor_puntuacion > 5) {
                            $valor_puntuacion = null;
                        }
                    }
                    
                    // Insertar nueva opción
                    if ($es_confianza && $valor_puntuacion !== null) {
                        $query_insert_opcion = "INSERT INTO opciones_respuesta (pregunta_id, opcion, es_correcta, orden, valor_puntuacion, fecha_creacion) 
                                               VALUES (?, ?, ?, ?, ?, NOW())";
                        $stmt_insert_opcion = $conexion->prepare($query_insert_opcion);
                        $stmt_insert_opcion->bind_param("isiii", $pregunta_id, $opcion_texto, $es_correcta, $orden, $valor_puntuacion);
                    } else {
                        $query_insert_opcion = "INSERT INTO opciones_respuesta (pregunta_id, opcion, es_correcta, orden, fecha_creacion) 
                                               VALUES (?, ?, ?, ?, NOW())";
                        $stmt_insert_opcion = $conexion->prepare($query_insert_opcion);
                        $stmt_insert_opcion->bind_param("isii", $pregunta_id, $opcion_texto, $es_correcta, $orden);
                    }
                    $stmt_insert_opcion->execute();
                    $stmt_insert_opcion->close();
                    
                    $orden++;
                    logDebug("Nueva opción agregada a pregunta $pregunta_id");
                }
            }
        }
    }
    
    // Procesar preguntas nuevas
    if (isset($_POST['preguntas_nuevas']) && is_array($_POST['preguntas_nuevas'])) {
        logDebug("Insertando " . count($_POST['preguntas_nuevas']) . " preguntas nuevas");
        
        // Obtener el orden máximo actual
        $query_max_orden = "SELECT COALESCE(MAX(orden), 0) as max_orden FROM preguntas_evaluacion WHERE evaluacion_id = ?";
        $stmt_max_orden = $conexion->prepare($query_max_orden);
        $stmt_max_orden->bind_param("i", $evaluacion_id);
        $stmt_max_orden->execute();
        $result_max_orden = $stmt_max_orden->get_result();
        $max_orden_row = $result_max_orden->fetch_assoc();
        $orden_pregunta = $max_orden_row['max_orden'] + 1;
        $stmt_max_orden->close();
        
        foreach ($_POST['preguntas_nuevas'] as $temp_id => $pregunta_data) {
            $pregunta_texto = trim($pregunta_data['texto']);
            $tipo_pregunta = $pregunta_data['tipo'];
            
            // Insertar nueva pregunta
            $query_insert_pregunta = "INSERT INTO preguntas_evaluacion (evaluacion_id, pregunta, tipo, orden, puntos, fecha_creacion) 
                                     VALUES (?, ?, ?, ?, 2.00, NOW())";
            $stmt_insert_pregunta = $conexion->prepare($query_insert_pregunta);
            $stmt_insert_pregunta->bind_param("issi", $evaluacion_id, $pregunta_texto, $tipo_pregunta, $orden_pregunta);
            $stmt_insert_pregunta->execute();
            $nueva_pregunta_id = $stmt_insert_pregunta->insert_id;
            $stmt_insert_pregunta->close();
            
            logDebug("Nueva pregunta creada con ID: $nueva_pregunta_id");
            
            // Si es de opción múltiple, insertar opciones
            if ($tipo_pregunta === 'multiple' && isset($pregunta_data['opciones']) && is_array($pregunta_data['opciones'])) {
                $opcion_correcta_id = isset($pregunta_data['correcta']) ? (int)$pregunta_data['correcta'] : 0;
                $orden_opcion = 0;
                
                foreach ($pregunta_data['opciones'] as $temp_opcion_id => $opcion_texto) {
                    $opcion_texto = trim($opcion_texto);
                    $es_correcta = ($temp_opcion_id == $opcion_correcta_id) ? 1 : 0;
                    
                    // Obtener valor_puntuacion si es evaluación de confianza
                    $valor_puntuacion = null;
                    if ($es_confianza && isset($pregunta_data['valor_puntuacion'][$temp_opcion_id])) {
                        $valor_puntuacion = (int)$pregunta_data['valor_puntuacion'][$temp_opcion_id];
                        // Validar que esté entre 1 y 5
                        if ($valor_puntuacion < 1 || $valor_puntuacion > 5) {
                            $valor_puntuacion = null;
                        }
                    }
                    
                    // Insertar nueva opción
                    if ($es_confianza && $valor_puntuacion !== null) {
                        $query_insert_opcion = "INSERT INTO opciones_respuesta (pregunta_id, opcion, es_correcta, orden, valor_puntuacion, fecha_creacion) 
                                               VALUES (?, ?, ?, ?, ?, NOW())";
                        $stmt_insert_opcion = $conexion->prepare($query_insert_opcion);
                        $stmt_insert_opcion->bind_param("isiii", $nueva_pregunta_id, $opcion_texto, $es_correcta, $orden_opcion, $valor_puntuacion);
                    } else {
                        $query_insert_opcion = "INSERT INTO opciones_respuesta (pregunta_id, opcion, es_correcta, orden, fecha_creacion) 
                                               VALUES (?, ?, ?, ?, NOW())";
                        $stmt_insert_opcion = $conexion->prepare($query_insert_opcion);
                        $stmt_insert_opcion->bind_param("isii", $nueva_pregunta_id, $opcion_texto, $es_correcta, $orden_opcion);
                    }
                    $stmt_insert_opcion->execute();
                    $stmt_insert_opcion->close();
                    
                    $orden_opcion++;
                }
                
                logDebug("Opciones creadas para nueva pregunta ID: $nueva_pregunta_id");
            }
            
            $orden_pregunta++;
        }
    }
    
    // Confirmar transacción
    $conexion->commit();
    logDebug("Transacción confirmada exitosamente");
    
    $_SESSION['success_message'] = "La evaluación ha sido actualizada correctamente.";
    logDebug("=== FIN PROCESAMIENTO EXITOSO ===");
    
    header("Location: mis_evaluaciones.php");
    exit;
    
} catch (Exception $e) {
    // Revertir transacción en caso de error
    $conexion->rollback();
    $error_msg = $e->getMessage();
    logDebug("ERROR EN TRANSACCIÓN: $error_msg");
    logDebug("=== FIN PROCESAMIENTO CON ERROR ===");
    
    $_SESSION['error_message'] = "Error al actualizar la evaluación: " . $error_msg;
    
    header("Location: editar_evaluacion.php?id=$evaluacion_id&error=error_actualizar");
    exit;
}

$conexion->close();
?>