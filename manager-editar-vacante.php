<?php
// Iniciar la sesión
session_start();

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

require_once 'functions.php';
include './sidebar.php';
include './userbar.php';

// Obtener estados y ciudades desde functions.php
$estadosYCiudades = obtenerEstadosYCiudades();

// Obtener carreras desde functions.php
$carreras = obtenerCarreras();

// Verificar si se proporcionó un ID válido
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: manager-listado-empresas.php?error=id_invalido");
    exit;
}

$vacante_id = (int) $_GET['id'];

// Conectar a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener los datos de la vacante con información de la empresa
$query = "SELECT v.*, e.nombre_empresa, e.id as empresa_id FROM vacantes v 
          INNER JOIN empresas e ON v.empresa_id = e.id 
          WHERE v.id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $vacante_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    header("Location: manager-listado-empresas.php?error=vacante_no_encontrada");
    exit;
}
$vacante = $result->fetch_assoc();
$empresa_id = $vacante['empresa_id'];
$nombre_empresa = $vacante['nombre_empresa'];
$stmt->close();

/* -------------------------------------------------------------
   BLOQUEO: si la vacante está DESACTIVADA, no permitir editarla
   ------------------------------------------------------------- */
if (isset($vacante['estado']) && strtolower($vacante['estado']) === 'desactivada') {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <title>Vacante desactivada</title>
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;
                 background:#f8fafc;color:#111827;display:flex;align-items:center;justify-content:center;
                 min-height:100vh;margin:0;padding:24px;}
            .card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;max-width:560px;width:100%;
                  padding:28px;box-shadow:0 10px 30px rgba(0,0,0,.06);text-align:center}
            h1{font-size:22px;margin:0 0 8px}
            p{color:#6b7280;margin:0 0 18px}
            a{display:inline-block;background:#2563eb;color:#fff;padding:10px 16px;border-radius:10px;
              text-decoration:none}
            a:hover{background:#1d4ed8}
        </style>
    </head>
    <body>
        <div class="card">
            <h1>No puedes editar esta vacante</h1>
            <p>La vacante está desactivada. Actívala desde <strong>Mis vacantes</strong> para poder editarla.</p>
            <a href="manager-listado-empresas.php">Volver al listado</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// CORREGIDO: Determinar si es una práctica no remunerada
// Verificar TODOS los campos de salario para determinar si es remunerada
$es_practica_no_remunerada = false;
if ($vacante['tipo'] === 'Prácticas') {
    // Es no remunerada solo si TODOS los campos de salario son 0 o null
    $salario_fijo_vacio = empty($vacante['salario_fijo']) || $vacante['salario_fijo'] == 0;
    $salario_minimo_vacio = empty($vacante['salario_minimo']) || $vacante['salario_minimo'] == 0;
    $salario_maximo_vacio = empty($vacante['salario_maximo']) || $vacante['salario_maximo'] == 0;
    
    // Solo es no remunerada si TODOS los campos están vacíos
    $es_practica_no_remunerada = $salario_fijo_vacio && $salario_minimo_vacio && $salario_maximo_vacio;
}

$es_remunerada_value = '';
if ($vacante['tipo'] === 'Prácticas') {
    $es_remunerada_value = $es_practica_no_remunerada ? 'no' : 'si';
}

// NUEVO: Determinar el tipo de pago real según los datos en la BD
$tipo_pago_real = 'fijo'; // Por defecto
if (!empty($vacante['salario_minimo']) || !empty($vacante['salario_maximo'])) {
    $tipo_pago_real = 'rango';
} elseif (!empty($vacante['salario_fijo']) && $vacante['salario_fijo'] > 0) {
    $tipo_pago_real = 'fijo';
}

$conexion->close();
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Vacante</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/empresa/editar_vacante.css"/>
</head>

<body>
    <div class="contenedor-principal">
        <!-- Header -->
        <div class="header">
            <div>
                <h1>Editar Vacante</h1>
                <p style="color: #64748b; font-size: 0.9rem; margin-top: 0.5rem;">Empresa: <strong><?php echo htmlspecialchars($nombre_empresa); ?></strong></p>
            </div>
        </div>

        <!-- Mensaje de Error -->
        <?php if (isset($_GET['error'])): ?>
            <div class="error-mensaje" style="background-color: #fee2e2; padding: 15px; border-radius: 10px; margin-bottom: 20px; max-width: 1000px; margin-left: auto; margin-right: auto;">
                <?php
                switch ($_GET['error']) {
                    case 'campos_obligatorios':
                        echo 'Por favor, completa todos los campos obligatorios.';
                        break;
                    case 'salario_rango_requerido':
                        echo 'Debes especificar un salario mínimo y máximo para el tipo de pago "Rango".';
                        break;
                    case 'salario_fijo_requerido':
                        echo 'Debes especificar un salario fijo para el tipo de pago "Fijo".';
                        break;
                    case 'error_actualizar_vacante':
                        echo 'Hubo un error al actualizar la vacante. Por favor, intenta de nuevo.';
                        break;
                    default:
                        echo 'Ocurrió un error desconocido. Por favor, intenta de nuevo.';
                }
                ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="manager-procesar-editar-vacante.php" id="vacante-form">
            <!-- Campo oculto para el ID de la vacante -->
            <input type="hidden" name="id" value="<?php echo htmlspecialchars($vacante['id']); ?>">
            <!-- Campo oculto para el ID de la empresa -->
            <input type="hidden" name="empresa_id" value="<?php echo htmlspecialchars($empresa_id); ?>">
            <!-- Campo oculto para la acción -->
            <input type="hidden" name="action" value="editar">
            
            <!-- Información básica de la vacante -->
            <div class="section-card">
                <h2 class="section-title">Información básica</h2>

                <div class="form-row">
                    <div class="grupo-formulario">
                        <label class="required">Título de la vacante</label>
                        <input type="text" name="titulo" value="<?php echo htmlspecialchars($vacante['titulo']); ?>" required>
                        <div class="helper-text">*Ej: Practicante de Marketing, Auxiliar Administrativo</div>
                    </div>

                    <div class="grupo-formulario">
                        <label class="required">Categorías de la vacante</label>
                        <select name="categoria" required>
                            <option value="">Seleccione una opción</option>
                            <option value="Económicas y Administrativas" <?php echo $vacante['categoria'] === 'Económicas y Administrativas' ? 'selected' : ''; ?>>Económicas y Administrativas</option>
                            <option value="Ciencias Exactas y Naturales" <?php echo $vacante['categoria'] === 'Ciencias Exactas y Naturales' ? 'selected' : ''; ?>>Ciencias Exactas y Naturales</option>
                            <option value="Ingeniería" <?php echo $vacante['categoria'] === 'Ingeniería' ? 'selected' : ''; ?>>Ingeniería</option>
                            <option value="Ciencias Sociales" <?php echo $vacante['categoria'] === 'Ciencias Sociales' ? 'selected' : ''; ?>>Ciencias Sociales</option>
                            <option value="Ciencias Biológicas y de Salud" <?php echo $vacante['categoria'] === 'Ciencias Biológicas y de Salud' ? 'selected' : ''; ?>>Ciencias Biológicas y de Salud</option>
                            <option value="Humanidades y Artes" <?php echo $vacante['categoria'] === 'Humanidades y Artes' ? 'selected' : ''; ?>>Humanidades y Artes</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="grupo-formulario">
                        <label class="required">Tipo de vacante</label>
                        <select name="tipo" required>
                            <option value="">Seleccione una opción</option>
                            <option value="Prácticas" <?php echo $vacante['tipo'] === 'Prácticas' ? 'selected' : ''; ?>>Prácticas</option>
                            <option value="Servicio Social" <?php echo $vacante['tipo'] === 'Servicio Social' ? 'selected' : ''; ?>>Servicio Social</option>
                        </select>
                    </div>

                    <div class="grupo-formulario" id="remunerada-grupo" style="display: <?php echo $vacante['tipo'] === 'Prácticas' ? 'block' : 'none'; ?>;">
                        <label class="required">¿La vacante será remunerada?</label>
                        <select name="es_remunerada" id="es-remunerada">
                            <option value="">Seleccione una opción</option>
                            <option value="si" <?php echo $es_remunerada_value === 'si' ? 'selected' : ''; ?>>Sí</option>
                            <option value="no" <?php echo $es_remunerada_value === 'no' ? 'selected' : ''; ?>>No</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="grupo-formulario">
                        <label>Carrera</label>
                        <select class="select2-carrera" id="carrera-select">
                            <option value="">Buscar carrera...</option>
                            <?php
                            foreach ($carreras as $car):
                                echo '<option value="'.htmlspecialchars($car).'">'.htmlspecialchars($car).'</option>';
                            endforeach;
                            ?>
                        </select>
                        <div id="carreras-seleccionadas" class="tags-container"></div>
                        <input type="hidden" name="carrera" id="carrera-hidden">
                    </div>

                    <div class="grupo-formulario">
                        <label class="required">Estado</label>
                        <select name="estado" id="estado-select" required>
                            <option value="">Seleccione un estado</option>
                            <?php
                            foreach ($estadosYCiudades as $estado => $ciudades):
                                $sel = (isset($vacante['estado_ubicacion']) && $vacante['estado_ubicacion']===$estado) ? 'selected' : '';
                            ?>
                                <option value="<?php echo htmlspecialchars($estado); ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($estado); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="grupo-formulario">
                        <label class="required">Ciudad</label>
                        <select name="ciudad" id="ciudad-select" required>
                            <option value="">Seleccione una ciudad</option>
                            <?php
                            // Si hay un estado seleccionado en modo edición, mostrar sus ciudades
                            if (isset($vacante['estado_ubicacion']) && isset($estadosYCiudades[$vacante['estado_ubicacion']])) {
                                foreach ($estadosYCiudades[$vacante['estado_ubicacion']] as $ciudad) {
                                    $sel = (isset($vacante['ciudad']) && $vacante['ciudad']===$ciudad) ? 'selected' : '';
                                    echo '<option value="'.htmlspecialchars($ciudad).'" '.$sel.'>'.htmlspecialchars($ciudad).'</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>

                    <div class="grupo-formulario">
                        <label class="required">Modalidad</label>
                        <select id="modalidad-select">
                            <option value="">Seleccione una modalidad</option>
                            <option value="medio_tiempo">Medio tiempo</option>
                            <option value="tiempo_completo">Tiempo completo</option>
                            <option value="remoto">Remoto</option>
                            <option value="hibrido">Híbrido</option>
                        </select>
                        <div id="modalidades-seleccionadas" class="tags-container"></div>
                        <input type="hidden" name="modalidad" id="modalidad-hidden">
                        <div class="error-mensaje" id="error-modalidad" style="display: none;">
                            Por favor, seleccione al menos una modalidad
                        </div>
                    </div>
                </div>
            </div>

            <!-- Descripción de la vacante -->
            <div class="section-card">
                <h2 class="section-title">Descripción</h2>

                <div class="grupo-formulario">
                    <label class="required">Descripción detallada de la vacante</label>
                    <div id="editor" class="editor-container"></div>
                    <input type="hidden" name="descripcion" id="descripcion">
                    <div class="error-mensaje" id="error-descripcion" style="display: none;">
                        La descripción es obligatoria
                    </div>
                </div>

                <div class="form-row">
                    <div class="grupo-formulario">
                        <label>Cantidad a reclutar</label>
                        <select class="select2-cantidad" name="cantidad">
                            <option value="">Seleccione cantidad...</option>
                            <option value="1" <?php echo $vacante['cantidad'] === '1' ? 'selected' : ''; ?>>1 persona</option>
                            <option value="2" <?php echo $vacante['cantidad'] === '2' ? 'selected' : ''; ?>>2 personas</option>
                            <option value="3" <?php echo $vacante['cantidad'] === '3' ? 'selected' : ''; ?>>3 personas</option>
                            <option value="4" <?php echo $vacante['cantidad'] === '4' ? 'selected' : ''; ?>>4 personas</option>
                            <option value="5" <?php echo $vacante['cantidad'] === '5' ? 'selected' : ''; ?>>5 personas</option>
                            <option value="mas" <?php echo $vacante['cantidad'] === 'mas' ? 'selected' : ''; ?>>Más de 5 personas</option>
                        </select>
                    </div>

                    <div class="grupo-formulario">
                        <label class="required">Días de cierre</label>
                        <select class="select2-dias" name="dias_cierre" required>
                            <option value="">Seleccione o escriba los días...</option>
                            <option value="15" <?php echo $vacante['dias_cierre'] == 15 ? 'selected' : ''; ?>>15 días</option>
                            <option value="30" <?php echo $vacante['dias_cierre'] == 30 ? 'selected' : ''; ?>>30 días</option>
                            <option value="45" <?php echo $vacante['dias_cierre'] == 45 ? 'selected' : ''; ?>>45 días</option>
                            <option value="60" <?php echo $vacante['dias_cierre'] == 60 ? 'selected' : ''; ?>>60 días</option>
                            <option value="90" <?php echo $vacante['dias_cierre'] == 90 ? 'selected' : ''; ?>>90 días</option>
                        </select>
                        <div class="error-mensaje" id="error-dias-cierre" style="display: none;"></div>
                        <div class="fecha-expiracion-vista" id="fecha-expiracion-vista"></div>
                        <input type="hidden" name="fecha_expiracion" id="fecha-expiracion">
                    </div>
                </div>
            </div>

            <!-- Remuneración como contenedor independiente -->
            <div class="section-card" id="remuneracion-container" style="display: <?php echo ($vacante['tipo'] === 'Servicio Social' || $es_practica_no_remunerada) ? 'none' : 'block'; ?>;">
                <h2 class="section-title">Remuneración</h2>

                <div class="form-row">
                    <div class="grupo-formulario">
                        <label>Mostrar pago por</label>
                        <select name="tipo_pago" id="tipoPago">
                            <option value="rango" <?php echo $tipo_pago_real === 'rango' ? 'selected' : ''; ?>>Rango</option>
                            <option value="fijo" <?php echo $tipo_pago_real === 'fijo' ? 'selected' : ''; ?>>Fijo</option>
                        </select>
                    </div>

                    <div class="grupo-formulario">
                        <label class="required">Moneda</label>
                        <select name="moneda" required>
                            <option value="MXN" <?php echo $vacante['moneda'] === 'MXN' ? 'selected' : ''; ?>>($) - MXN</option>
                        </select>
                    </div>
                </div>

                <div id="rangoPago" class="form-row <?php echo $tipo_pago_real !== 'rango' ? 'hidden' : ''; ?>">
                    <div class="grupo-formulario">
                        <label>Mínimo</label>
                        <input type="text" name="salario_minimo_display" class="salario-input" min="0" step="0.01" 
                               value="<?php echo ($vacante['salario_minimo'] > 0) ? number_format($vacante['salario_minimo'], 2, '.', ',') : ''; ?>" 
                               placeholder="0.00">
                        <input type="hidden" name="salario_minimo" class="salario-hidden">
                    </div>
                    <div class="grupo-formulario">
                        <label>Máximo</label>
                        <input type="text" name="salario_maximo_display" class="salario-input" min="0" step="0.01" 
                               value="<?php echo ($vacante['salario_maximo'] > 0) ? number_format($vacante['salario_maximo'], 2, '.', ',') : ''; ?>" 
                               placeholder="0.00">
                        <input type="hidden" name="salario_maximo" class="salario-hidden">
                    </div>
                </div>

                <div id="pagoFijo" class="form-row <?php echo $tipo_pago_real !== 'fijo' ? 'hidden' : ''; ?>">
                    <div class="grupo-formulario form-col-full">
                        <label>Salario fijo</label>
                        <input type="text" name="salario_fijo_display" class="salario-input" min="0" step="0.01" 
                               value="<?php echo ($vacante['salario_fijo'] > 0) ? number_format($vacante['salario_fijo'], 2, '.', ',') : ''; ?>" 
                               placeholder="0.00">
                        <input type="hidden" name="salario_fijo" class="salario-hidden">
                    </div>
                </div>

                <div class="grupo-formulario">
                    <label class="required">Tarifa</label>
                    <select name="tipo_tarifa" required>
                        <option value="">Seleccione tipo de tarifa</option>
                        <option value="mes" <?php echo $vacante['tipo_tarifa'] === 'mes' ? 'selected' : ''; ?>>Por Mes</option>
                    </select>
                </div>
            </div>

            <!-- Campo oculto para fecha_expiracion -->
            <input type="hidden" name="fecha_expiracion" id="fecha-expiracion">
            
            <!-- Campo oculto para indicar si no es remunerada (servicio social) -->
            <input type="hidden" name="es_servicio_social" id="es-servicio-social" value="<?php echo $es_practica_no_remunerada ? '1' : '0'; ?>">

            <!-- Botones de acción -->
            <div class="botones">
                <button type="button" class="btn-cancelar" onclick="window.location.href='manager-listado-empresas.php'">Cancelar</button>
                <button type="submit" class="btn-publicar">Guardar Cambios</button>
            </div>
        </form>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    <script>
    // Datos de estados y ciudades desde PHP
    const estadosYCiudades = <?php echo json_encode($estadosYCiudades); ?>;

    $(document).ready(function () {
        // Detectar si estamos en móvil
        const isMobile = window.innerWidth <= 768;

        // Modificar el comportamiento del sidebar con el contenedor principal
        const isPinned = localStorage.getItem('sidebarPinned') === 'true';
        if (isPinned && !isMobile) {
            $('.contenedor-principal').css('left', '250px');
        }

        $('#pinSidebar').on('click', function () {
            if (isMobile) return;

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

        // Inicializar Select2 para carrera
        $('.select2-carrera').select2({
            placeholder: "Buscar carrera...",
            allowClear: true
        });

        // Inicializar Select2 para cantidad
        $('.select2-cantidad').select2({
            placeholder: "Seleccione cantidad...",
            allowClear: true
        });

        // Inicializar Select2 para días de cierre
        $('.select2-dias').select2({
            placeholder: "Seleccione o escriba los días...",
            allowClear: true,
            tags: true,
            createTag: function (params) {
                if (/^\d+$/.test(params.term)) {
                    return {
                        id: params.term,
                        text: params.term + ' días'
                    };
                }
                return null;
            }
        });

        // ===================================================================
        // FORMATEO AUTOMÁTICO DE SALARIOS CON COMAS
        // ===================================================================
        function formatearNumero(numero) {
            // Eliminar todo excepto números y punto decimal
            let valor = numero.toString().replace(/[^\d.]/g, '');
            
            // Separar parte entera y decimal
            let partes = valor.split('.');
            let parteEntera = partes[0];
            let parteDecimal = partes[1] || '';
            
            // Formatear parte entera con comas
            parteEntera = parteEntera.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            
            // Retornar con parte decimal si existe
            return parteDecimal ? parteEntera + '.' + parteDecimal : parteEntera;
        }

        function desformatearNumero(numeroFormateado) {
            // Eliminar comas para obtener el número puro
            return numeroFormateado.replace(/,/g, '');
        }

        // Aplicar formateo a todos los inputs de salario
        $('.salario-input').on('input', function() {
            let input = $(this);
            let valorSinFormato = desformatearNumero(input.val());
            
            // Validar que solo contenga números y punto decimal
            if (!/^\d*\.?\d*$/.test(valorSinFormato)) {
                // Si no es válido, restaurar el último valor válido
                valorSinFormato = input.data('last-valid') || '';
            }
            
            // Guardar el último valor válido
            input.data('last-valid', valorSinFormato);
            
            // Formatear el valor
            let valorFormateado = valorSinFormato ? formatearNumero(valorSinFormato) : '';
            
            // Actualizar el input visible
            input.val(valorFormateado);
            
            // Actualizar el campo oculto con el valor sin formato
            let hiddenInput = input.siblings('.salario-hidden');
            if (!hiddenInput.length) {
                hiddenInput = input.parent().find('.salario-hidden');
            }
            hiddenInput.val(valorSinFormato || '');
        });

        // Formatear valores iniciales al cargar
        $('.salario-input').each(function() {
            let input = $(this);
            let valorActual = input.val();
            if (valorActual) {
                let valorSinFormato = desformatearNumero(valorActual);
                input.data('last-valid', valorSinFormato);
                
                // Actualizar el campo oculto
                let hiddenInput = input.siblings('.salario-hidden');
                if (!hiddenInput.length) {
                    hiddenInput = input.parent().find('.salario-hidden');
                }
                hiddenInput.val(valorSinFormato);
            }
        });

        // ===========================================================
        // >>> CAMBIO DE ESTADO: Actualizar ciudades dinámicamente
        // ===========================================================
        $('#estado-select').on('change', function() {
            const estadoSeleccionado = $(this).val();
            const $ciudadSelect = $('#ciudad-select');
            
            // Limpiar select de ciudades
            $ciudadSelect.empty();
            $ciudadSelect.append('<option value="">Seleccione una ciudad</option>');
            
            // Si hay un estado seleccionado, agregar sus ciudades
            if (estadoSeleccionado && estadosYCiudades[estadoSeleccionado]) {
                estadosYCiudades[estadoSeleccionado].forEach(function(ciudad) {
                    $ciudadSelect.append(`<option value="${ciudad}">${ciudad}</option>`);
                });
            }
        });

        // Inicializar Quill con más opciones de formato
        var quill = new Quill('#editor', {
            theme: 'snow',
            placeholder: 'Escriba la descripción de la vacante...',
            modules: {
                toolbar: [
                    [{ 'header': [1, 2, 3, 4, 5, 6, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['link', 'blockquote', 'code-block'],
                    [{ 'indent': '-1'}, { 'indent': '+1' }],
                    [{ 'align': [] }],
                    ['clean']
                ]
            }
        });

        // Cargar la descripción existente
        quill.root.innerHTML = <?php echo json_encode($vacante['descripcion'] ?? ''); ?>;

        // Crear y añadir contador de palabras debajo del editor
        var editorContainer = $('#editor').closest('.grupo-formulario');
        var wordCountDisplay = $('<div>', {
            class: 'word-count-display',
            style: 'margin-top: 5px; font-size: 12px; color: #666; text-align: right;'
        });
        editorContainer.append(wordCountDisplay);

        // Función para contar palabras en el texto
        function countWords(text) {
            var cleanText = text.replace(/<[^>]*>?/gm, '').trim();
            return cleanText ? cleanText.split(/\s+/).length : 0;
        }

        // Función para actualizar el contador y validar el límite
        function updateWordCount() {
            var text = quill.root.innerHTML;
            var wordCount = countWords(text);
            var remainingWords = 500 - wordCount;
            
            if (remainingWords >= 0) {
                wordCountDisplay.html('Palabras: ' + wordCount + '/500');
                wordCountDisplay.css('color', '#666');
            } else {
                wordCountDisplay.html('Límite excedido: ' + wordCount + '/500 (elimine ' + Math.abs(remainingWords) + ' palabras)');
                wordCountDisplay.css('color', '#dc2626');
            }
            
            return {
                wordCount: wordCount,
                remainingWords: remainingWords
            };
        }

        // Actualizar contador cuando cambia el texto
        quill.on('text-change', function() {
            var wordCountInfo = updateWordCount();
            
            // Actualizar el valor del campo oculto (IMPORTANTE: mantiene el HTML)
            $('#descripcion').val(quill.root.innerHTML);
            
            // Mostrar alerta si excede el límite
            if (wordCountInfo.remainingWords < 0 && !$('#word-limit-alert').length) {
                var alert = $('<div>', {
                    id: 'word-limit-alert',
                    class: 'notification',
                    style: 'background-color: #dc2626;',
                    text: 'Se ha alcanzado el límite de 500 palabras'
                });
                $('body').append(alert);
                
                setTimeout(function() {
                    alert.fadeOut(300, function() {
                        $(this).remove();
                    });
                }, 3000);
            }
        });

        // Mostrar contador inicial
        updateWordCount();

        // Manejar el cambio entre rango y fijo
        $('#tipoPago').change(function () {
            if ($(this).val() === 'rango') {
                $('#rangoPago').removeClass('hidden');
                $('#pagoFijo').addClass('hidden');
                $('[name="salario_fijo"]').prop('required', false);
                $('[name="salario_fijo_display"]').prop('required', false);
                $('[name="salario_minimo"]').prop('required', true);
                $('[name="salario_maximo"]').prop('required', true);
            } else {
                $('#rangoPago').addClass('hidden');
                $('#pagoFijo').removeClass('hidden');
                $('[name="salario_fijo"]').prop('required', true);
                $('[name="salario_fijo_display"]').prop('required', true);
                $('[name="salario_minimo"]').prop('required', false);
                $('[name="salario_maximo"]').prop('required', false);
            }
        });

        // Funcionalidad para modalidades como tags
        const selectModalidad = document.getElementById('modalidad-select');
        const modalidadesSeleccionadas = document.getElementById('modalidades-seleccionadas');
        const modalidadHidden = document.getElementById('modalidad-hidden');
        const errorModalidad = document.getElementById('error-modalidad');
        const modalidadesElegidas = new Set(<?php echo json_encode(explode(',', $vacante['modalidad'] ?? '')); ?>);

        // Cargar las modalidades existentes como tags
        const modalidadesOpciones = {
            'medio_tiempo': 'Medio tiempo',
            'tiempo_completo': 'Tiempo completo',
            'remoto': 'Remoto',
            'hibrido': 'Híbrido'
        };
        modalidadesElegidas.forEach(value => {
            if (value && modalidadesOpciones[value]) {
                const tag = document.createElement('span');
                tag.className = 'modalidad-tag';
                tag.innerHTML = `
                    ${modalidadesOpciones[value]}
                    <span class="remove-tag" data-value="${value}">×</span>
                `;
                modalidadesSeleccionadas.appendChild(tag);
            }
        });

        // Actualizar el campo oculto al cargar la página
        actualizarCampoModalidad();

        selectModalidad.addEventListener('change', function () {
            const selectedValue = this.value;
            const selectedText = this.options[this.selectedIndex].text;

            if (selectedValue && !modalidadesElegidas.has(selectedValue)) {
                modalidadesElegidas.add(selectedValue);
                const tag = document.createElement('span');
                tag.className = 'modalidad-tag';
                tag.innerHTML = `
                    ${selectedText}
                    <span class="remove-tag" data-value="${selectedValue}">×</span>
                `;
                modalidadesSeleccionadas.appendChild(tag);
                
                // Actualizar el campo oculto con todas las modalidades
                actualizarCampoModalidad();
                
                // Ocultar mensaje de error si hay al menos una modalidad
                errorModalidad.style.display = 'none';
            }
            this.value = ''; // Limpiar el select después de seleccionar
        });

        // Evento para eliminar modalidades
        modalidadesSeleccionadas.addEventListener('click', function (e) {
            if (e.target.classList.contains('remove-tag')) {
                const value = e.target.dataset.value;
                modalidadesElegidas.delete(value);
                e.target.parentElement.remove();
                
                // Actualizar el campo oculto con las modalidades restantes
                actualizarCampoModalidad();
                
                // Mostrar mensaje de error si no hay modalidades seleccionadas
                if (modalidadesElegidas.size === 0) {
                    errorModalidad.style.display = 'block';
                }
            }
        });

        // Función para actualizar el campo oculto con las modalidades seleccionadas
        function actualizarCampoModalidad() {
            modalidadHidden.value = Array.from(modalidadesElegidas).join(',');
        }

        // Funcionalidad para carreras como tags con Select2
        const carrerasSeleccionadas = document.getElementById('carreras-seleccionadas');
        const carreraHidden = document.getElementById('carrera-hidden');
        const carrerasElegidas = new Set(<?php echo json_encode(array_filter(explode(',', $vacante['carrera'] ?? ''))); ?>);

        // Cargar las carreras existentes como tags
        carrerasElegidas.forEach(value => {
            if (value) {
                const tag = document.createElement('span');
                tag.className = 'carrera-tag';
                tag.innerHTML = `
                    ${value}
                    <span class="remove-tag" data-value="${value}">×</span>
                `;
                carrerasSeleccionadas.appendChild(tag);
            }
        });

        // Actualizar el campo oculto al cargar la página
        actualizarCampoCarrera();

        // Evento de selección para Select2 de carreras
        $('#carrera-select').on('select2:select', function(e) {
            const selectedValue = e.params.data.id;
            const selectedText = e.params.data.text;
            
            // Verificar si ya hay 5 carreras seleccionadas
            if (carrerasElegidas.size >= 5) {
                // Mostrar un mensaje de error
                const errorMsg = document.getElementById('error-carrera');
                if (!errorMsg) {
                    const errorDiv = document.createElement('div');
                    errorDiv.id = 'error-carrera';
                    errorDiv.className = 'error-mensaje';
                    errorDiv.textContent = 'Solo puedes seleccionar un máximo de 5 carreras';
                    carrerasSeleccionadas.parentNode.insertBefore(errorDiv, carrerasSeleccionadas.nextSibling);
                } else {
                    errorMsg.style.display = 'block';
                }
                
                // Limpiar la selección actual
                $(this).val(null).trigger('change');
                return;
            }
            
            // Ocultar error si está visible
            const errorMsg = document.getElementById('error-carrera');
            if (errorMsg) {
                errorMsg.style.display = 'none';
            }
            
            if (selectedValue && !carrerasElegidas.has(selectedValue)) {
                carrerasElegidas.add(selectedValue);
                const tag = document.createElement('span');
                tag.className = 'carrera-tag';
                tag.innerHTML = `
                    ${selectedText}
                    <span class="remove-tag" data-value="${selectedValue}">×</span>
                `;
                carrerasSeleccionadas.appendChild(tag);
                
                // Actualizar el campo oculto con todas las carreras
                actualizarCampoCarrera();
            }
            // Limpiar el select después de seleccionar para permitir nuevas selecciones
            $(this).val(null).trigger('change');
        });

        // Evento para eliminar carreras
        carrerasSeleccionadas.addEventListener('click', function (e) {
            if (e.target.classList.contains('remove-tag')) {
                const value = e.target.dataset.value;
                carrerasElegidas.delete(value);
                e.target.parentElement.remove();
                
                // Actualizar el campo oculto con las carreras restantes
                actualizarCampoCarrera();
                
                // Ocultar mensaje de error si hay menos de 5 carreras
                if (carrerasElegidas.size < 5) {
                    const errorMsg = document.getElementById('error-carrera');
                    if (errorMsg) {
                        errorMsg.style.display = 'none';
                    }
                }
            }
        });

        // Función para actualizar el campo oculto con las carreras seleccionadas
        function actualizarCampoCarrera() {
            carreraHidden.value = Array.from(carrerasElegidas).join(',');
        }

        // FUNCIÓN MEJORADA: Controlar campos de remuneración
        function controlarCamposRemuneracion(mostrar) {
            const $remuneracionContainer = $('#remuneracion-container');
            
            if (!mostrar) {
                // Ocultar contenedor
                $remuneracionContainer.hide();
                
                // Deshabilitar campos para que no se envíen en el formulario
                $remuneracionContainer.find('input, select').prop('disabled', true);
                $remuneracionContainer.find('input, select').prop('required', false);
            } else {
                // Mostrar contenedor
                $remuneracionContainer.show();
                
                // Rehabilitar campos
                $remuneracionContainer.find('input, select').prop('disabled', false);
                
                // Restablecer campos requeridos según el tipo de pago
                $('[name="moneda"]').prop('required', true);
                $('[name="tipo_tarifa"]').prop('required', true);
                
                // Aplicar el estado correcto de tipo de pago (rango o fijo)
                const tipoPagoActual = $('#tipoPago').val();
                if (tipoPagoActual === 'rango') {
                    $('#rangoPago').removeClass('hidden');
                    $('#pagoFijo').addClass('hidden');
                    $('[name="salario_minimo"]').prop('required', true);
                    $('[name="salario_maximo"]').prop('required', true);
                    $('[name="salario_fijo"]').prop('required', false);
                    $('[name="salario_fijo_display"]').prop('required', false);
                } else {
                    $('#rangoPago').addClass('hidden');
                    $('#pagoFijo').removeClass('hidden');
                    $('[name="salario_fijo"]').prop('required', true);
                    $('[name="salario_fijo_display"]').prop('required', true);
                    $('[name="salario_minimo"]').prop('required', false);
                    $('[name="salario_maximo"]').prop('required', false);
                }
            }
        }

        // NUEVA FUNCIONALIDAD: Controlar la visibilidad del contenedor de remuneración
        $('#es-remunerada').change(function() {
            const esRemunerada = $(this).val();
            
            if (esRemunerada === 'no') {
                // Ocultar y deshabilitar campos de remuneración
                controlarCamposRemuneracion(false);
            } else if (esRemunerada === 'si') {
                // Mostrar y habilitar campos de remuneración
                controlarCamposRemuneracion(true);
            } else {
                // Si no hay selección, ocultar
                controlarCamposRemuneracion(false);
            }
        });

        // Controlar la visibilidad del contenedor de remuneración según el tipo de vacante
        $('select[name="tipo"]').change(function() {
            const tipoVacante = $(this).val();
            const $remuneradaGrupo = $('#remunerada-grupo');
            const $esRemunerada = $('#es-remunerada');
            
            if (tipoVacante === 'Servicio Social') {
                // Para servicio social, ocultar la pregunta y el contenedor de remuneración
                $remuneradaGrupo.hide();
                $esRemunerada.prop('required', false);
                controlarCamposRemuneracion(false);
                // Limpiar la selección
                $esRemunerada.val('');
            } else if (tipoVacante === 'Prácticas') {
                // Para prácticas, mostrar la pregunta de remuneración
                $remuneradaGrupo.show();
                $esRemunerada.prop('required', true);
            } else {
                // Si no hay selección, ocultar todo
                $remuneradaGrupo.hide();
                $esRemunerada.prop('required', false);
                controlarCamposRemuneracion(false);
            }
        });

        // Calcular fecha de expiración cuando cambie los días de cierre
        $('.select2-dias').on('change', function () {
            const diasCierre = $(this).val();
            const $vistaPrevia = $('#fecha-expiracion-vista');
            const $fechaExpiracionInput = $('#fecha-expiracion');

            if (diasCierre && /^\d+$/.test(diasCierre)) {
                // Obtener la fecha actual
                const fechaActual = new Date();
                const dias = parseInt(diasCierre);
                const fechaExpiracion = new Date(fechaActual);
                fechaExpiracion.setDate(fechaActual.getDate() + dias);

                // Formatear la fecha para el campo oculto (YYYY-MM-DD)
                const year = fechaExpiracion.getFullYear();
                const month = String(fechaExpiracion.getMonth() + 1).padStart(2, '0');
                const day = String(fechaExpiracion.getDate()).padStart(2, '0');
                const fechaExpiracionFormatted = `${year}-${month}-${day}`;
                
                // Formatear la fecha para la vista previa (DD Mes YYYY)
                const meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
                const fechaExpiracionVista = `${day} ${meses[fechaExpiracion.getMonth()]} ${year}`;
                
                // Guardar en el campo oculto
                $fechaExpiracionInput.val(fechaExpiracionFormatted);
                
                // Mostrar vista previa
                $vistaPrevia.text(`Fecha de expiración: ${fechaExpiracionVista}`);
            } else {
                $fechaExpiracionInput.val('');
                $vistaPrevia.text('');
            }
        });

        // Calcular la fecha de expiración al cargar la página
        setTimeout(function () {
            const fechaPublicacionStr = '<?php echo $vacante['fecha_publicacion'] ?? ''; ?>';
            const fechaExpiracionStr = '<?php echo $vacante['fecha_expiracion'] ?? ''; ?>';
            if (fechaPublicacionStr && fechaExpiracionStr) {
                const fechaPublicacion = new Date(fechaPublicacionStr);
                const fechaExpiracion = new Date(fechaExpiracionStr);
                if (!isNaN(fechaPublicacion.getTime()) && !isNaN(fechaExpiracion.getTime())) {
                    const diffTime = Math.abs(fechaExpiracion - fechaPublicacion);
                    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                    if (diffDays) {
                        $('.select2-dias').val(diffDays).trigger('change');
                    }
                }
            }
        }, 100);

        // Validación del formulario - MODIFICADO para manejar prácticas no remuneradas
        $('#vacante-form').on('submit', function(e) {
            e.preventDefault();

            // Validar descripción
            const descripcion = quill.root.innerHTML;
            const wordCountInfo = updateWordCount();
            
            if (descripcion === '<p><br></p>' || descripcion === '') {
                $('#error-descripcion').text('La descripción es obligatoria');
                $('#error-descripcion').show();
                return false;
            } else if (wordCountInfo.remainingWords < 0) {
                $('#error-descripcion').text('La descripción excede el límite de 500 palabras');
                $('#error-descripcion').show();
                return false;
            } else {
                $('#error-descripcion').hide();
                // Guardar la versión CON etiquetas HTML en el campo oculto
                $('#descripcion').val(descripcion);
            }

            // Validar días de cierre
            const diasCierre = $('.select2-dias').val();
            if (!diasCierre) {
                $('#error-dias-cierre').text('Los días de cierre son obligatorios');
                $('#error-dias-cierre').show();
                return false;
            } else if (!(/^\d+$/.test(diasCierre))) {
                $('#error-dias-cierre').text('Por favor, ingrese solo números en los días de cierre');
                $('#error-dias-cierre').show();
                return false;
            } else {
                $('#error-dias-cierre').hide();
            }

            // Validar que al menos una modalidad esté seleccionada
            if (modalidadesElegidas.size === 0) {
                $('#error-modalidad').show();
                return false;
            } else {
                $('#error-modalidad').hide();
            }

            // Validar fecha de expiración
            const fechaExpiracion = $('#fecha-expiracion').val();
            if (!fechaExpiracion) {
                $('#error-dias-cierre').text('No se pudo calcular la fecha de expiración. Seleccione los días de cierre.');
                $('#error-dias-cierre').show();
                return false;
            }

            // Validar remuneración solo si el campo está visible (para prácticas)
            const tipoVacante = $('select[name="tipo"]').val();
            if (tipoVacante === 'Prácticas') {
                const esRemunerada = $('#es-remunerada').val();
                if (!esRemunerada) {
                    alert('Por favor, seleccione si la vacante será remunerada o no.');
                    return false;
                }
            }

            // Antes de enviar, asegurar que los campos hidden de salario estén actualizados
            $('.salario-input').each(function() {
                let input = $(this);
                let valorSinFormato = desformatearNumero(input.val());
                let hiddenInput = input.siblings('.salario-hidden');
                if (!hiddenInput.length) {
                    hiddenInput = input.parent().find('.salario-hidden');
                }
                hiddenInput.val(valorSinFormato || '');
            });

            // Rehabilitar campos deshabilitados temporalmente para el envío
            $('#remuneracion-container').find('input, select').prop('disabled', false);

            // Si todo está bien, enviar el formulario
            this.submit();
        });
    });
    </script>
</body>

</html>