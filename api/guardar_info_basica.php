<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

$conn = conectarDB();
if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error de conexión a la base de datos']);
    exit;
}

// Capturar los datos enviados por FormData
$nombre = $_POST['nombre'] ?? '';
$apellido = $_POST['apellido'] ?? '';
$email = $_POST['email'] ?? '';
$codigo_pais = $_POST['codigo_pais'] ?? '+52';
$telefono = $_POST['telefono'] ?? '';
$idiomas = $_POST['idiomas'] ?? '';
$descripcion = $_POST['descripcion'] ?? '';

$fotoNombre = null;
if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
    $ext = pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
    $fotoNombre = uniqid('foto_') . '.' . $ext;
    move_uploaded_file($_FILES['foto']['tmp_name'], __DIR__ . "/uploads/$fotoNombre");
}

$cvNombre = null;
if (isset($_FILES['cv']) && $_FILES['cv']['error'] === UPLOAD_ERR_OK) {
    $ext = pathinfo($_FILES['cv']['name'], PATHINFO_EXTENSION);
    $cvNombre = uniqid('cv_') . '.' . $ext;
    move_uploaded_file($_FILES['cv']['tmp_name'], __DIR__ . "/uploads/$cvNombre");
}

// Guardar en la base de datos
$sql = "INSERT INTO perfil_infob (nombre, apellido, email, codigo_pais, telefono, idiomas, descripcion, foto, cv, fecha_creacion)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

$stmt = $conn->prepare($sql);
$stmt->bind_param("sssssssss", $nombre, $apellido, $email, $codigo_pais, $telefono, $idiomas, $descripcion, $fotoNombre, $cvNombre);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Error al guardar en la base de datos']);
}

$stmt->close();
$conn->close();
?>
