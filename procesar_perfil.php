<?php
require_once 'functions.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Verificar sesión
session_start();
if (!isset($_SESSION['usuario_id'])) {
    $_SESSION['error'] = "Debes iniciar sesión para continuar.";
    header("Location: index.php");
    exit;
}

$conexion = conectarDB();
if (!$conexion || $conexion->connect_error) {
    error_log("Error de conexión a la base de datos: " . ($conexion ? $conexion->connect_error : 'conectarDB() devolvió null'));
    $_SESSION['error'] = "Error de conexión a la base de datos.";
    header("Location: perfil.php");
    exit;
}

// Directorio para subir archivos
$uploadDir = 'cv_y_fotos/';
if (!file_exists($uploadDir)) {
    if (!mkdir($uploadDir, 0777, true)) {
        error_log("No se pudo crear el directorio: $uploadDir");
        $_SESSION['error'] = "Error al crear el directorio de subida.";
        header("Location: perfil.php");
        exit;
    }
}
if (!is_writable($uploadDir)) {
    error_log("El directorio no tiene permisos de escritura: $uploadDir");
    $_SESSION['error'] = "El directorio de subida no tiene permisos de escritura.";
    header("Location: perfil.php");
    exit;
}

// Función para responder en formato JSON para solicitudes AJAX
function responderJSON($success, $message = '', $data = [])
{
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message, 'data' => $data]);
    exit;
}

// Función para convertir fechas a YYYY-MM-DD
function convertirFecha($fecha)
{
    if (empty($fecha)) {
        return null;
    }
    $formatos = ['d/m/Y', 'd-m-Y', 'Y-m-d', 'm/d/Y', 'Y/m/d'];
    foreach ($formatos as $formato) {
        $date = DateTime::createFromFormat($formato, $fecha);
        if ($date !== false) {
            $today = new DateTime();
            if ($date > $today) {
                error_log("Fecha futura no permitida: $fecha");
                return false;
            }
            return $date->format('Y-m-d');
        }
    }
    error_log("Formato de fecha no válido: $fecha");
    return false;
}

// Función para obtener o crear el perfil
function obtenerOCrearPerfil($conexion, $usuario_id)
{
    $sql = "SELECT id, foto, cv FROM perfil_infob WHERE usuario_id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $perfil = $result->fetch_assoc();
        $stmt->close();
        return $perfil;
    }

    $sql = "INSERT INTO perfil_infob (usuario_id) VALUES (?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $usuario_id);
    if (!$stmt->execute()) {
        throw new Exception("Error al crear perfil automáticamente: " . $stmt->error);
    }
    $perfilId = $conexion->insert_id;
    $stmt->close();
    error_log("Perfil creado automáticamente para usuario_id: $usuario_id");
    return ['id' => $perfilId, 'foto' => null, 'cv' => null];
}

// Función para procesar archivos
function procesarArchivo($file, $uploadDir, $usuario_id, $tipo, $formatosPermitidos, $tamanoMaximo)
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Error al subir el $tipo: Código de error " . $file['error']);
    }

    if ($tipo === 'foto') {
        $check = getimagesize($file['tmp_name']);
        if ($check === false) {
            throw new Exception("El archivo subido no es una imagen válida: " . $file['name']);
        }
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $nombreArchivo = $tipo . '_' . $usuario_id . '_' . time() . '.' . $extension;
    $rutaArchivo = $uploadDir . $nombreArchivo;

    if (!in_array($extension, $formatosPermitidos)) {
        throw new Exception("Formato no permitido para el $tipo. Usa " . implode(', ', $formatosPermitidos) . ".");
    }

    if ($file['size'] > $tamanoMaximo) {
        throw new Exception("El $tipo excede el tamaño máximo de " . ($tamanoMaximo / 1024 / 1024) . "MB.");
    }

    if (!move_uploaded_file($file['tmp_name'], $rutaArchivo)) {
        throw new Exception("Error al mover el $tipo al servidor: $rutaArchivo");
    }

    error_log("$tipo subido correctamente: $rutaArchivo");
    return $nombreArchivo;
}

// Función para eliminar archivo antiguo
function eliminarArchivoAntiguo($rutaArchivo, $uploadDir)
{
    if (!empty($rutaArchivo)) {
        $fullPath = $uploadDir . $rutaArchivo;
        if (file_exists($fullPath)) {
            if (!unlink($fullPath)) {
                error_log("No se pudo eliminar el archivo antiguo: $fullPath");
            } else {
                error_log("Archivo antiguo eliminado: $fullPath");
            }
        }
    }
}

// Función para procesar información básica
function procesarInformacionBasica($conexion, $perfilId, $usuario_id, $uploadDir, $fotoNombre, $cvNombre)
{
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $codigo_pais = trim($_POST['codigo_pais'] ?? '+52');
    $telefono = trim($_POST['telefono'] ?? '');
    $idiomas = trim($_POST['idiomas'] ?? '');
    $universidad = trim($_POST['universidad'] ?? '');
    $carrera = trim($_POST['carrera'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');

    // Sanitizar entradas para prevenir XSS
    $nombre = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $apellido = htmlspecialchars($apellido, ENT_QUOTES, 'UTF-8');
    $email = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $telefono = htmlspecialchars($telefono, ENT_QUOTES, 'UTF-8');
    $idiomas = htmlspecialchars($idiomas, ENT_QUOTES, 'UTF-8');
    $universidad = htmlspecialchars($universidad, ENT_QUOTES, 'UTF-8');
    $carrera = htmlspecialchars($carrera, ENT_QUOTES, 'UTF-8');
    

    // Validar campos obligatorios
    if (empty($nombre) || empty($apellido) || empty($email) || empty($telefono) || empty($descripcion)) {
        throw new Exception("Todos los campos obligatorios (nombre, apellido, email, teléfono, descripción) deben estar completos.");
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception("El email no es válido.");
    }

    // Preparar la consulta de actualización
    $sql = "UPDATE perfil_infob SET 
            nombre = ?, 
            apellido = ?, 
            email = ?, 
            codigo_pais = ?, 
            telefono = ?, 
            idiomas = ?, 
            universidad = ?, 
            carrera = ?, 
            descripcion = ?";

    $params = [
        $nombre,
        $apellido,
        $email,
        $codigo_pais,
        $telefono,
        $idiomas,
        $universidad,
        $carrera,
        $descripcion
    ];
    $types = "sssssssss";

    // Agregar foto y CV si están presentes
    if ($fotoNombre !== null) {
        $sql .= ", foto = ?";
        $params[] = $fotoNombre;
        $types .= "s";
    }
    if ($cvNombre !== null) {
        $sql .= ", cv = ?";
        $params[] = $cvNombre;
        $types .= "s";
    }

    $sql .= " WHERE id = ? AND usuario_id = ?";
    $params[] = $perfilId;
    $params[] = $usuario_id;
    $types .= "ii";

    $stmt = $conexion->prepare($sql);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta: " . $conexion->error);
    }

    $stmt->bind_param($types, ...$params);

    if (!$stmt->execute()) {
        throw new Exception("Error al actualizar el perfil: " . $stmt->error);
    }

    $stmt->close();
    error_log("Perfil actualizado para usuario_id: $usuario_id, perfil_id: $perfilId");
    $_SESSION['mensaje'] = "Información básica actualizada exitosamente.";
}

// Función para procesar educación
function procesarEducacion($conexion, $perfil_id)
{
    if (!isset($_POST['educacion']) || !is_array($_POST['educacion'])) {
        return;
    }

    // Obtener los IDs existentes de educación para este perfil
    $sql_ids = "SELECT id FROM educacion WHERE perfil_id = ?";
    $stmt_ids = $conexion->prepare($sql_ids);
    $stmt_ids->bind_param("i", $perfil_id);
    $stmt_ids->execute();
    $result_ids = $stmt_ids->get_result();
    $existing_ids = [];
    while ($row = $result_ids->fetch_assoc()) {
        $existing_ids[] = $row['id'];
    }
    $stmt_ids->close();

    $submitted_ids = [];
    $entradasSaltadas = 0;
    $entradasGuardadas = 0;
    $_SESSION['errores_educacion'] = [];

    foreach ($_POST['educacion'] as $index => $educacion) {
        // Sanitizar y validar los datos
        $id = isset($educacion['id']) ? (int)$educacion['id'] : 0;
        $titulo = trim($educacion['titulo'] ?? '');
        $nivel = trim($educacion['nivel'] ?? '');
        $fecha_desde = trim($educacion['fecha_desde'] ?? '');
        $fecha_hasta = trim($educacion['fecha_hasta'] ?? '');
        $estudia_actualmente = isset($educacion['estudia_actualmente']) ? 1 : 0;
       

        // Sanitizar entradas
        $titulo = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $nivel = htmlspecialchars($nivel, ENT_QUOTES, 'UTF-8');
       

        // Validar campos obligatorios
        $errores = [];
        if (empty($titulo)) {
            $errores[] = "El título es obligatorio";
        }
        if (empty($nivel)) {
            $errores[] = "El nivel de estudios es obligatorio";
        }
        if (empty($fecha_desde)) {
            $errores[] = "La fecha de inicio es obligatoria";
        }

        // Convertir las fechas al formato Y-m-d
        $fecha_desde_converted = convertirFecha($fecha_desde);
        if ($fecha_desde_converted === false) {
            $errores[] = "Formato de fecha de inicio inválido o fecha futura (recibido: '$fecha_desde'). Usa dd/mm/yyyy";
        }

        $fecha_hasta_converted = !empty($fecha_hasta) ? convertirFecha($fecha_hasta) : null;
        if (!empty($fecha_hasta) && $fecha_hasta_converted === false) {
            $errores[] = "Formato de fecha de fin inválido o fecha futura (recibido: '$fecha_hasta'). Usa dd/mm/yyyy";
        }

        if ($estudia_actualmente) {
            $fecha_hasta_converted = null; // Si estudia actualmente, la fecha de fin debe ser NULL
        }

        if (!empty($errores)) {
            error_log("Educación saltada (índice $index): " . implode(", ", $errores));
            $entradasSaltadas++;
            $_SESSION['errores_educacion'][$index] = $errores;
            continue;
        }

        // Si el id es 0, es una nueva entrada (INSERT)
        if ($id == 0) {
            $sql = "INSERT INTO educacion (perfil_id, titulo, nivel, fecha_desde, fecha_hasta, estudia_actualmente, fecha_creacion, fecha_actualizacion) 
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())";
            $stmt = $conexion->prepare($sql);
            if (!$stmt) {
                throw new Exception("Error al preparar la consulta de inserción: " . $conexion->error);
            }

            $stmt->bind_param('issssi', $perfil_id, $titulo, $nivel, $fecha_desde_converted, $fecha_hasta_converted, $estudia_actualmente);

            if (!$stmt->execute()) {
                throw new Exception("Error al guardar la educación: " . $stmt->error);
            }
            $submitted_ids[] = $conexion->insert_id;
            $entradasGuardadas++;
            $stmt->close();
        } else {
            // Si el id existe, es una actualización (UPDATE)
            $sql = "UPDATE educacion 
        SET titulo = ?, nivel = ?, fecha_desde = ?, fecha_hasta = ?, estudia_actualmente = ?, fecha_actualizacion = NOW()
        WHERE id = ? AND perfil_id = ?";
            $stmt = $conexion->prepare($sql);
            if (!$stmt) {
                throw new Exception("Error al preparar la consulta de actualización: " . $conexion->error);
            }

            $stmt->bind_param('sssssii', $titulo, $nivel, $fecha_desde_converted, $fecha_hasta_converted, $estudia_actualmente, $id, $perfil_id);

            if (!$stmt->execute()) {
                throw new Exception("Error al actualizar la educación: " . $stmt->error);
            }
            $submitted_ids[] = $id;
            $entradasGuardadas++;
            $stmt->close();
        }
    }

    // Eliminar entradas no enviadas
    $ids_to_delete = array_diff($existing_ids, $submitted_ids);
    if (!empty($ids_to_delete)) {
        $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));
        $sql_delete = "DELETE FROM educacion WHERE id IN ($placeholders) AND perfil_id = ?";
        $stmt_delete = $conexion->prepare($sql_delete);
        $params = array_merge($ids_to_delete, [$perfil_id]);
        $types = str_repeat('i', count($ids_to_delete)) . 'i';
        $stmt_delete->bind_param($types, ...$params);
        if (!$stmt_delete->execute()) {
            throw new Exception("Error al eliminar educación obsoleta: " . $stmt_delete->error);
        }
        $stmt_delete->close();
        error_log("Educación obsoleta eliminada: " . implode(',', $ids_to_delete));
    }

    if ($entradasSaltadas > 0) {
        $_SESSION['error'] = "$entradasSaltadas entrada(s) de educación fueron saltadas por datos incompletos. Revisa los errores específicos.";
    }
    if ($entradasGuardadas > 0) {
        $_SESSION['mensaje'] = "$entradasGuardadas entrada(s) de educación guardadas exitosamente.";
    }
    if ($entradasSaltadas == 0 && $entradasGuardadas == 0) {
        $_SESSION['error'] = "No se guardaron entradas de educación. Verifica los datos enviados.";
    }
}

// Función para procesar habilidades
function procesarHabilidades($conexion, $perfilId)
{
    if (!isset($_POST['habilidades'])) {
        return;
    }

    error_log("Datos recibidos para habilidades: " . json_encode($_POST['habilidades']));
    $nuevasHabilidades = !empty($_POST['habilidades']) ? array_unique(array_filter(array_map('trim', explode(',', $_POST['habilidades'])))) : [];

    // Sanitizar habilidades
    $nuevasHabilidades = array_map(function($habilidad) {
        return htmlspecialchars($habilidad, ENT_QUOTES, 'UTF-8');
    }, $nuevasHabilidades);

    $sql = "SELECT id, habilidad FROM habilidades WHERE perfil_id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $perfilId);
    $stmt->execute();
    $result = $stmt->get_result();
    $habilidadesExistentes = [];
    while ($row = $result->fetch_assoc()) {
        $habilidadesExistentes[$row['habilidad']] = $row['id'];
    }
    $stmt->close();

    $habilidadesParaAgregar = array_diff($nuevasHabilidades, array_keys($habilidadesExistentes));
    $habilidadesParaEliminar = array_diff(array_keys($habilidadesExistentes), $nuevasHabilidades);

    if (!empty($habilidadesParaEliminar)) {
        $placeholders = implode(',', array_fill(0, count($habilidadesParaEliminar), '?'));
        $sql = "DELETE FROM habilidades WHERE perfil_id = ? AND habilidad IN ($placeholders)";
        $stmt = $conexion->prepare($sql);
        $params = array_merge([$perfilId], array_values($habilidadesParaEliminar));
        $types = 'i' . str_repeat('s', count($habilidadesParaEliminar));
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            throw new Exception("Error al eliminar habilidades: " . $stmt->error);
        }
        $stmt->close();
        error_log("Habilidades eliminadas: " . implode(',', $habilidadesParaEliminar));
    }

    if (!empty($habilidadesParaAgregar)) {
        $sql = "INSERT INTO habilidades (perfil_id, habilidad) VALUES (?, ?)";
        $stmt = $conexion->prepare($sql);
        foreach ($habilidadesParaAgregar as $habilidad) {
            if (empty($habilidad)) {
                continue;
            }
            if (strlen($habilidad) > 100) {
                throw new Exception("La habilidad '$habilidad' excede el límite de 100 caracteres.");
            }
            $stmt->bind_param("is", $perfilId, $habilidad);
            if (!$stmt->execute()) {
                throw new Exception("Error al guardar habilidad '$habilidad': " . $stmt->error);
            }
        }
        $stmt->close();
        error_log("Habilidades agregadas: " . implode(',', $habilidadesParaAgregar));
    }

    if (!empty($nuevasHabilidades) || !empty($habilidadesParaEliminar)) {
        $_SESSION['mensaje'] = "Habilidades actualizadas exitosamente.";
    }
}

// Agregar después de la función procesarHabilidades
function procesarHabilidadesTecnicas($conexion, $perfilId)
{
    if (!isset($_POST['habilidades_tecnicas'])) {
        return;
    }

    error_log("Datos recibidos para habilidades técnicas: " . json_encode($_POST['habilidades_tecnicas']));
    $nuevasHabilidadesTecnicas = !empty($_POST['habilidades_tecnicas']) ? array_unique(array_filter(array_map('trim', explode(',', $_POST['habilidades_tecnicas'])))) : [];

    // Sanitizar habilidades técnicas
    $nuevasHabilidadesTecnicas = array_map(function($habilidad) {
        return htmlspecialchars($habilidad, ENT_QUOTES, 'UTF-8');
    }, $nuevasHabilidadesTecnicas);

    $sql = "SELECT id, habilidad FROM habilidades_tecnicas WHERE perfil_id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $perfilId);
    $stmt->execute();
    $result = $stmt->get_result();
    $habilidadesTecnicasExistentes = [];
    while ($row = $result->fetch_assoc()) {
        $habilidadesTecnicasExistentes[$row['habilidad']] = $row['id'];
    }
    $stmt->close();

    $habilidadesTecnicasParaAgregar = array_diff($nuevasHabilidadesTecnicas, array_keys($habilidadesTecnicasExistentes));
    $habilidadesTecnicasParaEliminar = array_diff(array_keys($habilidadesTecnicasExistentes), $nuevasHabilidadesTecnicas);

    if (!empty($habilidadesTecnicasParaEliminar)) {
        $placeholders = implode(',', array_fill(0, count($habilidadesTecnicasParaEliminar), '?'));
        $sql = "DELETE FROM habilidades_tecnicas WHERE perfil_id = ? AND habilidad IN ($placeholders)";
        $stmt = $conexion->prepare($sql);
        $params = array_merge([$perfilId], array_values($habilidadesTecnicasParaEliminar));
        $types = 'i' . str_repeat('s', count($habilidadesTecnicasParaEliminar));
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            throw new Exception("Error al eliminar habilidades técnicas: " . $stmt->error);
        }
        $stmt->close();
        error_log("Habilidades técnicas eliminadas: " . implode(',', $habilidadesTecnicasParaEliminar));
    }

    if (!empty($habilidadesTecnicasParaAgregar)) {
        $sql = "INSERT INTO habilidades_tecnicas (perfil_id, habilidad) VALUES (?, ?)";
        $stmt = $conexion->prepare($sql);
        foreach ($habilidadesTecnicasParaAgregar as $habilidad) {
            if (empty($habilidad)) {
                continue;
            }
            if (strlen($habilidad) > 100) {
                throw new Exception("La habilidad técnica '$habilidad' excede el límite de 100 caracteres.");
            }
            $stmt->bind_param("is", $perfilId, $habilidad);
            if (!$stmt->execute()) {
                throw new Exception("Error al guardar habilidad técnica '$habilidad': " . $stmt->error);
            }
        }
        $stmt->close();
        error_log("Habilidades técnicas agregadas: " . implode(',', $habilidadesTecnicasParaAgregar));
    }

    if (!empty($nuevasHabilidadesTecnicas) || !empty($habilidadesTecnicasParaEliminar)) {
        $_SESSION['mensaje'] = "Habilidades técnicas actualizadas exitosamente.";
    }
}

// Función para procesar reconocimientos
function procesarReconocimientos($conexion, $perfilId)
{
    if (!isset($_POST['reconocimientos']) || !is_array($_POST['reconocimientos'])) {
        return;
    }

    error_log("Datos recibidos para reconocimientos: " . json_encode($_POST['reconocimientos']));
    $entradasSaltadas = 0;
    $entradasGuardadas = 0;

    if (empty($perfilId)) {
        throw new Exception("Error: perfilId no está definido. No se puede insertar reconocimientos.");
    }

    $sql_ids = "SELECT id FROM reconocimientos WHERE perfil_id = ?";
    $stmt_ids = $conexion->prepare($sql_ids);
    $stmt_ids->bind_param("i", $perfilId);
    $stmt_ids->execute();
    $result_ids = $stmt_ids->get_result();
    $existing_ids = [];
    while ($row = $result_ids->fetch_assoc()) {
        $existing_ids[] = $row['id'];
    }
    $stmt_ids->close();

    $submitted_ids = [];
    foreach ($_POST['reconocimientos'] as $index => $rec) {
        $id = filter_var($rec['id'] ?? 0, FILTER_VALIDATE_INT);
        $titulo = trim($rec['titulo'] ?? '');
        $fecha_otorgamiento_raw = trim($rec['fecha_otorgamiento'] ?? '');
        $fecha_otorgamiento = convertirFecha($fecha_otorgamiento_raw);
        $descripcion = empty(trim($rec['descripcion'] ?? '')) ? null : trim($rec['descripcion']);

        // Sanitizar entradas
        $titulo = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $descripcion = $descripcion ? htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8') : null;

        $errores = [];
        if (empty($titulo)) {
            $errores[] = "El título es obligatorio";
        }
        if (empty($fecha_otorgamiento_raw)) {
            $errores[] = "La fecha de otorgamiento es obligatoria";
        } elseif ($fecha_otorgamiento === false) {
            $errores[] = "Formato de fecha de otorgamiento inválido o fecha futura (recibido: '$fecha_otorgamiento_raw'). Usa dd/mm/yyyy";
        }

        if (!empty($errores)) {
            error_log("Reconocimiento saltado (índice $index): " . implode(", ", $errores));
            $entradasSaltadas++;
            $_SESSION['errores_reconocimientos'][$index] = $errores;
            continue;
        }

        if ($id > 0) {
            $sql = "UPDATE reconocimientos SET 
                    titulo = ?, 
                    fecha_otorgamiento = ?, 
                    descripcion = ?
                    WHERE id = ? AND perfil_id = ?";
            $stmt = $conexion->prepare($sql);
            if (!$stmt) {
                throw new Exception("Error al preparar la consulta de actualización: " . $conexion->error);
            }

            $stmt->bind_param("sssii", $titulo, $fecha_otorgamiento, $descripcion, $id, $perfilId);

            if ($stmt->execute()) {
                $submitted_ids[] = $id;
                $entradasGuardadas++;
                error_log("Reconocimiento actualizado (índice $index): ID $id");
            } else {
                throw new Exception("Error al actualizar reconocimiento (índice $index): " . $stmt->error);
            }
            $stmt->close();
        } else {
            $sql = "INSERT INTO reconocimientos (
                perfil_id, titulo, fecha_otorgamiento, descripcion
            ) VALUES (?, ?, ?, ?)";
            $stmt = $conexion->prepare($sql);
            if (!$stmt) {
                throw new Exception("Error al preparar la consulta de inserción: " . $conexion->error);
            }

            $stmt->bind_param("isss", $perfilId, $titulo, $fecha_otorgamiento, $descripcion);

            if ($stmt->execute()) {
                $submitted_ids[] = $conexion->insert_id;
                $entradasGuardadas++;
                error_log("Reconocimiento insertado (índice $index): ID " . $conexion->insert_id);
            } else {
                throw new Exception("Error al insertar reconocimiento (índice $index): " . $stmt->error);
            }
            $stmt->close();
        }
    }

    $ids_to_delete = array_diff($existing_ids, $submitted_ids);
    if (!empty($ids_to_delete)) {
        $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));
        $sql_delete = "DELETE FROM reconocimientos WHERE id IN ($placeholders) AND perfil_id = ?";
        $stmt_delete = $conexion->prepare($sql_delete);
        $params = array_merge($ids_to_delete, [$perfilId]);
        $types = str_repeat('i', count($ids_to_delete)) . 'i';
        $stmt_delete->bind_param($types, ...$params);
        if (!$stmt_delete->execute()) {
            throw new Exception("Error al eliminar reconocimientos obsoletos: " . $stmt_delete->error);
        }
        $stmt_delete->close();
        error_log("Reconocimientos obsoletos eliminados: " . implode(',', $ids_to_delete));
    }

    if ($entradasSaltadas > 0) {
        $_SESSION['error'] = "$entradasSaltadas entrada(s) de reconocimiento fueron saltadas por datos incompletos. Revisa los errores específicos.";
    }
    if ($entradasGuardadas > 0) {
        $_SESSION['mensaje'] = "$entradasGuardadas entrada(s) de reconocimiento guardadas exitosamente.";
    }
    if ($entradasSaltadas == 0 && $entradasGuardadas == 0) {
        $_SESSION['error'] = "No se guardaron entradas de reconocimiento. Verifica los datos enviados.";
    }
}

// Iniciar transacción
$conexion->begin_transaction();

//BLOQUE TRY
try {
    $usuario_id = $_SESSION['usuario_id'];
    $perfil = obtenerOCrearPerfil($conexion, $usuario_id);
    $perfilId = $perfil['id'];
    $fotoActual = $perfil['foto'];
    $cvActual = $perfil['cv'];

    // Procesar eliminación de foto (AJAX)
    if (isset($_POST['eliminar_foto'])) {
        if ($perfilId && !empty($fotoActual)) {
            eliminarArchivoAntiguo($fotoActual, $uploadDir);
            $sql = "UPDATE perfil_infob SET foto = NULL WHERE usuario_id = ?";
            $stmt = $conexion->prepare($sql);
            $stmt->bind_param("i", $usuario_id);
            if (!$stmt->execute()) {
                throw new Exception("Error al actualizar la base de datos al eliminar la foto: " . $stmt->error);
            }
            $stmt->close();
            unset($_SESSION['foto_perfil']);
            error_log("Foto eliminada para usuario_id: $usuario_id");
        }
        $conexion->commit();
        $conexion->close();
        responderJSON(true, $fotoActual ? "Foto eliminada exitosamente." : "No había foto para eliminar.");
    }

    // Procesar eliminación de educación (AJAX)
    if (isset($_POST['eliminar_educacion'])) {
        $educacion_id = filter_var($_POST['eliminar_educacion'], FILTER_VALIDATE_INT);
        if (!$educacion_id) {
            throw new Exception("ID de educación inválido.");
        }

        $sql = "DELETE FROM educacion WHERE id = ? AND perfil_id = ?";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("ii", $educacion_id, $perfilId);
        if (!$stmt->execute()) {
            throw new Exception("Error al eliminar educación: " . $stmt->error);
        }
        $stmt->close();
        error_log("Educación eliminada, ID: $educacion_id");
        $conexion->commit();
        $conexion->close();
        responderJSON(true, "Educación eliminada exitosamente.");
    }

    // Procesar eliminación de habilidad (AJAX)
    if (isset($_POST['eliminar_habilidad'])) {
        $habilidad_id = filter_var($_POST['eliminar_habilidad'], FILTER_VALIDATE_INT);
        if (!$habilidad_id) {
            throw new Exception("ID de habilidad inválido.");
        }

        $sql = "DELETE FROM habilidades WHERE id = ? AND perfil_id = ?";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("ii", $habilidad_id, $perfilId);
        if (!$stmt->execute()) {
            throw new Exception("Error al eliminar habilidad: " . $stmt->error);
        }
        $stmt->close();
        error_log("Habilidad eliminada, ID: $habilidad_id");
        $conexion->commit();
        $conexion->close();
        responderJSON(true, "Habilidad eliminada exitosamente.");
    }

    // Procesar eliminación de reconocimiento (AJAX)
    if (isset($_POST['eliminar_reconocimiento'])) {
        $reconocimiento_id = filter_var($_POST['eliminar_reconocimiento'], FILTER_VALIDATE_INT);
        if (!$reconocimiento_id) {
            throw new Exception("ID de reconocimiento inválido.");
        }

        $sql = "DELETE FROM reconocimientos WHERE id = ? AND perfil_id = ?";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("ii", $reconocimiento_id, $perfilId);
        if (!$stmt->execute()) {
            throw new Exception("Error al eliminar reconocimiento: " . $stmt->error);
        }
        $stmt->close();
        error_log("Reconocimiento eliminado, ID: $reconocimiento_id");
        $conexion->commit();
        $conexion->close();
        responderJSON(true, "Reconocimiento eliminado exitosamente.");
    }

    // Procesar archivos
    $fotoNombre = null;
    $cvNombre = null;

    if (!empty($_FILES['foto']['name'])) {
        $fotoNombre = procesarArchivo($_FILES['foto'], $uploadDir, $usuario_id, 'foto', ['jpg', 'jpeg', 'png', 'gif'], 1000000);
        eliminarArchivoAntiguo($fotoActual, $uploadDir);
        $_SESSION['foto_perfil'] = $uploadDir . $fotoNombre;
    }

    if (!empty($_FILES['cv']['name'])) {
        $cvNombre = procesarArchivo($_FILES['cv'], $uploadDir, $usuario_id, 'cv', ['pdf', 'doc', 'docx'], 5000000);
        eliminarArchivoAntiguo($cvActual, $uploadDir);
    }

    // Variable para rastrear si se procesó alguna sección
    $seccionProcesada = false;

    // Procesar información básica
    if (isset($_POST['guardar_info_basica'])) {
        procesarInformacionBasica($conexion, $perfilId, $usuario_id, $uploadDir, $fotoNombre, $cvNombre);
        $seccionProcesada = true;
    }

    // Procesar educación
    if (isset($_POST['guardar_educacion'])) {
        procesarEducacion($conexion, $perfilId);
        $seccionProcesada = true;
    }

    // Procesar habilidades
    if (isset($_POST['guardar_habilidades'])) {
        procesarHabilidades($conexion, $perfilId);
        procesarHabilidadesTecnicas($conexion, $perfilId); // Agrega esta línea
        $seccionProcesada = true;
    }

    

    // Procesar reconocimientos
    if (isset($_POST['guardar_reconocimientos'])) {
        procesarReconocimientos($conexion, $perfilId);
        $seccionProcesada = true;
    }

    // Confirmar transacción
    $conexion->commit();
    if (!$seccionProcesada) {
        $_SESSION['error'] = "No se enviaron datos para procesar.";
    } elseif (!isset($_SESSION['mensaje']) && !isset($_SESSION['error'])) {
        $_SESSION['mensaje'] = "Perfil actualizado exitosamente.";
    }
    $conexion->close();
    header("Location: perfil.php?exito=1");
    exit;

} catch (Exception $e) {
    $conexion->rollback();
    error_log("Error en procesar_perfil.php: " . $e->getMessage());
    if (isset($_POST['eliminar_foto']) || isset($_POST['eliminar_habilidad']) || isset($_POST['eliminar_reconocimiento']) || isset($_POST['eliminar_educacion'])) {
        $conexion->close();
        responderJSON(false, $e->getMessage());
    } else {
        $_SESSION['error'] = $e->getMessage();
        $conexion->close();
        header("Location: perfil.php");
    }
    exit;
}
?>