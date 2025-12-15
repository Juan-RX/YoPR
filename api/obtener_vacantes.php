<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
include("../functions.php"); // Ajusta la ruta si es diferente

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Obtener vacantes activas con información de la empresa
    $query = "
        SELECT 
            v.id, 
            v.titulo, 
            v.categoria, 
            v.tipo, 
            v.descripcion, 
            v.carrera, 
            v.ciudad, 
            v.modalidad, 
            v.cantidad, 
            v.dias_cierre, 
            v.tipo_pago, 
            v.moneda, 
            v.salario_minimo, 
            v.salario_maximo, 
            v.salario_fijo, 
            v.tipo_tarifa, 
            v.fecha_publicacion, 
            v.fecha_expiracion, 
            v.empresa_id, 
            v.usuario_id, 
            v.created_at, 
            v.estado,
            e.nombre_empresa,
            e.logo,
            e.descripcion as empresa_descripcion
        FROM vacantes v
        LEFT JOIN empresas e ON v.empresa_id = e.id
        WHERE v.estado = 'activa' AND v.fecha_expiracion >= CURDATE()
        ORDER BY v.fecha_publicacion DESC
    ";

    $result = $conexion->query($query);
    $vacantes = [];
    while ($row = $result->fetch_assoc()) {
        $vacantes[] = $row;
    }

    echo json_encode([
        "success" => true,
        "vacantes" => $vacantes
    ]);
    $conexion->close();
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}
?>