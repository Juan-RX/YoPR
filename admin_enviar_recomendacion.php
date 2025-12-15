<?php
session_start();
header('Content-Type: application/json');

require_once 'functions.php';

// Verificar si es admin
if (!isset($_SESSION['tipo_usuario']) || $_SESSION['tipo_usuario'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

// Validar datos recibidos
if (!isset($_POST['perfil_id']) || !isset($_POST['vacante_id']) || !isset($_POST['empresa_id'])) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit;
}

$perfil_id = (int)$_POST['perfil_id'];
$vacante_id = (int)$_POST['vacante_id'];
$empresa_id = (int)$_POST['empresa_id'];

$conexion = conectarDB();
if (!$conexion) {
    echo json_encode(['success' => false, 'message' => 'Error de conexión']);
    exit;
}

// Verificar que el perfil existe
$query = "SELECT id FROM perfil_infob WHERE id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $perfil_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'Perfil no encontrado']);
    exit;
}
$stmt->close();

// Verificar que la vacante existe y pertenece a la empresa
$query = "SELECT id FROM vacantes WHERE id = ? AND empresa_id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("ii", $vacante_id, $empresa_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'Vacante no encontrada o no pertenece a la empresa']);
    exit;
}
$stmt->close();

// Verificar si ya existe una postulación (normal o recomendada)
$query = "SELECT id, recomendado_yopracticando FROM postulaciones WHERE perfil_id = ? AND vacante_id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("ii", $perfil_id, $vacante_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $postulacion = $result->fetch_assoc();
    
    // Si ya existe pero no está marcado como recomendado, actualizarlo
    if ($postulacion['recomendado_yopracticando'] == 0) {
        $stmt->close();
        $query_update = "UPDATE postulaciones SET recomendado_yopracticando = 1 WHERE id = ?";
        $stmt_update = $conexion->prepare($query_update);
        $stmt_update->bind_param("i", $postulacion['id']);
        
        if ($stmt_update->execute()) {
            $stmt_update->close();
            $conexion->close();
            echo json_encode(['success' => true, 'message' => 'Postulación actualizada como recomendación']);
            exit;
        } else {
            $stmt_update->close();
            $conexion->close();
            echo json_encode(['success' => false, 'message' => 'Error al actualizar la postulación']);
            exit;
        }
    }
    
    $stmt->close();
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'Esta recomendación ya existe']);
    exit;
}
$stmt->close();

// Crear nueva postulación como recomendación de YoPracticando
$query = "INSERT INTO postulaciones (perfil_id, vacante_id, fecha_postulacion, estado, recomendado_yopracticando) 
          VALUES (?, ?, NOW(), 'pendiente', 1)";

$stmt = $conexion->prepare($query);
$stmt->bind_param("ii", $perfil_id, $vacante_id);

if ($stmt->execute()) {
    $stmt->close();
    $conexion->close();
    echo json_encode(['success' => true, 'message' => 'CV enviado exitosamente como recomendación']);
} else {
    $error = $stmt->error;
    $stmt->close();
    $conexion->close();
    echo json_encode(['success' => false, 'message' => 'Error al crear la recomendación: ' . $error]);
}
?>