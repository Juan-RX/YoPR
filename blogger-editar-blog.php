<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Verificar si el usuario ha iniciado sesión como blogger, admin o manager
$tipo_usuario = '';
$usuario_id = null;

if (isset($_SESSION['blogger_id'])) {
    $tipo_usuario = 'blogger';
    $usuario_id = $_SESSION['blogger_id'];
} elseif (isset($_SESSION['admin_id'])) {
    $tipo_usuario = 'admin';
    $usuario_id = $_SESSION['admin_id'];
} elseif (isset($_SESSION['manager_id'])) {
    $tipo_usuario = 'manager';
    $usuario_id = $_SESSION['manager_id'];
} else {
    // Si no hay sesión, redirigir al login correspondiente
    header("Location: login-blogger.php");
    exit;
}

// Incluir los componentes según el tipo de usuario
if ($tipo_usuario === 'blogger') {
    include './userbar-blogger.php';
    include './sidebar-blogger.php';
} elseif ($tipo_usuario === 'admin') {
    include './sidebar-admin.php';
} elseif ($tipo_usuario === 'manager') {
    include './manager-sidebar.php';
}

require_once 'functions.php';

// Obtener ID del blog a editar
$blog_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$blog_id) {
    $_SESSION['error_message'] = "ID de blog no válido.";
    header("Location: mis-blogs.php");
    exit;
}

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    $_SESSION['error_message'] = "Error de conexión a la base de datos.";
    header("Location: mis-blogs.php");
    exit;
}

// Construir consulta según el tipo de usuario
// Si es blogger, solo puede editar sus propios blogs
// Si es admin o manager, puede editar cualquier blog
if ($tipo_usuario === 'blogger') {
    $query = "SELECT b.*, GROUP_CONCAT(be.etiqueta) as etiquetas 
              FROM blogs b 
              LEFT JOIN blog_etiquetas be ON b.id = be.blog_id 
              WHERE b.id = ? AND b.blogger_id = ?
              GROUP BY b.id";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("ii", $blog_id, $usuario_id);
} else {
    // Admin y Manager pueden editar cualquier blog
    $query = "SELECT b.*, GROUP_CONCAT(be.etiqueta) as etiquetas 
              FROM blogs b 
              LEFT JOIN blog_etiquetas be ON b.id = be.blog_id 
              WHERE b.id = ?
              GROUP BY b.id";
    $stmt = $conexion->prepare($query);
    $stmt->bind_param("i", $blog_id);
}

$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_message'] = "Blog no encontrado o no tienes permiso para editarlo.";
    $conexion->close();
    header("Location: mis-blogs.php");
    exit;
}

$blog = $resultado->fetch_assoc();
$stmt->close();
$conexion->close();

// Procesar etiquetas
$etiquetas_array = [];
if (!empty($blog['etiquetas'])) {
    $etiquetas_array = explode(',', $blog['etiquetas']);
}

// Categorías disponibles
$categorias = [
    'Prácticas Profesionales',
    'Entrevistas', 
    'Tendencias',
    'Desarrollo Personal',
    'Networking',
    'Trabajo Remoto',
    'Tecnología',
    'Educación',
    'Emprendimiento'
];

// Obtener mensajes de éxito o error
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : null;
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Obtener fecha actual para establecer mínimo
$fecha_actual = date('Y-m-d\TH:i');
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Artículo - YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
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

        /* Ocultar ventanas emergentes del navbar */
        .modal, .popup, .overlay, .sidebar-modal, .navbar-modal {
            display: none !important;
        }

        .navbar-overlay, .nav-modal, .mobile-nav-overlay {
            display: none !important;
        }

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

        .contenido {
            max-width: 1000px;
            margin: 0 auto;
        }

        .header-seccion {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 20px 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #6b7280;
            font-size: 0.9rem;
        }

        .breadcrumb a {
            color: #2563eb;
            text-decoration: none;
            transition: color 0.2s;
        }

        .breadcrumb a:hover {
            color: #1d4ed8;
        }

        .form-container {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            color: #374151;
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .required {
            color: #ef4444;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.25s;
            background-color: #f8fafc;
        }

        .form-control:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .form-control.large {
            min-height: 100px;
            resize: vertical;
        }

        .file-upload-area {
            border: 2px dashed #e0e7ff;
            border-radius: 10px;
            padding: 2rem;
            text-align: center;
            background-color: #f8fafc;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
        }

        .file-upload-area:hover {
            border-color: #2563eb;
            background-color: #f0f5ff;
        }

        .file-upload-area.dragover {
            border-color: #2563eb;
            background-color: #e6f0ff;
            transform: scale(1.02);
        }

        .upload-icon {
            font-size: 3rem;
            color: #2563eb;
            margin-bottom: 1rem;
        }

        .upload-text {
            color: #6b7280;
            margin-bottom: 0.5rem;
        }

        .upload-hint {
            font-size: 0.8rem;
            color: #9ca3af;
        }

        .file-input {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .image-preview {
            max-width: 100%;
            max-height: 400px;
            margin-top: 1rem;
            border-radius: 10px;
            display: none;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .tags-input-container {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            padding: 8px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            background-color: #f8fafc;
            min-height: 50px;
            align-items: center;
        }

        .tags-input-container:focus-within {
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .tag-item {
            display: inline-flex;
            align-items: center;
            background-color: #2563eb;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            gap: 0.5rem;
        }

        .tag-remove {
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: bold;
            line-height: 1;
            transition: opacity 0.2s;
        }

        .tag-remove:hover {
            opacity: 0.7;
        }

        .tags-input {
            border: none;
            outline: none;
            flex: 1;
            min-width: 150px;
            padding: 4px;
            background: transparent;
            font-size: 0.9rem;
        }

        .section-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #374151;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .section-title i {
            color: #2563eb;
        }

        .editor-toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            padding: 12px;
            background-color: #f8fafc;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px 10px 0 0;
            border-bottom: none;
        }

        .editor-btn {
            padding: 8px 12px;
            border: 1px solid #e0e7ff;
            background-color: white;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 14px;
            color: #374151;
        }

        .editor-btn:hover {
            background-color: #e6f0ff;
            border-color: #2563eb;
            color: #2563eb;
        }

        .editor-content {
            min-height: 400px;
            padding: 20px;
            border: 1.5px solid #e0e7ff;
            border-radius: 0 0 10px 10px;
            background-color: white;
            font-size: 15px;
            line-height: 1.8;
            color: #374151;
        }

        .editor-content:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
        }

        .editor-content:empty:before {
            content: attr(placeholder);
            color: #9ca3af;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(37, 99, 235, 0.3);
        }

        .btn-secondary {
            background-color: #6b7280;
            color: white;
        }

        .btn-secondary:hover {
            background-color: #4b5563;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(107, 114, 128, 0.3);
        }

        .btn-outline {
            background-color: white;
            color: #2563eb;
            border: 2px solid #2563eb;
        }

        .btn-outline:hover {
            background-color: #2563eb;
            color: white;
            transform: translateY(-2px);
        }

        .btn-danger {
            background-color: #ef4444;
            color: white;
        }

        .btn-danger:hover {
            background-color: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(239, 68, 68, 0.3);
        }

        .estado-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .estado-publicado {
            background-color: #d1fae5;
            color: #065f46;
        }

        .estado-borrador {
            background-color: #fef3c7;
            color: #92400e;
        }

        .estado-programado {
            background-color: #dbeafe;
            color: #1e40af;
        }

        /* Estilos para programación de publicación */
        .schedule-options {
            display: none;
            margin-top: 1.5rem;
            padding: 1.5rem;
            background-color: #f8fafc;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
        }

        .schedule-options.active {
            display: block;
        }

        .radio-group {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .radio-option {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            background-color: white;
            border: 2px solid #e0e7ff;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .radio-option:hover {
            border-color: #2563eb;
            background-color: #f0f5ff;
        }

        .radio-option input[type="radio"] {
            margin-right: 12px;
            cursor: pointer;
        }

        .radio-option input[type="radio"]:checked + span {
            color: #2563eb;
            font-weight: 600;
        }

        .custom-date-input {
            display: none;
            margin-top: 1rem;
            padding-left: 28px;
        }

        .custom-date-input.active {
            display: block;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 10px;
            }

            .header-seccion {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .titulo {
                font-size: 1.5rem;
            }

            .form-container {
                padding: 20px;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }

            .editor-toolbar {
                padding: 8px;
            }

            .editor-btn {
                padding: 6px 10px;
                font-size: 13px;
            }
        }

        @media print {
            .sidebar, .userbar, .action-buttons, .editor-toolbar {
                display: none !important;
            }

            .contenedor-principal {
                left: 0 !important;
            }
        }
    </style>
</head>

<body>
    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <div>
                    <h1 class="titulo">Editar Artículo</h1>
                    <div class="breadcrumb">
                        <a href="mis-blogs.php">Mis Artículos</a>
                        <i class="fas fa-chevron-right"></i>
                        <span>Editar</span>
                    </div>
                </div>
                <div>
                    <span class="estado-badge estado-<?php echo $blog['estado']; ?>">
                        <?php echo ucfirst($blog['estado']); ?>
                    </span>
                </div>
            </div>

            <form id="blog-form" action="blogger-procesar-editar-blog.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="blog_id" value="<?php echo $blog['id']; ?>">
                <input type="hidden" name="accion" id="accion" value="actualizar">
                <input type="hidden" name="contenido" id="contenido-hidden">
                <input type="hidden" name="tags" id="tags" value='<?php echo json_encode($etiquetas_array); ?>'>
                <input type="hidden" name="fecha_publicacion_programada" id="fecha_publicacion_programada">

                <div class="form-container">
                    <div class="form-group">
                        <label for="titulo">
                            Título del Artículo <span class="required">*</span>
                        </label>
                        <input type="text" 
                               id="titulo" 
                               name="titulo" 
                               class="form-control" 
                               value="<?php echo htmlspecialchars($blog['titulo']); ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label for="categoria">
                            Categoría <span class="required">*</span>
                        </label>
                        <select id="categoria" name="categoria" class="form-control" required>
                            <option value="">Selecciona una categoría</option>
                            <?php foreach ($categorias as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" 
                                        <?php echo ($blog['categoria'] === $cat) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="cover_image">
                            Imagen de Portada
                        </label>
                        <div class="file-upload-area" id="coverUploadArea">
                            <div class="upload-icon">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </div>
                            <p class="upload-text">
                                <strong>Haz clic o arrastra</strong> una imagen aquí para cambiar la portada
                            </p>
                            <p class="upload-hint">
                                Formatos: JPG, PNG, WebP (Máx. 5MB) - Recomendado: 1200x630px
                            </p>
                            <input type="file" 
                                   id="cover_image" 
                                   name="cover_image" 
                                   class="file-input" 
                                   accept="image/jpeg,image/png,image/webp">
                        </div>
                        <?php if (!empty($blog['imagen_portada'])): ?>
                            <img id="coverPreview" 
                                 class="image-preview" 
                                 src="<?php echo htmlspecialchars($blog['imagen_portada']); ?>" 
                                 alt="Portada actual"
                                 style="display: block;">
                            <p style="margin-top: 0.5rem; color: #6b7280; font-size: 0.9rem;">
                                <i class="fas fa-info-circle"></i> Portada actual. Sube una nueva imagen si deseas cambiarla.
                            </p>
                        <?php else: ?>
                            <img id="coverPreview" class="image-preview" alt="Vista previa" style="display: none;">
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label>
                            Etiquetas
                        </label>
                        <div class="tags-input-container" id="tagsContainer">
                            <input type="text" 
                                   class="tags-input" 
                                   id="tagsInput" 
                                   placeholder="Añade etiquetas (presiona Enter o coma)">
                        </div>
                        <small style="color: #6b7280; display: block; margin-top: 0.5rem;">
                            Máximo 10 etiquetas. Ejemplo: #práctica #desarrollo #tecnología
                        </small>
                    </div>
                </div>

                <div class="form-container">
                    <div class="section-title">
                        <i class="fas fa-edit"></i>
                        Contenido del Artículo <span class="required">*</span>
                    </div>

                    <div class="editor-toolbar">
                        <button type="button" class="editor-btn" data-command="bold" title="Negrita (Ctrl+B)">
                            <i class="fas fa-bold"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="italic" title="Cursiva (Ctrl+I)">
                            <i class="fas fa-italic"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="underline" title="Subrayado (Ctrl+U)">
                            <i class="fas fa-underline"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="formatBlock" data-value="h2" title="Título Grande">
                            <i class="fas fa-heading"></i> H2
                        </button>
                        <button type="button" class="editor-btn" data-command="formatBlock" data-value="h3" title="Título Mediano">
                            <i class="fas fa-heading"></i> H3
                        </button>
                        <button type="button" class="editor-btn" data-command="insertUnorderedList" title="Lista con viñetas">
                            <i class="fas fa-list-ul"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="insertOrderedList" title="Lista numerada">
                            <i class="fas fa-list-ol"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="formatBlock" data-value="blockquote" title="Cita">
                            <i class="fas fa-quote-right"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="createLink" title="Insertar enlace">
                            <i class="fas fa-link"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="undo" title="Deshacer">
                            <i class="fas fa-undo"></i>
                        </button>
                        <button type="button" class="editor-btn" data-command="redo" title="Rehacer">
                            <i class="fas fa-redo"></i>
                        </button>
                    </div>

                    <div id="contenido" 
                         class="editor-content" 
                         contenteditable="true"><?php echo $blog['contenido']; ?></div>
                </div>

                <div class="form-container">
                    <div class="section-title">
                        <i class="fas fa-calendar-alt"></i>
                        Opciones de Publicación
                    </div>

                    <div class="action-buttons">
                        <?php if ($blog['estado'] === 'borrador'): ?>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane"></i>
                                Publicar Artículo
                            </button>
                            <button type="button" id="saveDraft" class="btn btn-secondary">
                                <i class="fas fa-save"></i>
                                Guardar Cambios
                            </button>
                            <button type="button" id="scheduleBtn" class="btn btn-outline">
                                <i class="fas fa-clock"></i>
                                Programar Publicación
                            </button>
                        <?php elseif ($blog['estado'] === 'programado'): ?>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane"></i>
                                Publicar Ahora
                            </button>
                            <button type="button" id="saveDraft" class="btn btn-secondary">
                                <i class="fas fa-save"></i>
                                Actualizar Artículo
                            </button>
                            <button type="button" id="scheduleBtn" class="btn btn-outline">
                                <i class="fas fa-clock"></i>
                                Reprogramar
                            </button>
                            <button type="button" id="unpublishBtn" class="btn btn-secondary">
                                <i class="fas fa-eye-slash"></i>
                                Volver a Borrador
                            </button>
                        <?php else: ?>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i>
                                Actualizar Artículo
                            </button>
                            <button type="button" id="unpublishBtn" class="btn btn-secondary">
                                <i class="fas fa-eye-slash"></i>
                                Despublicar
                            </button>
                        <?php endif; ?>
                        
                        <button type="button" id="deleteBtn" class="btn btn-danger">
                            <i class="fas fa-trash"></i>
                            Eliminar
                        </button>
                    </div>

                    <!-- Opciones de programación -->
                    <div class="schedule-options" id="scheduleOptions">
                        <div class="radio-group">
                            <label class="radio-option">
                                <input type="radio" name="publish-time" value="2days" checked>
                                <span>Publicar en 2 días</span>
                            </label>

                            <label class="radio-option">
                                <input type="radio" name="publish-time" value="7days">
                                <span>Publicar en 7 días</span>
                            </label>

                            <label class="radio-option">
                                <input type="radio" name="publish-time" value="custom" id="customRadio">
                                <span>Fecha personalizada</span>
                            </label>

                            <div class="custom-date-input" id="customDateInput">
                                <input type="datetime-local" 
                                       id="custom-date" 
                                       class="form-control" 
                                       min="<?php echo $fecha_actual; ?>"
                                       value="<?php echo (!empty($blog['fecha_publicacion']) && $blog['estado'] === 'programado') ? date('Y-m-d\TH:i', strtotime($blog['fecha_publicacion'])) : ''; ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        const blogEstado = '<?php echo $blog['estado']; ?>';
        
        $(document).ready(function() {
            console.log('Sistema inicializado');
            console.log('Estado del blog:', blogEstado);
            
            initEditorToolbar();
            initTagsSystem();
            initCoverImageSystem();
            initScheduleOptions();
            initFormHandlers();
            initDeleteButton();
            
            <?php if ($tipo_usuario === 'blogger'): ?>
            const isPinned = localStorage.getItem('sidebarBloggerPinned') === 'true';
            const isMobile = window.innerWidth <= 768;
            
            if (isPinned && !isMobile) {
                $('.contenedor-principal').css('left', '250px');
            }

            $(document).on('click', '#pinSidebar', function() {
                if (isMobile) return;
                const newPinnedState = $('#sidebar').hasClass('pinned');
                if (newPinnedState) {
                    $('.contenedor-principal').css('left', '250px');
                } else {
                    $('.contenedor-principal').css('left', '70px');
                }
            });

            $('.sidebar').hover(
                function() {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function() {
                    if (!isMobile && !$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );
            <?php endif; ?>
        });

        function initEditorToolbar() {
            const toolbarButtons = document.querySelectorAll('.editor-btn');
            
            toolbarButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    const command = this.dataset.command;
                    const value = this.dataset.value || null;
                    
                    if (command === 'createLink') {
                        const url = prompt('Introduce la URL:');
                        if (url) {
                            document.execCommand(command, false, url);
                        }
                    } else if (command === 'formatBlock') {
                        document.execCommand(command, false, value);
                    } else {
                        document.execCommand(command, false, value);
                    }
                    
                    document.getElementById('contenido').focus();
                });
            });

            const editor = document.getElementById('contenido');
            editor.addEventListener('focus', function() {
                if (this.textContent.trim() === '' && !this.innerHTML.includes('<')) {
                    this.innerHTML = '';
                }
            });
        }

        function initScheduleOptions() {
            const scheduleBtn = document.getElementById('scheduleBtn');
            const scheduleOptions = document.getElementById('scheduleOptions');
            const customRadio = document.getElementById('customRadio');
            const customDateInput = document.getElementById('customDateInput');

            if (scheduleBtn) {
                scheduleBtn.addEventListener('click', function() {
                    scheduleOptions.classList.toggle('active');
                });
            }

            if (customRadio) {
                customRadio.addEventListener('change', function() {
                    if (this.checked) {
                        customDateInput.classList.add('active');
                    }
                });
            }

            document.querySelectorAll('input[name="publish-time"]').forEach(radio => {
                radio.addEventListener('change', function() {
                    if (this.value !== 'custom') {
                        customDateInput.classList.remove('active');
                    }
                });
            });
        }

        function initTagsSystem() {
            const tagsContainer = document.getElementById('tagsContainer');
            const tagsInput = document.getElementById('tagsInput');
            const hiddenTagsInput = document.getElementById('tags');
            let tags = [];

            // Cargar etiquetas existentes
            try {
                const existingTags = JSON.parse(hiddenTagsInput.value);
                if (Array.isArray(existingTags) && existingTags.length > 0) {
                    tags = existingTags;
                    renderTags();
                }
            } catch (e) {
                tags = [];
            }

            tagsInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ',') {
                    e.preventDefault();
                    addTag(this.value.trim());
                    this.value = '';
                }
            });

            tagsInput.addEventListener('blur', function() {
                if (this.value.trim()) {
                    addTag(this.value.trim());
                    this.value = '';
                }
            });

            function addTag(tagText) {
                if (tagText && !tags.includes(tagText) && tags.length < 10) {
                    tags.push(tagText);
                    renderTags();
                    updateHiddenInput();
                }
            }

            window.removeTag = function(tagToRemove) {
                tags = tags.filter(tag => tag !== tagToRemove);
                renderTags();
                updateHiddenInput();
            };

            function renderTags() {
                const existingTags = tagsContainer.querySelectorAll('.tag-item');
                existingTags.forEach(tag => tag.remove());

                tags.forEach(tag => {
                    const tagElement = document.createElement('div');
                    tagElement.className = 'tag-item';
                    tagElement.innerHTML = `
                        <span>#${tag}</span>
                        <span class="tag-remove" onclick="removeTag('${tag}')">×</span>
                    `;
                    tagsContainer.insertBefore(tagElement, tagsInput);
                });
            }

            function updateHiddenInput() {
                hiddenTagsInput.value = JSON.stringify(tags);
            }
        }

        // Sistema de imagen de portada
        function initCoverImageSystem() {
            const coverUploadArea = document.getElementById('coverUploadArea');
            const coverInput = document.getElementById('cover_image');
            const coverPreview = document.getElementById('coverPreview');

            coverInput.addEventListener('change', function(e) {
                handleImageUpload(e.target.files[0], coverPreview);
            });

            coverUploadArea.addEventListener('dragover', function(e) {
                e.preventDefault();
                this.classList.add('dragover');
            });

            coverUploadArea.addEventListener('dragleave', function() {
                this.classList.remove('dragover');
            });

            coverUploadArea.addEventListener('drop', function(e) {
                e.preventDefault();
                this.classList.remove('dragover');
                const file = e.dataTransfer.files[0];
                if (file && file.type.startsWith('image/')) {
                    coverInput.files = e.dataTransfer.files;
                    handleImageUpload(file, coverPreview);
                }
            });

            function handleImageUpload(file, previewElement) {
                if (file) {
                    if (file.size > 5 * 1024 * 1024) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Archivo muy grande',
                            text: 'La imagen no puede ser mayor a 5MB',
                        });
                        return;
                    }

                    const reader = new FileReader();
                    reader.onload = function(e) {
                        previewElement.src = e.target.result;
                        previewElement.style.display = 'block';
                    };
                    reader.readAsDataURL(file);
                }
            }
        }

        // Gestión de formulario
        function initFormHandlers() {
            const form = document.getElementById('blog-form');
            
            // Botón principal de submit
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                
                if (blogEstado === 'borrador') {
                    handleSubmit('publicar');
                } else if (blogEstado === 'programado') {
                    handleSubmit('publicar');
                } else {
                    handleSubmit('actualizar');
                }
            });

            // Botón guardar borrador / actualizar
            const saveDraftBtn = document.getElementById('saveDraft');
            if (saveDraftBtn) {
                saveDraftBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    handleSubmit('actualizar');
                });
            }

            // Botón programar
            const scheduleBtn = document.getElementById('scheduleBtn');
            if (scheduleBtn) {
                scheduleBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const scheduleOptions = document.getElementById('scheduleOptions');
                    if (scheduleOptions.classList.contains('active')) {
                        handleSubmit('programado');
                    }
                });
            }

            // Botón despublicar
            const unpublishBtn = document.getElementById('unpublishBtn');
            if (unpublishBtn) {
                unpublishBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    handleUnpublish();
                });
            }

            function handleSubmit(action) {
                console.log('Enviando formulario con acción:', action);
                
                const editorContent = document.getElementById('contenido');
                const hiddenContent = document.getElementById('contenido-hidden');
                hiddenContent.value = editorContent.innerHTML;

                document.getElementById('accion').value = action;

                // Calcular fecha de publicación programada
                if (action === 'programado') {
                    const publishTime = document.querySelector('input[name="publish-time"]:checked').value;
                    let scheduledDate = new Date();

                    switch(publishTime) {
                        case '2days':
                            scheduledDate.setDate(scheduledDate.getDate() + 2);
                            break;
                        case '7days':
                            scheduledDate.setDate(scheduledDate.getDate() + 7);
                            break;
                        case 'custom':
                            const customDate = document.getElementById('custom-date').value;
                            if (!customDate) {
                                Swal.fire({
                                    icon: 'warning',
                                    title: 'Fecha requerida',
                                    text: 'Por favor, selecciona una fecha y hora para programar la publicación.',
                                });
                                return;
                            }
                            scheduledDate = new Date(customDate);
                            break;
                    }

                    const formattedDate = scheduledDate.getFullYear() + '-' +
                                        String(scheduledDate.getMonth() + 1).padStart(2, '0') + '-' +
                                        String(scheduledDate.getDate()).padStart(2, '0') + ' ' +
                                        String(scheduledDate.getHours()).padStart(2, '0') + ':' +
                                        String(scheduledDate.getMinutes()).padStart(2, '0') + ':00';

                    document.getElementById('fecha_publicacion_programada').value = formattedDate;
                }

                const titulo = document.getElementById('titulo').value.trim();
                const categoria = document.getElementById('categoria').value;
                const contenido = hiddenContent.value.trim();

                if (!titulo || !categoria || !contenido) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Campos requeridos',
                        text: 'Por favor, completa todos los campos obligatorios.',
                    });
                    return;
                }

                const textContent = editorContent.textContent || editorContent.innerText || '';
                if (textContent.trim().length < 100) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Contenido insuficiente',
                        text: 'El contenido debe tener al menos 100 caracteres.',
                    });
                    return;
                }

                const actionText = action === 'publicar' ? 'Publicando artículo...' : 
                                 action === 'programado' ? 'Programando artículo...' : 
                                 'Actualizando artículo...';

                Swal.fire({
                    title: actionText,
                    text: 'Por favor espera',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                console.log('Datos a enviar:', {
                    titulo: titulo,
                    categoria: categoria,
                    contenido: contenido,
                    accion: action,
                    fecha_programada: document.getElementById('fecha_publicacion_programada').value,
                    tags: document.getElementById('tags').value
                });

                form.submit();
            }

            function handleUnpublish() {
                Swal.fire({
                    title: '¿Despublicar artículo?',
                    text: 'El artículo volverá a estado de borrador y no será visible públicamente.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#2563eb',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: 'Sí, despublicar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // CRÍTICO: Guardar el contenido del editor antes de enviar
                        const editorContent = document.getElementById('contenido');
                        const hiddenContent = document.getElementById('contenido-hidden');
                        hiddenContent.value = editorContent.innerHTML;
                        
                        document.getElementById('accion').value = 'despublicar';
                        
                        Swal.fire({
                            title: 'Despublicando...',
                            text: 'Por favor espera',
                            allowOutsideClick: false,
                            didOpen: () => {
                                Swal.showLoading();
                            }
                        });
                        
                        form.submit();
                    }
                });
            }
        }

        // Botón eliminar
        function initDeleteButton() {
            const deleteBtn = document.getElementById('deleteBtn');
            
            deleteBtn.addEventListener('click', function() {
                Swal.fire({
                    title: '¿Eliminar artículo?',
                    text: 'Esta acción no se puede deshacer. El artículo se eliminará permanentemente.',
                    icon: 'error',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = 'acciones-blog.php?accion=eliminar&id=<?php echo $blog['id']; ?>';
                    }
                });
            });
        }
    </script>

    <?php if ($success_message): ?>
        <script>
            Swal.fire({
                icon: 'success',
                title: '¡Éxito!',
                text: '<?php echo addslashes($success_message); ?>',
                timer: 3000,
                showConfirmButton: false
            });
        </script>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: '<?php echo addslashes($error_message); ?>',
                confirmButtonText: 'Entendido'
            });
        </script>
    <?php endif; ?>
</body>

</html>