<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start the session


// Start output buffering to prevent headers already sent issues
ob_start();

require_once 'functions.php';

// Verificar si el usuario ha iniciado sesión (empresa) o si es acceso administrativo
$es_admin = false;
$es_empresa = false;

if (isset($_SESSION['usuario_id'])) {
    // Usuario con sesión normal (empresa)
    $usuario_id = (int)$_SESSION['usuario_id'];
    $conexion = conectarDB();
    if (!$conexion) {
        ob_end_clean();
        die("Error al conectar a la base de datos.");
    }

    // Verificar que el usuario sea una empresa
    $query = "SELECT id FROM registro_usuarios WHERE id = ? AND tipo_usuario = 'empresa'";
    $stmt = $conexion->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $usuario_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $es_empresa = $result->num_rows > 0;
        }
        $stmt->close();
    }
    $conexion->close();
} elseif (isset($_SESSION['admin_id'])) {
    // Acceso administrativo
    $es_admin = true;
} else {
    // Sin sesión válida, verificar si es posible acceso directo administrativo
    // Para permitir acceso desde admin sin requerir sesión específica
    $es_admin = true; // Permitir acceso temporal para administradores
}

// Si no es empresa ni admin, denegar acceso
if (!$es_empresa && !$es_admin) {
    ob_end_clean();
    if (file_exists('login_y_registro.php')) {
        header("Location: login_y_registro.php");
        exit;
    } else {
        die("Error: Acceso denegado. Solo las empresas registradas y administradores pueden ver los perfiles de los alumnos.");
    }
}

// Depurar el valor de $_GET['usuario_id']
if (!isset($_GET['usuario_id'])) {
    ob_end_clean();
    die("Error: El parámetro 'usuario_id' no está presente en la URL. Asegúrate de incluir un ID de alumno válido, por ejemplo: perfil_alumno.php?usuario_id=1");
}
if (!is_numeric($_GET['usuario_id'])) {
    ob_end_clean();
    die("Error: El parámetro 'usuario_id' debe ser un valor numérico. Valor recibido: " . htmlspecialchars($_GET['usuario_id']));
}

$usuario_id_alumno = (int)$_GET['usuario_id'];

// Validate vacante_id if present
$vacante_id = isset($_GET['vacante_id']) && is_numeric($_GET['vacante_id']) ? (int)$_GET['vacante_id'] : null;

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    ob_end_clean();
    die("Error al conectar a la base de datos.");
}

// Verificar que el usuario es un alumno
$query = "SELECT id FROM registro_usuarios WHERE id = ? AND tipo_usuario = 'alumno'";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    ob_end_clean();
    die("Error al preparar la consulta (verificar tipo usuario): " . $conexion->error);
}
$stmt->bind_param("i", $usuario_id_alumno);
if (!$stmt->execute()) {
    ob_end_clean();
    die("Error al ejecutar la consulta (verificar tipo usuario): " . $stmt->error);
}
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    ob_end_clean();
    echo "Usuario no encontrado o no es un alumno.";
    exit;
}
$stmt->close();

// Obtener los datos del perfil del alumno
$query = "SELECT * FROM perfil_infob WHERE usuario_id = ?";
$stmt = $conexion->prepare($query);
if (!$stmt) {
    ob_end_clean();
    die("Error al preparar la consulta (perfil alumno): " . $conexion->error);
}
$stmt->bind_param("i", $usuario_id_alumno);
if (!$stmt->execute()) {
    ob_end_clean();
    die("Error al ejecutar la consulta (perfil alumno): " . $stmt->error);
}
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conexion->close();
    ob_end_clean();
    echo "Perfil del alumno no encontrado.";
    exit;
}

$alumno = $result->fetch_assoc();
$stmt->close();
$conexion->close();

// Determinar la URL de regreso
$url_regreso = 'mis-vacantes.php';
$texto_regreso = 'mis vacantes';

if ($vacante_id) {
    if ($es_admin) {
        $url_regreso = 'admin-candidatos-vacantes.php?vacante_id=' . $vacante_id;
        $texto_regreso = 'candidatos';
    } else {
        $url_regreso = 'solicitudes_de_alumnos.php?vacante_id=' . $vacante_id;
        $texto_regreso = 'solicitudes';
    }
} elseif ($es_admin) {
    $url_regreso = 'panel-admin.php';
    $texto_regreso = 'panel admin';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfil de <?php echo htmlspecialchars(($alumno['nombre'] ?? '') . ' ' . ($alumno['apellido'] ?? '')); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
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

        .sidebar:hover + .contenedor-principal {
            left: 250px;
        }

        /* Header */
        .header {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
            position: relative;
        }

        .header h1 {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
        }

        .admin-badge {
            background: linear-gradient(135deg, #dc2626, #991b1b);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: absolute;
            top: 20px;
            right: 30px;
        }

        /* Contenedor del perfil */
        .perfil-contenedor {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 25px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
        }

        .perfil-contenedor:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        /* Información del perfil */
        .info-row {
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e0e7ff;
            display: flex;
            flex-wrap: wrap;
        }

        .info-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .info-label {
            font-weight: 600;
            color: #2563eb;
            min-width: 150px;
        }

        .info-value {
            color: #000000;
            flex: 1;
        }

        .info-value a {
            color: #2563eb;
            text-decoration: none;
            transition: color 0.2s;
        }

        .info-value a:hover {
            color: #1d4ed8;
            text-decoration: underline;
        }

        .info-value.empty {
            color: #6b7280;
            font-style: italic;
        }

        /* Botón volver */
        .botones {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }

        .btn-volver {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #2563eb;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 14px;
            text-decoration: none;
            transition: all 0.25s;
            box-shadow: 0 4px 6px rgba(37, 99, 235, 0.3);
        }

        .btn-volver:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 6px 10px rgba(37, 99, 235, 0.4);
        }

        .btn-volver.admin {
            background: #6b7280;
        }

        .btn-volver.admin:hover {
            background: #4b5563;
        }

        /* Mobile styles */
        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 15px 10px;
                width: 100%;
            }

            .header {
                padding: 15px;
                margin-bottom: 15px;
            }

            .header h1 {
                font-size: 1.4rem;
                padding-right: 80px;
            }

            .admin-badge {
                top: 15px;
                right: 15px;
            }

            .perfil-contenedor {
                padding: 15px;
                margin-bottom: 15px;
            }

            .perfil-contenedor:hover {
                transform: none;
            }

            .info-row {
                flex-direction: column;
                gap: 5px;
            }

            .info-label {
                min-width: 100%;
                font-size: 0.9rem;
            }

            .info-value {
                font-size: 0.9rem;
            }

            .botones {
                justify-content: center;
            }

            .btn-volver {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <?php if ($es_empresa): ?>
        <?php include './sidebar.php'; ?>
    <?php endif; ?>
    
    <div class="contenedor-principal">
        <!-- Header -->
        <div class="header">
            <?php if ($es_admin): ?>
                <span class="admin-badge">Admin</span>
            <?php endif; ?>
            <h1>Perfil de <?php echo htmlspecialchars(($alumno['nombre'] ?? 'Sin nombre') . ' ' . ($alumno['apellido'] ?? 'Sin apellido')); ?></h1>
        </div>

        <!-- Contenedor del perfil -->
        <div class="perfil-contenedor">
            <div class="info-row">
                <div class="info-label">Nombre:</div>
                <div class="info-value <?php echo empty($alumno['nombre']) ? 'empty' : ''; ?>">
                    <?php echo htmlspecialchars($alumno['nombre'] ?? 'No especificado'); ?>
                </div>
            </div>
            
            <div class="info-row">
                <div class="info-label">Apellido:</div>
                <div class="info-value <?php echo empty($alumno['apellido']) ? 'empty' : ''; ?>">
                    <?php echo htmlspecialchars($alumno['apellido'] ?? 'No especificado'); ?>
                </div>
            </div>
            
            <div class="info-row">
                <div class="info-label">Email:</div>
                <div class="info-value <?php echo empty($alumno['email']) ? 'empty' : ''; ?>">
                    <?php echo htmlspecialchars($alumno['email'] ?? 'No especificado'); ?>
                </div>
            </div>
            
            <div class="info-row">
                <div class="info-label">Teléfono:</div>
                <div class="info-value <?php echo empty($alumno['telefono']) ? 'empty' : ''; ?>">
                    <?php 
                    if (!empty($alumno['telefono'])) {
                        echo htmlspecialchars(($alumno['codigo_pais'] ?? '') . ' ' . $alumno['telefono']);
                    } else {
                        echo 'No especificado';
                    }
                    ?>
                </div>
            </div>
            
            <div class="info-row">
                <div class="info-label">Idiomas:</div>
                <div class="info-value <?php echo empty($alumno['idiomas']) ? 'empty' : ''; ?>">
                    <?php echo htmlspecialchars($alumno['idiomas'] ?? 'No especificado'); ?>
                </div>
            </div>
            
            <div class="info-row">
                <div class="info-label">Universidad:</div>
                <div class="info-value <?php echo empty($alumno['universidad']) ? 'empty' : ''; ?>">
                    <?php echo htmlspecialchars($alumno['universidad'] ?? 'No especificada'); ?>
                </div>
            </div>
            
            <div class="info-row">
                <div class="info-label">Carrera:</div>
                <div class="info-value <?php echo empty($alumno['carrera']) ? 'empty' : ''; ?>">
                    <?php echo htmlspecialchars($alumno['carrera'] ?? 'No especificada'); ?>
                </div>
            </div>
            
            <div class="info-row">
                <div class="info-label">Descripción:</div>
                <div class="info-value <?php echo empty($alumno['descripcion']) ? 'empty' : ''; ?>">
                    <?php echo htmlspecialchars(strip_tags($alumno['descripcion'] ?? 'No disponible')); ?>
                </div>
            </div>
            
            <?php if (!empty($alumno['cv'])): ?>
            <div class="info-row">
                <div class="info-label">CV:</div>
                <div class="info-value">
                    <a href="cv_y_fotos/<?php echo htmlspecialchars($alumno['cv']); ?>" target="_blank">
                        <i class="fas fa-file-pdf"></i> Ver CV
                    </a>
                </div>
            </div>
            <?php else: ?>
            <div class="info-row">
                <div class="info-label">CV:</div>
                <div class="info-value empty">No disponible</div>
            </div>
            <?php endif; ?>

            <?php if (!empty($alumno['foto'])): ?>
            <div class="info-row">
                <div class="info-label">Foto:</div>
                <div class="info-value">
                    <a href="cv_y_fotos/<?php echo htmlspecialchars($alumno['foto']); ?>" target="_blank">
                        <i class="fas fa-image"></i> Ver Foto
                    </a>
                </div>
            </div>
            <?php else: ?>
            <div class="info-row">
                <div class="info-label">Foto:</div>
                <div class="info-value empty">No disponible</div>
            </div>
            <?php endif; ?>

            <div class="botones">
                <a href="<?php echo htmlspecialchars($url_regreso); ?>" class="btn-volver <?php echo $es_admin ? 'admin' : ''; ?>">
                    <i class="fas fa-arrow-left"></i>
                    Volver a <?php echo htmlspecialchars($texto_regreso); ?>
                </a>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
    $(document).ready(function() {
        // Detectar si estamos en móvil
        const isMobile = window.innerWidth <= 768;

        // Solo aplicar el comportamiento del sidebar si no es admin o si existe el sidebar
        if ($('.sidebar').length > 0) {
            // Mover a la derecha cuando el sidebar se abra
            $('.sidebar').hover(
                function() {
                    if (!isMobile) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function() {
                    if (!isMobile) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );
        } else {
            // Sin sidebar (modo admin), centrar contenido
            $('.contenedor-principal').css('left', '0');
        }
    });
    </script>
</body>
</html>
<?php
// End output buffering and flush the output
ob_end_flush();
?>