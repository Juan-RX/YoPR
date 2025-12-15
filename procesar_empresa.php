<?php
// Enable all error reporting 
ini_set('display_errors', 1); 
ini_set('display_startup_errors', 1); 
error_reporting(E_ALL);

// Incluir función de conexión a la base de datos
require_once 'functions.php';

// Iniciar sesión si no está iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login_y_registro.php");
    exit;
}

// Obtener conexión a la base de datos primero
$conexion = conectarDB();

// Obtener ID de usuario de la sesión
$usuario_id = $_SESSION['usuario_id'];

// Verificar si ya existe información de la empresa para este usuario
$consulta = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt = $conexion->prepare($consulta);
if ($stmt === false) {
    die("Error al preparar la consulta: " . $conexion->error);
}
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$resultado = $stmt->get_result();

// Inicializar $empresa_id
$empresa_id = 0;
if ($resultado->num_rows > 0) {
    $fila = $resultado->fetch_assoc();
    $empresa_id = $fila['id'];
}

// Verificar si se debe eliminar el logo
if (isset($_POST['eliminar_logo']) && $_POST['eliminar_logo'] == 1 && $empresa_id > 0) {
    $query = "SELECT logo FROM empresas WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if ($stmt === false) {
        die("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $resultado = $stmt->get_result();
    
    if ($resultado->num_rows > 0) {
        $fila = $resultado->fetch_assoc();
        $ruta_archivo = $fila['logo'];
        
        if (!empty($ruta_archivo) && file_exists($ruta_archivo)) {
            unlink($ruta_archivo);
        }
    }
    
    $query = "UPDATE empresas SET logo = NULL WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if ($stmt === false) {
        die("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    
    $_SESSION['mensaje'] = "Logo eliminado correctamente";
    header("Location: mi-empresa.php");
    exit;
}

// Verificar si se debe eliminar la portada
if (isset($_POST['eliminar_portada']) && $_POST['eliminar_portada'] == 1 && $empresa_id > 0) {
    $query = "SELECT imagen_portada FROM empresas WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if ($stmt === false) {
        die("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $resultado = $stmt->get_result();
    
    if ($resultado->num_rows > 0) {
        $fila = $resultado->fetch_assoc();
        $ruta_archivo = $fila['imagen_portada'];
        
        if (!empty($ruta_archivo) && file_exists($ruta_archivo)) {
            unlink($ruta_archivo);
        }
    }
    
    $query = "UPDATE empresas SET imagen_portada = NULL WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if ($stmt === false) {
        die("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    
    $_SESSION['mensaje'] = "Imagen de portada eliminada correctamente";
    header("Location: mi-empresa.php");
    exit;
}

// Verificar si el formulario fue enviado
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Depuración: Mostrar datos recibidos
    error_log("Datos recibidos en procesar_empresa.php: " . print_r($_POST, true));

    // Sanitizar y recopilar datos del formulario
    $nombre_empresa = $conexion->real_escape_string(trim($_POST['nombre_empresa'] ?? ''));
    $categorias = !empty($_POST['categorias']) ? $conexion->real_escape_string($_POST['categorias']) : null;
    $descripcion = !empty($_POST['descripcion']) ? $conexion->real_escape_string($_POST['descripcion']) : null;
    $pagina_web = !empty($_POST['pagina_web']) ? $conexion->real_escape_string($_POST['pagina_web']) : null;
    $telefono = !empty($_POST['country_code']) && !empty($_POST['phone']) ? $conexion->real_escape_string(trim($_POST['country_code'] . ' ' . $_POST['phone'])) : null;
    $email = $conexion->real_escape_string($_POST['email'] ?? '');
    $anio_fundacion = $_POST['anio_fundacion'] ?? '';
    $tamanio_empresa = !empty($_POST['tamanio_empresa']) ? $conexion->real_escape_string($_POST['tamanio_empresa']) : null;
    $direccion = !empty($_POST['direccion']) ? $conexion->real_escape_string($_POST['direccion']) : null;
    $ubicacion = !empty($_POST['ubicacion']) ? $conexion->real_escape_string($_POST['ubicacion']) : null;
    
    // Redes sociales
    $x = !empty($_POST['x']) ? $conexion->real_escape_string($_POST['x']) : null;
    $tiktok = !empty($_POST['tiktok']) ? $conexion->real_escape_string($_POST['tiktok']) : null;
    $facebook = !empty($_POST['facebook']) ? $conexion->real_escape_string($_POST['facebook']) : null;
    $instagram = !empty($_POST['instagram']) ? $conexion->real_escape_string($_POST['instagram']) : null;

    // Validación básica
    if (empty($nombre_empresa)) {
        $_SESSION['error'] = "El nombre de la empresa es obligatorio";
        header("Location: mi-empresa.php");
        exit;
    }

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = "Por favor, ingrese un correo electrónico válido";
        header("Location: mi-empresa.php");
        exit;
    }

    // Validar y convertir anio_fundacion
    $anio_fundacion_int = null;
    if (!empty($anio_fundacion)) {
        if (is_numeric($anio_fundacion) && strlen($anio_fundacion) == 4 && $anio_fundacion >= 1950 && $anio_fundacion <= date('Y')) {
            $anio_fundacion_int = (int)$anio_fundacion;
        } else {
            $_SESSION['error'] = "El año de fundación debe ser un número válido entre 1950 y " . date('Y');
            header("Location: mi-empresa.php");
            exit;
        }
    }

    // Validar tamano_empresa
    $valores_permitidos = ['Micro', 'Pequeña', 'Mediana', 'Grande'];
    if (!empty($tamanio_empresa) && !in_array($tamanio_empresa, $valores_permitidos)) {
        $_SESSION['error'] = "El tamaño de la empresa no es válido.";
        header("Location: mi-empresa.php");
        exit;
    }

    // Preparar el valor de anio_fundacion para bind_param
    $anio_fundacion_param = $anio_fundacion_int;

    // Actualizar o insertar en la base de datos
    if ($resultado->num_rows > 0) {
        // Actualizar empresa existente
        $consulta = "UPDATE empresas SET 
                nombre_empresa = ?, 
                categorias = ?, 
                descripcion = ?, 
                pagina_web = ?, 
                telefono = ?, 
                email = ?, 
                anio_fundacion = ?, 
                tamanio_empresa = ?, 
                direccion = ?, 
                ubicacion = ?,
                x = ?,
                tiktok = ?,
                facebook = ?,
                instagram = ?
                WHERE id = ?";
        
        $stmt = $conexion->prepare($consulta);
        if ($stmt === false) {
            die("Error al preparar la consulta: " . $conexion->error);
        }
        $stmt->bind_param(
            "ssssssisssssssi",
            $nombre_empresa,
            $categorias,
            $descripcion,
            $pagina_web,
            $telefono,
            $email,
            $anio_fundacion_param,
            $tamanio_empresa,
            $direccion,
            $ubicacion,
            $x,
            $tiktok,
            $facebook,
            $instagram,
            $empresa_id
        );
    } else {
        // Insertar nueva empresa
        $consulta = "INSERT INTO empresas (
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
                instagram
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conexion->prepare($consulta);
        if ($stmt === false) {
            die("Error al preparar la consulta: " . $conexion->error);
        }
        $stmt->bind_param(
            "issssssisssssss",
            $usuario_id,
            $nombre_empresa,
            $categorias,
            $descripcion,
            $pagina_web,
            $telefono,
            $email,
            $anio_fundacion_param,
            $tamanio_empresa,
            $direccion,
            $ubicacion,
            $x,
            $tiktok,
            $facebook,
            $instagram
        );
    }

    // Ejecutar la consulta y verificar el resultado
    if ($stmt->execute()) {
        $empresa_id = $empresa_id ?: $conexion->insert_id;
        
        // Manejar carga de archivos (logo y portada)
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] == 0) {
            subirArchivo('logo', $empresa_id, $conexion);
        } elseif (isset($_POST['logo_existente']) && !empty($_POST['logo_existente'])) {
            $logo_existente = $conexion->real_escape_string($_POST['logo_existente']);
            $consulta = "UPDATE empresas SET logo = ? WHERE id = ?";
            $stmt = $conexion->prepare($consulta);
            if ($stmt === false) {
                die("Error al preparar la consulta: " . $conexion->error);
            }
            $stmt->bind_param("si", $logo_existente, $empresa_id);
            $stmt->execute();
        }
        
        if (isset($_FILES['portada']) && $_FILES['portada']['error'] == 0) {
            subirArchivo('portada', $empresa_id, $conexion);
        }
        
        // Actualizar la sesión con el nuevo número de teléfono
        $_SESSION['telefono'] = $telefono;
        
        $_SESSION['mensaje'] = "Información de la empresa guardada correctamente";
        header("Location: mi-empresa.php");
        exit;
    } else {
        $_SESSION['error'] = "Error al guardar la información: " . $conexion->error;
        header("Location: mi-empresa.php");
        exit;
    }
}

// Función para manejar la carga de archivos
function subirArchivo($tipo_archivo, $empresa_id, $conexion) {
    $tipos_permitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $max_filesize = 1024 * 1000; // 1MB
    
    if (!in_array($_FILES[$tipo_archivo]['type'], $tipos_permitidos)) {
        $_SESSION['error'] = "El tipo de archivo no es válido. Por favor, suba una imagen JPG, PNG, GIF o WEBP.";
        header("Location: mi-empresa.php");
        exit;
    }
    
    if ($_FILES[$tipo_archivo]['size'] > $max_filesize) {
        $_SESSION['error'] = "El archivo es demasiado grande. El tamaño máximo permitido es 1MB.";
        header("Location: mi-empresa.php");
        exit;
    }
    
    $nombre_archivo = $_FILES[$tipo_archivo]['name'];
    $archivo_tmp = $_FILES[$tipo_archivo]['tmp_name'];
    
    $extension_archivo = strtolower(pathinfo($nombre_archivo, PATHINFO_EXTENSION));
    $nuevo_nombre = $tipo_archivo . '_' . $empresa_id . '_' . uniqid() . '.' . $extension_archivo;
    
    $directorio_carga = 'logoyportada/';
    if (!file_exists($directorio_carga)) {
        mkdir($directorio_carga, 0755, true);
    }
    
    $ruta_carga = $directorio_carga . $nuevo_nombre;
    
    $nombre_campo = ($tipo_archivo == 'logo') ? 'logo' : 'imagen_portada';
    $query = "SELECT $nombre_campo FROM empresas WHERE id = ?";
    $stmt = $conexion->prepare($query);
    if ($stmt === false) {
        die("Error al preparar la consulta: " . $conexion->error);
    }
    $stmt->bind_param("i", $empresa_id);
    $stmt->execute();
    $resultado = $stmt->get_result();
    
    if ($resultado->num_rows > 0) {
        $fila = $resultado->fetch_assoc();
        $ruta_anterior = $fila[$nombre_campo];
        if (!empty($ruta_anterior) && file_exists($ruta_anterior)) {
            unlink($ruta_anterior);
        }
    }
    
    if (move_uploaded_file($archivo_tmp, $ruta_carga)) {
        $query = "UPDATE empresas SET $nombre_campo = ? WHERE id = ?";
        $stmt = $conexion->prepare($query);
        if ($stmt === false) {
            die("Error al preparar la consulta: " . $conexion->error);
        }
        $stmt->bind_param("si", $ruta_carga, $empresa_id);
        
        if ($stmt->execute()) {
            // Guarda la ruta del logo en la sesión si el archivo es un logo
            if ($tipo_archivo == 'logo') {
                $_SESSION['logo_path'] = $ruta_carga;
            }
            return true;
        } else {
            $_SESSION['error'] = "Error al guardar la ruta del archivo en la base de datos";
            unlink($ruta_carga);
            header("Location: mi-empresa.php");
            exit;
        }
    } else {
        $_SESSION['error'] = "Error al subir el archivo";
        header("Location: mi-empresa.php");
        exit;
    }
}

// Cerrar la conexión
$stmt->close();
$conexion->close();
?>