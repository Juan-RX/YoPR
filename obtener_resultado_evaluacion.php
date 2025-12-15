<?php
session_start();
require_once 'functions.php';

header('Content-Type: application/json');

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No has iniciado sesión']);
    exit;
}

// Verificar que se recibió el ID del resultado
if (!isset($_GET['resultado_id']) || !is_numeric($_GET['resultado_id'])) {
    echo json_encode(['success' => false, 'message' => 'ID de resultado no válido']);
    exit;
}

$resultado_id = (int)$_GET['resultado_id'];
$usuario_id = (int)$_SESSION['usuario_id'];

$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error al conectar a la base de datos']);
    exit;
}

// Verificar que el usuario es empresa y tiene permisos para ver este resultado
$query_empresa = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
$stmt_empresa->bind_param("i", $usuario_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
$empresa = $result_empresa->fetch_assoc();
$empresa_id = $empresa ? $empresa['id'] : 0;
$stmt_empresa->close();

if ($empresa_id === 0) {
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'No tienes permisos para ver este resultado']);
    exit;
}

// Obtener el resultado de evaluación con información completa
$query = "
    SELECT 
        re.id as resultado_id,
        re.evaluacion_id,
        re.candidato_id,
        re.postulacion_id,
        re.puntaje_total,
        re.puntaje_maximo,
        re.respuestas_correctas,
        re.total_preguntas,
        re.porcentaje,
        re.aprobado,
        re.tiempo_empleado_minutos,
        re.fecha_inicio,
        re.fecha_finalizacion,
        e.titulo as evaluacion_titulo,
        e.tipo_evaluacion,
        e.descripcion as evaluacion_descripcion,
        pi.nombre as candidato_nombre,
        pi.apellido as candidato_apellido
    FROM resultados_evaluaciones re
    INNER JOIN evaluaciones e ON re.evaluacion_id = e.id
    INNER JOIN perfil_infob pi ON re.candidato_id = pi.usuario_id
    WHERE re.id = ? AND (e.empresa_id = ? OR e.empresa_id = 1)
";

$stmt = $conexion->prepare($query);
$stmt->bind_param("ii", $resultado_id, $empresa_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'Resultado no encontrado o no tienes permisos']);
    exit;
}

$resultado = $result->fetch_assoc();
$stmt->close();

// Formatear porcentaje
$porcentaje = number_format((float)$resultado['porcentaje'], 2);
$aprobado = (int)$resultado['aprobado'] === 1;

// Obtener valores de respuestas correctas y total de preguntas
$respuestas_correctas = isset($resultado['respuestas_correctas']) && $resultado['respuestas_correctas'] !== null 
    ? (int)$resultado['respuestas_correctas'] 
    : null;
$total_preguntas = isset($resultado['total_preguntas']) && $resultado['total_preguntas'] !== null 
    ? (int)$resultado['total_preguntas'] 
    : null;

// Determinar si mostrar fracción (solo para psicométricas/personalizadas)
$tipo_evaluacion = $resultado['tipo_evaluacion'];
$mostrar_fraccion = ($tipo_evaluacion === 'psicometrico' || $tipo_evaluacion === 'personalizado') 
    && $respuestas_correctas !== null 
    && $total_preguntas !== null;

// Generar texto de fracción si aplica
$fraccion_texto = $mostrar_fraccion 
    ? $respuestas_correctas . '/' . $total_preguntas 
    : null;

// Generar texto POSITIVO/NEGATIVO
$resultado_positivo_negativo = $aprobado ? 'POSITIVO' : 'NEGATIVO';

// Formatear fecha de finalización
function formatearFechaEspanol($fecha) {
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Fecha no disponible';
    }
    
    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Fecha no disponible';
    }
    
    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y') . ' ' . $fecha_dt->format('H:i');
}

// Mapeo de tipos de evaluación
$tipos_evaluacion_map = [
    'confianza' => 'Evaluación de Confianza',
    'psicometrico' => 'Evaluación Psicométrica',
    'personalizado' => 'Evaluación Personalizada'
];

// Preparar respuesta
$response = [
    'success' => true,
    'data' => [
        'resultado_id' => $resultado['resultado_id'],
        'evaluacion_id' => $resultado['evaluacion_id'],
        'evaluacion_titulo' => $resultado['evaluacion_titulo'],
        'evaluacion_tipo' => $resultado['tipo_evaluacion'],
        'evaluacion_tipo_nombre' => $tipos_evaluacion_map[$resultado['tipo_evaluacion']] ?? $resultado['tipo_evaluacion'],
        'evaluacion_descripcion' => $resultado['evaluacion_descripcion'],
        'candidato_nombre' => $resultado['candidato_nombre'] . ' ' . $resultado['candidato_apellido'],
        'puntaje_total' => number_format((float)$resultado['puntaje_total'], 2),
        'puntaje_maximo' => number_format((float)$resultado['puntaje_maximo'], 2),
        'respuestas_correctas' => $respuestas_correctas,
        'total_preguntas' => $total_preguntas,
        'mostrar_fraccion' => $mostrar_fraccion,
        'fraccion_texto' => $fraccion_texto,
        'porcentaje' => $porcentaje,
        'aprobado' => $aprobado,
        'resultado_texto' => $aprobado ? 'Aprobado' : 'No Aprobado',
        'resultado_positivo_negativo' => $resultado_positivo_negativo,
        'tiempo_empleado_minutos' => $resultado['tiempo_empleado_minutos'] ?? 'N/A',
        'fecha_finalizacion' => formatearFechaEspanol($resultado['fecha_finalizacion'])
    ]
];

$conexion->close();
echo json_encode($response);
?>

