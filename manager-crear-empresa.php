<?php
// Iniciar sesión
session_start();

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

require_once 'functions.php';
include './sidebar.php';
include './userbar.php';

// Verificar si hay mensajes
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
} else {
    $success_message = null;
}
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
    <title>Crear Nueva Empresa - Manager</title>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link rel="icon" href="./assets/Fav-Icon/Icon_YoPracticando.png" type="image/png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/empresa/mi-empresa.css">
</head>

<body>
    <?php if ($success_message): ?>
        <div class="notification">
            <?php echo htmlspecialchars($success_message); ?>
        </div>
    <?php endif; ?>
    
    <div class="contenedor-principal">
        <!-- Header -->
        <div class="header">
            <div>
                <h1>Crear Nueva Empresa</h1>
                <p style="color: #64748b; font-size: 0.9rem; margin-top: 0.5rem;">Completa los datos para registrar una nueva empresa</p>
            </div>
        </div>

        <form method="POST" action="manager-procesar-crear-empresa.php" enctype="multipart/form-data" id="form-empresa">
            <!-- Datos de Acceso -->
            <div class="section-card">
                <h2 class="section-title">Datos de Acceso</h2>
                
                <div class="mobile-section-content">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="required">Correo electrónico</label>
                            <input type="email" name="email" required placeholder="contacto@empresa.com">
                        </div>
                        <div class="form-group">
                            <label class="required">Contraseña</label>
                            <div style="position: relative;">
                                <input type="password" name="password" id="password" required placeholder="Mínimo 8 caracteres" minlength="8">
                                <i class="fas fa-eye" id="togglePassword" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #64748b;"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="required">Número de teléfono</label>
                        <div class="phone-input-container">
                            <select name="country_code">
                                <option value="+52" selected>+52</option>
                                <option value="+1">+1</option>
                            </select>
                            <input type="tel" name="phone" required placeholder="Ingresa el número de teléfono">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Información básica -->
            <div class="section-card">
                <h2 class="section-title">Información básica</h2>
                
                <div class="mobile-section-content">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="required">Nombre de la empresa</label>
                            <input type="text" name="nombre_empresa" required placeholder="Ingrese el nombre de la empresa">
                        </div>
                        <div class="form-group">
                            <label class="required">Categorías</label>
                            <select name="categorias" required>
                                <option value="">Seleccione una categoría</option>
                                <option value="Tecnología y Desarrollo de Software">Tecnología y Desarrollo de Software</option>
                                <option value="Ventas y Comercio">Ventas y Comercio</option>
                                <option value="Atención a Clientes y Call Centers">Atención a Clientes y Call Centers</option>
                                <option value="Administración y Oficina">Administración y Oficina</option>
                                <option value="Contabilidad y Finanzas">Contabilidad y Finanzas</option>
                                <option value="Marketing y Publicidad">Marketing y Publicidad</option>
                                <option value="Educación y Capacitación">Educación y Capacitación</option>
                                <option value="Salud y Medicina">Salud y Medicina</option>
                                <option value="Logística y Transporte">Logística y Transporte</option>
                                <option value="Manufactura y Producción">Manufactura y Producción</option>
                                <option value="Construcción e Ingeniería Civil">Construcción e Ingeniería Civil</option>
                                <option value="Recursos Humanos y Reclutamiento">Recursos Humanos y Reclutamiento</option>
                                <option value="Legal y Jurídico">Legal y Jurídico</option>
                                <option value="Turismo y Hospitalidad">Turismo y Hospitalidad</option>
                                <option value="Diseño y Creatividad">Diseño y Creatividad</option>
                                <option value="Servicios Generales y Mantenimiento">Servicios Generales y Mantenimiento</option>
                                <option value="Ciencias y Laboratorio">Ciencias y Laboratorio</option>
                                <option value="Bienes Raíces y Construcción">Bienes Raíces y Construcción</option>
                                <option value="Energía y Medio Ambiente">Energía y Medio Ambiente</option>
                                <option value="Agroindustria y Campo">Agroindustria y Campo</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="required">Acerca de la empresa</label>
                        <div id="editor" class="editor-container"></div>
                        <input type="hidden" name="descripcion" id="descripcion">
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Página web</label>
                            <input type="text" name="pagina_web" placeholder="www.empresa.com">
                        </div>
                        <div class="form-group">
                            <label>Fundada en</label>
                            <select name="anio_fundacion">
                                <option value="">Seleccione el año</option>
                                <?php
                                $current_year = date("Y");
                                for ($year = 1950; $year <= $current_year; $year++) {
                                    echo "<option value='$year'>$year</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="required">Tamaño de la empresa</label>
                        <select name="tamanio_empresa" required>
                            <option value="">Seleccione una opción</option>
                            <option value="Micro">Micro (1-10 Empleados)</option>
                            <option value="Pequeña">Pequeña (11-50 Empleados)</option>
                            <option value="Mediana">Mediana (51-250 Empleados)</option>
                            <option value="Grande">Grande (251+ Empleados)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Ubicación -->
            <div class="section-card">
                <h2 class="section-title">Ubicación</h2>
                
                <div class="mobile-section-content">
                    <div class="form-group">
                        <label>Dirección</label>
                        <input type="text" name="direccion" placeholder="Calle, número, colonia">
                    </div>

                    <div class="form-group">
                        <label>Ciudad</label>
                        <input type="text" name="ubicacion" placeholder="Ciudad">
                    </div>
                </div>
            </div>

            <!-- Redes Sociales -->
            <div class="section-card">
                <h2 class="section-title">Redes Sociales</h2>
                
                <div class="mobile-section-content">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>X (Twitter)</label>
                            <input type="text" name="x" placeholder="@empresa">
                        </div>
                        <div class="form-group">
                            <label>TikTok</label>
                            <input type="text" name="tiktok" placeholder="@empresa">
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Facebook</label>
                            <input type="text" name="facebook" placeholder="facebook.com/empresa">
                        </div>
                        <div class="form-group">
                            <label>Instagram</label>
                            <input type="text" name="instagram" placeholder="@empresa">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Botones de acción -->
            <div class="botones">
                <button type="button" class="btn-cancelar" onclick="window.location.href='manager-listado-empresas.php'">Cancelar</button>
                <button type="submit" class="btn-guardar">Crear Empresa</button>
            </div>
        </form>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    <script>
        // Inicializar Quill
        const quill = new Quill('#editor', {
            theme: 'snow',
            placeholder: 'Describe la empresa...',
            modules: {
                toolbar: [
                    [{ 'header': [1, 2, 3, false] }],
                    ['bold', 'italic', 'underline'],
                    [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                    ['clean']
                ]
            }
        });

        // Toggle de contraseña
        $('#togglePassword').on('click', function() {
            const passwordInput = $('#password');
            const type = passwordInput.attr('type') === 'password' ? 'text' : 'password';
            passwordInput.attr('type', type);
            $(this).toggleClass('fa-eye fa-eye-slash');
        });

        // Cerrar popup
        $('.popup-close').on('click', function() {
            $('#popup-notification').fadeOut();
        });

        setTimeout(function() {
            $('#popup-notification').fadeOut();
        }, 5000);

        // Al enviar el formulario
        $('#form-empresa').on('submit', function(e) {
            // Guardar contenido del editor
            const descripcion = quill.root.innerHTML;
            if (descripcion === '<p><br></p>' || descripcion === '') {
                alert('Por favor, ingrese una descripción de la empresa');
                e.preventDefault();
                return false;
            }
            $('#descripcion').val(descripcion);
        });
    </script>
</body>
</html>