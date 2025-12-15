<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Manejar preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

include("../functions.php");

try {
    // Verificar que sea una petición POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido");
    }

    // Obtener y decodificar los datos JSON
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Error en el formato JSON");
    }

    // Validar campos requeridos
    $requiredFields = ['titulo', 'categoria', 'tipo', 'ciudad', 'descripcion', 'diasCierre', 'usuario_id'];
    foreach ($requiredFields as $field) {
        if (empty($data[$field])) {
            throw new Exception("El campo $field es obligatorio");
        }
    }

    // Validar modalidades (al menos una)
    if (empty($data['modalidadesSeleccionadas']) || !is_array($data['modalidadesSeleccionadas'])) {
        throw new Exception("Debe seleccionar al menos una modalidad");
    }

    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Obtener el empresa_id del usuario
    $usuario_id = (int) $data['usuario_id'];
    $query = "SELECT id FROM empresas WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception("No se encontró información de la empresa para este usuario");
    }
    
    $empresa_id = $result->fetch_assoc()['id'];
    $stmt->close();

    // Procesar los datos
    $titulo = trim($data['titulo']);
    $categoria = $data['categoria'];
    $tipo = $data['tipo'];
    $descripcion = $data['descripcion'];
    $ciudad = $data['ciudad'];
    $cantidad = !empty($data['cantidad']) ? $data['cantidad'] : null;
    $dias_cierre = (int) $data['diasCierre'];
    
    // Procesar carreras seleccionadas
    $carreras = '';
    if (!empty($data['carrerasSeleccionadas']) && is_array($data['carrerasSeleccionadas'])) {
        $carreras = implode(',', $data['carrerasSeleccionadas']);
    }
    
    // Procesar modalidades seleccionadas
    $modalidades = implode(',', $data['modalidadesSeleccionadas']);
    
    // 🔧 FIX: Usar MySQL para calcular ambas fechas de forma consistente
    // En lugar de usar date() de PHP, usar NOW() y DATE_ADD de MySQL
    
    // Procesar remuneración (solo si no es Servicio Social)
    $tipo_pago = null;
    $moneda = null;
    $salario_minimo = null;
    $salario_maximo = null;
    $salario_fijo = null;
    $tipo_tarifa = null;
    
    if ($tipo !== 'Servicio Social') {
        if (empty($data['moneda']) || empty($data['tipoTarifa'])) {
            throw new Exception("La moneda y tipo de tarifa son obligatorios para este tipo de vacante");
        }
        
        $tipo_pago = $data['tipoPago'];
        $moneda = $data['moneda'];
        $tipo_tarifa = $data['tipoTarifa'];
        
        if ($tipo_pago === 'rango') {
            if (empty($data['salarioMinimo']) || empty($data['salarioMaximo'])) {
                throw new Exception("El salario mínimo y máximo son obligatorios para el tipo de pago por rango");
            }
            $salario_minimo = (float) $data['salarioMinimo'];
            $salario_maximo = (float) $data['salarioMaximo'];
            
            if ($salario_minimo >= $salario_maximo) {
                throw new Exception("El salario máximo debe ser mayor al mínimo");
            }
        } else {
            if (empty($data['salarioFijo'])) {
                throw new Exception("El salario fijo es obligatorio");
            }
            $salario_fijo = (float) $data['salarioFijo'];
        }
    }
    
    // 🔧 FIX: Insertar la vacante usando MySQL para calcular fechas
    $query = "INSERT INTO vacantes (
        titulo, categoria, tipo, descripcion, carrera, ciudad, modalidad, 
        cantidad, dias_cierre, tipo_pago, moneda, salario_minimo, 
        salario_maximo, salario_fijo, tipo_tarifa, fecha_publicacion, 
        fecha_expiracion, empresa_id, usuario_id, estado, created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 
              CURDATE(), 
              DATE_ADD(CURDATE(), INTERVAL ? DAY), 
              ?, ?, 'activa', NOW())";
    
    $stmt = $conexion->prepare($query);
    
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta: " . $conexion->error);
    }
    
    // 🔧 FIX: Agregar $dias_cierre dos veces: una para el campo dias_cierre y otra para el cálculo de fecha_expiracion
    $stmt->bind_param(
        "ssssssssssdddssiii",
        $titulo, $categoria, $tipo, $descripcion, $carreras, $ciudad, $modalidades,
        $cantidad, $dias_cierre, $tipo_pago, $moneda, $salario_minimo,
        $salario_maximo, $salario_fijo, $tipo_tarifa, 
        $dias_cierre, // Para DATE_ADD
        $empresa_id, $usuario_id
    );
    
    if ($stmt->execute()) {
        $vacante_id = $conexion->insert_id;
        $stmt->close();
        
        // Obtener los datos de la vacante recién creada para devolverlos
        $query = "SELECT 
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
            v.estado,
            v.created_at,
            e.nombre_empresa,
            e.logo,
            0 as num_aplicaciones,
            DATE_FORMAT(v.fecha_publicacion, '%d %b %Y') as fecha_publicacion_formatted,
            DATE_FORMAT(v.fecha_expiracion, '%d %b %Y') as fecha_expiracion_formatted
        FROM vacantes v
        LEFT JOIN empresas e ON v.empresa_id = e.id
        WHERE v.id = ?";
        
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("i", $vacante_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $vacante_creada = $result->fetch_assoc();
        $stmt->close();
        
        $conexion->close();
        
        echo json_encode([
            "success" => true,
            "message" => "Vacante creada exitosamente",
            "vacante" => $vacante_creada
        ]);
    } else {
        throw new Exception("Error al crear la vacante: " . $stmt->error);
    }

} catch (Exception $e) {
    if (isset($conexion)) {
        $conexion->close();
    }
    
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
?>