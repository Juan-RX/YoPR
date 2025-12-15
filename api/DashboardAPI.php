<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
include("../functions.php"); // Ajusta la ruta si es diferente

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Validar que se proporcione empresa_id
    if (!isset($_GET['empresa_id']) || !is_numeric($_GET['empresa_id'])) {
        throw new Exception("ID de empresa requerido y debe ser numérico");
    }

    $empresa_id = (int)$_GET['empresa_id'];

    // Verificar que la empresa existe
    $query_empresa = "SELECT id, nombre_empresa FROM empresas WHERE id = ?";
    $stmt = $conexion->prepare($query_empresa);
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $result_empresa = $stmt->get_result();
    
    if ($result_empresa->num_rows === 0) {
        throw new Exception("Empresa no encontrada");
    }
    
    $empresa_info = $result_empresa->fetch_assoc();
    $stmt->close();

    // 1. RESUMEN GENERAL
    // Contar vacantes activas
    $query_vacantes_activas = "
        SELECT COUNT(*) as total 
        FROM vacantes 
        WHERE empresa_id = ? 
        AND estado = 'activa' 
        AND fecha_expiracion >= CURDATE()
    ";
    $stmt = $conexion->prepare($query_vacantes_activas);
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $vacantes_activas = $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    // Contar total de aplicantes únicos
    $query_total_aplicantes = "
        SELECT COUNT(DISTINCT p.perfil_id) as total_aplicantes,
               COUNT(*) as total_postulaciones
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
    ";
    $stmt = $conexion->prepare($query_total_aplicantes);
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $result_aplicantes = $stmt->get_result()->fetch_assoc();
    $total_aplicantes = $result_aplicantes['total_aplicantes'];
    $total_postulaciones = $result_aplicantes['total_postulaciones'];
    $stmt->close();

    // Calcular tasa de conversión (aplicantes por vacante activa)
    $tasa_conversion = $vacantes_activas > 0 ? round(($total_aplicantes / $vacantes_activas), 1) : 0;

    // 2. VACANTES CON MÁS CANDIDATOS
    $query_vacantes_destacadas = "
        SELECT 
            v.id,
            v.titulo,
            v.modalidad,
            v.carrera,
            v.ciudad,
            COUNT(p.id) as total_candidatos,
            ROUND((COUNT(p.id) * 100.0 / ?), 1) as porcentaje_conversion
        FROM vacantes v
        LEFT JOIN postulaciones p ON v.id = p.vacante_id
        WHERE v.empresa_id = ?
        AND v.estado = 'activa' 
        AND v.fecha_expiracion >= CURDATE()
        GROUP BY v.id, v.titulo, v.modalidad, v.carrera, v.ciudad
        HAVING total_candidatos > 0
        ORDER BY total_candidatos DESC
        LIMIT 5
    ";
    $stmt = $conexion->prepare($query_vacantes_destacadas);
    $total_for_percentage = max($total_postulaciones, 1); // Evitar división por cero
    $stmt->bind_param("ii", $total_for_percentage, $empresa_id);
    $stmt->execute();
    $result_vacantes = $stmt->get_result();
    $vacantes_destacadas = [];
    while ($row = $result_vacantes->fetch_assoc()) {
        $vacantes_destacadas[] = $row;
    }
    $stmt->close();

    // 3. TOP CARRERAS QUE MÁS SE POSTULAN
    $query_top_carreras = "
        SELECT 
            pi.carrera,
            COUNT(DISTINCT p.perfil_id) as candidatos_unicos,
            COUNT(p.id) as total_postulaciones,
            ROUND((COUNT(p.id) * 100.0 / ?), 1) as porcentaje
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
        WHERE v.empresa_id = ?
        AND pi.carrera IS NOT NULL 
        AND pi.carrera != ''
        GROUP BY pi.carrera
        HAVING total_postulaciones > 0
        ORDER BY total_postulaciones DESC, candidatos_unicos DESC
        LIMIT 10
    ";
    $stmt = $conexion->prepare($query_top_carreras);
    $stmt->bind_param("ii", $total_for_percentage, $empresa_id);
    $stmt->execute();
    $result_carreras = $stmt->get_result();
    $top_carreras = [];
    while ($row = $result_carreras->fetch_assoc()) {
        $top_carreras[] = $row;
    }
    $stmt->close();

    // 4. TOP UNIVERSIDADES (mantengo por si es útil)
    $query_top_universidades = "
        SELECT 
            pi.universidad,
            COUNT(DISTINCT p.perfil_id) as candidatos_unicos,
            COUNT(p.id) as total_postulaciones,
            ROUND((COUNT(p.id) * 100.0 / ?), 1) as porcentaje
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        INNER JOIN perfil_infob pi ON p.perfil_id = pi.id
        WHERE v.empresa_id = ?
        AND pi.universidad IS NOT NULL 
        AND pi.universidad != ''
        GROUP BY pi.universidad
        HAVING total_postulaciones > 0
        ORDER BY total_postulaciones DESC, candidatos_unicos DESC
        LIMIT 10
    ";
    $stmt = $conexion->prepare($query_top_universidades);
    $stmt->bind_param("ii", $total_for_percentage, $empresa_id);
    $stmt->execute();
    $result_universidades = $stmt->get_result();
    $top_universidades = [];
    while ($row = $result_universidades->fetch_assoc()) {
        $top_universidades[] = $row;
    }
    $stmt->close();

    // 5. ESTADÍSTICAS ADICIONALES
    // Postulaciones por estado
    $query_estados = "
        SELECT 
            p.estado,
            COUNT(*) as total
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
        GROUP BY p.estado
    ";
    $stmt = $conexion->prepare($query_estados);
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $result_estados = $stmt->get_result();
    $estadisticas_estados = [];
    while ($row = $result_estados->fetch_assoc()) {
        $estadisticas_estados[$row['estado']] = $row['total'];
    }
    $stmt->close();

    // Postulaciones del mes actual vs mes anterior (para cambios)
    $query_mes_actual = "
        SELECT COUNT(*) as total
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
        AND MONTH(p.fecha_postulacion) = MONTH(CURDATE())
        AND YEAR(p.fecha_postulacion) = YEAR(CURDATE())
    ";
    $stmt = $conexion->prepare($query_mes_actual);
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $aplicantes_mes_actual = $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    $query_mes_anterior = "
        SELECT COUNT(*) as total
        FROM postulaciones p
        INNER JOIN vacantes v ON p.vacante_id = v.id
        WHERE v.empresa_id = ?
        AND MONTH(p.fecha_postulacion) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
        AND YEAR(p.fecha_postulacion) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    ";
    $stmt = $conexion->prepare($query_mes_anterior);
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $aplicantes_mes_anterior = $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    // Calcular cambio porcentual
    $cambio_aplicantes = null;
    $cambio_tipo = 'neutral';
    if ($aplicantes_mes_anterior > 0) {
        $cambio_porcentual = (($aplicantes_mes_actual - $aplicantes_mes_anterior) / $aplicantes_mes_anterior) * 100;
        $cambio_aplicantes = abs(round($cambio_porcentual, 1)) . '%';
        $cambio_tipo = $cambio_porcentual >= 0 ? 'positive' : 'negative';
    }

    // Construir respuesta
    $dashboard_data = [
        'empresa' => [
            'id' => $empresa_id,
            'nombre' => $empresa_info['nombre_empresa']
        ],
        'resumen' => [
            'vacantes_activas' => (int)$vacantes_activas,
            'total_aplicantes' => (int)$total_aplicantes,
            'total_postulaciones' => (int)$total_postulaciones,
            'tasa_conversion' => $tasa_conversion . ' aplicantes/vacante',
            'cambio_aplicantes' => $cambio_aplicantes,
            'cambio_tipo' => $cambio_tipo
        ],
        'vacantes_destacadas' => $vacantes_destacadas,
        'top_carreras' => $top_carreras,
        'top_universidades' => $top_universidades,
        'estadisticas_estados' => $estadisticas_estados,
        'tendencias' => [
            'aplicantes_mes_actual' => (int)$aplicantes_mes_actual,
            'aplicantes_mes_anterior' => (int)$aplicantes_mes_anterior
        ]
    ];

    echo json_encode([
        "success" => true,
        "data" => $dashboard_data,
        "timestamp" => date('Y-m-d H:i:s'),
        "message" => "Dashboard cargado exitosamente"
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage(),
        "timestamp" => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conexion)) {
        $conexion->close();
    }
}
?>