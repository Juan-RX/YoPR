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
$fecha_actual = date('Y-m-d');
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear Artículo - YoPracticando</title>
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
            max-width: 300px;
            max-height: 200px;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            margin-top: 1rem;
            display: none;
        }

        .tags-input-container {
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            background-color: #f8fafc;
            padding: 8px;
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            align-items: center;
            cursor: text;
            transition: all 0.25s;
        }

        .tags-input-container:focus-within {
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
            background-color: #fff;
        }

        .tag-item {
            background-color: #e0e7ff;
            color: #2563eb;
            padding: 5px 12px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            font-weight: 500;
        }

        .tag-remove {
            cursor: pointer;
            font-weight: 700;
            font-size: 1.2rem;
            transition: color 0.2s;
        }

        .tag-remove:hover {
            color: #1d4ed8;
        }

        .tags-input {
            border: none;
            outline: none;
            flex: 1;
            min-width: 120px;
            padding: 5px;
            background-color: transparent;
            font-size: 0.9rem;
        }

        .editor-toolbar {
            background-color: #f8fafc;
            border: 1.5px solid #e0e7ff;
            border-bottom: none;
            border-radius: 10px 10px 0 0;
            padding: 10px;
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }

        .editor-btn {
            background-color: white;
            border: 1px solid #e0e7ff;
            border-radius: 5px;
            padding: 8px 12px;
            cursor: pointer;
            transition: all 0.2s;
            color: #374151;
            font-size: 14px;
        }

        .editor-btn:hover {
            background-color: #e0e7ff;
            color: #2563eb;
        }

        .editor-btn.active {
            background-color: #2563eb;
            color: white;
            border-color: #2563eb;
        }

        .editor-content {
            border: 1.5px solid #e0e7ff;
            border-radius: 0 0 10px 10px;
            padding: 20px;
            min-height: 400px;
            background-color: white;
            font-size: 15px;
            line-height: 1.8;
            overflow-y: auto;
        }

        .editor-content:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
        }

        .editor-content h2 {
            font-size: 1.5rem;
            margin-top: 1.5rem;
            margin-bottom: 1rem;
            color: #1f2937;
        }

        .editor-content h3 {
            font-size: 1.25rem;
            margin-top: 1.25rem;
            margin-bottom: 0.75rem;
            color: #374151;
        }

        .editor-content p {
            margin-bottom: 1rem;
        }

        .editor-content ul, .editor-content ol {
            margin-left: 2rem;
            margin-bottom: 1rem;
        }

        .editor-content blockquote {
            border-left: 4px solid #2563eb;
            padding-left: 1rem;
            margin: 1rem 0;
            color: #6b7280;
            font-style: italic;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 30px;
            border-radius: 10px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4);
        }

        .btn-secondary {
            background-color: #e5e7eb;
            color: #374151;
        }

        .btn-secondary:hover {
            background-color: #d1d5db;
        }

        .btn-outline {
            background-color: transparent;
            border: 2px solid #2563eb;
            color: #2563eb;
        }

        .btn-outline:hover {
            background-color: #2563eb;
            color: white;
        }

        .section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .schedule-options {
            display: none;
            margin-top: 1rem;
            padding: 1.5rem;
            background-color: #f8fafc;
            border-radius: 10px;
            border: 1.5px solid #e0e7ff;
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
            gap: 0.75rem;
            padding: 12px;
            background-color: white;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            border: 2px solid transparent;
        }

        .radio-option:hover {
            border-color: #e0e7ff;
        }

        .radio-option input[type="radio"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .radio-option input[type="radio"]:checked {
            accent-color: #2563eb;
        }

        .custom-date-input {
            display: none;
            margin-top: 0.5rem;
            padding-left: 2rem;
        }

        .custom-date-input.active {
            display: block;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0 !important;
                padding: 15px;
            }

            .header-seccion {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
                padding: 15px 20px;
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
                    <h1 class="titulo">Crear Nuevo Artículo</h1>
                    <div class="breadcrumb">
                        <a href="mis-blogs.php">Mis Artículos</a>
                        <i class="fas fa-chevron-right"></i>
                        <span>Crear Artículo</span>
                    </div>
                </div>
            </div>

            <form id="blog-form" action="procesar-blog.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="accion" id="accion" value="publicar">
                <input type="hidden" name="contenido" id="contenido-hidden">
                <input type="hidden" name="tags" id="tags" value="[]">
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
                               placeholder="Escribe un título atractivo para tu artículo..."
                               required>
                    </div>

                    <div class="form-group">
                        <label for="categoria">
                            Categoría <span class="required">*</span>
                        </label>
                        <select id="categoria" name="categoria" class="form-control" required>
                            <option value="">Selecciona una categoría</option>
                            <?php foreach ($categorias as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>">
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="cover_image">
                            Imagen de Portada <span class="required">*</span>
                        </label>
                        <div class="file-upload-area" id="coverUploadArea">
                            <div class="upload-icon">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </div>
                            <p class="upload-text">
                                <strong>Haz clic o arrastra</strong> una imagen aquí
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
                        <img id="coverPreview" class="image-preview" alt="Vista previa de portada">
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
                         contenteditable="true" 
                         placeholder="Comienza a escribir tu artículo aquí...">
                    </div>
                </div>

                <div class="form-container">
                    <div class="section-title">
                        <i class="fas fa-calendar-alt"></i>
                        Opciones de Publicación
                    </div>

                    <div class="action-buttons">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-paper-plane"></i>
                            Publicar Ahora
                        </button>

                        <button type="button" id="saveDraft" class="btn btn-secondary">
                            <i class="fas fa-save"></i>
                            Guardar Borrador
                        </button>

                        <button type="button" id="scheduleBtn" class="btn btn-outline">
                            <i class="fas fa-clock"></i>
                            Programar Publicación
                        </button>
                    </div>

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
                                       min="<?php echo $fecha_actual; ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            console.log('Sistema inicializado');
            
            initEditorToolbar();
            initTagsSystem();
            initCoverImageSystem();
            initScheduleOptions();
            initFormHandlers();
            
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

            scheduleBtn.addEventListener('click', function() {
                scheduleOptions.classList.toggle('active');
            });

            customRadio.addEventListener('change', function() {
                if (this.checked) {
                    customDateInput.classList.add('active');
                }
            });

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

        function initFormHandlers() {
            const form = document.getElementById('blog-form');
            
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                handleSubmit('publicar');
            });

            document.getElementById('saveDraft').addEventListener('click', function(e) {
                e.preventDefault();
                handleSubmit('borrador');
            });

            document.getElementById('scheduleBtn').addEventListener('click', function(e) {
                e.preventDefault();
                handleSubmit('programado');
            });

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
                const coverImage = document.getElementById('cover_image').files[0];

                if (action === 'publicar' || action === 'programado') {
                    if (!titulo || !categoria || !contenido || !coverImage) {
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
                            text: 'El contenido debe tener al menos 100 caracteres para ser publicado.',
                        });
                        return;
                    }
                }

                const actionText = action === 'publicar' ? 'Publicando artículo...' : 
                                 action === 'programado' ? 'Programando artículo...' : 
                                 'Guardando borrador...';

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
        }

        function autoSaveDraft() {
            const titulo = document.getElementById('titulo').value.trim();
            const editorContent = document.getElementById('contenido');
            const contenido = editorContent.innerHTML;
            
            if (titulo || (editorContent.textContent || editorContent.innerText || '').trim()) {
                console.log('Auto-guardando borrador...');
            }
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