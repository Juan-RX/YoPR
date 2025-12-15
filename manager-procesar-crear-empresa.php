<?php
// Habilitar reporte de errores
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Incluir funciones
require_once 'functions.php';

// Iniciar sesión si no está iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

// Verificar que sea método POST
if ($_SERVER["REQUEST_METHOD"] != "POST") {
    $_SESSION['error'] = "Método no permitido";
    header("Location: manager-crear-empresa-nueva.php");
    exit;
}

// Obtener conexión a la base de datos
$conexion = conectarDB();

try {
    // Iniciar transacción
    $conexion->begin_transaction();

    // ========== 1. VALIDAR Y OBTENER DATOS DEL FORMULARIO ==========
    
    // Datos de acceso
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $country_code = trim($_POST['country_code'] ?? '+52');
    $phone = trim($_POST['phone'] ?? '');
    $telefono = $country_code . ' ' . $phone;
    
    // Datos de la empresa
    $nombre_empresa = trim($_POST['nombre_empresa'] ?? '');
    $categorias = trim($_POST['categorias'] ?? '');
    $descripcion = $_POST['descripcion'] ?? '';
    $pagina_web = trim($_POST['pagina_web'] ?? '') ?: null;
    $anio_fundacion = !empty($_POST['anio_fundacion']) ? (int)$_POST['anio_fundacion'] : null;
    $tamanio_empresa = trim($_POST['tamanio_empresa'] ?? '');
    $direccion = trim($_POST['direccion'] ?? '') ?: null;
    $ubicacion = trim($_POST['ubicacion'] ?? '') ?: null;
    
    // Redes sociales
    $x = trim($_POST['x'] ?? '') ?: null;
    $tiktok = trim($_POST['tiktok'] ?? '') ?: null;
    $facebook = trim($_POST['facebook'] ?? '') ?: null;
    $instagram = trim($_POST['instagram'] ?? '') ?: null;

    // ========== 2. VALIDACIONES ==========
    
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception("Por favor, ingrese un correo electrónico válido");
    }
    
    if (empty($password) || strlen($password) < 8) {
        throw new Exception("La contraseña debe tener al menos 8 caracteres");
    }
    
    if (empty($nombre_empresa)) {
        throw new Exception("El nombre de la empresa es obligatorio");
    }
    
    if (empty($categorias)) {
        throw new Exception("La categoría es obligatoria");
    }
    
    if (empty($descripcion) || $descripcion === '<p><br></p>') {
        throw new Exception("La descripción de la empresa es obligatoria");
    }
    
    if (empty($tamanio_empresa)) {
        throw new Exception("El tamaño de la empresa es obligatorio");
    }

    // Validar que el email no esté registrado
    $query_check = "SELECT id FROM registro_usuarios WHERE email = ?";
    $stmt_check = $conexion->prepare($query_check);
    $stmt_check->bind_param("s", $email);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if ($result_check->num_rows > 0) {
        throw new Exception("El correo electrónico ya está registrado");
    }
    $stmt_check->close();

    // ========== 3. CREAR USUARIO EN REGISTRO_USUARIOS ==========
    
    // Hash de la contraseña
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    $query_usuario = "INSERT INTO registro_usuarios (
        email, 
        password, 
        telefono, 
        tipo_usuario, 
        nombre, 
        nombre_empresa, 
        fecha_registro, 
        fecha_verificacion, 
        verificado
    ) VALUES (?, ?, ?, 'empresa', ?, ?, NOW(), NOW(), 1)";
    
    $stmt_usuario = $conexion->prepare($query_usuario);
    if (!$stmt_usuario) {
        throw new Exception("Error al preparar consulta de usuario: " . $conexion->error);
    }
    
    $stmt_usuario->bind_param(
        "sssss",
        $email,
        $password_hash,
        $telefono,
        $nombre_empresa,
        $nombre_empresa
    );
    
    if (!$stmt_usuario->execute()) {
        throw new Exception("Error al crear usuario: " . $stmt_usuario->error);
    }
    
    $usuario_id = $conexion->insert_id;
    $stmt_usuario->close();

    // ========== 4. CREAR EMPRESA EN TABLA EMPRESAS ==========
    
    $query_empresa = "INSERT INTO empresas (
        usuario_id,
        nombre_empresa,
        categorias,
        descripcion,
        pagina_web,
        telefono,
        email,
        anio_fundacion,
        tamanio_empresa,
        direccion,
        ubicacion,
        x,
        tiktok,
        facebook,
        instagram,
        activo,
        plan
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'gratis')";
    
    $stmt_empresa = $conexion->prepare($query_empresa);
    if (!$stmt_empresa) {
        throw new Exception("Error al preparar consulta de empresa: " . $conexion->error);
    }
    
    $stmt_empresa->bind_param(
        "issssssississss",
        $usuario_id,
        $nombre_empresa,
        $categorias,
        $descripcion,
        $pagina_web,
        $telefono,
        $email,
        $anio_fundacion,
        $tamanio_empresa,
        $direccion,
        $ubicacion,
        $x,
        $tiktok,
        $facebook,
        $instagram
    );
    
    if (!$stmt_empresa->execute()) {
        throw new Exception("Error al crear empresa: " . $stmt_empresa->error);
    }
    
    $empresa_id = $conexion->insert_id;
    $stmt_empresa->close();

    // ========== 5. CONFIRMAR TRANSACCIÓN ==========
    
    $conexion->commit();
    
    // Registrar en log
    error_log("Manager {$_SESSION['manager_id']} creó nueva empresa: $nombre_empresa (ID: $empresa_id, Usuario ID: $usuario_id)");
    
    // Mensaje de éxito
    $_SESSION['mensaje'] = "Empresa '$nombre_empresa' creada exitosamente. Credenciales: $email";
    header("Location: manager-listado-empresas.php");
    exit;

} catch (Exception $e) {
    // Revertir transacción en caso de error
    $conexion->rollback();
    
    error_log("Error al crear empresa: " . $e->getMessage());
    
    $_SESSION['error'] = $e->getMessage();
    header("Location: manager-crear-empresa-nueva.php");
    exit;
}

$conexion->close();
?>