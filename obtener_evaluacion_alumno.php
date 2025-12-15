<?php
session_start();
require_once 'functions.php';

header('Content-Type: application/json; charset=utf-8');

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No has iniciado sesión']);
    exit;
}

// Verificar que se recibió el ID de la evaluación
if (!isset($_GET['evaluacion_id']) || !is_numeric($_GET['evaluacion_id'])) {
    echo json_encode(['success' => false, 'message' => 'ID de evaluación no válido']);
    exit;
}

$evaluacion_id = (int)$_GET['evaluacion_id'];
$usuario_id = (int)$_SESSION['usuario_id'];

$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error al conectar a la base de datos']);
    exit;
}

// Verificar que el usuario es alumno
$query_perfil = "SELECT id FROM perfil_infob WHERE usuario_id = ?";
$stmt_perfil = $conexion->prepare($query_perfil);
$stmt_perfil->bind_param("i", $usuario_id);
$stmt_perfil->execute();
$result_perfil = $stmt_perfil->get_result();
$perfil = $result_perfil->fetch_assoc();
$stmt_perfil->close();

if (!$perfil) {
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'No tienes un perfil de alumno']);
    exit;
}

// Obtener datos de la evaluación (debe estar activa y asociada a una vacante)
// Buscar por evaluaciones.id y verificar que esté asociada a una vacante a través de vacantes.evaluacion_id
$query_evaluacion = "
    SELECT 
        e.id,
        e.titulo,
        e.descripcion,
        e.tipo_evaluacion,
        e.duracion_minutos,
        v.id as vacante_id
    FROM evaluaciones e
    INNER JOIN vacantes v ON e.id = v.evaluacion_id
    WHERE e.id = ? AND e.estado = 'activa'
    LIMIT 1
";
$stmt_evaluacion = $conexion->prepare($query_evaluacion);
$stmt_evaluacion->bind_param("i", $evaluacion_id);
$stmt_evaluacion->execute();
$result_evaluacion = $stmt_evaluacion->get_result();

if ($result_evaluacion->num_rows === 0) {
    $stmt_evaluacion->close();
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'Evaluación no encontrada o no está disponible']);
    exit;
}

$evaluacion = $result_evaluacion->fetch_assoc();
$stmt_evaluacion->close();

// Obtener preguntas de la evaluación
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
while ($row = $result_preguntas->fetch_assoc()) {
    // Si es pregunta de opción múltiple, obtener las opciones
    if ($row['tipo'] === 'multiple') {
        $query_opciones = "
            SELECT 
                id,
                opcion,
                orden,
                valor_puntuacion
            FROM opciones_respuesta 
            WHERE pregunta_id = ? 
            ORDER BY orden ASC
        ";
        $stmt_opciones = $conexion->prepare($query_opciones);
        $stmt_opciones->bind_param("i", $row['id']);
        $stmt_opciones->execute();
        $result_opciones = $stmt_opciones->get_result();
        
        $row['opciones'] = [];
        while ($opcion = $result_opciones->fetch_assoc()) {
            // No incluir es_correcta para que el alumno no vea la respuesta correcta
            $row['opciones'][] = [
                'id' => $opcion['id'],
                'opcion' => $opcion['opcion'],
                'orden' => $opcion['orden'],
                'valor_puntuacion' => $opcion['valor_puntuacion']
            ];
        }
        $stmt_opciones->close();
    }
    
    $preguntas[] = $row;
}
$stmt_preguntas->close();

$conexion->close();

// Mapeo de tipos de evaluación
$tipos_evaluacion_map = [
    'confianza' => 'Evaluación de Confianza',
    'psicometrico' => 'Evaluación Psicométrica',
    'personalizado' => 'Evaluación Personalizada'
];

// Preparar respuesta
echo json_encode([
    'success' => true,
    'evaluacion' => [
        'id' => $evaluacion['id'],
        'titulo' => $evaluacion['titulo'],
        'descripcion' => $evaluacion['descripcion'],
        'tipo_evaluacion' => $evaluacion['tipo_evaluacion'],
        'tipo_evaluacion_nombre' => $tipos_evaluacion_map[$evaluacion['tipo_evaluacion']] ?? $evaluacion['tipo_evaluacion'],
        'duracion_minutos' => $evaluacion['duracion_minutos'],
        'vacante_id' => $evaluacion['vacante_id']
    ],
    'preguntas' => $preguntas
]);
?>

