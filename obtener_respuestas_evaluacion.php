<?php
session_start();
require_once 'functions.php';

header('Content-Type: application/json; charset=utf-8');

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

// Verificar que se proporcionó resultado_id
if (!isset($_GET['resultado_id']) || !is_numeric($_GET['resultado_id'])) {
    echo json_encode(['success' => false, 'message' => 'ID de resultado no válido']);
    exit;
}

$resultado_id = (int)$_GET['resultado_id'];
$usuario_id = (int)$_SESSION['usuario_id'];

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error de conexión']);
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

// Obtener información del resultado y tipo de evaluación
$query_resultado = "
    SELECT 
        re.evaluacion_id,
        re.candidato_id,
        e.tipo_evaluacion,
        e.titulo as evaluacion_titulo
    FROM resultados_evaluaciones re
    INNER JOIN evaluaciones e ON re.evaluacion_id = e.id
    WHERE re.id = ? AND (e.empresa_id = ? OR e.empresa_id = 1)
    LIMIT 1
";

$stmt_resultado = $conexion->prepare($query_resultado);
$stmt_resultado->bind_param("ii", $resultado_id, $empresa_id);
$stmt_resultado->execute();
$result = $stmt_resultado->get_result();

if ($result->num_rows === 0) {
    $stmt_resultado->close();
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'Resultado no encontrado o no tienes permisos']);
    exit;
}

$resultado_data = $result->fetch_assoc();
$evaluacion_id = $resultado_data['evaluacion_id'];
$candidato_id = $resultado_data['candidato_id'];
$tipo_evaluacion = $resultado_data['tipo_evaluacion'];
$stmt_resultado->close();

// Obtener todas las preguntas de la evaluación ordenadas
$query_preguntas = "
    SELECT 
        pe.id,
        pe.pregunta,
        pe.tipo,
        pe.orden
    FROM preguntas_evaluacion pe
    WHERE pe.evaluacion_id = ?
    ORDER BY pe.orden ASC
";

$stmt_preguntas = $conexion->prepare($query_preguntas);
$stmt_preguntas->bind_param("i", $evaluacion_id);
$stmt_preguntas->execute();
$result_preguntas = $stmt_preguntas->get_result();
$preguntas = [];

while ($pregunta = $result_preguntas->fetch_assoc()) {
    $preguntas[$pregunta['id']] = $pregunta;
}
$stmt_preguntas->close();

// Obtener todas las respuestas del candidato
$query_respuestas = "
    SELECT 
        rc.pregunta_id,
        rc.opcion_id,
        rc.respuesta_abierta,
        rc.puntaje_obtenido
    FROM respuestas_candidatos rc
    WHERE rc.evaluacion_id = ? AND rc.candidato_id = ?
    ORDER BY rc.pregunta_id ASC
";

$stmt_respuestas = $conexion->prepare($query_respuestas);
$stmt_respuestas->bind_param("ii", $evaluacion_id, $candidato_id);
$stmt_respuestas->execute();
$result_respuestas = $stmt_respuestas->get_result();
$respuestas = [];

while ($respuesta = $result_respuestas->fetch_assoc()) {
    $respuestas[$respuesta['pregunta_id']] = $respuesta;
}
$stmt_respuestas->close();

// Obtener todas las opciones de las preguntas múltiple
$query_opciones = "
    SELECT 
        op.id,
        op.pregunta_id,
        op.opcion,
        op.es_correcta,
        op.valor_puntuacion,
        op.orden
    FROM opciones_respuesta op
    WHERE op.pregunta_id IN (" . implode(',', array_keys($preguntas)) . ")
    ORDER BY op.pregunta_id ASC, op.orden ASC
";

$result_opciones = $conexion->query($query_opciones);
$opciones_por_pregunta = [];

while ($opcion = $result_opciones->fetch_assoc()) {
    if (!isset($opciones_por_pregunta[$opcion['pregunta_id']])) {
        $opciones_por_pregunta[$opcion['pregunta_id']] = [];
    }
    $opciones_por_pregunta[$opcion['pregunta_id']][] = $opcion;
}

// Construir respuesta estructurada
$respuestas_detalladas = [];

foreach ($preguntas as $pregunta_id => $pregunta) {
    $respuesta_item = [
        'pregunta_id' => $pregunta_id,
        'pregunta' => $pregunta['pregunta'],
        'tipo' => $pregunta['tipo'],
        'orden' => $pregunta['orden']
    ];
    
    if (isset($respuestas[$pregunta_id])) {
        $respuesta_alumno = $respuestas[$pregunta_id];
        
        if ($pregunta['tipo'] === 'multiple') {
            // Respuesta de opción múltiple
            $opcion_seleccionada_id = $respuesta_alumno['opcion_id'];
            $puntaje_obtenido = $respuesta_alumno['puntaje_obtenido'];
            
            // Buscar la opción seleccionada y todas las opciones
            $opcion_seleccionada = null;
            $todas_opciones = [];
            
            if (isset($opciones_por_pregunta[$pregunta_id])) {
                foreach ($opciones_por_pregunta[$pregunta_id] as $opcion) {
                    $todas_opciones[] = [
                        'id' => $opcion['id'],
                        'opcion' => $opcion['opcion'],
                        'es_correcta' => (bool)$opcion['es_correcta'],
                        'valor_puntuacion' => $opcion['valor_puntuacion'],
                        'orden' => $opcion['orden']
                    ];
                    
                    if ($opcion['id'] == $opcion_seleccionada_id) {
                        $opcion_seleccionada = [
                            'id' => $opcion['id'],
                            'opcion' => $opcion['opcion'],
                            'es_correcta' => (bool)$opcion['es_correcta'],
                            'valor_puntuacion' => $opcion['valor_puntuacion'],
                            'orden' => $opcion['orden']
                        ];
                    }
                }
            }
            
            $respuesta_item['opcion_seleccionada'] = $opcion_seleccionada;
            $respuesta_item['todas_opciones'] = $todas_opciones;
            $respuesta_item['puntaje_obtenido'] = $puntaje_obtenido;
            
        } else {
            // Respuesta abierta
            $respuesta_item['respuesta_abierta'] = $respuesta_alumno['respuesta_abierta'];
        }
    } else {
        // No hay respuesta (no debería pasar, pero por seguridad)
        $respuesta_item['sin_respuesta'] = true;
    }
    
    $respuestas_detalladas[] = $respuesta_item;
}

// Ordenar por orden de pregunta
usort($respuestas_detalladas, function($a, $b) {
    return $a['orden'] - $b['orden'];
});

$conexion->close();

echo json_encode([
    'success' => true,
    'data' => [
        'tipo_evaluacion' => $tipo_evaluacion,
        'evaluacion_titulo' => $resultado_data['evaluacion_titulo'],
        'respuestas' => $respuestas_detalladas
    ]
]);

