<?php
// Enable all error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


require_once 'functions.php';

// Verificar si hay un mensaje de éxito
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // Limpiar el mensaje después de mostrarlo
} else {
    $success_message = null;
}

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

// Get session data
$email = $_SESSION['email'] ?? '';
$nombre_empresa = $_SESSION['nombre_usuario'] ?? '';
$telefono = $_SESSION['telefono'] ?? '';

// Separar código de país y número de teléfono
$phone_without_code = '';
$country_code = '+52'; // Valor por defecto
if (!empty($telefono)) {
    if (strpos($telefono, '+52') === 0) {
        $country_code = '+52';
        $phone_without_code = preg_replace('/^\+52\s*/', '', $telefono);
    } elseif (strpos($telefono, '+1') === 0) {
        $country_code = '+1';
        $phone_without_code = preg_replace('/^\+1\s*/', '', $telefono);
    } else {
        $phone_without_code = $telefono;
    }
}

// Cargar datos de la empresa desde la base de datos
$conexion = conectarDB();
$usuario_id = $_SESSION['usuario_id'];

$query = "SELECT * FROM empresas WHERE usuario_id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$resultado = $stmt->get_result();

// Valores por defecto
$nombre_empresa = '';
$direccion = '';
$ubicacion = '';
$x = '';
$tiktok = '';
$facebook = '';
$instagram = '';
$pagina_web = '';
$anio_fundacion = '';
$tamanio_empresa = '';
$categorias = '';
$descripcion = '';
$logo_path = '';

// Si hay datos en la base de datos, úsalos para prellenar el formulario
if ($resultado->num_rows > 0) {
    $datos = $resultado->fetch_assoc();
    $nombre_empresa = $datos['nombre_empresa'] ?? '';
    $email = $datos['email'] ?? $datos['usuario_email'] ?? '';
    $direccion = $datos['direccion'] ?? '';
    $ubicacion = $datos['ubicacion'] ?? '';
    $x = $datos['x'] ?? '';
    $tiktok = $datos['tiktok'] ?? '';
    $facebook = $datos['facebook'] ?? '';
    $instagram = $datos['instagram'] ?? '';
    $pagina_web = $datos['pagina_web'] ?? '';
    $anio_fundacion = $datos['anio_fundacion'] ?? '';
    $tamanio_empresa = $datos['tamanio_empresa'] ?? '';
    $categorias = $datos['categorias'] ?? '';
    $descripcion = $datos['descripcion'] ?? '';
    $logo_path = !empty($datos['logo']) ? $datos['logo'] : '';
    $portada_path = !empty($datos['imagen_portada']) ? $datos['imagen_portada'] : '';
    $telefono = $datos['telefono'] ?? '';
    
    if (!empty($telefono)) {
        if (strpos($telefono, '+52') === 0) {
            $country_code = '+52';
            $phone_without_code = preg_replace('/^\+52\s*/', '', $telefono);
        } elseif (strpos($telefono, '+1') === 0) {
            $country_code = '+1';
            $phone_without_code = preg_replace('/^\+1\s*/', '', $telefono);
        } else {
            $phone_without_code = $telefono;
        }
    }
} else {
    $_SESSION['error_message'] = "Empresa no encontrada";
    header("Location: manager-listado-empresas.php");
    exit;
}
$stmt->close();
$conexion->close();
?>

<?php if (isset($_SESSION['mensaje']) || isset($_SESSION['error'])): ?>
<div id="popup-notification" class="popup-overlay">
    <div class="popup-content <?php echo isset($_SESSION['mensaje']) ? 'popup-success' : 'popup-error'; ?>">
        <span class="popup-close">×</span>
        <div class="popup-icon">
            <?php if (isset($_SESSION['mensaje'])): ?>
            <i class="fas fa-check-circle"></i>
            <?php else: ?>
            <i class="fas fa-times-circle"></i>
            <?php endif; ?>
        </div>
        <p>
            <?php
            echo isset($_SESSION['mensaje']) ? $_SESSION['mensaje'] : $_SESSION['error'];
            unset($_SESSION['mensaje']);
            unset($_SESSION['error']);
            ?>
        </p>
    </div>
</div>
<?php endif; ?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Empresa - Manager</title>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/empresa/mi-empresa.css">
    <?php include './userbar.php'; ?>
    
    
</head>

<body>
    <?php include './sidebar.php'; ?>    
    <?php if ($success_message): ?>
        <div class="notification">
            <?php echo htmlspecialchars($success_message); ?>
        </div>
    <?php endif; ?>
    
    <div class="contenedor-principal">
        <!-- Header -->
        <div class="header">
            <div>
                <h1>Editar Empresa</h1>
                <p style="color: #64748b; font-size: 0.9rem; margin-top: 0.5rem;">Empresa: <strong><?php echo htmlspecialchars($nombre_empresa ?: 'Empresa'); ?></strong></p>
            </div>
        </div>

        <form method="POST" action="manager-procesar-editar-empresa.php" enctype="multipart/form-data">
            <!-- Campo oculto para el ID de la empresa -->
            <input type="hidden" name="empresa_id" value="<?php echo htmlspecialchars($empresa_id); ?>">
            <!-- Información básica -->
            <div class="section-card">
                <h2 class="section-title">Información básica</h2>
                
                <div class="mobile-section-content">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="required">Nombre de la empresa</label>
                            <input type="text" name="nombre_empresa" required value="<?php echo htmlspecialchars($nombre_empresa); ?>" placeholder="Ingrese el nombre de su empresa">
                        </div>
                        <div class="form-group">
                            <label class="required">Categorías</label>
                            <select name="categorias" required>
                                <option value="">Seleccione una categoría</option>
                                <option value="Tecnología y Desarrollo de Software" <?php echo ($categorias == 'Tecnología y Desarrollo de Software') ? 'selected' : ''; ?>>Tecnología y Desarrollo de Software
</option>
                                <option value="Ventas y Comercio" <?php echo ($categorias == 'Ventas y Comercio') ? 'selected' : ''; ?>>Ventas y Comercio</option>
                                <option value="Atención a Clientes y Call Centers" <?php echo ($categorias == 'Atención a Clientes y Call Centers') ? 'selected' : ''; ?>>Atención a Clientes y Call Centers
</option>
                                <option value="Administración y Oficina" <?php echo ($categorias == 'Administración y Oficina') ? 'selected' : ''; ?>>Administración y Oficina</option>
                                <option value="Contabilidad y Finanzas" <?php echo ($categorias == 'Contabilidad y Finanzas') ? 'selected' : ''; ?>>Contabilidad y Finanzas</option>
                                <option value="Marketing y Publicidad" <?php echo ($categorias == 'Marketing y Publicidad') ? 'selected' : ''; ?>>Marketing y Publicidad</option>
                                <option value="Educación y Capacitación" <?php echo ($categorias == 'Educación y Capacitación') ? 'selected' : ''; ?>>Educación y Capacitación</option>
                                <option value="Salud y Medicina" <?php echo ($categorias == 'Salud y Medicina') ? 'selected' : ''; ?>>Salud y Medicina</option>
                                <option value="Logística y Transporte" <?php echo ($categorias == 'Logística y Transporte') ? 'selected' : ''; ?>>Logística y Transporte</option>
                                <option value="Manufactura y Producción" <?php echo ($categorias == 'Manufactura y Producción') ? 'selected' : ''; ?>>Manufactura y Producción</option>
                                <option value="Construcción e Ingeniería Civil" <?php echo ($categorias == 'Construcción e Ingeniería Civil') ? 'selected' : ''; ?>>Construcción e Ingeniería Civil
</option>
                                <option value="Recursos Humanos y Reclutamiento" <?php echo ($categorias == 'Recursos Humanos y Reclutamiento') ? 'selected' : ''; ?>>Recursos Humanos y Reclutamiento</option>
                                <option value="Legal y Jurídico" <?php echo ($categorias == 'Legal y Jurídico') ? 'selected' : ''; ?>>Legal y Jurídico</option>
                                <option value="Turismo y Hospitalidad" <?php echo ($categorias == 'Turismo y Hospitalidad') ? 'selected' : ''; ?>>Turismo y Hospitalidad</option>
                                <option value="Diseño y Creatividad" <?php echo ($categorias == 'Diseño y Creatividad') ? 'selected' : ''; ?>>Diseño y Creatividad</option>
                                <option value="Servicios Generales y Mantenimiento" <?php echo ($categorias == 'Servicios Generales y Mantenimiento') ? 'selected' : ''; ?>>Servicios Generales y Mantenimiento
</option>
                                <option value="Ciencias y Laboratorio" <?php echo ($categorias == 'Ciencias y Laboratorio') ? 'selected' : ''; ?>>Ciencias y Laboratorio</option>
                                <option value="Bienes Raíces y Construcción" <?php echo ($categorias == 'Bienes Raíces y Construcción') ? 'selected' : ''; ?>>Bienes Raíces y Construcción</option>
                                <option value="Energía y Medio Ambiente" <?php echo ($categorias == 'Energía y Medio Ambiente') ? 'selected' : ''; ?>>Energía y Medio Ambiente
</option>
                                <option value="Agroindustria y Campo" <?php echo ($categorias == 'Agroindustria y Campo') ? 'selected' : ''; ?>>Agroindustria y Campo</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="required">Acerca de la empresa</label>
                        <div id="editor" class="editor-container"><?php echo htmlspecialchars($descripcion); ?></div>
                        <input type="hidden" name="descripcion" id="descripcion">
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Página web</label>
                            <input type="text" name="pagina_web" placeholder="www.empresa.com" value="<?php echo htmlspecialchars($pagina_web); ?>">
                        </div>
                        <div class="form-group">
                            <label>Número de teléfono</label>
                            <div class="phone-input-container">
                                <select name="country_code">
                                    <option value="+52" <?php echo ($country_code == '+52') ? 'selected' : ''; ?>>+52</option>
                                    <option value="+1" <?php echo ($country_code == '+1') ? 'selected' : ''; ?>>+1</option>
                                </select>
                                <input type="tel" name="phone" value="<?php echo htmlspecialchars($phone_without_code); ?>" placeholder="Ingresa tu número de teléfono">
                            </div>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label class="required">Email</label>
                            <input type="email" name="email" required placeholder="contacto@empresa.com" value="<?php echo htmlspecialchars($email); ?>">
                        </div>
                        <div class="form-group">
                            <label>Fundada en</label>
                            <select name="anio_fundacion">
                                <option value="">Seleccione el año</option>
                                <?php
                                $current_year = date("Y");
                                for ($year = 1950; $year <= $current_year; $year++) {
                                    $selected = ($anio_fundacion == $year) ? 'selected' : '';
                                    echo "<option value='$year' $selected>$year</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="required">Tamaño de la empresa</label>
                        <select name="tamanio_empresa" required>
                            <option value="">Seleccione una opción</option>
                            <option value="Micro" <?php echo ($tamanio_empresa == 'Micro') ? 'selected' : ''; ?>>Micro  (1-10 Empleados)</option>
                            <option value="Pequeña" <?php echo ($tamanio_empresa == 'Pequeña') ? 'selected' : ''; ?>>Pequeña (11-50 Empleados)</option>
                            <option value="Mediana" <?php echo ($tamanio_empresa == 'Mediana') ? 'selected' : ''; ?>>Mediana (51-250 Empleados)</option>
                            <option value="Grande" <?php echo ($tamanio_empresa == 'Grande') ? 'selected' : ''; ?>>Grande (251 o más Empleados)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Media -->
            <div class="section-card">
                <h2 class="section-title">Media</h2>
                <div class="mobile-section-content">
                    <div class="form-group">
                        <label class="required">Logo</label>
                        <div class="upload-area" data-input="logo">
                            <i class="fas fa-cloud-upload-alt upload-icon"></i>
                            <div class="upload-text">Haga clic aquí o arrastre su archivo para cargar</div>
                            <input type="file" name="logo" accept="image/*" <?php echo empty($logo_path) ? 'required' : ''; ?> hidden>
                            <div class="file-info">Tamaño máximo: 1000kb | Formatos: JPG, PNG, SVG</div>
                            <div class="preview-container">
                                <?php if (!empty($logo_path)): ?>
                                    <div class="preview-wrapper" style="position: relative; border: 1px solid #ddd; border-radius: 10px; overflow: hidden; margin-top: 15px;">
                                        <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo" style="max-width: 100%; max-height: 200px; object-fit: contain;">
                                        <button type="button" class="remove-image" style="position: absolute; top: 10px; right: 10px; background: rgba(255,255,255,0.9); border: none; border-radius: 50%; width: 30px; height: 30px; cursor: pointer; display: flex; align-items: center; justify-content: center;">×</button>
                                    </div>
                                    <div class="file-name">
                                        <?php echo basename($logo_path); ?>
                                    </div>
                                    <input type="hidden" name="logo_existente" value="<?php echo htmlspecialchars($logo_path); ?>">
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ubicación -->
            <div class="section-card">
                <h2 class="section-title">Ubicación</h2>
                <div class="mobile-section-content">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Ubicación</label>
                            <select name="ubicacion">
                                <option value="">Seleccione una ubicación</option>
                                <option value="Hermosillo" <?php echo ($ubicacion == 'Hermosillo') ? 'selected' : ''; ?>>Hermosillo</option>
                                <!-- Otras opciones -->
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Dirección</label>
                            <input type="text" name="direccion" placeholder="Ingrese la dirección completa" value="<?php echo htmlspecialchars($direccion); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Redes sociales -->
            <div class="section-card">
                <h2 class="section-title">Redes sociales</h2>
                <div class="mobile-section-content">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>X</label>
                            <input type="text" name="x" placeholder="x.com/empresa" value="<?php echo htmlspecialchars($x); ?>">
                        </div>
                        <div class="form-group">
                            <label>Tiktok</label>
                            <input type="text" name="tiktok" placeholder="tiktok.com/@empresa" value="<?php echo htmlspecialchars($tiktok); ?>">
                        </div>
                        <div class="form-group">
                            <label>Facebook</label>
                            <input type="text" name="facebook" placeholder="facebook.com/empresa" value="<?php echo htmlspecialchars($facebook); ?>">
                        </div>
                        <div class="form-group">
                            <label>Instagram</label>
                            <input type="text" name="instagram" placeholder="instagram.com/empresa" value="<?php echo htmlspecialchars($instagram); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Botones de acción -->
            <div class="botones">
                <button type="button" class="btn-cancelar">Cancelar</button>
                <button type="submit" class="btn-guardar">Guardar cambios</button>
            </div>
        </form>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
    $(document).ready(function() {
        // Detectar si es dispositivo móvil
        const isMobile = window.innerWidth <= 768;

        /// Inicializar Quill (igual que antes)
var quill = new Quill('#editor', {
    theme: 'snow',
    placeholder: 'Escriba acerca de su empresa...'
});

// Cargar contenido inicial
var descripcion = <?php echo json_encode($descripcion); ?>;
if (descripcion) {
    quill.root.innerHTML = descripcion;
}

// NUEVO: Agregar contador de palabras
var editorContainer = $('#editor').closest('.form-group');
var wordCountDisplay = $('<div>', {
    class: 'word-count-display',
    style: 'margin-top: 5px; font-size: 12px; color: #666; text-align: right;'
});
editorContainer.append(wordCountDisplay);

// NUEVO: Función para contar palabras
function countWords(text) {
    var cleanText = text.replace(/<[^>]*>?/gm, '').trim();
    return cleanText ? cleanText.split(/\s+/).length : 0;
}

// NUEVO: Actualizar el contador
function updateWordCount() {
    var text = quill.root.innerHTML;
    var wordCount = countWords(text);
    var remainingWords = 200 - wordCount;
    
    if (remainingWords >= 0) {
        wordCountDisplay.html('Palabras: ' + wordCount + '/200');
        wordCountDisplay.css('color', '#666');
    } else {
        wordCountDisplay.html('Límite excedido: ' + wordCount + '/200 (elimine ' + 
            Math.abs(remainingWords) + ' palabras)');
        wordCountDisplay.css('color', '#dc2626');
    }
    
    $('#descripcion').val(quill.root.innerHTML);
    return { wordCount, remainingWords };
}

// NUEVO: Monitorear cambios y validar límite
quill.on('text-change', function(delta, oldDelta, source) {
    if (source === 'user') {
        var wordCountInfo = updateWordCount();
        
        if (wordCountInfo.remainingWords < 0) {
            // Mostrar alerta si se excede el límite
            if (!$('#word-limit-alert').length) {
                var alert = $('<div>', {
                    id: 'word-limit-alert',
                    class: 'notification',
                    style: 'background-color: #dc2626;',
                    text: 'Se ha alcanzado el límite de 200 palabras.'
                });
                $('body').append(alert);
                
                setTimeout(function() {
                    alert.fadeOut(300, function() { $(this).remove(); });
                }, 3000);
            }
        }
    }
    
    $('#descripcion').val(quill.root.innerHTML);
});

// NUEVO: Validar formulario antes de enviar
$('form').on('submit', function(e) {
    var wordCountInfo = updateWordCount();
    
    if (wordCountInfo.remainingWords < 0) {
        e.preventDefault();
        alert('El texto excede el límite de 200 palabras. Por favor, reduzca el contenido.');
        return false;
    }
    
    $('#descripcion').val(quill.root.innerHTML);
});

// Mostrar contador inicial
updateWordCount();

        // Modificar la función handleFilePreview para actualizar también el avatar del userbar
        function handleFilePreview(file, previewContainer, input) {
            if (!file.type.startsWith('image/')) {
                alert('Por favor, seleccione solo archivos de imagen válidos');
                return;
            }

            const reader = new FileReader();
            reader.onload = function(e) {
                previewContainer.empty();
                
                const previewWrapper = $('<div>', {
                    class: 'preview-wrapper',
                    style: 'position: relative; border: 1px solid #ddd; border-radius: 0.5rem; overflow: hidden; margin-top: 0.5rem;'
                });
                
                const img = $('<img>', {
                    src: e.target.result,
                    alt: 'Preview',
                    style: 'max-width: 100%; max-height: 200px; object-fit: contain;'
                });
                
                const removeButton = $('<button>', {
                    text: '×',
                    style: 'position: absolute; top: 5px; right: 5px; background: rgba(255,255,255,0.8); border: none; border-radius: 50%; width: 25px; height: 25px; cursor: pointer; display: flex; align-items: center; justify-content: center;'
                });
                
                removeButton.on('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    previewWrapper.remove();
                    input.val('');
                    // También limpiar el avatar del userbar cuando se elimina la imagen
                    $('.user-avatar img').remove();
                });
                
                previewWrapper.append(img, removeButton);
                previewContainer.append(previewWrapper);
                
                const fileNameDisplay = $('<div>', {
                    class: 'file-name',
                    text: file.name,
                    style: 'margin-top: 0.5rem; font-size: 0.875rem; color: #374151;'
                });
                previewContainer.append(fileNameDisplay);
                
                // Actualizar el avatar en userbar
                if ($('.user-avatar img').length) {
                    // Si existe, actualizar su src
                    $('.user-avatar img').attr('src', e.target.result);
                } else {
                    // Si no existe, crear una nueva imagen
                    const avatarImg = $('<img>', {
                        src: e.target.result,
                        alt: 'Logo'
                    });
                    $('.user-avatar').append(avatarImg);
                }
            };
            reader.readAsDataURL(file);
        }

        // Manejar eventos de drag & drop
        $('.upload-area').each(function() {
            const uploadArea = $(this);
            const input = uploadArea.find('input[type="file"]');
            const previewContainer = uploadArea.find('.preview-container');

            uploadArea.on('click', function(e) {
                if (!$(e.target).is('input') && !$(e.target).is('button')) {
                    input.click();
                }
            });

            input.on('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    handleFilePreview(file, previewContainer, input);
                }
            });

            // En móvil, simplificar la interacción drag & drop
            if (!isMobile) {
                uploadArea.on('dragover dragenter', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    uploadArea.addClass('dragover');
                });

                uploadArea.on('dragleave dragend drop', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    uploadArea.removeClass('dragover');
                });

                uploadArea.on('drop', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const file = e.originalEvent.dataTransfer.files[0];
                    if (file) {
                        input.prop('files', e.originalEvent.dataTransfer.files);
                        handleFilePreview(file, previewContainer, input);
                    }
                });
            }
        });
        
        // Modificar el manejador de eliminación de imágenes existentes
        $('.remove-image').on('click', function() {
            const wrapper = $(this).closest('.preview-wrapper');
            const container = wrapper.closest('.preview-container');
            const nameDisplay = container.find('.file-name');
            const hiddenInput = $('input[name="logo_existente"]');
            
            wrapper.remove();
            nameDisplay.remove();
            hiddenInput.val('');
            
            // Hacer el campo de carga obligatorio nuevamente si se eliminó la imagen existente
            const fileInput = container.closest('.upload-area').find('input[type="file"]');
            fileInput.prop('required', true);
            
            // Eliminar la imagen del avatar en userbar
            $('.user-avatar img').remove();
        });
        
        // Manejar la notificación popup
        $('.popup-close').on('click', function() {
            $('#popup-notification').fadeOut(300);
        });
        
        // Botón cancelar
        $('.btn-cancelar').on('click', function() {
            if (confirm('¿Está seguro que desea cancelar? Los cambios no guardados se perderán.')) {
                window.location.href = 'dashboard.php';
            }
        });

        // Para dispositivos móviles, añadir secciones plegables
        if (isMobile) {
            // Agregar botones de toggle a cada sección
            $('.section-card').each(function(index) {
                const card = $(this);
                const title = card.find('.section-title');
                
                // No colapsar la primera sección por defecto
                if (index > 0) {
                    card.addClass('mobile-section-collapsed');
                    
                    title.on('click', function() {
                        card.toggleClass('mobile-section-collapsed');
                        const content = card.find('.mobile-section-content');
                        
                        if (card.hasClass('mobile-section-collapsed')) {
                            content.css('max-height', '0');
                        } else {
                            content.css('max-height', content[0].scrollHeight + 'px');
                        }
                    });
                    
                    // Hacer que el título sea clickeable
                    title.css('cursor', 'pointer');
                    title.append(' <i class="fas fa-chevron-down"></i>');
                }
            });
            
            // Ajustar la altura del contenido al expandir
            $('.mobile-section-content').each(function() {
                const content = $(this);
                const card = content.closest('.section-card');
                
                if (!card.hasClass('mobile-section-collapsed')) {
                    setTimeout(function() {
                        content.css('max-height', content[0].scrollHeight + 'px');
                    }, 100);
                }
            });
        }
        
        // Modificar el comportamiento del sidebar con el contenedor principal
        // (Solo relevante para desktop, ya que en móvil usamos otra navegación)
        if (!isMobile) {
            const isPinned = localStorage.getItem('sidebarPinned') === 'true';
            if (isPinned) {
                $('.contenedor-principal').css('left', '250px');
            }
            
            $('#pinSidebar').on('click', function() {
                const newPinnedState = $('#sidebar').hasClass('pinned');
                if (newPinnedState) {
                    $('.contenedor-principal').css('left', '250px');
                } else {
                    $('.contenedor-principal').css('left', '70px');
                }
            });
            
            $('.sidebar').hover(
                function() {
                    if (!$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '250px');
                    }
                },
                function() {
                    if (!$('#sidebar').hasClass('pinned')) {
                        $('.contenedor-principal').css('left', '70px');
                    }
                }
            );
        }
    });
    </script>
    
    
</body>
</html>