<?php
session_start();
require_once 'functions.php';
require_once 'enviar_correo.php';

ob_start();
header('Content-Type: application/json');

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'error_log.txt');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método no permitido');
    }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Error al decodificar JSON: ' . json_last_error_msg());
    }

    $missing_fields = [];
    if (!isset($data['vacante_id'])) {
        $missing_fields[] = 'vacante_id';
    }
    if (!isset($data['usuario_id'])) {
        $missing_fields[] = 'usuario_id';
    }

    if (!empty($missing_fields)) {
        throw new Exception('Datos incompletos. Faltan los siguientes campos: ' . implode(', ', $missing_fields));
    }

    $vacante_id = $data['vacante_id'];
    $usuario_id = $data['usuario_id'];

    if (!is_numeric($vacante_id) || !is_numeric($usuario_id)) {
        throw new Exception('Los IDs deben ser numéricos');
    }

    $conexion = conectarDB();
    if (!$conexion) {
        throw new Exception('Error de conexión a la base de datos');
    }

    // Verificar si la vacante existe y obtener datos de la empresa
    $query = "SELECT v.id, v.titulo, e.email, e.nombre_empresa 
              FROM vacantes v 
              INNER JOIN empresas e ON v.empresa_id = e.id 
              WHERE v.id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar vacante): ' . $conexion->error);
    }
    $stmt->bind_param("i", $vacante_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar vacante): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        throw new Exception('La vacante no existe');
    }
    $vacante = $result->fetch_assoc();
    
    if (empty($vacante['email']) || empty($vacante['nombre_empresa'])) {
        throw new Exception('Datos de la empresa incompletos (email o nombre_empresa faltante)');
    }
    
    $empresa_email = $vacante['email'];
    $nombre_empresa = $vacante['nombre_empresa'];
    $vacante_titulo = $vacante['titulo'];
    $stmt->close();

    // Obtener el id de perfil_infob para el alumno Y verificar que tenga CV
    $query = "SELECT id, cv FROM perfil_infob WHERE usuario_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (obtener perfil): ' . $conexion->error);
    }
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (obtener perfil): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        throw new Exception('No puedes postularte porque no tienes un perfil de alumno registrado. Por favor, completa tu perfil para poder postularte.');
    }
    $perfil = $result->fetch_assoc();
    
    // Verificar que el alumno tenga CV cargado
    if (empty($perfil['cv'])) {
        throw new Exception('Para postularte a esta vacante necesitas tener tu CV cargado en tu perfil. Por favor, sube tu CV en la sección de configuración de perfil.');
    }
    
    $perfil_id = $perfil['id']; // Este es el id que usaremos en postulaciones.alumno_id
    $stmt->close();

    // Verificar si la vacante tiene una evaluación asociada y activa
    // Buscar por vacantes.evaluacion_id (más confiable que evaluaciones.vacante_id)
    $query_evaluacion = "SELECT e.id, e.titulo, e.descripcion, e.tipo_evaluacion, e.duracion_minutos 
                        FROM evaluaciones e
                        INNER JOIN vacantes v ON e.id = v.evaluacion_id
                        WHERE v.id = ? AND e.estado = 'activa' 
                        LIMIT 1";
    $stmt_evaluacion = $conexion->prepare($query_evaluacion);
    if (!$stmt_evaluacion) {
        throw new Exception('Error al preparar la consulta (verificar evaluación): ' . $conexion->error);
    }
    $stmt_evaluacion->bind_param("i", $vacante_id);
    $stmt_evaluacion->execute();
    $result_evaluacion = $stmt_evaluacion->get_result();
    $evaluacion = $result_evaluacion->fetch_assoc();
    $tiene_evaluacion = ($result_evaluacion->num_rows > 0);
    $stmt_evaluacion->close();

    // Verificar si el alumno ya se postuló a esta vacante
    $query = "SELECT id FROM postulaciones WHERE perfil_id = ? AND vacante_id = ?";
    $stmt = $conexion->prepare($query);
    if (!$stmt) {
        throw new Exception('Error al preparar la consulta (verificar postulación): ' . $conexion->error);
    }
    $stmt->bind_param("ii", $perfil_id, $vacante_id);
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta (verificar postulación): ' . $stmt->error);
    }
    $result = $stmt->get_result();
    $postulacion_existente = $result->fetch_assoc();
    $ya_postulado = ($result->num_rows > 0);
    $postulacion_id = $ya_postulado ? $postulacion_existente['id'] : null;
    $stmt->close();

    // LÓGICA CORREGIDA: Primero verificar evaluación, luego postulación
    if ($tiene_evaluacion) {
        // Si hay evaluación, verificar si ya completó la evaluación
        if ($ya_postulado && $postulacion_id) {
            // Verificar si ya completó la evaluación para esta postulación
            $query_resultado = "SELECT id FROM resultados_evaluaciones 
                              WHERE evaluacion_id = ? AND candidato_id = ? AND postulacion_id = ?";
            $stmt_resultado = $conexion->prepare($query_resultado);
            if (!$stmt_resultado) {
                throw new Exception('Error al preparar la consulta (verificar resultado evaluación): ' . $conexion->error);
            }
            $stmt_resultado->bind_param("iii", $evaluacion['id'], $usuario_id, $postulacion_id);
            $stmt_resultado->execute();
            $result_resultado = $stmt_resultado->get_result();
            $evaluacion_completada = ($result_resultado->num_rows > 0);
            $stmt_resultado->close();

            if ($evaluacion_completada) {
                // Ya completó la evaluación, rechazar
                echo json_encode(['success' => false, 'message' => 'Ya te has postulado a esta vacante']);
                $conexion->close();
                ob_end_flush();
                exit;
            } else {
                // Tiene postulación pero NO completó la evaluación, mostrar modal
                echo json_encode([
                    'success' => true,
                    'tiene_evaluacion' => true,
                    'evaluacion' => [
                        'id' => $evaluacion['id'],
                        'titulo' => $evaluacion['titulo'],
                        'descripcion' => $evaluacion['descripcion'],
                        'tipo_evaluacion' => $evaluacion['tipo_evaluacion'],
                        'duracion_minutos' => $evaluacion['duracion_minutos']
                    ],
                    'postulacion_id' => $postulacion_id,
                    'message' => 'Esta vacante requiere completar una evaluación antes de postularte'
                ]);
                $conexion->close();
                ob_end_flush();
                exit;
            }
        } else {
            // No tiene postulación, mostrar modal de evaluación
            echo json_encode([
                'success' => true,
                'tiene_evaluacion' => true,
                'evaluacion' => [
                    'id' => $evaluacion['id'],
                    'titulo' => $evaluacion['titulo'],
                    'descripcion' => $evaluacion['descripcion'],
                    'tipo_evaluacion' => $evaluacion['tipo_evaluacion'],
                    'duracion_minutos' => $evaluacion['duracion_minutos']
                ],
                'message' => 'Esta vacante requiere completar una evaluación antes de postularte'
            ]);
            $conexion->close();
            ob_end_flush();
            exit;
        }
    } else {
        // NO hay evaluación, verificar postulación normalmente
        if ($ya_postulado) {
            echo json_encode(['success' => false, 'message' => 'Ya te has postulado a esta vacante']);
            $conexion->close();
            ob_end_flush();
            exit;
        }
        
        // No hay evaluación y no está postulado, crear la postulación normalmente
        $fecha_postulacion = date('Y-m-d H:i:s');
        $query = "INSERT INTO postulaciones (perfil_id, vacante_id, fecha_postulacion) VALUES (?, ?, ?)";
        $stmt = $conexion->prepare($query);
        if (!$stmt) {
            throw new Exception('Error al preparar la inserción: ' . $conexion->error);
        }
        $stmt->bind_param("iis", $perfil_id, $vacante_id, $fecha_postulacion);
        if (!$stmt->execute()) {
            throw new Exception('Error al ejecutar la inserción: ' . $stmt->error);
        }
        $stmt->close();

        // Crear notificación para la empresa (sin alterar la lógica de correos existente)
        $query_notif = "INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, enlace, datos_adicionales) 
        VALUES (?, ?, ?, ?, ?, ?)";
        $stmt_notif = $conexion->prepare($query_notif);

        if ($stmt_notif) {
            // Obtener el ID de usuario de la empresa
            $query_empresa = "SELECT usuario_id FROM empresas WHERE id = (SELECT empresa_id FROM vacantes WHERE id = ?)";
            $stmt_empresa = $conexion->prepare($query_empresa);
            if ($stmt_empresa) {
                $stmt_empresa->bind_param("i", $vacante_id);
                $stmt_empresa->execute();
                $result_empresa = $stmt_empresa->get_result();
                if ($result_empresa->num_rows > 0) {
                    $usuario_empresa = $result_empresa->fetch_assoc()['usuario_id'];
                    $stmt_empresa->close();

                    // Obtener el nombre del alumno
                    $query_alumno = "SELECT nombre, apellido FROM perfil_infob WHERE usuario_id = ?";
                    $stmt_alumno = $conexion->prepare($query_alumno);
                    if ($stmt_alumno) {
                        $stmt_alumno->bind_param("i", $usuario_id);
                        $stmt_alumno->execute();
                        $result_alumno = $stmt_alumno->get_result();
                        if ($result_alumno->num_rows > 0) {
                            $alumno = $result_alumno->fetch_assoc();
                            $nombre_alumno = $alumno['nombre'] . ' ' . ($alumno['apellido'] ? $alumno['apellido'] : '');
                            $stmt_alumno->close();
                            
                            $tipo = 'nueva_postulacion';
                            $titulo = 'Nueva postulación recibida';
                            $mensaje = "$nombre_alumno se ha postulado a tu vacante '$vacante_titulo'.";
                            $enlace = "solicitudes_de_alumnos.php?vacante_id=$vacante_id";
                            $datos_adicionales = json_encode([
                                'vacante_id' => $vacante_id,
                                'perfil_id' => $perfil_id,
                                'alumno_nombre' => $nombre_alumno,
                                'vacante_titulo' => $vacante_titulo
                            ]);
                            
                            $stmt_notif->bind_param("isssss", $usuario_empresa, $tipo, $titulo, $mensaje, $enlace, $datos_adicionales);
                            $stmt_notif->execute();
                            $stmt_notif->close();
                        }
                    }
                }
            }
        }

        // El código original de envío de correos continúa aquí sin cambios
        

        // Enviar correo a la empresa
        $subject = "Nueva postulación recibida para $vacante_titulo";
        
        // Link directo a la vacante
        $link_vacante = "https://yopracticando.com/solicitudes_de_alumnos?vacante_id=$vacante_id";
        
        $body = "<h2>Hola, $nombre_empresa</h2>
                 <p>Has recibido una nueva postulación para la vacante <strong>$vacante_titulo</strong>.</p>
                 <p><strong>Postulante:</strong> $nombre_alumno</p>
                 <p>Puedes ver los detalles de la vacante y las solicitudes aquí:</p>
                 <p><a href='$link_vacante' style='background-color:#007BFF;color:#fff;padding:10px 15px;text-decoration:none;border-radius:5px;'>Ver vacante</a></p>
                 <p>Saludos,<br>Equipo de YoPracticando</p>";
        
        if (!enviarCorreo($empresa_email, $subject, $body)) {
            error_log("No se pudo enviar el correo a la empresa $empresa_email para la vacante $vacante_id");
        }

        // Postulación creada exitosamente (sin evaluación)
        echo json_encode([
            'success' => true,
            'tiene_evaluacion' => false,
            'message' => 'Te has postulado exitosamente'
        ]);
    }
    $conexion->close();
} catch (Exception $e) {
    error_log("Error en postular.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

ob_end_flush();
?>