<?php
// Iniciar la sesión
session_start();

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

require_once 'functions.php';
require_once 'enviar_correo.php';

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

$manager_id = (int)$_SESSION['manager_id'];

// Verificar si se proporcionó un ID válido
if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
    header("Location: manager-listado-empresas.php?error=id_invalido");
    exit;
}

$vacante_id = (int)$_POST['id'];

// Verificar si se proporcionó el empresa_id
if (!isset($_POST['empresa_id']) || !is_numeric($_POST['empresa_id'])) {
    header("Location: manager-listado-empresas.php?error=empresa_id_invalido");
    exit;
}

$empresa_id = (int)$_POST['empresa_id'];

// Verificar que la vacante existe y obtener datos originales
$query = "SELECT v.*, e.usuario_id, e.email, e.nombre_empresa 
          FROM vacantes v 
          INNER JOIN empresas e ON v.empresa_id = e.id 
          WHERE v.id = ? AND v.empresa_id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("ii", $vacante_id, $empresa_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    header("Location: manager-listado-empresas.php?error=vacante_no_encontrada");
    exit;
}
$vacante_original = $result->fetch_assoc();
$usuario_id = $vacante_original['usuario_id'];
$fecha_publicacion = $vacante_original['fecha_publicacion'];
$email_empresa = $vacante_original['email'];
$nombre_empresa = $vacante_original['nombre_empresa'];
$stmt->close();

// Verificar que la acción sea "editar"
$action = $_POST['action'] ?? '';
if ($action !== 'editar') {
    header("Location: manager-listado-empresas.php?error=accion_no_valida");
    exit;
}

// Obtener los datos del formulario
$titulo = trim($_POST['titulo'] ?? '');
$categoria = trim($_POST['categoria'] ?? '');
$tipo = trim($_POST['tipo'] ?? '');
$carrera = trim($_POST['carrera'] ?? '');
$estado = trim($_POST['estado'] ?? '');
$ciudad = trim($_POST['ciudad'] ?? '');
$modalidad = trim($_POST['modalidad'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');
$cantidad = trim($_POST['cantidad'] ?? '');
$dias_cierre = (int)($_POST['dias_cierre'] ?? 0);
$fecha_expiracion = trim($_POST['fecha_expiracion'] ?? '');

// NUEVO: Obtener si es remunerada (para prácticas)
$es_remunerada = trim($_POST['es_remunerada'] ?? '');

// NUEVO: Determinar si es una vacante no remunerada
$es_no_remunerada = false;
if ($tipo === 'Servicio Social') {
    $es_no_remunerada = true;
} elseif ($tipo === 'Prácticas' && $es_remunerada === 'no') {
    $es_no_remunerada = true;
}

// Configurar campos de remuneración según si es remunerada o no
if ($es_no_remunerada) {
    // Para vacantes no remuneradas: establecer valores en 0/null y valores por defecto
    $tipo_pago = 'fijo';
    $moneda = 'MXN';
    $salario_minimo = null;
    $salario_maximo = null;
    $salario_fijo = 0;
    $tipo_tarifa = 'mes';
} else {
    // Para vacantes remuneradas: obtener valores del formulario
    $tipo_pago = trim($_POST['tipo_pago'] ?? '');
    $moneda = trim($_POST['moneda'] ?? '');
    
    // CORRECCIÓN CRÍTICA: Limpiar campos según el tipo de pago seleccionado
    if ($tipo_pago === 'rango') {
        // Si es rango, usar mínimo y máximo, y LIMPIAR el salario fijo
        $salario_minimo = isset($_POST['salario_minimo']) && $_POST['salario_minimo'] !== '' ? (float)$_POST['salario_minimo'] : null;
        $salario_maximo = isset($_POST['salario_maximo']) && $_POST['salario_maximo'] !== '' ? (float)$_POST['salario_maximo'] : null;
        $salario_fijo = null; // IMPORTANTE: Limpiar el salario fijo
    } else {
        // Si es fijo, usar salario fijo, y LIMPIAR mínimo y máximo
        $salario_minimo = null; // IMPORTANTE: Limpiar salario mínimo
        $salario_maximo = null; // IMPORTANTE: Limpiar salario máximo
        $salario_fijo = isset($_POST['salario_fijo']) && $_POST['salario_fijo'] !== '' ? (float)$_POST['salario_fijo'] : null;
    }
    
    $tipo_tarifa = trim($_POST['tipo_tarifa'] ?? '');
}

// Calcular fecha_expiracion si no se proporcionó
if (empty($fecha_expiracion) && $dias_cierre > 0 && $fecha_publicacion) {
    $fecha_publicacion_date = new DateTime($fecha_publicacion);
    $fecha_publicacion_date->modify("+$dias_cierre days");
    $fecha_expiracion = $fecha_publicacion_date->format('Y-m-d');
}

// Validar datos básicos (siempre requeridos)
if (empty($titulo) || empty($categoria) || empty($tipo) || empty($estado) || empty($ciudad) || empty($modalidad) || empty($carrera) || $dias_cierre <= 0 || empty($fecha_expiracion)) {
    header("Location: manager-editar-vacante.php?id=$vacante_id&error=campos_obligatorios");
    exit;
}

// Validar campos de remuneración SOLO si la vacante es remunerada
if (!$es_no_remunerada) {
    // Validar que los campos de remuneración estén presentes
    if (empty($moneda) || empty($tipo_tarifa)) {
        header("Location: manager-editar-vacante.php?id=$vacante_id&error=campos_obligatorios");
        exit;
    }

    // Si el tipo de pago es "rango", asegurarse de que salario_minimo y salario_maximo estén presentes
    if ($tipo_pago === 'rango' && ($salario_minimo === null || $salario_maximo === null)) {
        header("Location: manager-editar-vacante.php?id=$vacante_id&error=salario_rango_requerido");
        exit;
    }

    // Si el tipo de pago es "fijo", asegurarse de que salario_fijo esté presente
    if ($tipo_pago === 'fijo' && $salario_fijo === null) {
        header("Location: manager-editar-vacante.php?id=$vacante_id&error=salario_fijo_requerido");
        exit;
    }
}

// Actualizar la vacante en la base de datos
$query = "UPDATE vacantes SET 
    titulo = ?, 
    categoria = ?, 
    tipo = ?, 
    carrera = ?, 
    estado_ubicacion = ?,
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
    error_log("Error al preparar la consulta (actualizar vacante): " . $conexion->error);
    header("Location: manager-editar-vacante.php?id=$vacante_id&error=error_actualizar_vacante");
    exit;
}

$stmt->bind_param(
    "ssssssssssssdddsii",
    $titulo,
    $categoria,
    $tipo,
    $carrera,
    $estado,
    $ciudad,
    $modalidad,
    $descripcion,
    $cantidad,
    $fecha_expiracion,
    $tipo_pago,
    $moneda,
    $salario_minimo,
    $salario_maximo,
    $salario_fijo,
    $tipo_tarifa,
    $vacante_id,
    $empresa_id
);

if ($stmt->execute()) {
    error_log("Vacante $vacante_id actualizada con éxito por manager.");

    // Crear notificación para el usuario de la empresa
    crearNotificacion(
        $usuario_id,
        'vacante_editada',
        'Vacante actualizada por Manager',
        "El manager ha actualizado la vacante \"$titulo\".",
        "mis-vacantes.php"
    );
    
    // Enviar correo de confirmación a la empresa
    $asunto = "Vacante actualizada: $titulo";
    $cuerpo = "
        <h2>Hola, $nombre_empresa</h2>
        <p>Te informamos que la vacante <strong>$titulo</strong> ha sido actualizada por el equipo de administración.</p>
        <p>Detalles actualizados de la vacante:</p>
        <ul>
            <li><strong>Categoría:</strong> $categoria</li>
            <li><strong>Tipo:</strong> $tipo</li>
            <li><strong>Estado:</strong> $estado</li>
            <li><strong>Ciudad:</strong> $ciudad</li>
            <li><strong>Modalidad:</strong> $modalidad</li>
            <li><strong>Cierre:</strong> $dias_cierre días</li>
            <li><strong>Fecha de expiración:</strong> $fecha_expiracion</li>
        </ul>
        <p>Puedes revisar y gestionar tus vacantes desde tu panel de control.</p>
        <p>¡Gracias por utilizar YoPracticando!</p>
    ";
    
    enviarCorreo($email_empresa, $asunto, $cuerpo);
    
    $_SESSION['success_message'] = "Vacante actualizada correctamente.";
    header("Location: manager-listado-empresas.php");
    exit;
} else {
    error_log("Error al actualizar la vacante $vacante_id: " . $stmt->error);
    $_SESSION['error_message'] = "Error al actualizar la vacante.";
    header("Location: manager-editar-vacante.php?id=" . $vacante_id);
    exit;
}

$conexion->close();
?>