<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
include("../functions.php"); // Ajusta la ruta si es diferente

// Función para formatear fechas en español
function formatearFechaEspanol($fecha)
{
    // Verificar si la fecha es vacía, nula o inválida
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Fecha no disponible';
    }

    // Intentar crear un objeto de fecha
    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Fecha no disponible';
    }

    // Formatear la fecha
    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    $fecha_formateada = $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
    return $fecha_formateada;
}

try {
    // Verificar que se proporcione el usuario_id
    if (!isset($_GET['usuario_id']) || empty($_GET['usuario_id'])) {
        echo json_encode([
            'success' => false,
            'message' => 'ID de usuario no proporcionado'
        ]);
        exit;
    }

    $usuario_id = (int) $_GET['usuario_id'];

    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Verificar datos de la empresa
    $query = "SELECT nombre_empresa, categorias, descripcion, email, tamanio_empresa, logo FROM empresas WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $resultado = $stmt->get_result();

    $datos_completos = false;
    $campos_faltantes = [];

    if ($resultado->num_rows > 0) {
        $datos = $resultado->fetch_assoc();
        if (empty($datos['nombre_empresa']))
            $campos_faltantes[] = "Nombre de la empresa";
        if (empty($datos['categorias']))
            $campos_faltantes[] = "Categorías";
        if (empty($datos['descripcion']))
            $campos_faltantes[] = "Descripción";
        if (empty($datos['email']))
            $campos_faltantes[] = "Email";
        if (empty($datos['tamanio_empresa']))
            $campos_faltantes[] = "Tamaño de la empresa";
        if (empty($datos['logo']))
            $campos_faltantes[] = "Logo";
        $datos_completos = (count($campos_faltantes) === 0);
    } else {
        $campos_faltantes = ["información básica de la empresa"];
    }
    $stmt->close();

    // Obtener el ID de la empresa
    $query = "SELECT id FROM empresas WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $empresa_id = $result->num_rows === 0 ? null : $result->fetch_assoc()['id'];
    $stmt->close();

    // Obtener las vacantes
    $vacantes = [];
    if ($empresa_id) {
        $query = "SELECT 
            id,
            titulo,
            (SELECT COUNT(*) FROM postulaciones WHERE vacante_id = vacantes.id) as num_aplicaciones,
            CASE 
                WHEN fecha_expiracion >= CURDATE() AND estado = 'activa' THEN 'Activo' 
                WHEN estado = 'pausada' THEN 'Pausada'
                WHEN estado = 'desactivada' THEN 'Desactivada'
                ELSE 'Expirada' 
            END as estado,
            fecha_publicacion,
            fecha_expiracion
            FROM vacantes
            WHERE empresa_id = ?
            ORDER BY fecha_publicacion DESC";
            
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $empresa_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            // Formatear las fechas para la API
            $row['fecha_publicacion_formatted'] = formatearFechaEspanol($row['fecha_publicacion']);
            $row['fecha_expiracion_formatted'] = formatearFechaEspanol($row['fecha_expiracion']);
            $vacantes[] = $row;
        }
        $stmt->close();
    }

    echo json_encode([
        "success" => true,
        "datos_completos" => $datos_completos,
        "campos_faltantes" => $campos_faltantes,
        "vacantes" => $vacantes,
        "total_vacantes" => count($vacantes)
    ]);

    $conexion->close();

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}
?>