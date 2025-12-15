<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
include("../functions.php"); // Ajusta la ruta si es diferente

try {
    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception("Error de conexión a la base de datos");
    }

    // Verificar que se proporcionaron los parámetros requeridos
    if (!isset($_GET['usuario_id'])) {
        throw new Exception("Falta parámetro requerido: usuario_id");
    }

    $usuario_id_empresa = (int) $_GET['usuario_id'];
    $vacante_id = isset($_GET['vacante_id']) ? (int) $_GET['vacante_id'] : null;

    // Puede venir alumno_id (usuario_id del alumno) o perfil_id (id de perfil_infob)
    $alumno_usuario_id = isset($_GET['alumno_id']) ? (int) $_GET['alumno_id'] : null;
    $perfil_id = isset($_GET['perfil_id']) ? (int) $_GET['perfil_id'] : null;

    // Verificar que se proporcione al menos uno de los dos
    if (!$alumno_usuario_id && !$perfil_id) {
        throw new Exception("Debe proporcionar alumno_id o perfil_id");
    }

    // Verificar que los parámetros sean válidos
    if ($usuario_id_empresa <= 0) {
        throw new Exception("usuario_id debe ser un número válido");
    }

    if ($alumno_usuario_id && $alumno_usuario_id <= 0) {
        throw new Exception("alumno_id debe ser un número válido");
    }

    if ($perfil_id && $perfil_id <= 0) {
        throw new Exception("perfil_id debe ser un número válido");
    }

    // Verificar que el usuario sea una empresa
    $query = "SELECT id FROM registro_usuarios WHERE id = ? AND tipo_usuario = 'empresa'";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de empresa: " . $conexion->error);
    }
    
    $stmt->bind_param("i", $usuario_id_empresa);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta de empresa: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception("Usuario no autorizado o no es una empresa");
    }
    $stmt->close();

    // Determinar el perfil_id y usuario_id del alumno
    $final_perfil_id = null;
    $final_usuario_id = null;

    if ($perfil_id) {
        // Si tenemos perfil_id, obtener el usuario_id desde perfil_infob
        $query = "SELECT id, usuario_id FROM perfil_infob WHERE id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta de perfil: " . $conexion->error);
        }
        
        $stmt->bind_param("i", $perfil_id);
        if (!$stmt->execute()) {
            throw new Exception("Error al ejecutar la consulta de perfil: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            throw new Exception("Perfil no encontrado");
        }
        
        $perfil_data = $result->fetch_assoc();
        $final_perfil_id = $perfil_data['id'];
        $final_usuario_id = $perfil_data['usuario_id'];
        $stmt->close();
        
    } elseif ($alumno_usuario_id) {
        // Si tenemos usuario_id del alumno, obtener el perfil_id desde perfil_infob
        $query = "SELECT id, usuario_id FROM perfil_infob WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta de perfil por usuario: " . $conexion->error);
        }
        
        $stmt->bind_param("i", $alumno_usuario_id);
        if (!$stmt->execute()) {
            throw new Exception("Error al ejecutar la consulta de perfil por usuario: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            throw new Exception("Perfil del alumno no encontrado");
        }
        
        $perfil_data = $result->fetch_assoc();
        $final_perfil_id = $perfil_data['id'];
        $final_usuario_id = $perfil_data['usuario_id'];
        $stmt->close();
    }

    // Verificar que el usuario es realmente un alumno
    $query = "SELECT id FROM registro_usuarios WHERE id = ? AND tipo_usuario = 'alumno'";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de verificación de alumno: " . $conexion->error);
    }
    
    $stmt->bind_param("i", $final_usuario_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta de verificación de alumno: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception("El usuario no es un alumno válido");
    }
    $stmt->close();

    // Si se proporciona vacante_id, verificar que la vacante pertenece a la empresa
    if ($vacante_id) {
        // Obtener el ID de la empresa
        $query = "SELECT id FROM empresas WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta de empresa ID: " . $conexion->error);
        }
        
        $stmt->bind_param("i", $usuario_id_empresa);
        if (!$stmt->execute()) {
            throw new Exception("Error al ejecutar la consulta de empresa ID: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            throw new Exception("No se encontró empresa para el usuario");
        }
        
        $empresa_data = $result->fetch_assoc();
        $empresa_id = $empresa_data['id'];
        $stmt->close();

        // Verificar que la vacante pertenece a la empresa
        $query = "SELECT id FROM vacantes WHERE id = ? AND empresa_id = ?";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta de vacante: " . $conexion->error);
        }
        
        $stmt->bind_param("ii", $vacante_id, $empresa_id);
        if (!$stmt->execute()) {
            throw new Exception("Error al ejecutar la consulta de vacante: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            $stmt->close();
            throw new Exception("Vacante no encontrada o no pertenece a la empresa");
        }
        $stmt->close();
    } else {
        // Si no hay vacante_id, al menos verificar que el usuario es una empresa válida
        $query = "SELECT id FROM empresas WHERE usuario_id = ?";
        $stmt = $conexion->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $usuario_id_empresa);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                if ($result->num_rows === 0) {
                    $stmt->close();
                    throw new Exception("El usuario no tiene una empresa asociada");
                }
            }
            $stmt->close();
        }
    }

    // Obtener los datos completos del perfil del alumno
    $query = "SELECT * FROM perfil_infob WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta del perfil: " . $conexion->error);
    }
    
    $stmt->bind_param("i", $final_perfil_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta del perfil: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        throw new Exception("Perfil del alumno no encontrado en la consulta final");
    }
    
    $alumno = $result->fetch_assoc();
    $stmt->close();

    // Procesar y limpiar los datos del alumno
    $alumno_procesado = [
        'id' => $alumno['id'],
        'perfil_id' => $alumno['id'],
        'usuario_id' => $alumno['usuario_id'],
        'nombre' => $alumno['nombre'] ?? null,
        'apellido' => $alumno['apellido'] ?? null,
        'email' => $alumno['email'] ?? null,
        'telefono' => $alumno['telefono'] ?? null,
        'codigo_pais' => $alumno['codigo_pais'] ?? null,
        'telefono_completo' => !empty($alumno['telefono']) ? 
            ($alumno['codigo_pais'] ?? '') . $alumno['telefono'] : null,
        'idiomas' => $alumno['idiomas'] ?? null,
        'universidad' => $alumno['universidad'] ?? null,
        'carrera' => $alumno['carrera'] ?? null,
        'descripcion' => !empty($alumno['descripcion']) ? 
            strip_tags($alumno['descripcion']) : null,
        'cv' => $alumno['cv'] ?? null,
        'foto' => $alumno['foto'] ?? null,
        'fecha_registro' => $alumno['fecha_registro'] ?? null
    ];

    // Validar archivos (verificar que existen en el servidor)
    if ($alumno_procesado['cv']) {
        $cv_path = '../cv_y_fotos/' . $alumno_procesado['cv'];
        if (!file_exists($cv_path)) {
            $alumno_procesado['cv'] = null;
        }
    }

    if ($alumno_procesado['foto']) {
        $foto_path = '../cv_y_fotos/' . $alumno_procesado['foto'];
        if (!file_exists($foto_path)) {
            $alumno_procesado['foto'] = null;
        }
    }

    // Información adicional si viene de una vacante específica
    $info_adicional = [];
    if ($vacante_id) {
        // Obtener información de la postulación si existe
        $query = "
            SELECT 
                p.estado, 
                p.fecha_postulacion,
                v.titulo as vacante_titulo
            FROM postulaciones p
            INNER JOIN vacantes v ON p.vacante_id = v.id
            WHERE p.vacante_id = ? AND p.perfil_id = ?
        ";
        $stmt = $conexion->prepare($query);
        if ($stmt) {
            $stmt->bind_param("ii", $vacante_id, $final_perfil_id);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                if ($result->num_rows > 0) {
                    $postulacion = $result->fetch_assoc();
                    $info_adicional = [
                        'estado_postulacion' => $postulacion['estado'],
                        'fecha_postulacion' => $postulacion['fecha_postulacion'],
                        'vacante_titulo' => $postulacion['vacante_titulo']
                    ];
                }
            }
            $stmt->close();
        }
    }

    echo json_encode([
        "success" => true,
        "alumno" => $alumno_procesado,
        "info_adicional" => $info_adicional,
        "vacante_id" => $vacante_id
    ]);
    
    $conexion->close();
    
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}
?>