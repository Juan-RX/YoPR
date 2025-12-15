<?php
session_start();
require_once 'functions.php'; // session_start() ya está en functions.php

// Verificar si hay un mensaje de éxito
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // LimpiarF el mensaje después de mostrarlo
} else {
    $success_message = null;
}

// Verificar si el usuario está autenticado
if (!isset($_SESSION['usuario_id'])) {
    header("Location: index.php?error=no_autenticado");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
$usuario_id = $_SESSION['usuario_id'];

// Consultar los datos del perfil del usuario
$sql = "SELECT * FROM perfil_infob WHERE usuario_id = ?";
$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$result = $stmt->get_result();
$perfil = $result->num_rows > 0 ? $result->fetch_assoc() : null;
$perfil_id = $perfil ? $perfil['id'] : null;
$stmt->close();

// Si no hay datos en perfil_infob, insertar un nuevo registro con valores predeterminados
if (!$perfil) {
    $nombre = $_SESSION['nombre_usuario'] ?? '';
    $email = $_SESSION['email'] ?? '';
    $telefono = $_SESSION['telefono'] ?? '';
    $codigo_pais = $_SESSION['codigo_pais'] ?? '+52';

    // Si el teléfono incluye el código de país, sepáralo
    if (!empty($telefono) && strpos($telefono, '+') === 0) {
        $codigo_pais = substr($telefono, 0, 3);
        $telefono = substr($telefono, 3);
    }

    // Insertar un nuevo perfil
    $sql_insert = "INSERT INTO perfil_infob (usuario_id, nombre, email, codigo_pais, telefono) VALUES (?, ?, ?, ?, ?)";
    $stmt_insert = $conexion->prepare($sql_insert);
    $stmt_insert->bind_param("issss", $usuario_id, $nombre, $email, $codigo_pais, $telefono);
    $stmt_insert->execute();
    $perfil_id = $conexion->insert_id; // Obtener el ID del nuevo perfil
    $stmt_insert->close();

    // Volver a consultar el perfil recién insertado
    $sql = "SELECT * FROM perfil_infob WHERE usuario_id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $perfil = $result->fetch_assoc();
    $stmt->close();
}

// Actualizar $_SESSION['foto_perfil'] con el valor de la base de datos
if (!empty($perfil['foto'])) {
    $fotoPath = $perfil['foto'];
    if (strpos($fotoPath, 'cv_y_fotos/') !== 0) {
        $fotoPath = 'cv_y_fotos/' . $fotoPath;
    }
    $_SESSION['foto_perfil'] = $fotoPath;
} else {
    unset($_SESSION['foto_perfil']);
}

// Consultar las entradas de educación
$educaciones = [];
if ($perfil_id) {
    $sql_educacion = "SELECT * FROM educacion WHERE perfil_id = ? ORDER BY fecha_desde DESC";
    $stmt_educacion = $conexion->prepare($sql_educacion);
    $stmt_educacion->bind_param("i", $perfil_id);
    $stmt_educacion->execute();
    $result_educacion = $stmt_educacion->get_result();
    while ($row = $result_educacion->fetch_assoc()) {
        $educaciones[] = $row;
    }
    $stmt_educacion->close();
}

// Consultar las habilidades
$habilidades = [];
if ($perfil_id) {
    $sql_habilidades = "SELECT * FROM habilidades WHERE perfil_id = ?";
    $stmt_habilidades = $conexion->prepare($sql_habilidades);
    $stmt_habilidades->bind_param("i", $perfil_id);
    $stmt_habilidades->execute();
    $result_habilidades = $stmt_habilidades->get_result();
    while ($row = $result_habilidades->fetch_assoc()) {
        $habilidades[] = $row;
    }
    $stmt_habilidades->close();
}

// Consultar las habilidades técnicas
$habilidades_tecnicas = [];
if ($perfil_id) {
    $sql_habilidades_tecnicas = "SELECT * FROM habilidades_tecnicas WHERE perfil_id = ?";
    $stmt_habilidades_tecnicas = $conexion->prepare($sql_habilidades_tecnicas);
    $stmt_habilidades_tecnicas->bind_param("i", $perfil_id);
    $stmt_habilidades_tecnicas->execute();
    $result_habilidades_tecnicas = $stmt_habilidades_tecnicas->get_result();
    while ($row = $result_habilidades_tecnicas->fetch_assoc()) {
        $habilidades_tecnicas[] = $row;
    }
    $stmt_habilidades_tecnicas->close();
}

// Consultar los reconocimientos
$reconocimientos = [];
if ($perfil_id) {
    $sql_reconocimientos = "SELECT * FROM reconocimientos WHERE perfil_id = ? ORDER BY fecha_otorgamiento DESC";
    $stmt_reconocimientos = $conexion->prepare($sql_reconocimientos);
    $stmt_reconocimientos->bind_param("i", $perfil_id);
    $stmt_reconocimientos->execute();
    $result_reconocimientos = $stmt_reconocimientos->get_result();
    while ($row = $result_reconocimientos->fetch_assoc()) {
        $reconocimientos[] = $row;
    }
    $stmt_reconocimientos->close();
}

$conexion->close();
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png"/>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    
    
    <title>Configuración del perfil</title>
    
    <?php
    include './userbar.php';
    require_once './sidebar.php';
    ?>
    
    <style>
        /* Estilos base */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #22c55e;
            color: white;
            padding: 1rem;
            border-radius: 5px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            animation: slideIn 0.5s ease-in-out, fadeOut 0.5s ease-in-out 2.5s forwards;
            z-index: 1000;
        }
        @keyframes slideIn {
            0% { transform: translateX(100%); opacity: 0; }
            100% { transform: translateX(0); opacity: 1; }
        }
        @keyframes fadeOut {
            0% { opacity: 1; }
            100% { opacity: 0; display: none; }
        }

        body {
            background-color: #f0f5ff;
        }

        /* Contenedor principal */
        .contenedor-principal {
            position: absolute;
            left: 70px;
            right: 0;
            transition: left 0.3s ease-in-out;
            min-height: 100vh;
            padding: 20px;
            width: auto;
        }

        .sidebar:hover+.contenedor-principal {
            left: 250px;
        }

        /* Header */
        .header {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }

        .header h1 {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
        }

        /* Contenedor principal del formulario */
        .contenedor {
            max-width: 1000px;
            margin: 0 auto;
        }

        /* Tabs de navegación */
        .tabs {
            display: flex;
            gap: 2rem;
            margin-bottom: 2rem;
            padding: 10px 20px;
            background-color: #ffffff;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .tabs a {
            text-decoration: none;
            color: #4b5563;
            padding: 0.5rem 0;
            font-weight: 500;
            border-bottom: 2px solid transparent;
            transition: all 0.2s;
        }

        .tabs a.active {
            color: #2563eb;
            border-bottom-color: #2563eb;
        }

        .tabs a:hover {
            color: #2563eb;
        }

        /* Section card */
        .section-card {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 25px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .section-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        /* Section title */
        .section-title {
            color: #2563eb;
            font-size: 1.4rem;
            font-weight: 600;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e0e7ff;
            position: relative;
        }

        .section-title::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 60px;
            height: 2px;
            background-color: #2563eb;
        }

        .section-subtitle {
            color: #4b5563;
            font-size: 0.95rem;
            margin-bottom: 20px;
        }

        /* Form groups */
        .form-group {
            margin-bottom: 20px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-row .form-group {
            margin-bottom: 0;
        }

        .ancho-completo {
            grid-column: 1 / -1;
        }

        /* Labels e inputs */
        label {
            display: block;
            font-size: 0.9rem;
            font-weight: 500;
            color: #000000;
            margin-bottom: 8px;
            transition: color 0.2s;
        }

        .form-group:focus-within label {
            color: #2563eb;
        }

        .form-input,
        input[type="text"],
        input[type="email"],
        input[type="url"],
        input[type="tel"],
        input[type="number"],
        input[type="date"],
        select,
        textarea {
            width: 100%;
            padding: 12px 15px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.25s;
            background-color: #f8fafc;
            color: #000000;
        }

        .form-input:focus,
        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23000000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 16px;
            padding-right: 40px;
        }

        /* Teléfono container */
        .telefono-container {
            display: flex;
            gap: 10px;
        }

        .codigo-pais {
            width: 80px;
            flex-shrink: 0;
        }

        /* Editor Quill */
        .editor-container {
            height: 220px;
            margin-bottom: 15px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            overflow: hidden;
        }

        .ql-toolbar.ql-snow {
            border-top-left-radius: 10px;
            border-top-right-radius: 10px;
            border-color: #e0e7ff;
            background-color: #f8fafc;
        }

        .ql-container.ql-snow {
            border-bottom-left-radius: 10px;
            border-bottom-right-radius: 10px;
            border-color: #e0e7ff;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
            color: #000000;
        }

        /* Áreas de carga de archivos */
        .cv-upload-container {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 0.5rem;
        }

        .upload-area {
            border: 2px dashed #e0e7ff;
            border-radius: 10px;
            padding: 2rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.25s;
            background-color: #f8fafc;
        }

        .upload-area:hover {
            border-color: #2563eb;
            background: #ebf8ff;
        }

        .btn-upload {
            background-color: #2563eb;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.25s;
            box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
        }

        .btn-upload:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 6px 10px rgba(37, 99, 235, 0.4);
        }

        .file-name {
            color: #4B5563;
            font-size: 0.875rem;
            word-break: break-all;
        }

        .upload-info {
            font-size: 0.8rem;
            color: #718096;
            margin-top: 0.75rem;
        }

        /* Habilidades y tags */
        #habilidades-seleccionadas,
        #idiomas-seleccionados {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .habilidad-tag {
            display: inline-flex;
            align-items: center;
            background-color: #2563eb;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.875rem;
            box-shadow: 0 2px 4px rgba(37, 99, 235, 0.3);
        }

        .remove-tag {
            margin-left: 0.5rem;
            cursor: pointer;
            font-weight: bold;
        }

        /* Educación y reconocimientos */
        .educacion-item,
        .reconocimiento-item {
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            background-color: #f8fafc;
            transition: all 0.25s;
        }

        .educacion-item:hover,
        .reconocimiento-item:hover {
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }

        .educacion-header,
        .reconocimiento-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.25rem;
            font-weight: 500;
            color: #2563eb;
        }

        .remove-educacion,
        .remove-reconocimiento,
        .remove-habilidad {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6B7280;
            transition: color 0.2s;
        }

        .remove-educacion:hover,
        .remove-reconocimiento:hover,
        .remove-habilidad:hover {
            color: #dc2626;
        }

        /* Checkbox */
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .checkbox-group input[type="checkbox"] {
            width: auto;
            margin-right: 0.5rem;
        }

        .checkbox-group label {
            margin-bottom: 0;
        }

        /* Botones de agregar */
        .btn-agregar {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: none;
            border: none;
            color: #2563eb;
            cursor: pointer;
            padding: 0.5rem 0;
            margin-bottom: 1rem;
            font-weight: 500;
            transition: color 0.2s;
        }

        .btn-agregar:hover {
            color: #1d4ed8;
        }

        .plus-icon {
            font-size: 1.2rem;
        }

        /* Botón publicar */
        .btn-publicar {
            padding: 12px 24px;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.25s;
            box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
            display: block;
            margin-left: auto;
        }

        .btn-publicar:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 6px 10px rgba(37, 99, 235, 0.4);
        }

        /* Mensajes de error */
        .error-mensaje {
            color: #dc2626;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }

        /* Búsqueda */
        .search-input-container {
            position: relative;
        }

        .search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            max-height: 200px;
            overflow-y: auto;
            display: none;
            z-index: 1000;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .search-result-item {
            padding: 0.75rem;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .search-result-item:hover {
            background-color: #f3f4f6;
        }

        /* Placeholder color */
        ::placeholder {
            color: #000000;
            opacity: 0.5;
        }

        /* Alertas */
        .popup-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 2000;
        }

        .popup-content {
            background-color: white;
            border-radius: 15px;
            padding: 25px;
            width: 90%;
            max-width: 400px;
            display: flex;
            flex-direction: column;
            align-items: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            position: relative;
            color: #000000;
        }

        .popup-success {
            border-top: 5px solid #10b981;
        }

        .popup-error {
            border-top: 5px solid #ef4444;
        }

        .popup-icon {
            font-size: 3rem;
            margin-bottom: 15px;
        }

        .popup-success .popup-icon {
            color: #10b981;
        }

        .popup-error .popup-icon {
            color: #ef4444;
        }

        .popup-close {
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 20px;
            cursor: pointer;
            color: #000000;
            transition: color 0.2s;
        }

        .popup-close:hover {
            color: #000000;
        }

        /* Mobile styles */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 15px 10px;
                width: 100%;
            }

            .header {
                padding: 15px 20px;
                margin-bottom: 15px;
                text-align: center;
            }

            .header h1 {
                font-size: 1.4rem;
            }

            /* Tabs for mobile */
            .tabs {
                overflow-x: auto;
                white-space: nowrap;
                padding: 10px 15px;
                gap: 1rem;
                margin-bottom: 15px;
                -webkit-overflow-scrolling: touch;
            }

            .tabs a {
                padding: 0.5rem 0.5rem;
                font-size: 0.9rem;
            }

            /* Section cards for mobile */
            .section-card {
                padding: 15px;
                margin-bottom: 15px;
                border-radius: 10px;
            }

            .section-card:hover {
                transform: none;
            }

            .section-title {
                font-size: 1.2rem;
                margin-bottom: 15px;
                padding-bottom: 10px;
            }

            .section-subtitle {
                font-size: 0.85rem;
                margin-bottom: 15px;
            }

            /* Form layout for mobile */
            .form-row {
                grid-template-columns: 1fr;
                gap: 15px;
                margin-bottom: 15px;
            }

            .form-group {
                margin-bottom: 15px;
            }

            /* Input styles for mobile */
            label {
                font-size: 0.85rem;
            }

            .form-input,
            input[type="text"],
            input[type="email"],
            input[type="url"],
            input[type="tel"],
            input[type="number"],
            input[type="date"],
            select,
            textarea {
                padding: 10px 12px;
                font-size: 16px;
                /* Prevents iOS zoom on focus */
            }

            /* File upload for mobile */
            .cv-upload-container {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .btn-upload {
                width: 100%;
                justify-content: center;
                padding: 10px;
            }

            .file-name {
                width: 100%;
                margin-top: 5px;
            }

            /* Editor for mobile */
            .editor-container {
                height: 180px;
            }

            .ql-toolbar.ql-snow {
                overflow-x: auto;
                white-space: nowrap;
                padding: 8px 5px;
            }

            .ql-toolbar.ql-snow .ql-formats {
                margin-right: 5px;
            }

            /* Tags and chips for mobile */
            .habilidad-tag {
                padding: 6px 10px;
                font-size: 13px;
            }

            /* Education and recognition items for mobile */
            .educacion-item,
            .reconocimiento-item {
                padding: 15px;
                margin-bottom: 15px;
            }

            .educacion-header,
            .reconocimiento-header {
                margin-bottom: 15px;
            }

            /* Button styles for mobile */
            .btn-publicar {
                width: 100%;
                padding: 12px;
                margin-top: 10px;
            }

            /* Make checkboxes more touch-friendly */
            .checkbox-group input[type="checkbox"] {
                width: 20px;
                height: 20px;
            }

            /* Better spacing for search results */
            .search-result-item {
                padding: 12px;
                font-size: 16px;
            }

            /* Mobile-optimized popup */
            .popup-content {
                width: 95%;
                padding: 20px 15px;
            }

            /* Mobile collapse for education and recognition sections */
            .educacion-collapse,
            .reconocimiento-collapse {
                margin-top: 10px;
            }

            .collapse-toggle {
                display: flex;
                justify-content: space-between;
                align-items: center;
                background: #f0f5ff;
                padding: 10px 15px;
                border-radius: 8px;
                cursor: pointer;
                margin-bottom: 10px;
                font-weight: 500;
                color: #2563eb;
            }

            .collapse-toggle i {
                transition: transform 0.3s;
            }

            .collapse-toggle.active i {
                transform: rotate(180deg);
            }

            .collapse-content {
                display: none;
            }

            .collapse-content.show {
                display: block;
            }

            /* Mobile-optimized phone input */
            .telefono-container {
                display: flex;
                align-items: center;
            }

            .codigo-pais {
                width: 70px;
            }

            /* Adjust button sizes for touch */
            .remove-educacion,
            .remove-reconocimiento,
            .remove-habilidad {
                width: 30px;
                height: 30px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 20px;
            }

            .btn-agregar {
                padding: 10px 0;
                margin-bottom: 15px;
            }

            /* Mobile error messages */
            .error-mensaje {
                font-size: 13px;
            }
        }

        #idiomas-seleccionados {
    margin-top: 15px;
}

/* Select2 styles */
.select2-container {
    width: 100% !important;
}

.select2-container--default .select2-selection--single {
    height: 45px;
    padding: 8px 5px;
    border: 1.5px solid #e0e7ff;
    border-radius: 10px;
    background-color: #f8fafc;
}

.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 45px;
}

.select2-container--default .select2-selection--single .select2-selection__rendered {
    color: #000000;
    line-height: 28px;
}

.select2-dropdown {
    border: 1.5px solid #e0e7ff;
    border-radius: 10px;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
    color: #000000;
}


    </style>
</head>

<body>
    
    <?php if ($success_message): ?>
        <div class="notification">
            <?php echo htmlspecialchars($success_message); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['mensaje']) || isset($_SESSION['error']) || isset($_GET['exito'])): ?>
        <div id="popup-notification" class="popup-overlay">
            <div
                class="popup-content <?php echo (isset($_SESSION['mensaje']) || isset($_GET['exito'])) ? 'popup-success' : 'popup-error'; ?>">
                <span class="popup-close">×</span>
                <div class="popup-icon">
                    <?php if (isset($_SESSION['mensaje']) || isset($_GET['exito'])): ?>
                        <i class="fas fa-check-circle"></i>
                    <?php else: ?>
                        <i class="fas fa-times-circle"></i>
                    <?php endif; ?>
                </div>
                <p>
                    <?php
                    if (isset($_SESSION['mensaje'])) {
                        echo $_SESSION['mensaje'];
                        unset($_SESSION['mensaje']);
                    } elseif (isset($_GET['exito'])) {
                        echo "Perfil actualizado exitosamente";
                    } else {
                        echo $_SESSION['error'];
                        unset($_SESSION['error']);
                    }
                    ?>
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Popup de confirmación para eliminar foto -->
    <div id="confirm-delete-photo" class="popup-overlay" style="display: none;">
        <div class="popup-content">
            <span class="popup-close">×</span>
            <div class="popup-icon">
                <i class="fas fa-exclamation-circle" style="color: #ef4444;"></i>
            </div>
            <p>¿Está seguro de que desea eliminar su foto de perfil?</p>
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button id="confirm-delete-yes" class="btn-publicar" style="background-color: #ef4444;">Sí,
                    eliminar</button>
                <button id="confirm-delete-no" class="btn-publicar" style="background-color: #6b7280;">Cancelar</button>
            </div>
        </div>
    </div>

    <!-- Popup de confirmación para eliminar educación -->
    <div id="confirm-delete-educacion" class="popup-overlay" style="display: none;">
        <div class="popup-content">
            <span class="popup-close">×</span>
            <div class="popup-icon">
                <i class="fas fa-exclamation-circle" style="color: #ef4444;"></i>
            </div>
            <p>¿Está seguro de que desea eliminar esta entrada de educación?</p>
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button id="confirm-educacion-yes" class="btn-publicar" style="background-color: #ef4444;">Sí,
                    eliminar</button>
                <button id="confirm-educacion-no" class="btn-publicar"
                    style="background-color: #6b7280;">Cancelar</button>
            </div>
        </div>
    </div>

    <!-- Popup de confirmación para eliminar habilidad -->
    <div id="confirm-delete-habilidad" class="popup-overlay" style="display: none;">
        <div class="popup-content">
            <span class="popup-close">×</span>
            <div class="popup-icon">
                <i class="fas fa-exclamation-circle" style="color: #ef4444;"></i>
            </div>
            <p>¿Está seguro de que desea eliminar esta habilidad?</p>
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button id="confirm-habilidad-yes" class="btn-publicar" style="background-color: #ef4444;">Sí,
                    eliminar</button>
                <button id="confirm-habilidad-no" class="btn-publicar"
                    style="background-color: #6b7280;">Cancelar</button>
            </div>
        </div>
    </div>

    <!-- Popup de confirmación para eliminar reconocimiento -->
    <div id="confirm-delete-reconocimiento" class="popup-overlay" style="display: none;">
        <div class="popup-content">
            <span class="popup-close">×</span>
            <div class="popup-icon">
                <i class="fas fa-exclamation-circle" style="color: #ef4444;"></i>
            </div>
            <p>¿Está seguro de que desea eliminar este reconocimiento?</p>
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button id="confirm-reconocimiento-yes" class="btn-publicar" style="background-color: #ef4444;">Sí,
                    eliminar</button>
                <button id="confirm-reconocimiento-no" class="btn-publicar"
                    style="background-color: #6b7280;">Cancelar</button>
            </div>
        </div>
    </div>

    <div class="contenedor-principal">
        <!-- Header -->
        <div class="header">
            <h1>Configuración del perfil</h1>
        </div>

        <div class="contenedor">
            <!-- Tabs de navegación -->
            <nav class="tabs">
                <a href="#" data-tab="info-basica" class="active">Información básica</a>
                <a href="#" data-tab="educacion">Educación</a>
                <a href="#" data-tab="habilidades">Habilidades</a>
                <a href="#" data-tab="reconocimientos">Reconocimientos</a>
            </nav>

            <!-- Sección Información Básica -->
            <div id="info-basica" class="contenido-seccion">
                <form method="POST" action="procesar_perfil.php" enctype="multipart/form-data">
                    <div class="section-card">
                        <h2 class="section-title">Información básica</h2>
                        <div class="form-row">
                            <!-- Foto -->
                            <div class="form-group ancho-completo">
                                <label>Su foto *</label>
                                <div class="cv-upload-container">
                                    <input type="file" id="profile-upload" name="foto" accept="image/*"
                                        style="display: none;">
                                    <button type="button" class="btn-upload" id="btn-profile-upload">
                                        <i class="fas fa-upload"></i>
                                        <span>Cargar foto</span>
                                    </button>
                                    <div id="profile-filename" class="file-name">
                                        <?php if (!empty($perfil['foto'])): ?>
                                            <?php
                                            $fotoPath = $perfil['foto'];
                                            if (strpos($fotoPath, 'cv_y_fotos/') !== 0) {
                                                $fotoPath = 'cv_y_fotos/' . $fotoPath;
                                            }
                                            ?>
                                            <img src="<?php echo htmlspecialchars($fotoPath); ?>" alt="Foto de perfil"
                                                style="max-width: 100px; max-height: 100px; margin-right: 10px;">
                                            <button type="button" id="eliminar-foto"
                                                style="margin-left: 10px; color: #dc2626; border: none; background: none; cursor: pointer;">×
                                                Eliminar</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <p class="upload-info">Formatos permitidos: JPG, PNG, GIF. Tamaño máximo: 1000kb</p>
                            </div>

                            <!-- Nombre -->
                            <div class="form-group">
                                <label for="nombre">Nombre *</label>
                                <input type="text" id="nombre" name="nombre" placeholder="Nombre" class="form-input"
                                    value="<?php echo htmlspecialchars($perfil['nombre'] ?? ''); ?>" required>
                                <div class="error-mensaje" id="error-nombre" style="display: none;">El nombre es
                                    obligatorio</div>
                            </div>

                            <!-- Apellido -->
                            <div class="form-group">
                                <label for="apellido">Apellido *</label>
                                <input type="text" id="apellido" name="apellido" placeholder="Apellido"
                                    class="form-input"
                                    value="<?php echo htmlspecialchars($perfil['apellido'] ?? ''); ?>" required>
                                <div class="error-mensaje" id="error-apellido" style="display: none;">El apellido es
                                    obligatorio</div>
                            </div>

                            <!-- Email -->
                            <div class="form-group">
                                <label for="email">Email *</label>
                                <input type="email" id="email" name="email" placeholder="Email" class="form-input"
                                    value="<?php echo htmlspecialchars($perfil['email'] ?? ''); ?>" required>
                                <div class="error-mensaje" id="error-email" style="display: none;">El email es
                                    obligatorio y debe ser válido</div>
                            </div>

                            <!-- Teléfono -->
                            <div class="form-group">
                                <label for="telefono">Teléfono *</label>
                                <div class="telefono-container">
                                    <select class="codigo-pais" name="codigo_pais">
                                        <option value="+52" <?php echo ($perfil['codigo_pais'] ?? '+52') == '+52' ? 'selected' : ''; ?>>+52</option>
                                        <!-- Add more country codes if needed -->
                                    </select>
                                    <input type="tel" id="telefono" name="telefono" placeholder="Teléfono"
                                        class="form-input"
                                        value="<?php echo htmlspecialchars($perfil['telefono'] ?? ''); ?>" required>
                                </div>
                                <div class="error-mensaje" id="error-telefono" style="display: none;">El teléfono es
                                    obligatorio</div>
                            </div>

                            <!-- Idiomas -->
                            <div class="form-group">
                                <label for="idiomas">Idiomas</label>
                                <select id="idiomas" class="form-input">
                                    <option value="">Seleccionar idiomas</option>
                                    <option value="es">Español</option>
                                    <option value="en">Inglés</option>
                                    <option value="fr">Francés</option>
                                    <option value="de">Alemán</option>
                                    <option value="pt">Portugués</option>
                                </select>
                                <div id="idiomas-seleccionados" class="tags-container"></div>
                                <input type="hidden" name="idiomas" id="hidden-idiomas"
                                    value="<?php echo htmlspecialchars($perfil['idiomas'] ?? ''); ?>">
                            </div>

                            <!-- Universidad -->
                            <div class="form-group">
    <label for="universidad">Universidad:</label>
    <select class="form-control" id="universidad" name="universidad">
        <option value="">Selecciona tu universidad</option>
        <?php
        $universidades = [
            'UNISON' => 'Universidad de Sonora (UNISON)',
            'ITH' => 'Instituto Tecnológico de Hermosillo (ITH)',
            'UTH' => 'Universidad Tecnológica de Hermosillo (UTH)',
            'UVM' => 'Universidad del Valle de México (UVM)',
            'TecMilenio' => 'TecMilenio',
            'Hermann Hesse' => 'Hermann Hesse',
            'UDS' => 'Universidad Durango Santander (UDS)',
            'ITESM' => 'Tecnológico de Monterrey (ITESM)',
            'Vizcaya' => 'Universidad Vizcaya de las Américas',
            'CEUNO' => 'CEUNO Universidad',
            'UNIDEP' => 'UNIDEP',
            'UES' => 'Universidad Estatal de Sonora (UES)',
            'UNILIDER' => 'UNILIDER',
            'UNID' => 'UNID',
            
        ];
        // --- FIN EJEMPLO PHP ---

        if (isset($universidades) && is_array($universidades)) {
            foreach ($universidades as $id => $nombre) {
                // Comprueba si $perfil['universidad_id'] existe y coincide con el ID actual
                $selected = (isset($perfil['universidad_id']) && $perfil['universidad_id'] == $id) ? 'selected' : '';
                // Genera la opción usando el ID como 'value'
                echo "<option value=\"" . htmlspecialchars($id) . "\" {$selected}>" . htmlspecialchars($nombre) . "</option>";
            }
        } else {
             // Si $universidades no está definido o no es un array, muestra un error
             echo '<option value="" disabled>Error: No se pudieron cargar las universidades.</option>';
        }
        ?>
    </select>
</div>

                           <!-- Carrera -->
                           <div class="form-group">
    <label for="carrera">Carrera:</label>
    <select class="form-control" id="carrera" name="carrera" required>
        <option value="">Selecciona tu universidad primero</option>
        </select>
</div>

                            <!-- Descripción -->
                            <div class="form-group ancho-completo">
    <label>Describe tu Perfil brevemente *</label>
    <div id="editor" class="editor-container"></div>
    <input type="hidden" name="descripcion" id="descripcion">
    <!-- Agregar este div para el contador -->
    <div id="word-count-display" style="margin-top: 5px; font-size: 12px; color: #666; text-align: right;"></div>
    <div class="error-mensaje" id="error-descripcion" style="display: none;">
        La descripción es obligatoria y no debe exceder 200 palabras
    </div>
</div>

                            <!-- CV -->
                            <div class="form-group ancho-completo">
                                <label>Curriculum Vitae</label>
                                <div class="cv-upload-container">
                                    <input type="file" id="cv-upload" name="cv" accept=".pdf,.doc,.docx"
                                        style="display: none;">
                                    <button type="button" class="btn-upload" id="btn-cv-upload">
                                        <i class="fas fa-file-upload"></i>
                                        <span>Seleccionar CV</span>
                                    </button>
                                    <div id="cv-filename" class="file-name">
                                        <?php if (!empty($perfil['cv'])): ?>
                                            <?php echo htmlspecialchars(basename($perfil['cv'])); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <p class="upload-info">Formatos permitidos: PDF, DOC, DOCX. Tamaño máximo: 5MB</p>
                            </div>
                        </div>

                        <button type="submit" name="guardar_info_basica" class="btn-publicar">Publicar</button>
                    </div>
                </form>
            </div>

            <!-- Contenido Educación -->
            <div id="educacion" class="contenido-seccion" style="display: none;">
                <form method="POST" action="procesar_perfil.php">
                    <div class="section-card">
                        <h2 class="section-title">Educación</h2>
                        <p class="section-subtitle">Recomendamos al menos una entrada educativa.</p>

                        <div id="educacion-container">
                            <?php if (empty($educaciones)): ?>
                                <div class="educacion-item" data-id="0">
                                    <div class="educacion-header">
                                        <span>Educación 1</span>
                                        <button type="button" class="remove-educacion"
                                            aria-label="Eliminar esta entrada de educación">×</button>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="titulo-1">Título *</label>
                                            <input type="text" id="titulo-1" name="educacion[0][titulo]"
                                                placeholder="Introducir título" class="form-input"
                                                aria-describedby="titulo-help-1">
                                            <small id="titulo-help-1" class="form-text">Por ejemplo: Licenciatura en
                                                Ingeniería</small>
                                            <div class="error-mensaje" id="error-titulo-1" style="display: none;">El título
                                                es obligatorio</div>
                                        </div>
                                        <div class="form-group">
                                            <label for="nivel-1">Nivel de estudios *</label>
                                            <select id="nivel-1" name="educacion[0][nivel]" class="form-input"
                                                aria-describedby="nivel-help-1">
                                                <option value="">Seleccionar nivel</option>
                                                <option value="licenciatura">Licenciatura</option>
                                                <option value="maestria">Maestría</option>
                                                <option value="doctorado">Doctorado</option>
                                                <option value="tec">Técnico</option>
                                                <option value="bachillerato">Bachillerato</option>
                                                <option value="certificacion">Certificación</option>
                                            </select>
                                            <small id="nivel-help-1" class="form-text">Selecciona el nivel de estudios
                                                alcanzado</small>
                                            <div class="error-mensaje" id="error-nivel-1" style="display: none;">El nivel de
                                                estudios es obligatorio</div>
                                        </div>
                                        <div class="form-group">
                                            <label for="fecha-desde-1">Desde *</label>
                                            <input type="text" id="fecha-desde-1" name="educacion[0][fecha_desde]"
                                                class="form-input datepicker" placeholder="DD/MM/YYYY"
                                                aria-describedby="fecha-desde-help-1">
                                            <small id="fecha-desde-help-1" class="form-text">Fecha de inicio (formato
                                                DD/MM/YYYY)</small>
                                            <div class="error-mensaje" id="error-fecha-desde-1" style="display: none;">La
                                                fecha de inicio es obligatoria</div>
                                        </div>
                                        <div class="form-group">
                                            <label for="fecha-hasta-1">Hasta</label>
                                            <input type="text" id="fecha-hasta-1" name="educacion[0][fecha_hasta]"
                                                class="form-input datepicker" placeholder="DD/MM/YYYY"
                                                aria-describedby="fecha-hasta-help-1">
                                            <small id="fecha-hasta-help-1" class="form-text">Fecha de fin (dejar vacío si
                                                estudias actualmente)</small>
                                        </div>
                                        <div class="form-group ancho-completo checkbox-group">
                                            <input type="checkbox" id="estudia-actualmente-1"
                                                name="educacion[0][estudia_actualmente]" value="1"
                                                aria-describedby="estudia-actualmente-help-1">
                                            <label for="estudia-actualmente-1">Selecciona si estudias actualmente</label>
                                            <small id="estudia-actualmente-help-1" class="form-text">Marca si estás
                                                estudiando actualmente</small>
                                        </div>
                                        
                                        <input type="hidden" name="educacion[0][id]" value="0">
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($educaciones as $index => $educacion): ?>
                                    <div class="educacion-item" data-id="<?php echo $educacion['id']; ?>">
                                        <div class="educacion-header">
                                            <span>Educación <?php echo $index + 1; ?></span>
                                            <button type="button" class="remove-educacion"
                                                aria-label="Eliminar esta entrada de educación">×</button>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="titulo-<?php echo $index + 1; ?>">Título *</label>
                                                <input type="text" id="titulo-<?php echo $index + 1; ?>"
                                                    name="educacion[<?php echo $index; ?>][titulo]"
                                                    placeholder="Introducir título" class="form-input"
                                                    value="<?php echo htmlspecialchars($educacion['titulo']); ?>"
                                                    aria-describedby="titulo-help-<?php echo $index + 1; ?>">
                                                <small id="titulo-help-<?php echo $index + 1; ?>" class="form-text">Por ejemplo:
                                                    Licenciatura en Ingeniería</small>
                                                <div class="error-mensaje" id="error-titulo-<?php echo $index + 1; ?>"
                                                    style="display: none;">El título es obligatorio</div>
                                            </div>
                                            <div class="form-group">
                                                <label for="nivel-<?php echo $index + 1; ?>">Nivel de estudios *</label>
                                                <select id="nivel-<?php echo $index + 1; ?>"
                                                    name="educacion[<?php echo $index; ?>][nivel]" class="form-input"
                                                    aria-describedby="nivel-help-<?php echo $index + 1; ?>">
                                                    <option value="">Seleccionar nivel</option>
                                                    <option value="licenciatura" <?php echo $educacion['nivel'] == 'licenciatura' ? 'selected' : ''; ?>>Licenciatura</option>
                                                    <option value="maestria" <?php echo $educacion['nivel'] == 'maestria' ? 'selected' : ''; ?>>Maestría</option>
                                                    <option value="doctorado" <?php echo $educacion['nivel'] == 'doctorado' ? 'selected' : ''; ?>>Doctorado</option>
                                                    <option value="tec" <?php echo $educacion['nivel'] == 'tec' ? 'selected' : ''; ?>>Técnico</option>
                                                    <option value="bachillerato" <?php echo $educacion['nivel'] == 'bachillerato' ? 'selected' : ''; ?>>Bachillerato</option>
                                                    <option value="certificacion" <?php echo $educacion['nivel'] == 'certificacion' ? 'selected' : ''; ?>>Certificación
                                                    </option>
                                                </select>
                                                <small id="nivel-help-<?php echo $index + 1; ?>" class="form-text">Selecciona el
                                                    nivel de estudios alcanzado</small>
                                                <div class="error-mensaje" id="error-nivel-<?php echo $index + 1; ?>"
                                                    style="display: none;">El nivel de estudios es obligatorio</div>
                                            </div>
                                            <div class="form-group">
                                                <label for="fecha-desde-<?php echo $index + 1; ?>">Desde *</label>
                                                <input type="text" id="fecha-desde-<?php echo $index + 1; ?>"
                                                    name="educacion[<?php echo $index; ?>][fecha_desde]"
                                                    class="form-input datepicker" placeholder="DD/MM/YYYY" value="<?php
                                                    if (!empty($educacion['fecha_desde'])) {
                                                        $fecha = DateTime::createFromFormat('Y-m-d', $educacion['fecha_desde']);
                                                        echo $fecha ? $fecha->format('d/m/Y') : '';
                                                    }
                                                    ?>" aria-describedby="fecha-desde-help-<?php echo $index + 1; ?>">
                                                <small id="fecha-desde-help-<?php echo $index + 1; ?>" class="form-text">Fecha
                                                    de inicio (formato DD/MM/YYYY)</small>
                                                <div class="error-mensaje" id="error-fecha-desde-<?php echo $index + 1; ?>"
                                                    style="display: none;">La fecha de inicio es obligatoria</div>
                                            </div>
                                            <div class="form-group">
                                                <label for="fecha-hasta-<?php echo $index + 1; ?>">Hasta</label>
                                                <input type="text" id="fecha-hasta-<?php echo $index + 1; ?>"
                                                    name="educacion[<?php echo $index; ?>][fecha_hasta]"
                                                    class="form-input datepicker" placeholder="DD/MM/YYYY" value="<?php
                                                    if (!empty($educacion['fecha_hasta'])) {
                                                        $fecha = DateTime::createFromFormat('Y-m-d', $educacion['fecha_hasta']);
                                                        echo $fecha ? $fecha->format('d/m/Y') : '';
                                                    }
                                                    ?>" <?php echo $educacion['estudia_actualmente'] ? 'disabled' : ''; ?>
                                                    aria-describedby="fecha-hasta-help-<?php echo $index + 1; ?>">
                                                <small id="fecha-hasta-help-<?php echo $index + 1; ?>" class="form-text">Fecha
                                                    de fin (dejar vacío si estudias actualmente)</small>
                                            </div>
                                            <div class="form-group ancho-completo checkbox-group">
                                                <input type="checkbox" id="estudia-actualmente-<?php echo $index + 1; ?>"
                                                    name="educacion[<?php echo $index; ?>][estudia_actualmente]" value="1" <?php echo $educacion['estudia_actualmente'] ? 'checked' : ''; ?>
                                                    aria-describedby="estudia-actualmente-help-<?php echo $index + 1; ?>">
                                                <label for="estudia-actualmente-<?php echo $index + 1; ?>">Selecciona si
                                                    estudias actualmente</label>
                                                <small id="estudia-actualmente-help-<?php echo $index + 1; ?>"
                                                    class="form-text">Marca si estás estudiando actualmente</small>
                                            </div>
                                            
                                            <input type="hidden" name="educacion[<?php echo $index; ?>][id]"
                                                value="<?php echo $educacion['id']; ?>">
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <button type="button" id="agregar-educacion" class="btn-agregar">
                            <i class="fas fa-plus-circle"></i> Añadir otra educación
                        </button>

                        <button type="submit" name="guardar_educacion" class="btn-publicar">Publicar</button>
                    </div>
                </form>
            </div>

            <!-- Contenido Habilidades -->
            <div id="habilidades" class="contenido-seccion" style="display: none;">
                <form method="POST" action="procesar_perfil.php">
                    <div class="section-card">
                        <h2 class="section-title">Habilidades Blancas</h2>
                        <p class="section-subtitle">Selecciona hasta 5 habilidades Blancas más fuertes</p>

                        <select id="habilidades-select" class="form-input">
                            <option value="">Seleccionar habilidades</option>
                            <option value="Autodidacta">Autodidacta</option>
                            <option value="Trabajo en equipo">Trabajo en equipo</option>
                            <option value="Pensamiento crítico">Pensamiento crítico</option>
                            <option value="Gestión del tiempo">Gestión del tiempo</option>
                            <option value="Responsabilidad">Responsabilidad</option>
                            <option value="Resiliencia">Resiliencia</option>
                            <option value="Adaptabilidad">Adaptabilidad</option>
                            <option value="Automotivación">Automotivación</option>
                            <option value="Pensamiento crítico">Pensamiento crítico</option>
                            <option value="Gestión del estrés">Gestión del estrés</option>
                            <option value="Actitud positiva">Actitud positiva</option>
                            <option value="Creatividad">Creatividad</option>
                            <option value="Comunicación efectiva">Comunicación efectiva</option>
                            <option value="Escucha activa">Escucha activa</option>
                            <option value="Empatía">Empatía</option>
                            <option value="Lenguaje corporal">Lenguaje corporal</option>
                            <option value="Claridad al hablar y escribir">Claridad al hablar y escribir</option>
                            <option value="Asertividad">Asertividad</option>
                            <option value="Capacidad de persuasión">Capacidad de persuasión</option>
                            <option value="Habilidad para dar y recibir retroalimentación">Habilidad para dar y recibir retroalimentación</option>
                            <option value="Trabajo en equipo">Trabajo en equipo</option>
                            <option value="Colaboración">Colaboración</option>
                            <option value="Tolerancia">Tolerancia</option>
                            <option value="Manejo de conflictos">Manejo de conflictos</option>
                            <option value="Liderazgo">Liderazgo</option>
                            <option value="Networking (crear relaciones profesionales)">Networking (crear relaciones profesionales)</option>
                            <option value="Inteligencia emocional">Inteligencia emocional</option>
                            <option value="Resolución de problemas">Resolución de problemas</option>
                            <option value="Toma de decisiones">Toma de decisiones</option>
                            <option value="Pensamiento analítico">Pensamiento analítico</option>
                            <option value="Pensamiento estratégico">Pensamiento estratégico</option>
                            <option value="Capacidad de aprender de errores">Capacidad de aprender de errores</option>
                        </select>

                        <div id="habilidades-seleccionadas" style="margin-top: 15px;">
                            <?php foreach ($habilidades as $habilidad): ?>
                                <span class="habilidad-tag">
                                    <?php echo htmlspecialchars($habilidad['habilidad']); ?>
                                    <span class="remove-habilidad"
                                        data-value="<?php echo htmlspecialchars($habilidad['habilidad']); ?>"
                                        data-id="<?php echo $habilidad['id']; ?>">×</span>
                                </span>
                            <?php endforeach; ?>
                        </div>

                        <!-- Campo oculto para enviar las habilidades como una cadena -->
                        <input type="hidden" name="habilidades" id="hidden-habilidades"
                            value="<?php echo htmlspecialchars(implode(',', array_column($habilidades, 'habilidad'))); ?>">

                            <!-- NUEVA SECCIÓN: Habilidades Técnicas -->
            <h2 class="section-title" style="margin-top: 2rem;">Habilidades Técnicas</h2>
            <p class="section-subtitle">Selecciona hasta 10 habilidades técnicas</p>
            <select id="habilidades-tecnicas-select" class="form-input">
                <option value="">Seleccionar habilidades técnicas</option>
                <option value="Python">Python</option>
                <option value="JavaScript">JavaScript</option>
                <option value="Java">Java</option>
                <option value="PHP">PHP</option>
                <option value="C++">C++</option>
                <option value="SQL">SQL</option>
                <option value="HTML">HTML</option>
                <option value="CSS">CSS</option>
                <option value="React">React</option>
                <option value="Node.js">Node.js</option>
                <option value="Laravel">Laravel</option>
                <option value="Django">Django</option>
                <option value="Git">Git</option>
                <option value="Docker">Docker</option>
                <option value="AWS">AWS</option>
                <!-- Agrega más habilidades técnicas según sea necesario -->
            </select>
            <div id="habilidades-tecnicas-seleccionadas" style="margin-top: 15px;"></div>
            <input type="hidden" name="habilidades_tecnicas" id="hidden-habilidades-tecnicas" value="">

                        <div style="margin-top: 30px;">
                            <button type="submit" name="guardar_habilidades" class="btn-publicar">Publicar</button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Contenido Reconocimientos -->
            <div id="reconocimientos" class="contenido-seccion" style="display: none;">
                <form method="POST" action="procesar_perfil.php">
                    <div class="section-card">
                        <h2 class="section-title">Reconocimientos</h2>
                        <p class="section-subtitle">Recomendamos al menos un reconocimiento</p>

                        <div id="reconocimientos-container">
                            <?php if (empty($reconocimientos)): ?>
                                <div class="reconocimiento-item" data-id="0">
                                    <div class="reconocimiento-header">
                                        <span>Reconocimiento 1</span>
                                        <button type="button" class="remove-reconocimiento">×</button>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="titulo-reconocimiento-1">Título *</label>
                                            <input type="text" id="titulo-reconocimiento-1"
                                                name="reconocimientos[0][titulo]" placeholder="Título del reconocimiento"
                                                class="form-input">
                                            <div class="error-mensaje" id="error-titulo-reconocimiento-1"
                                                style="display: none;">El título es obligatorio</div>
                                        </div>
                                        <div class="form-group">
                                            <label for="fecha-reconocimiento-1">Fecha de otorgamiento *</label>
                                            <input type="text" id="fecha-reconocimiento-1"
                                                name="reconocimientos[0][fecha_otorgamiento]" class="form-input datepicker"
                                                placeholder="DD/MM/YYYY">
                                            <div class="error-mensaje" id="error-fecha-reconocimiento-1"
                                                style="display: none;">La fecha de otorgamiento es obligatoria</div>
                                        </div>
                                        <div class="form-group ancho-completo">
                                            <label for="descripcion-reconocimiento-1">Descripción</label>
                                            <textarea id="descripcion-reconocimiento-1"
                                                name="reconocimientos[0][descripcion]" placeholder="Descripción corta"
                                                class="form-input"></textarea>
                                        </div>
                                        <input type="hidden" name="reconocimientos[0][id]" value="0">
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($reconocimientos as $index => $reconocimiento): ?>
                                    <div class="reconocimiento-item" data-id="<?php echo $reconocimiento['id']; ?>">
                                        <div class="reconocimiento-header">
                                            <span>Reconocimiento <?php echo $index + 1; ?></span>
                                            <button type="button" class="remove-reconocimiento">×</button>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="titulo-reconocimiento-<?php echo $index + 1; ?>">Título *</label>
                                                <input type="text" id="titulo-reconocimiento-<?php echo $index + 1; ?>"
                                                    name="reconocimientos[<?php echo $index; ?>][titulo]"
                                                    placeholder="Título del reconocimiento" class="form-input"
                                                    value="<?php echo htmlspecialchars($reconocimiento['titulo']); ?>">
                                                <div class="error-mensaje"
                                                    id="error-titulo-reconocimiento-<?php echo $index + 1; ?>"
                                                    style="display: none;">El título es obligatorio</div>
                                            </div>
                                            <div class="form-group">
                                                <label for="fecha-reconocimiento-<?php echo $index + 1; ?>">Fecha de
                                                    otorgamiento *</label>
                                                <input type="text" id="fecha-reconocimiento-<?php echo $index + 1; ?>"
                                                    name="reconocimientos[<?php echo $index; ?>][fecha_otorgamiento]"
                                                    class="form-input datepicker" placeholder="DD/MM/YYYY" value="<?php
                                                    if (!empty($reconocimiento['fecha_otorgamiento'])) {
                                                        $fecha = DateTime::createFromFormat('Y-m-d', $reconocimiento['fecha_otorgamiento']);
                                                        echo $fecha ? $fecha->format('d/m/Y') : '';
                                                    }
                                                    ?>">
                                                <div class="error-mensaje"
                                                    id="error-fecha-reconocimiento-<?php echo $index + 1; ?>"
                                                    style="display: none;">La fecha de otorgamiento es obligatoria</div>
                                            </div>
                                            <div class="form-group ancho-completo">
                                                <label
                                                    for="descripcion-reconocimiento-<?php echo $index + 1; ?>">Descripción</label>
                                                <textarea id="descripcion-reconocimiento-<?php echo $index + 1; ?>"
                                                    name="reconocimientos[<?php echo $index; ?>][descripcion]"
                                                    placeholder="Descripción corta"
                                                    class="form-input"><?php echo htmlspecialchars($reconocimiento['descripcion'] ?? ''); ?></textarea>
                                            </div>
                                            <input type="hidden" name="reconocimientos[<?php echo $index; ?>][id]"
                                                value="<?php echo $reconocimiento['id']; ?>">
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <button type="button" id="agregar-reconocimiento" class="btn-agregar">
                            <i class="fas fa-plus-circle"></i> Añadir otro reconocimiento
                        </button>

                        <button type="submit" name="guardar_reconocimientos" class="btn-publicar">Publicar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.quilljs.com/1.3.7/quill.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/es.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(document).ready(function () {
            // Detect if we're on mobile
            const isMobile = window.innerWidth <= 768;

            // Modificar el comportamiento del sidebar con el contenedor principal
            const isPinned = localStorage.getItem('sidebarPinned') === 'true';
            if (isPinned && !isMobile) {
                $('.contenedor-principal').css('left', '250px');
            }

            $('#pinSidebar').on('click', function () {
                if (isMobile) return; // Skip for mobile

                const newPinnedState = $('#sidebar').hasClass('pinned');
                if (newPinnedState) {
                    $('.contenedor-principal').css('left', '250px');
                } else {
                    $('.contenedor-principal').css('left', '70px');
                }
            });

            $('.sidebar').hover(
                function () {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function () {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );

            // Add mobile collapsible functionality
            if (isMobile) {
                $('.educacion-item').each(function (index) {
                    if (index > 0) { // Skip first one
                        $(this).wrap('<div class="educacion-collapse"></div>');
                        const toggle = $('<div class="collapse-toggle"><span>Educación ' + (index + 1) + '</span><i class="fas fa-chevron-down"></i></div>');
                        $(this).before(toggle);
                        $(this).addClass('collapse-content');
                    }
                });

                $('.reconocimiento-item').each(function (index) {
                    if (index > 0) { // Skip first one
                        $(this).wrap('<div class="reconocimiento-collapse"></div>');
                        const toggle = $('<div class="collapse-toggle"><span>Reconocimiento ' + (index + 1) + '</span><i class="fas fa-chevron-down"></i></div>');
                        $(this).before(toggle);
                        $(this).addClass('collapse-content');
                    }
                });

                $(document).on('click', '.collapse-toggle', function () {
                    $(this).toggleClass('active');
                    $(this).next('.collapse-content').slideToggle(300);
                });
            }

            // Inicializar Flatpickr para los campos de fecha
            flatpickr(".datepicker", {
                dateFormat: "d/m/Y",
                locale: "es",
                allowInput: true,
                maxDate: "today"
            });

            // Habilidades
            const selectHabilidades = document.getElementById('habilidades-select');
            const habilidadesSeleccionadas = document.getElementById('habilidades-seleccionadas');
            const hiddenHabilidades = document.getElementById('hidden-habilidades');
            const habilidadesElegidas = new Set();

            <?php foreach ($habilidades as $habilidad): ?>
                habilidadesElegidas.add('<?php echo htmlspecialchars($habilidad['habilidad']); ?>');
            <?php endforeach; ?>

            function actualizarHiddenHabilidades() {
                const habilidadesArray = Array.from(habilidadesElegidas);
                hiddenHabilidades.value = habilidadesArray.join(',');
            }

            selectHabilidades.addEventListener('change', function () {
                const selectedValue = this.value;
                const selectedText = this.options[this.selectedIndex].text;

                if (selectedValue && !habilidadesElegidas.has(selectedValue)) {
                    habilidadesElegidas.add(selectedValue);

                    const tag = document.createElement('span');
                    tag.className = 'habilidad-tag';
                    tag.innerHTML = `
                        ${selectedText}
                        <span class="remove-habilidad" data-value="${selectedValue}" data-id="0" role="button" aria-label="Eliminar habilidad ${selectedText}">×</span>
                    `;
                    habilidadesSeleccionadas.appendChild(tag);
                    actualizarHiddenHabilidades();
                }

                this.value = '';
            });

            habilidadesSeleccionadas.addEventListener('click', function (e) {
                if (e.target.classList.contains('remove-habilidad')) {
                    const value = e.target.dataset.value;
                    const habilidadId = e.target.dataset.id;
                    habilidadesElegidas.delete(value);

                    $('#confirm-delete-habilidad').fadeIn(300);
                    $('#confirm-habilidad-yes').off('click').on('click', function () {
                        if (habilidadId && habilidadId !== '0') {
                            $.ajax({
                                url: 'procesar_perfil.php',
                                method: 'POST',
                                data: { eliminar_habilidad: habilidadId },
                                dataType: 'json',
                                success: function (response) {
                                    if (response.success) {
                                        e.target.parentElement.remove();
                                        actualizarHiddenHabilidades();
                                        $('#confirm-delete-habilidad').fadeOut(300);
                                    } else {
                                        alert(response.error || 'Error al eliminar la habilidad.');
                                    }
                                },
                                error: function () {
                                    alert('Error al conectar con el servidor.');
                                }
                            });
                        } else {
                            e.target.parentElement.remove();
                            actualizarHiddenHabilidades();
                            $('#confirm-delete-habilidad').fadeOut(300);
                        }
                    });

                    $('#confirm-habilidad-no, #confirm-delete-habilidad .popup-close').off('click').on('click', function () {
                        $('#confirm-delete-habilidad').fadeOut(300);
                    });

                    $('#confirm-delete-habilidad').off('click').on('click', function (e) {
                        if ($(e.target).hasClass('popup-overlay')) {
                            $('#confirm-delete-habilidad').fadeOut(300);
                        }
                    });
                }
            });

            // Tabs navigation
            const tabs = document.querySelectorAll('.tabs a');
            const contenidos = document.querySelectorAll('.contenido-seccion');

            tabs.forEach(tab => {
                tab.addEventListener('click', function (e) {
                    e.preventDefault();

                    tabs.forEach(t => t.classList.remove('active'));
                    this.classList.add('active');

                    contenidos.forEach(contenido => contenido.style.display = 'none');
                    const contenidoId = this.getAttribute('data-tab');
                    document.getElementById(contenidoId).style.display = 'block';

                    if (isMobile) {
                        window.scrollTo({
                            top: document.querySelector('.header').offsetTop,
                            behavior: 'smooth'
                        });
                    }
                });
            });

            // Reconocimientos
            const reconocimientosContainer = document.getElementById('reconocimientos-container');
            const btnAgregarReconocimiento = document.getElementById('agregar-reconocimiento');
            let contadorReconocimientos = <?php echo count($reconocimientos) ?: 1; ?>;

            function crearNuevoReconocimiento() {
                contadorReconocimientos++;
                const nuevoReconocimiento = document.createElement('div');
                nuevoReconocimiento.className = 'reconocimiento-item';
                nuevoReconocimiento.dataset.id = '0';

                if (isMobile) {
                    const collapseWrapper = document.createElement('div');
                    collapseWrapper.className = 'reconocimiento-collapse';

                    const collapseToggle = document.createElement('div');
                    collapseToggle.className = 'collapse-toggle';
                    collapseToggle.innerHTML = `<span>Reconocimiento ${contadorReconocimientos}</span><i class="fas fa-chevron-down"></i>`;

                    nuevoReconocimiento.className += ' collapse-content';

                    collapseWrapper.appendChild(collapseToggle);
                    collapseWrapper.appendChild(nuevoReconocimiento);
                    reconocimientosContainer.appendChild(collapseWrapper);
                } else {
                    reconocimientosContainer.appendChild(nuevoReconocimiento);
                }

                nuevoReconocimiento.innerHTML = `
                    <div class="reconocimiento-header">
                        <span>Reconocimiento ${contadorReconocimientos}</span>
                        <button type="button" class="remove-reconocimiento" aria-label="Eliminar este reconocimiento">×</button>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="titulo-reconocimiento-${contadorReconocimientos}">Título *</label>
                            <input type="text" id="titulo-reconocimiento-${contadorReconocimientos}" name="reconocimientos[${contadorReconocimientos - 1}][titulo]" placeholder="Título del reconocimiento" class="form-input" aria-describedby="titulo-reconocimiento-help-${contadorReconocimientos}">
                            <small id="titulo-reconocimiento-help-${contadorReconocimientos}" class="form-text">Por ejemplo: Premio al Mérito Académico</small>
                            <div class="error-mensaje" id="error-titulo-reconocimiento-${contadorReconocimientos}" style="display: none;">El título es obligatorio</div>
                        </div>
                        <div class="form-group">
                            <label for="fecha-reconocimiento-${contadorReconocimientos}">Fecha de otorgamiento *</label>
                            <input type="text" id="fecha-reconocimiento-${contadorReconocimientos}" name="reconocimientos[${contadorReconocimientos - 1}][fecha_otorgamiento]" class="form-input datepicker" placeholder="DD/MM/YYYY" aria-describedby="fecha-reconocimiento-help-${contadorReconocimientos}">
                            <small id="fecha-reconocimiento-help-${contadorReconocimientos}" class="form-text">Fecha en que recibiste el reconocimiento (formato DD/MM/YYYY)</small>
                            <div class="error-mensaje" id="error-fecha-reconocimiento-${contadorReconocimientos}" style="display: none;">La fecha de otorgamiento es obligatoria</div>
                        </div>
                        <div class="form-group ancho-completo">
                            <label for="descripcion-reconocimiento-${contadorReconocimientos}">Descripción</label>
                            <textarea id="descripcion-reconocimiento-${contadorReconocimientos}" name="reconocimientos[${contadorReconocimientos - 1}][descripcion]" placeholder="Descripción corta" class="form-input" aria-describedby="descripcion-reconocimiento-help-${contadorReconocimientos}"></textarea>
                            <small id="descripcion-reconocimiento-help-${contadorReconocimientos}" class="form-text">Breve descripción del reconocimiento</small>
                        </div>
                        <input type="hidden" name="reconocimientos[${contadorReconocimientos - 1}][id]" value="0">
                    </div>
                `;

                flatpickr(`#fecha-reconocimiento-${contadorReconocimientos}`, {
                    dateFormat: "d/m/Y",
                    locale: "es",
                    allowInput: true,
                    maxDate: "today"
                });
            }

            btnAgregarReconocimiento.addEventListener('click', crearNuevoReconocimiento);

            reconocimientosContainer.addEventListener('click', function (e) {
                if (e.target.classList.contains('remove-reconocimiento')) {
                    let reconocimientoItem;

                    if (isMobile) {
                        reconocimientoItem = e.target.closest('.reconocimiento-collapse') || e.target.closest('.reconocimiento-item');
                    } else {
                        reconocimientoItem = e.target.closest('.reconocimiento-item');
                    }

                    const reconocimientoId = reconocimientoItem.dataset.id;

                    $('#confirm-delete-reconocimiento').fadeIn(300);
                    $('#confirm-reconocimiento-yes').off('click').on('click', function () {
                        if (reconocimientoId && reconocimientoId !== '0') {
                            $.ajax({
                                url: 'procesar_perfil.php',
                                method: 'POST',
                                data: { eliminar_reconocimiento: reconocimientoId },
                                dataType: 'json',
                                success: function (response) {
                                    if (response.success) {
                                        reconocimientoItem.remove();
                                        actualizarNumeracionReconocimientos();
                                        $('#confirm-delete-reconocimiento').fadeOut(300);
                                    } else {
                                        alert(response.error || 'Error al eliminar el reconocimiento.');
                                    }
                                },
                                error: function () {
                                    alert('Error al conectar con el servidor.');
                                }
                            });
                        } else {
                            if (reconocimientosContainer.children.length > 1) {
                                reconocimientoItem.remove();
                                actualizarNumeracionReconocimientos();
                                $('#confirm-delete-reconocimiento').fadeOut(300);
                            }
                        }
                    });

                    $('#confirm-reconocimiento-no, #confirm-delete-reconocimiento .popup-close').off('click').on('click', function () {
                        $('#confirm-delete-reconocimiento').fadeOut(300);
                    });

                    $('#confirm-delete-reconocimiento').off('click').on('click', function (e) {
                        if ($(e.target).hasClass('popup-overlay')) {
                            $('#confirm-delete-reconocimiento').fadeOut(300);
                        }
                    });
                }
            });

            function actualizarNumeracionReconocimientos() {
                const reconocimientos = reconocimientosContainer.querySelectorAll('.reconocimiento-item');
                reconocimientos.forEach((item, index) => {
                    item.querySelector('.reconocimiento-header span').textContent = `Reconocimiento ${index + 1}`;

                    if (isMobile && index > 0) {
                        const toggle = item.previousElementSibling;
                        if (toggle && toggle.classList.contains('collapse-toggle')) {
                            toggle.querySelector('span').textContent = `Reconocimiento ${index + 1}`;
                        }
                    }

                    const inputs = item.querySelectorAll('input, textarea');
                    inputs.forEach(input => {
                        const name = input.name;
                        const newName = name.replace(/\[\d+\]/, `[${index}]`);
                        input.name = newName;
                    });

                    const tituloInput = item.querySelector('input[id^="titulo-reconocimiento-"]');
                    const fechaInput = item.querySelector('input[id^="fecha-reconocimiento-"]');
                    const descripcionTextarea = item.querySelector('textarea[id^="descripcion-reconocimiento-"]');
                    const tituloLabel = item.querySelector('label[for^="titulo-reconocimiento-"]');
                    const fechaLabel = item.querySelector('label[for^="fecha-reconocimiento-"]');
                    const descripcionLabel = item.querySelector('label[for^="descripcion-reconocimiento-"]');
                    const errorTitulo = item.querySelector('div[id^="error-titulo-reconocimiento-"]');
                    const errorFecha = item.querySelector('div[id^="error-fecha-reconocimiento-"]');

                    if (tituloInput) {
                        tituloInput.id = `titulo-reconocimiento-${index + 1}`;
                    }
                    if (fechaInput) {
                        fechaInput.id = `fecha-reconocimiento-${index + 1}`;
                        flatpickr(`#fecha-reconocimiento-${index + 1}`, {
                            dateFormat: "d/m/Y",
                            locale: "es",
                            allowInput: true,
                            maxDate: "today"
                        });
                    }
                    if (descripcionTextarea) {
                        descripcionTextarea.id = `descripcion-reconocimiento-${index + 1}`;
                    }
                    if (tituloLabel) {
                        tituloLabel.setAttribute('for', `titulo-reconocimiento-${index + 1}`);
                    }
                    if (fechaLabel) {
                        fechaLabel.setAttribute('for', `fecha-reconocimiento-${index + 1}`);
                    }
                    if (descripcionLabel) {
                        descripcionLabel.setAttribute('for', `descripcion-reconocimiento-${index + 1}`);
                    }
                    if (errorTitulo) {
                        errorTitulo.id = `error-titulo-reconocimiento-${index + 1}`;
                    }
                    if (errorFecha) {
                        errorFecha.id = `error-fecha-reconocimiento-${index + 1}`;
                    }
                });
                contadorReconocimientos = reconocimientos.length;
            }

            // Educación
            const educacionContainer = document.getElementById('educacion-container');
            const btnAgregarEducacion = document.getElementById('agregar-educacion');
            let contadorEducacion = <?php echo count($educaciones) ?: 1; ?>;

            function crearNuevaEducacion() {
                contadorEducacion++;
                const nuevaEducacion = document.createElement('div');
                nuevaEducacion.className = 'educacion-item';
                nuevaEducacion.dataset.id = '0';

                if (isMobile) {
                    const collapseWrapper = document.createElement('div');
                    collapseWrapper.className = 'educacion-collapse';

                    const collapseToggle = document.createElement('div');
                    collapseToggle.className = 'collapse-toggle';
                    collapseToggle.innerHTML = `<span>Educación ${contadorEducacion}</span><i class="fas fa-chevron-down"></i>`;

                    nuevaEducacion.className += ' collapse-content';

                    collapseWrapper.appendChild(collapseToggle);
                    collapseWrapper.appendChild(nuevaEducacion);
                    educacionContainer.appendChild(collapseWrapper);
                } else {
                    educacionContainer.appendChild(nuevaEducacion);
                }

                nuevaEducacion.innerHTML = `
    <div class="educacion-header">
        <span>Educación ${contadorEducacion}</span>
        <button type="button" class="remove-educacion" aria-label="Eliminar esta entrada de educación">×</button>
    </div>
    <div class="form-row">
        <div class="form-group">
            <label for="titulo-${contadorEducacion}">Título *</label>
            <input type="text" id="titulo-${contadorEducacion}" name="educacion[${contadorEducacion - 1}][titulo]" placeholder="Introducir título" class="form-input" aria-describedby="titulo-help-${contadorEducacion}">
            <small id="titulo-help-${contadorEducacion}" class="form-text">Por ejemplo: Licenciatura en Ingeniería</small>
            <div class="error-mensaje" id="error-titulo-${contadorEducacion}" style="display: none;">El título es obligatorio</div>
        </div>
        <div class="form-group">
            <label for="nivel-${contadorEducacion}">Nivel de estudios *</label>
            <select id="nivel-${contadorEducacion}" name="educacion[${contadorEducacion - 1}][nivel]" class="form-input" aria-describedby="nivel-help-${contadorEducacion}">
                <option value="">Seleccionar nivel</option>
                <option value="licenciatura">Licenciatura</option>
                <option value="maestria">Maestría</option>
                <option value="doctorado">Doctorado</option>
                <option value="tec">Técnico</option>
                <option value="bachillerato">Bachillerato</option>
                <option value="certificacion">Certificación</option>
            </select>
            <small id="nivel-help-${contadorEducacion}" class="form-text">Selecciona el nivel de estudios alcanzado</small>
            <div class="error-mensaje" id="error-nivel-${contadorEducacion}" style="display: none;">El nivel de estudios es obligatorio</div>
        </div>
        <div class="form-group">
            <label for="fecha-desde-${contadorEducacion}">Desde *</label>
            <input type="text" id="fecha-desde-${contadorEducacion}" name="educacion[${contadorEducacion - 1}][fecha_desde]" class="form-input datepicker" placeholder="DD/MM/YYYY" aria-describedby="fecha-desde-help-${contadorEducacion}">
            <small id="fecha-desde-help-${contadorEducacion}" class="form-text">Fecha de inicio (formato DD/MM/YYYY)</small>
            <div class="error-mensaje" id="error-fecha-desde-${contadorEducacion}" style="display: none;">La fecha de inicio es obligatoria</div>
        </div>
        <div class="form-group">
            <label for="fecha-hasta-${contadorEducacion}">Hasta</label>
            <input type="text" id="fecha-hasta-${contadorEducacion}" name="educacion[${contadorEducacion - 1}][fecha_hasta]" class="form-input datepicker" placeholder="DD/MM/YYYY" aria-describedby="fecha-hasta-help-${contadorEducacion}">
            <small id="fecha-hasta-help-${contadorEducacion}" class="form-text">Fecha de fin (dejar vacío si estudias actualmente)</small>
        </div>
        <div class="form-group ancho-completo checkbox-group">
            <input type="checkbox" id="estudia-actualmente-${contadorEducacion}" name="educacion[${contadorEducacion - 1}][estudia_actualmente]" value="1" aria-describedby="estudia-actualmente-help-${contadorEducacion}">
            <label for="estudia-actualmente-${contadorEducacion}">Selecciona si estudias actualmente</label>
            <small id="estudia-actualmente-help-${contadorEducacion}" class="form-text">Marca si estás estudiando actualmente</small>
        </div>
        <input type="hidden" name="educacion[${contadorEducacion - 1}][id]" value="0">
    </div>
`;

                flatpickr(`#fecha-desde-${contadorEducacion}`, {
                    dateFormat: "d/m/Y",
                    locale: "es",
                    allowInput: true,
                    maxDate: "today"
                });
                flatpickr(`#fecha-hasta-${contadorEducacion}`, {
                    dateFormat: "d/m/Y",
                    locale: "es",
                    allowInput: true,
                    maxDate: "today"
                });

                const checkbox = nuevaEducacion.querySelector(`#estudia-actualmente-${contadorEducacion}`);
                const fechaHastaInput = nuevaEducacion.querySelector(`#fecha-hasta-${contadorEducacion}`);
                checkbox.addEventListener('change', function () {
                    fechaHastaInput.disabled = this.checked;
                    if (this.checked) {
                        fechaHastaInput.value = '';
                    }
                });
            }

            btnAgregarEducacion.addEventListener('click', crearNuevaEducacion);

            educacionContainer.addEventListener('click', function (e) {
                if (e.target.classList.contains('remove-educacion')) {
                    let educacionItem;

                    if (isMobile) {
                        educacionItem = e.target.closest('.educacion-collapse') || e.target.closest('.educacion-item');
                    } else {
                        educacionItem = e.target.closest('.educacion-item');
                    }

                    const educacionId = educacionItem.dataset.id;

                    $('#confirm-delete-educacion').fadeIn(300);
                    $('#confirm-educacion-yes').off('click').on('click', function () {
                        if (educacionId && educacionId !== '0') {
                            $.ajax({
                                url: 'procesar_perfil.php',
                                method: 'POST',
                                data: { eliminar_educacion: educacionId },
                                dataType: 'json',
                                success: function (response) {
                                    if (response.success) {
                                        educacionItem.remove();
                                        actualizarNumeracionEducacion();
                                        $('#confirm-delete-educacion').fadeOut(300);
                                    } else {
                                        alert(response.error || 'Error al eliminar la educación.');
                                    }
                                },
                                error: function () {
                                    alert('Error al conectar con el servidor.');
                                }
                            });
                        } else {
                            if (educacionContainer.children.length > 1) {
                                educacionItem.remove();
                                actualizarNumeracionEducacion();
                                $('#confirm-delete-educacion').fadeOut(300);
                            }
                        }
                    });

                    $('#confirm-educacion-no, #confirm-delete-educacion .popup-close').off('click').on('click', function () {
                        $('#confirm-delete-educacion').fadeOut(300);
                    });

                    $('#confirm-delete-educacion').off('click').on('click', function (e) {
                        if ($(e.target).hasClass('popup-overlay')) {
                            $('#confirm-delete-educacion').fadeOut(300);
                        }
                    });
                }
            });

            function actualizarNumeracionEducacion() {
                const educaciones = educacionContainer.querySelectorAll('.educacion-item');
                educaciones.forEach((item, index) => {
                    item.querySelector('.educacion-header span').textContent = `Educación ${index + 1}`;

                    if (isMobile && index > 0) {
                        const toggle = item.previousElementSibling;
                        if (toggle && toggle.classList.contains('collapse-toggle')) {
                            toggle.querySelector('span').textContent = `Educación ${index + 1}`;
                        }
                    }

                    const inputs = item.querySelectorAll('input, textarea, select');
                    inputs.forEach(input => {
                        const name = input.name;
                        const newName = name.replace(/\[\d+\]/, `[${index}]`);
                        input.name = newName;
                    });

                    const tituloInput = item.querySelector('input[id^="titulo-"]');
                    const nivelSelect = item.querySelector('select[id^="nivel-"]');
                    const fechaDesdeInput = item.querySelector('input[id^="fecha-desde-"]');
                    const fechaHastaInput = item.querySelector('input[id^="fecha-hasta-"]');
                    const estudiaActualmenteCheckbox = item.querySelector('input[id^="estudia-actualmente-"]');
                    const descripcionTextarea = item.querySelector('textarea[id^="descripcion-educacion-"]');
                    const tituloLabel = item.querySelector('label[for^="titulo-"]');
                    const nivelLabel = item.querySelector('label[for^="nivel-"]');
                    const fechaDesdeLabel = item.querySelector('label[for^="fecha-desde-"]');
                    const fechaHastaLabel = item.querySelector('label[for^="fecha-hasta-"]');
                    const estudiaActualmenteLabel = item.querySelector('label[for^="estudia-actualmente-"]');
                    const descripcionLabel = item.querySelector('label[for^="descripcion-educacion-"]');
                    const errorTitulo = item.querySelector('div[id^="error-titulo-"]');
                    const errorNivel = item.querySelector('div[id^="error-nivel-"]');
                    const errorFechaDesde = item.querySelector('div[id^="error-fecha-desde-"]');

                    if (tituloInput) {
                        tituloInput.id = `titulo-${index + 1}`;
                    }
                    if (nivelSelect) {
                        nivelSelect.id = `nivel-${index + 1}`;
                    }
                    if (fechaDesdeInput) {
                        fechaDesdeInput.id = `fecha-desde-${index + 1}`;
                        flatpickr(`#fecha-desde-${index + 1}`, {
                            dateFormat: "d/m/Y",
                            locale: "es",
                            allowInput: true,
                            maxDate: "today"
                        });
                    }
                    if (fechaHastaInput) {
                        fechaHastaInput.id = `fecha-hasta-${index + 1}`;
                        flatpickr(`#fecha-hasta-${index + 1}`, {
                            dateFormat: "d/m/Y",
                            locale: "es",
                            allowInput: true,
                            maxDate: "today"
                        });
                    }
                    if (estudiaActualmenteCheckbox) {
                        estudiaActualmenteCheckbox.id = `estudia-actualmente-${index + 1}`;
                    }
                    if (descripcionTextarea) {
                        descripcionTextarea.id = `descripcion-educacion-${index + 1}`;
                    }
                    if (tituloLabel) {
                        tituloLabel.setAttribute('for', `titulo-${index + 1}`);
                    }
                    if (nivelLabel) {
                        nivelLabel.setAttribute('for', `nivel-${index + 1}`);
                    }
                    if (fechaDesdeLabel) {
                        fechaDesdeLabel.setAttribute('for', `fecha-desde-${index + 1}`);
                    }
                    if (fechaHastaLabel) {
                        fechaHastaLabel.setAttribute('for', `fecha-hasta-${index + 1}`);
                    }
                    if (estudiaActualmenteLabel) {
                        estudiaActualmenteLabel.setAttribute('for', `estudia-actualmente-${index + 1}`);
                    }
                    if (descripcionLabel) {
                        descripcionLabel.setAttribute('for', `descripcion-educacion-${index + 1}`);
                    }
                    if (errorTitulo) {
                        errorTitulo.id = `error-titulo-${index + 1}`;
                    }
                    if (errorNivel) {
                        errorNivel.id = `error-nivel-${index + 1}`;
                    }
                    if (errorFechaDesde) {
                        errorFechaDesde.id = `error-fecha-desde-${index + 1}`;
                    }
                });
                contadorEducacion = educaciones.length;
            }

            // Deshabilitar "Hasta" si "Estudia actualmente" está marcado
            document.querySelectorAll('input[id^="estudia-actualmente-"]').forEach(checkbox => {
                const index = checkbox.id.split('-')[2];
                const fechaHastaInput = document.getElementById(`fecha-hasta-${index}`);
                if (checkbox.checked) {
                    fechaHastaInput.disabled = true;
                    fechaHastaInput.value = '';
                }
                checkbox.addEventListener('change', function () {
                    fechaHastaInput.disabled = this.checked;
                    if (this.checked) {
                        fechaHastaInput.value = '';
                    }
                });
            });

            

            

            const descripcionInput = document.getElementById('descripcion');
            quill.root.innerHTML = <?php echo json_encode(html_entity_decode($perfil['descripcion'] ?? '')); ?>;
            quill.on('text-change', function () {
                descripcionInput.value = quill.root.innerHTML;
            });

            // Validación del formulario de información básica
            const infoBasicaForm = document.querySelector('#info-basica form');
            infoBasicaForm.addEventListener('submit', function (e) {
                let hasError = false;

                

                const nombre = document.getElementById('nombre').value.trim();
                const apellido = document.getElementById('apellido').value.trim();
                const email = document.getElementById('email').value.trim();
                const telefono = document.getElementById('telefono').value.trim();
                const descripcion = quill.root.innerHTML.trim();

                if (!nombre) {
                    document.getElementById('error-nombre').style.display = 'block';
                    hasError = true;
                } else {
                    document.getElementById('error-nombre').style.display = 'none';
                }

                if (!apellido) {
                    document.getElementById('error-apellido').style.display = 'block';
                    hasError = true;
                } else {
                    document.getElementById('error-apellido').style.display = 'none';
                }

                if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    document.getElementById('error-email').style.display = 'block';
                    hasError = true;
                } else {
                    document.getElementById('error-email').style.display = 'none';
                }

                if (!telefono) {
                    document.getElementById('error-telefono').style.display = 'block';
                    hasError = true;
                } else {
                    document.getElementById('error-telefono').style.display = 'none';
                }

                if (!descripcion || descripcion === '<p><br></p>') {
                    document.getElementById('error-descripcion').style.display = 'block';
                    hasError = true;
                } else {
                    document.getElementById('error-descripcion').style.display = 'none';
                }

                

                if (hasError) {
                    e.preventDefault();
                }
            });

            // Validación del formulario de educación
            const educacionForm = document.querySelector('#educacion form');
            educacionForm.addEventListener('submit', function (e) {
                let hasError = false;

                document.querySelectorAll('.educacion-item').forEach((item, index) => {
                    const titulo = document.getElementById(`titulo-${index + 1}`).value.trim();
                    const nivel = document.getElementById(`nivel-${index + 1}`).value;
                    const fechaDesde = document.getElementById(`fecha-desde-${index + 1}`).value.trim();

                    if (!titulo) {
                        document.getElementById(`error-titulo-${index + 1}`).style.display = 'block';
                        hasError = true;
                    } else {
                        document.getElementById(`error-titulo-${index + 1}`).style.display = 'none';
                    }

                    if (!nivel) {
                        document.getElementById(`error-nivel-${index + 1}`).style.display = 'block';
                        hasError = true;
                    } else {
                        document.getElementById(`error-nivel-${index + 1}`).style.display = 'none';
                    }

                    if (!fechaDesde) {
                        document.getElementById(`error-fecha-desde-${index + 1}`).style.display = 'block';
                        hasError = true;
                    } else {
                        document.getElementById(`error-fecha-desde-${index + 1}`).style.display = 'none';
                    }
                });

                if (hasError) {
                    e.preventDefault();
                }
            });

            // Validación del formulario de reconocimientos
            const reconocimientosForm = document.querySelector('#reconocimientos form');
            reconocimientosForm.addEventListener('submit', function (e) {
                let hasError = false;

                document.querySelectorAll('.reconocimiento-item').forEach((item, index) => {
                    const titulo = document.getElementById(`titulo-reconocimiento-${index + 1}`).value.trim();
                    const fecha = document.getElementById(`fecha-reconocimiento-${index + 1}`).value.trim();

                    if (!titulo) {
                        document.getElementById(`error-titulo-reconocimiento-${index + 1}`).style.display = 'block';
                        hasError = true;
                    } else {
                        document.getElementById(`error-titulo-reconocimiento-${index + 1}`).style.display = 'none';
                    }

                    if (!fecha) {
                        document.getElementById(`error-fecha-reconocimiento-${index + 1}`).style.display = 'block';
                        hasError = true;
                    } else {
                        document.getElementById(`error-fecha-reconocimiento-${index + 1}`).style.display = 'none';
                    }
                });

                if (hasError) {
                    e.preventDefault();
                }
            });

            // Idiomas
            const selectIdiomas = document.getElementById('idiomas');
            const idiomasSeleccionados = document.getElementById('idiomas-seleccionados');
            const hiddenIdiomas = document.getElementById('hidden-idiomas');
            const idiomasElegidos = new Set();

            <?php
            $idiomasArray = !empty($perfil['idiomas']) ? explode(',', $perfil['idiomas']) : [];
            foreach ($idiomasArray as $idioma) {
                if (trim($idioma)) {
                    echo "idiomasElegidos.add('" . htmlspecialchars(trim($idioma)) . "');\n";
                }
            }
            ?>

            function actualizarHiddenIdiomas() {
                const idiomasArray = Array.from(idiomasElegidos);
                hiddenIdiomas.value = idiomasArray.join(',');
            }

            idiomasElegidos.forEach(idioma => {
                const option = selectIdiomas.querySelector(`option[value="${idioma}"]`);
                if (option) {
                    const tag = document.createElement('span');
                    tag.className = 'habilidad-tag';
                    tag.innerHTML = `
        ${option.text}
        <span class="remove-tag" data-value="${idioma}" role="button" aria-label="Eliminar idioma ${option.text}">×</span>
    `;
                    idiomasSeleccionados.appendChild(tag);
                }
            });

            selectIdiomas.addEventListener('change', function () {
                const selectedValue = this.value;
                const selectedText = this.options[this.selectedIndex].text;

                if (selectedValue && !idiomasElegidos.has(selectedValue)) {
                    idiomasElegidos.add(selectedValue);

                    const tag = document.createElement('span');
                    tag.className = 'habilidad-tag';
                    tag.innerHTML = `
        ${selectedText}
        <span class="remove-tag" data-value="${selectedValue}" role="button" aria-label="Eliminar idioma ${selectedText}">×</span>
    `;
                    idiomasSeleccionados.appendChild(tag);
                    actualizarHiddenIdiomas();
                }

                this.value = '';
            });

            idiomasSeleccionados.addEventListener('click', function (e) {
                if (e.target.classList.contains('remove-tag')) {
                    const value = e.target.dataset.value;
                    idiomasElegidos.delete(value);
                    e.target.parentElement.remove();
                    actualizarHiddenIdiomas();
                }
            });

            // Inicializar Select2 para universidad y carrera
$('.select2-universidad').select2({
    placeholder: "Seleccione una universidad",
    allowClear: true
});

$('.select2-carrera').select2({
    placeholder: "Seleccione una carrera",
    allowClear: true
});

            // Carga de archivos
            const profileUpload = document.getElementById('profile-upload');
            const btnProfileUpload = document.getElementById('btn-profile-upload');
            const profileFilename = document.getElementById('profile-filename');
            const cvUpload = document.getElementById('cv-upload');
            const btnCvUpload = document.getElementById('btn-cv-upload');
            const cvFilename = document.getElementById('cv-filename');

            btnProfileUpload.addEventListener('click', () => profileUpload.click());
            btnCvUpload.addEventListener('click', () => cvUpload.click());

            profileUpload.addEventListener('change', function () {
                if (this.files.length > 0) {
                    const file = this.files[0];
                    if (file.size > 1000 * 1024) { // 1000kb
                        alert('El archivo es demasiado grande. El tamaño máximo es 1000kb.');
                        this.value = '';
                        return;
                    }
                    if (!['image/jpeg', 'image/png', 'image/gif'].includes(file.type)) {
                        alert('Formato no permitido. Usa JPG, PNG o GIF.');
                        this.value = '';
                        return;
                    }
                    profileFilename.textContent = file.name;
                }
            });

            cvUpload.addEventListener('change', function () {
                if (this.files.length > 0) {
                    const file = this.files[0];
                    if (file.size > 5 * 1024 * 1024) { // 5MB
                        alert('El archivo es demasiado grande. El tamaño máximo es 5MB.');
                        this.value = '';
                        return;
                    }
                    if (!['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'].includes(file.type)) {
                        alert('Formato no permitido. Usa PDF, DOC o DOCX.');
                        this.value = '';
                        return;
                    }
                    cvFilename.textContent = file.name;
                }
            });

            // Eliminar foto
            $('#eliminar-foto').on('click', function () {
                $('#confirm-delete-photo').fadeIn(300);
            });

            $('#confirm-delete-yes').on('click', function () {
                $.ajax({
                    url: 'procesar_perfil.php',
                    method: 'POST',
                    data: { eliminar_foto: true },
                    dataType: 'json',
                    success: function (response) {
                        if (response.success) {
                            $('#profile-filename').html('');
                            $('#confirm-delete-photo').fadeOut(300);
                        } else {
                            alert(response.error || 'Error al eliminar la foto.');
                        }
                    },
                    error: function () {
                        alert('Error al conectar con el servidor.');
                    }
                });
            });

            $('#confirm-delete-no, #confirm-delete-photo .popup-close').on('click', function () {
                $('#confirm-delete-photo').fadeOut(300);
            });

            $('#confirm-delete-photo').on('click', function (e) {
                if ($(e.target).hasClass('popup-overlay')) {
                    $('#confirm-delete-photo').fadeOut(300);
                }
            });

            // Cerrar notificaciones
            $('#popup-notification .popup-close').on('click', function () {
                $('#popup-notification').fadeOut(300);
            });

            $('#popup-notification').on('click', function (e) {
                if ($(e.target).hasClass('popup-overlay')) {
                    $('#popup-notification').fadeOut(300);
                }
            });
        });

//funcionalidd de que al seleccionar runiversidad aparezcan las carreras dinamicamente
document.addEventListener('DOMContentLoaded', function() {

    const carrerasPorUniversidad = {
        'UNISON': ['Arquitectura', 'Ing. Agrónomo', 'Ing. Biomédica', 'Ing. Civil', 'Ing. en Ciencias Ambientales', 'Ing. en Energías Renovables', 'Ing. en Materiales', 'Ing. en Semiconductores', 'Ing. en Sistemas de Información', 'Ing. en Tecnología Electrónica', 'Ing. Industrial y de Sistemas', 'Ing. Mecatrónica', 'Ing. Metalúrgica', 'Ing. Minero', 'Ing. Químico', 'Lic. de Químico en Alimentos', 'Lic. en Administración', 'Lic. en Administración Pública', 'Lic. en Antropología', 'Lic. en Artes Escénicas', 'Lic. en Artes Plásticas', 'Lic. en Biología', 'Lic. en Ciencias de la Computación', 'Lic. en Ciencias de la Comunicación', 'Lic. en Ciencias Genómicas', 'Lic. en Ciencias Nutricionales', 'Lic. en Contaduría Pública', 'Lic. en Cultura Física y Deporte', 'Lic. en Derecho', 'Lic. en Diseño Gráfico', 'Lic. en Economía', 'Lic. en Educación', 'Lic. en Enfermería', 'Lic. en Enseñanza del Inglés', 'Lic. en Finanzas', 'Lic. en Física', 'Lic. en Física Medica', 'Lic. en Fisioterapia', 'Lic. en Geología', 'Lic. en Historia', 'Lic. en Lingüística', 'Lic. en Literaturas Hispánicas', 'Lic. en Logística', 'Lic. en Matemáticas', 'Lic. en Mercadotecnia', 'Lic. en Música', 'Lic. en Negocios y Comercio Internacionales', 'Lic. en Odontología', 'Lic. en Psicología', 'Lic. en Química', 'Lic. en Seguridad Pública', 'Lic. en Sociología', 'Lic. en Sustentabilidad', 'Lic. en Trabajo Social', 'Lic. en Turismo', 'Medicina', 'Médico Veterinario Zootecnista', 'Químico Biólogo Clínico'],
        'ITH': ['Ing. Biomédica', 'Ing. Eléctrica', 'Ing. Electrónica', 'Ing. Industrial', 'Ing. Mecatrónica', 'Ing. Mecánica', 'Ing. Gestión Empresarial', 'Administración', 'Sistemas Computacionales', 'Informática', 'Aeronáutica'],
        'UTH': ['Civil', 'Negocios y Mercadotecnia', ' Mantenimiento Industrial', 'Mecanica', 'Mecatronica', 'Industrial', 'Tecnologías de la información e innovación digital', 'Aeronautica en manufactura ', 'Energía y desarrollo sostenible', 'Gastronomía','Protección Civil'],
        'UVM': ['Civil', 'Electrónica', 'Innovación', 'Matemáticas', 'Sistemas Computacionales', 'Industrial y de Sistemas', 'Mecánica Industrial', 'Mecatrónica', 'Mecatrónica con Enfoque Automotriz', 'Biotecnología', 'Cirujano Dentista', 'Enfermería', 'Fisioterapia', 'Medicina', 'Medicina Veterinaria y Zootecnia', 'Nutrición', 'Psicología', 'Químico Farmacéutico Biotecnólogo', 'Comunicación y Medios Digitales', 'Derecho', 'Educación', 'Lenguas Extranjeras', 'Arquitectura', 'Diseño de la Moda e Industria del Vestido (NABA)', 'Diseño Industrial', 'Diseño Multimedia', 'Diseño y Comunicación Gráfica', 'Administración Turística y Hotelera', 'Gastronomía Internacional', 'Administración de Empresas', 'Administración de Negocios Internacionales', 'Comercio y Logística Internacionales', 'Contaduría Pública y Finanzas', 'Mercadotecnia', 'Mercadotecnia y Publicidad en Entornos Digitales'],
        'TecMilenio': ['Logistica y cadena de suministro', 'Derecho', 'Mecatronica', 'Industrial', 'Mercadotecnia', 'Creacion y desarrollo de empresas', 'Comercio y negocios internacionales', 'Contabilidad y estrategia financiera', 'Administracion de empresas', 'Desarrollo de software', 'Gastronomia internacional', 'Diseño grafico y animacion', 'Psicologia'  ],
        'UDS': ['Gastronomia', 'Criminologia', 'Derecho', 'Cienncias politicas', 'Administracion publica', 'Psicopedagogia', 'Mercadotecnia', 'Contaduria Publica', 'Arquitectura', 'Optometria', 'Diseño de modas', 'Ciencias y tecnicas de la comunicacion', 'comercio exterior y aduanas', 'Relaciones internacionales', 'Logistica de negocios', 'Odontologia', 'Fisioterapia', 'Nutricioon', 'Medicina general', 'Enfermeria', 'Cosmetologia'],
        'ITESM': ['Arquitectura ', 'Industrial y de Sistemas ', ' Mecatrónica ', 'Tecnologías Computacionales ', 'Innovación y Desarrollo', 'Estrategia y Transformación de Negocios ', 'Finanzas ', 'Diseño ', 'Mercadotecnia', 'Negocios Internacionales'],
        'Vizcaya': ['Lic. en Admin. de Empresas ', 'Lic. en Arquitectura', 'Lic. en Ciencias de la Educación', 'Lic. en Comercio Internacional y Aduanas', 'Lic. en Contaduría Pública', 'Lic. en Criminología', 'Lic. en Derecho', 'Lic. en Enfermería', 'Lic. en Fisioterapia', 'Lic. en Gastronomía', 'Lic. en Nutrición', 'Lic. en Odontología', 'Lic. en Psicología'],
        'CEUNO': ['Gastronomía', ' Industrial y de Sistemas', 'Psicología Organizacional', 'Energías Renovables', 'Derecho', 'Ciencias de la Educación', 'Comercio Internacional', 'Mercadotecnia', 'Administración y Gestión empresarial', 'Comunicación y Medios Digitales', 'Criminología', 'Psicología General y Aplicada', 'Contabilidad', 'Pedagogía', ' Desarrollo de Software'  ],
        'UNIDEP': ['Administración de Empresas', 'Administración de Empresas Turísticas', 'Administración de Tecnologías de la Información', 'Ciencias de la Comunicaciónn', 'Comercio Internacional', 'Contaduría Pública', 'Mercadotecnia', 'Derecho', 'Pedagogía', 'Arquitectura', 'Diseño Gráfico', 'Industrial y de Sistemas', 'Sistemas Computacionales', 'Manufactura y Robítica' ],
        'UES': ['Tecnología de alimentos', 'Software', 'Mecatrónica', 'Industrial en manufactura', 'Horticultura', 'Geociencias', 'Biotecnología Acuática', 'Biomedica', 'Ambiental', 'Administración De Empresas', 'Administración De Empresas Turísticas', 'Agro Negocio', 'Comercio Internacional', 'Contaduría', 'Criminología', 'Ecología', 'Enfermería', 'Entrenamiento Deportivo', 'Finanzas E Inversiones', 'Fisioterapia', 'Gestión Y Desarrollo De Negocios', 'Medicina General', 'Nutrición Humana'],
        'UNILIDER': ['Administración de Eempresas', 'Ciencias de la Educación ', 'ContadurÍa y Finanzas', 'Derecho', 'Industrial', 'Negocios Internacionales', 'Psicología'],
        'UNID': ['Industrial y Calidad', ' Software y Sistemas Computacionales', 'Administración Empresarial', 'Contabilidad y Finanzas', 'Derecho y Ciencias Jurídicas', 'Mercadotecnia Estratégica', ' Administración de Empresas', 'Contabilidad Financiera', ' Derecho', 'Industrial y Logística', ' Ejecutiva en Mercadotecnia']
    };

    const universidadSelect = document.getElementById('universidad');
    const carreraSelect = document.getElementById('carrera');
    // Asegúrate que $perfil['carrera'] exista en el scope de PHP donde pongas este script
    const carreraGuardada = <?php echo isset($perfil['carrera']) ? json_encode($perfil['carrera']) : 'null'; ?>;

    function actualizarCarreras() {
        const universidadId = universidadSelect.value;
        const carreras = carrerasPorUniversidad[String(universidadId)] || [];

        carreraSelect.innerHTML = '';

        let defaultOption = document.createElement('option');
        defaultOption.value = "";

        if (universidadId && carreras.length > 0) {
            defaultOption.textContent = "Selecciona una carrera";
            carreraSelect.appendChild(defaultOption);

            carreras.forEach(carrera => {
                let option = document.createElement('option');
                option.value = carrera;
                option.textContent = carrera;
                // Preseleccionar si coincide con la carrera guardada (se hace después de llenar todo)
                option.selected = (carreraGuardada === carrera);
                carreraSelect.appendChild(option);
            });
            carreraSelect.disabled = false;

            

            // Intento adicional para asegurar la selección si la comparación directa falló (raro pero posible)
             if (carreraGuardada) {
                 const optionExists = Array.from(carreraSelect.options).some(opt => opt.value === carreraGuardada);
                 if (optionExists) {
                     carreraSelect.value = carreraGuardada;
                 }
            }


        } else if (universidadId) {
            defaultOption.textContent = "No hay carreras definidas";
            carreraSelect.appendChild(defaultOption);
            carreraSelect.disabled = true;
        } else {
            defaultOption.textContent = "Selecciona universidad";
            carreraSelect.appendChild(defaultOption);
            carreraSelect.disabled = true;
        }
    }

    if (universidadSelect) {
        universidadSelect.addEventListener('change', actualizarCarreras);
    }

    // Llamar al cargar la página para establecer el estado inicial
    if (carreraSelect && universidadSelect) {
       actualizarCarreras();
    }

});

// Guardar universidad y carrera en localStorage al darle click en publicar
document.querySelector('button[name="guardar_info_basica"]').addEventListener('click', function() {
    const universidad = document.getElementById('universidad').value;
    const carrera = document.getElementById('carrera').value;
    
    if (universidad) {
        localStorage.setItem('selectedUniversidad', universidad);
    }
    
    if (carrera) {
        localStorage.setItem('selectedCarrera', carrera);
    }
});

// Cargar valores guardados al iniciar la página
document.addEventListener('DOMContentLoaded', function() {
    const savedUniversidad = localStorage.getItem('selectedUniversidad');
    const savedCarrera = localStorage.getItem('selectedCarrera');
    
    const universidadSelect = document.getElementById('universidad');
    const carreraSelect = document.getElementById('carrera');
    
    if (savedUniversidad && universidadSelect) {
        universidadSelect.value = savedUniversidad;
        // Trigger the change event to load the corresponding careers
        const event = new Event('change');
        universidadSelect.dispatchEvent(event);
    }
    
    // We need to set the carrera value after the careers have been loaded
    if (savedCarrera && carreraSelect) {
        // Use setTimeout to ensure the careers have been loaded
        setTimeout(() => {
            carreraSelect.value = savedCarrera;
        }, 100);
    }
});

// Función para contar palabras
function countWords(text) {
    const cleanText = text.replace(/<[^>]*>?/gm, '').trim();
    return cleanText ? cleanText.split(/\s+/).length : 0;
}

// Actualizar contador y validaciones
function updateWordCount() {
    const text = quill.root.innerHTML;
    const wordCount = countWords(text);
    const remainingWords = 200 - wordCount;
    
    $('#word-count-display').html(`Palabras: ${wordCount}/200`);
    
    if (remainingWords < 0) {
        $('#word-count-display').css('color', '#dc2626');
        return false;
    }
    
    $('#word-count-display').css('color', '#666');
    return true;
}

// Inicializar Quill con el contador
const quill = new Quill('#editor', {
    theme: 'snow',
    modules: {
        toolbar: [
            ['bold', 'italic', 'underline'],
            ['link'],
            [{ 'list': 'ordered' }, { 'list': 'bullet' }],
            ['clean']
        ]
    },
    placeholder: 'Escribe tu descripción aquí...'
});

// Cargar contenido existente
quill.root.innerHTML = <?php echo json_encode(html_entity_decode($perfil['descripcion'] ?? '')); ?>;
updateWordCount(); // Actualizar contador inicial

// Escuchar cambios en el editor
quill.on('text-change', function() {
    const isValid = updateWordCount();
    $('#descripcion').val(quill.root.innerHTML);
    
    if (!isValid) {
        $('#error-descripcion').show();
    } else {
        $('#error-descripcion').hide();
    }
});

// Validar al enviar el formulario
$('form').on('submit', function(e) {
    const wordCount = countWords(quill.root.innerHTML);
    
    if (wordCount > 200) {
        e.preventDefault();
        alert('La descripción no debe exceder 200 palabras');
        return false;
    }
    
    if (quill.root.innerHTML.trim() === '<p><br></p>') {
        $('#error-descripcion').show();
        e.preventDefault();
        return false;
    }
});

// HABILIDADES TÉCNICAS
const selectHabilidadesTecnicas = document.getElementById('habilidades-tecnicas-select');
const habilidadesTecnicasSeleccionadas = document.getElementById('habilidades-tecnicas-seleccionadas');
const hiddenHabilidadesTecnicas = document.getElementById('hidden-habilidades-tecnicas');
const habilidadesTecnicasElegidas = new Set();

// Inicializar con las habilidades técnicas guardadas en PHP
<?php foreach ($habilidades_tecnicas as $habilidad): ?>
    habilidadesTecnicasElegidas.add('<?php echo htmlspecialchars($habilidad['habilidad']); ?>');
    (function() {
        const tag = document.createElement('span');
        tag.className = 'habilidad-tag';
        tag.innerHTML = `<?php echo htmlspecialchars($habilidad['habilidad']); ?> <span class="remove-habilidad-tecnica" data-value="<?php echo htmlspecialchars($habilidad['habilidad']); ?>" data-id="<?php echo $habilidad['id']; ?>" role="button" aria-label="Eliminar habilidad técnica <?php echo htmlspecialchars($habilidad['habilidad']); ?>">×</span>`;
        habilidadesTecnicasSeleccionadas.appendChild(tag);
    })();
<?php endforeach; ?>

function actualizarHiddenHabilidadesTecnicas() {
    const habilidadesArray = Array.from(habilidadesTecnicasElegidas);
    hiddenHabilidadesTecnicas.value = habilidadesArray.join(',');
}
actualizarHiddenHabilidadesTecnicas();

selectHabilidadesTecnicas.addEventListener('change', function () {
    const selectedValue = this.value;
    const selectedText = this.options[this.selectedIndex].text;

    if (selectedValue && !habilidadesTecnicasElegidas.has(selectedValue)) {
        habilidadesTecnicasElegidas.add(selectedValue);

        const tag = document.createElement('span');
        tag.className = 'habilidad-tag';
        tag.innerHTML = `
            ${selectedText}
            <span class="remove-habilidad-tecnica" data-value="${selectedValue}" role="button" aria-label="Eliminar habilidad técnica ${selectedText}">×</span>
        `;
        habilidadesTecnicasSeleccionadas.appendChild(tag);
        actualizarHiddenHabilidadesTecnicas();
    }

    this.value = '';
});

habilidadesTecnicasSeleccionadas.addEventListener('click', function (e) {
    if (e.target.classList.contains('remove-habilidad-tecnica')) {
        const value = e.target.dataset.value;
        habilidadesTecnicasElegidas.delete(value);
        e.target.parentElement.remove();
        actualizarHiddenHabilidadesTecnicas();
    }
});


    </script>
</body>

</html>