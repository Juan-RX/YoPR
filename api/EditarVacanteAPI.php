<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Manejar preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

include("../functions.php");

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // MÉTODO GET - Obtener datos de la vacante para editar
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Verificar parámetros requeridos
        if (!isset($_GET['vacante_id']) || !isset($_GET['usuario_id'])) {
            throw new Exception("Parámetros requeridos: vacante_id y usuario_id");
        }

        $vacante_id = (int) $_GET['vacante_id'];
        $usuario_id = (int) $_GET['usuario_id'];

        // Obtener el empresa_id del usuario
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

        // Obtener los datos de la vacante
        $query = "SELECT 
            v.*,
            DATEDIFF(v.fecha_expiracion, v.fecha_publicacion) as dias_cierre,
            e.nombre_empresa,
            (SELECT COUNT(*) FROM postulaciones WHERE vacante_id = v.id) as num_aplicaciones,
            DATE_FORMAT(v.fecha_publicacion, '%d %b %Y') as fecha_publicacion_formatted,
            DATE_FORMAT(v.fecha_expiracion, '%d %b %Y') as fecha_expiracion_formatted
        FROM vacantes v
        LEFT JOIN empresas e ON v.empresa_id = e.id
        WHERE v.id = ? AND v.empresa_id = ?";
        
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $vacante_id, $empresa_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception("Vacante no encontrada o no tienes permiso para editarla");
        }
        
        $vacante = $result->fetch_assoc();
        $stmt->close();
        $conexion->close();

        // Procesar los datos para el formato esperado por React Native
        $response_data = [
            'id' => $vacante['id'],
            'titulo' => $vacante['titulo'],
            'categoria' => $vacante['categoria'],
            'tipo' => $vacante['tipo'],
            'descripcion' => $vacante['descripcion'],
            'carrera' => $vacante['carrera'],
            'ciudad' => $vacante['ciudad'],
            'modalidad' => $vacante['modalidad'],
            'cantidad' => $vacante['cantidad'],
            'dias_cierre' => $vacante['dias_cierre'],
            'tipo_pago' => $vacante['tipo_pago'],
            'moneda' => $vacante['moneda'],
            'salario_minimo' => $vacante['salario_minimo'],
            'salario_maximo' => $vacante['salario_maximo'],
            'salario_fijo' => $vacante['salario_fijo'],
            'tipo_tarifa' => $vacante['tipo_tarifa'],
            'fecha_publicacion' => $vacante['fecha_publicacion'],
            'fecha_expiracion' => $vacante['fecha_expiracion'],
            'estado' => $vacante['estado'],
            'empresa_id' => $vacante['empresa_id'],
            'usuario_id' => $vacante['usuario_id'],
            
            // Campos adicionales
            'nombre_empresa' => $vacante['nombre_empresa'],
            'num_aplicaciones' => $vacante['num_aplicaciones'],
            'fecha_publicacion_formatted' => $vacante['fecha_publicacion_formatted'],
            'fecha_expiracion_formatted' => $vacante['fecha_expiracion_formatted'],
            
            // Arrays procesados para React Native
            'carreras_array' => !empty($vacante['carrera']) ? explode(',', $vacante['carrera']) : [],
            'modalidades_array' => !empty($vacante['modalidad']) ? explode(',', $vacante['modalidad']) : []
        ];

        echo json_encode([
            "success" => true,
            "vacante" => $response_data
        ]);
    }

    // MÉTODO POST - Actualizar la vacante
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Obtener y decodificar los datos JSON
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Error en el formato JSON");
        }

        // Validar campos requeridos (consistente con la web)
        $requiredFields = ['vacante_id', 'titulo', 'categoria', 'tipo', 'ciudad', 'descripcion', 'diasCierre', 'usuario_id'];
        foreach ($requiredFields as $field) {
            if (empty($data[$field])) {
                throw new Exception("El campo $field es obligatorio");
            }
        }

        // Validar modalidades (al menos una)
        if (empty($data['modalidadesSeleccionadas']) || !is_array($data['modalidadesSeleccionadas'])) {
            throw new Exception("Debe seleccionar al menos una modalidad");
        }

        // Validar carreras (al menos una, consistente con la web)
        if (empty($data['carrerasSeleccionadas']) || !is_array($data['carrerasSeleccionadas']) || count($data['carrerasSeleccionadas']) === 0) {
            throw new Exception("Debe seleccionar al menos una carrera");
        }

        // Validar días de cierre
        if ($data['diasCierre'] <= 0) {
            throw new Exception("Los días de cierre deben ser mayor a 0");
        }

        // Obtener el empresa_id del usuario
        $usuario_id = (int) $data['usuario_id'];
        $vacante_id = (int) $data['vacante_id'];
        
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

        // Verificar que la vacante pertenece al usuario
        $query = "SELECT id, fecha_publicacion FROM vacantes WHERE id = ? AND empresa_id = ?";
        $stmt = $conexion->prepare($query);
        $stmt->bind_param("ii", $vacante_id, $empresa_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception("Vacante no encontrada o no tienes permiso para editarla");
        }
        
        $vacante_data = $result->fetch_assoc();
        $fecha_publicacion = $vacante_data['fecha_publicacion'];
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
        
        // 🔧 FIX: Usar MySQL para calcular nueva fecha de expiración de forma consistente
        // En lugar de usar PHP date(), usar DATE_ADD de MySQL basado en fecha_publicacion original
        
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
            } else {
                if (empty($data['salarioFijo'])) {
                    throw new Exception("El salario fijo es obligatorio");
                }
                $salario_fijo = (float) $data['salarioFijo'];
            }
        }
        
        // Validaciones adicionales específicas (igual que en la web)
        if ($tipo !== 'Servicio Social') {
            // Para vacantes que no son Servicio Social, requerir datos de remuneración
            if (empty($data['moneda']) || empty($data['tipoTarifa'])) {
                throw new Exception("La moneda y tipo de tarifa son obligatorios para este tipo de vacante");
            }
            
            // Validar tipo de pago específico
            if ($tipo_pago === 'rango' && (empty($data['salarioMinimo']) || empty($data['salarioMaximo']))) {
                throw new Exception("Para el tipo de pago 'Rango', debe especificar salario mínimo y máximo");
            }
            
            if ($tipo_pago === 'fijo' && empty($data['salarioFijo'])) {
                throw new Exception("Para el tipo de pago 'Fijo', debe especificar el salario fijo");
            }
            
            if ($tipo_pago === 'rango' && $salario_minimo >= $salario_maximo) {
                throw new Exception("El salario máximo debe ser mayor al mínimo");
            }
        } else {
            // Para Servicio Social, limpiar datos de remuneración
            $tipo_pago = null;
            $moneda = null;
            $salario_minimo = null;
            $salario_maximo = null;
            $salario_fijo = null;
            $tipo_tarifa = null;
        }
        
        // Calcular fecha_expiracion usando PHP (consistente con la web)
        $fecha_expiracion = null;
        if ($dias_cierre > 0 && $fecha_publicacion) {
            $fecha_publicacion_date = new DateTime($fecha_publicacion);
            $fecha_publicacion_date->modify("+$dias_cierre days");
            $fecha_expiracion = $fecha_publicacion_date->format('Y-m-d');
        }
        
        if (!$fecha_expiracion) {
            throw new Exception("No se pudo calcular la fecha de expiración");
        }
        
        // 🔧 FIX: UPDATE consistente con la web (sin dias_cierre, solo fecha_expiracion)
        $query = "UPDATE vacantes SET 
            titulo = ?, 
            categoria = ?, 
            tipo = ?, 
            carrera = ?, 
            ciudad = ?, 
            modalidad = ?, 
            descripcion = ?, 
            cantidad = ?, 
            fecha_expiracion = ?, 
            tipo_pago = ?, 
            moneda = ?, 
            salario_minimo = ?, 
            salario_maximo = ?, 
            salario_fijo = ?, 
            tipo_tarifa = ?
        WHERE id = ? AND empresa_id = ?";
        
        $stmt = $conexion->prepare($query);
        
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta: " . $conexion->error);
        }
        
        // 🔧 FIX: bind_param consistente con la web
        $stmt->bind_param(
            "ssssssssssssddssi",
            $titulo, $categoria, $tipo, $carreras, $ciudad, $modalidades,
            $descripcion, $cantidad, $fecha_expiracion, $tipo_pago, $moneda, 
            $salario_minimo, $salario_maximo, $salario_fijo, $tipo_tarifa,
            $vacante_id, $empresa_id
        );
        
        if ($stmt->execute()) {
            $stmt->close();
            
            // Crear notificación de edición de vacante (igual que en la web)
            try {
                $query_notif = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, fecha_creacion, leida) 
                               VALUES (?, 'vacante_editada', 'Vacante actualizada', ?, 'mis-vacantes.php', NOW(), 0)";
                $stmt_notif = $conexion->prepare($query_notif);
                $mensaje_notif = "Has actualizado la vacante \"$titulo\".";
                $stmt_notif->bind_param("is", $usuario_id, $mensaje_notif);
                $stmt_notif->execute();
                $stmt_notif->close();
            } catch (Exception $e) {
                // Error en notificación no debe fallar la actualización
                error_log("Error creando notificación: " . $e->getMessage());
            }
            
            // Obtener los datos actualizados de la vacante (incluyendo dias_cierre calculados)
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
                DATEDIFF(v.fecha_expiracion, v.fecha_publicacion) as dias_cierre,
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
                (SELECT COUNT(*) FROM postulaciones WHERE vacante_id = v.id) as num_aplicaciones,
                DATE_FORMAT(v.fecha_publicacion, '%d %b %Y') as fecha_publicacion_formatted,
                DATE_FORMAT(v.fecha_expiracion, '%d %b %Y') as fecha_expiracion_formatted
            FROM vacantes v
            LEFT JOIN empresas e ON v.empresa_id = e.id
            WHERE v.id = ?";
            
            $stmt = $conexion->prepare($query);
            $stmt->bind_param("i", $vacante_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $vacante_actualizada = $result->fetch_assoc();
            $stmt->close();
            
            $conexion->close();
            
            echo json_encode([
                "success" => true,
                "message" => "Vacante actualizada exitosamente",
                "vacante" => $vacante_actualizada
            ]);
        } else {
            throw new Exception("Error al actualizar la vacante: " . $stmt->error);
        }
    }

    // Método no permitido
    else {
        throw new Exception("Método no permitido. Use GET para obtener datos o POST para actualizar.");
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