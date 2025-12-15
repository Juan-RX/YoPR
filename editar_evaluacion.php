<?php
session_start();

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login_y_registro.php");
    exit;
}

require_once 'functions.php';

// Verificar si se proporcionó un ID válido
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: mis_evaluaciones.php?error=id_invalido");
    exit;
}

$evaluacion_id = (int)$_GET['id'];
$usuario_id = (int)$_SESSION['usuario_id'];

// Conectar a la base de datos
$conexion = conectarDB();

// Obtener el ID de la empresa
$query_empresa = "SELECT id FROM empresas WHERE usuario_id = ?";
$stmt_empresa = $conexion->prepare($query_empresa);
$stmt_empresa->bind_param("i", $usuario_id);
$stmt_empresa->execute();
$result_empresa = $stmt_empresa->get_result();
$empresa = $result_empresa->fetch_assoc();
$empresa_id = $empresa ? $empresa['id'] : 0;
$stmt_empresa->close();

// Obtener datos de la evaluación
$query_eval = "
    SELECT 
        e.*,
        v.titulo as vacante_titulo
    FROM evaluaciones e
    LEFT JOIN vacantes v ON e.vacante_id = v.id
    WHERE e.id = ? AND (e.empresa_id = ? OR e.empresa_id = 1)
";
$stmt_eval = $conexion->prepare($query_eval);
$stmt_eval->bind_param("ii", $evaluacion_id, $empresa_id);
$stmt_eval->execute();
$result_eval = $stmt_eval->get_result();

if ($result_eval->num_rows === 0) {
    header("Location: mis_evaluaciones.php?error=evaluacion_no_encontrada");
    exit;
}

$evaluacion = $result_eval->fetch_assoc();
$stmt_eval->close();

// NOTA: Las plantillas predefinidas (empresa_id = 1) ahora se pueden editar
// para ajustar los valores porcentuales (valor_puntuacion) de las evaluaciones de confianza

// Obtener las preguntas de la evaluación
$query_preguntas = "
    SELECT 
        pe.*
    FROM preguntas_evaluacion pe
    WHERE pe.evaluacion_id = ?
    ORDER BY pe.orden ASC
";
$stmt_preguntas = $conexion->prepare($query_preguntas);
$stmt_preguntas->bind_param("i", $evaluacion_id);
$stmt_preguntas->execute();
$result_preguntas = $stmt_preguntas->get_result();

$preguntas = [];
while ($row = $result_preguntas->fetch_assoc()) {
    $preguntas[] = $row;
}
$stmt_preguntas->close();

// Obtener las opciones de cada pregunta (si es de tipo múltiple)
foreach ($preguntas as &$pregunta) {
    if ($pregunta['tipo'] === 'multiple') {
        $query_opciones = "
            SELECT *
            FROM opciones_respuesta
            WHERE pregunta_id = ?
            ORDER BY orden ASC
        ";
        $stmt_opciones = $conexion->prepare($query_opciones);
        $stmt_opciones->bind_param("i", $pregunta['id']);
        $stmt_opciones->execute();
        $result_opciones = $stmt_opciones->get_result();
        
        $pregunta['opciones'] = [];
        while ($opcion = $result_opciones->fetch_assoc()) {
            $pregunta['opciones'][] = $opcion;
        }
        $stmt_opciones->close();
    }
}

$conexion->close();

// Mapeo de tipos de evaluación a nombres legibles
$tipos_evaluacion_map = [
    'confianza' => 'Confianza',
    'psicometrico' => 'Psicométrica',
    'personalizado' => 'Personalizada'
];
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Evaluación</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="./Logooo Yp.png" type="image/png">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <?php include './userbar.php'; ?>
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

        .section-card {
            background-color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .section-title {
            font-size: 1.3rem;
            color: #1e40af;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e0e7ff;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .grupo-formulario {
            display: flex;
            flex-direction: column;
        }

        .grupo-formulario label {
            font-size: 0.95rem;
            color: #64748b;
            margin-bottom: 8px;
            font-weight: 500;
        }

        .grupo-formulario label.required::after {
            content: ' *';
            color: #dc2626;
        }

        .grupo-formulario input,
        .grupo-formulario select,
        .grupo-formulario textarea {
            padding: 12px;
            border: 1.5px solid #e0e7ff;
            border-radius: 10px;
            font-size: 0.95rem;
            transition: all 0.3s;
        }

        .grupo-formulario input:focus,
        .grupo-formulario select:focus,
        .grupo-formulario textarea:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .tipo-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            background-color: #e0e7ff;
            color: #3730a3;
            margin-bottom: 10px;
        }

        .pregunta-personalizada {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            border: 1px solid #e0e7ff;
            margin-bottom: 15px;
            position: relative;
        }

        .pregunta-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .pregunta-numero {
            font-weight: 600;
            color: #2563eb;
            font-size: 1.1rem;
        }

        .btn-eliminar-pregunta {
            background: #dc2626;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.3s;
        }

        .btn-eliminar-pregunta:hover {
            background: #b91c1c;
        }

        .opcion-respuesta {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }

        .opcion-respuesta input[type="text"] {
            flex: 1;
        }

        .opcion-respuesta input[type="radio"] {
            width: 20px;
            height: 20px;
            accent-color: #16a34a;
        }

        .opcion-respuesta input[type="number"] {
            width: 70px;
            padding: 8px;
            border: 1.5px solid #e0e7ff;
            border-radius: 6px;
            font-size: 0.9rem;
            text-align: center;
        }

        .opcion-respuesta input[type="number"]:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .valor-puntuacion-label {
            font-size: 0.85rem;
            color: #64748b;
            font-weight: 500;
            white-space: nowrap;
        }

        .valor-puntuacion-container {
            display: flex;
            flex-direction: column;
            gap: 4px;
            align-items: center;
        }

        .btn-eliminar-opcion {
            background: #dc2626;
            color: white;
            border: none;
            padding: 6px 10px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.8rem;
        }

        .btn-eliminar-opcion:hover {
            background: #b91c1c;
        }

        .btn-agregar-opcion,
        .btn-agregar-pregunta {
            background: #2563eb;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-agregar-opcion:hover,
        .btn-agregar-pregunta:hover {
            background: #1d4ed8;
        }

        .botones {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 30px;
        }

        .btn-cancelar,
        .btn-guardar {
            padding: 12px 30px;
            border-radius: 10px;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
        }

        .btn-cancelar {
            background-color: #f1f5f9;
            color: #64748b;
        }

        .btn-cancelar:hover {
            background-color: #e2e8f0;
        }

        .btn-guardar {
            background-color: #2563eb;
            color: white;
        }

        .btn-guardar:hover {
            background-color: #1d4ed8;
        }

        .alerta {
            background-color: #fef3c7;
            border-left: 4px solid #f59e0b;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .alerta i {
            color: #f59e0b;
            margin-right: 10px;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0;
                padding: 15px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .botones {
                flex-direction: column;
            }

            .btn-cancelar,
            .btn-guardar {
                width: 100%;
            }
        }
    </style>
</head>

<body>
    <?php include './sidebar.php'; ?>

    <div class="contenedor-principal">
        <div class="contenido">
            <!-- Header -->
            <div class="header-seccion">
                <div>
                    <h1 class="titulo">Editar Evaluación</h1>
                    <span class="tipo-badge">
                        <?php echo htmlspecialchars($tipos_evaluacion_map[$evaluacion['tipo_evaluacion']] ?? $evaluacion['tipo_evaluacion']); ?>
                    </span>
                </div>
            </div>

            <?php if (isset($_GET['error'])): ?>
                <div class="alerta">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php
                    switch ($_GET['error']) {
                        case 'campos_obligatorios':
                            echo 'Por favor, completa todos los campos obligatorios.';
                            break;
                        case 'error_actualizar':
                            echo 'Hubo un error al actualizar la evaluación. Por favor, intenta de nuevo.';
                            break;
                        default:
                            echo 'Ocurrió un error. Por favor, intenta de nuevo.';
                    }
                    ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="procesar_editar_evaluacion.php" id="evaluacion-form">
                <input type="hidden" name="evaluacion_id" value="<?php echo $evaluacion['id']; ?>">
                <input type="hidden" name="tipo_evaluacion" value="<?php echo htmlspecialchars($evaluacion['tipo_evaluacion']); ?>">

                <!-- Información básica -->
                <div class="section-card">
                    <h2 class="section-title">Información básica</h2>

                    <div class="form-row">
                        <div class="grupo-formulario">
                            <label class="required">Título de la evaluación</label>
                            <input type="text" name="titulo" value="<?php echo htmlspecialchars($evaluacion['titulo']); ?>" required>
                        </div>
                    </div>

                    <div class="grupo-formulario">
                        <label>Descripción</label>
                        <textarea name="descripcion" rows="3"><?php echo htmlspecialchars($evaluacion['descripcion'] ?? ''); ?></textarea>
                    </div>
                </div>

                <!-- Preguntas -->
                <div class="section-card">
                    <h2 class="section-title">Preguntas</h2>

                    <div id="preguntas-container">
                        <?php foreach ($preguntas as $index => $pregunta): ?>
                            <div class="pregunta-personalizada" data-pregunta-id="<?php echo $pregunta['id']; ?>">
                                <div class="pregunta-header">
                                    <span class="pregunta-numero">Pregunta <?php echo $index + 1; ?></span>
                                    <?php if (count($preguntas) > 1): ?>
                                        <button type="button" class="btn-eliminar-pregunta" data-pregunta-id="<?php echo $pregunta['id']; ?>">
                                            <i class="fas fa-trash"></i> Eliminar
                                        </button>
                                    <?php endif; ?>
                                </div>

                                <div class="grupo-formulario">
                                    <label class="required">Pregunta</label>
                                    <input type="text" class="pregunta-texto" name="preguntas[<?php echo $pregunta['id']; ?>][texto]" 
                                           value="<?php echo htmlspecialchars($pregunta['pregunta']); ?>" required>
                                    <input type="hidden" name="preguntas[<?php echo $pregunta['id']; ?>][id]" value="<?php echo $pregunta['id']; ?>">
                                    <input type="hidden" name="preguntas[<?php echo $pregunta['id']; ?>][tipo]" value="<?php echo htmlspecialchars($pregunta['tipo']); ?>">
                                </div>

                                <?php if ($pregunta['tipo'] === 'multiple' && !empty($pregunta['opciones'])): ?>
                                    <div class="grupo-formulario">
                                        <label class="required">
                                            Opciones de respuesta (marca la correcta)
                                            <?php if ($evaluacion['tipo_evaluacion'] === 'confianza'): ?>
                                                - Valores entre paréntesis (1-5)
                                            <?php endif; ?>
                                        </label>
                                        <div class="opciones-container">
                                            <?php 
                                            $letras_opciones = ['A', 'B', 'C', 'D', 'E', 'F'];
                                            foreach ($pregunta['opciones'] as $opc_index => $opcion): 
                                                $letra_opcion = $letras_opciones[$opc_index] ?? ($opc_index + 1);
                                            ?>
                                                <div class="opcion-respuesta" data-opcion-id="<?php echo $opcion['id']; ?>">
                                                    <input type="radio" 
                                                           name="preguntas[<?php echo $pregunta['id']; ?>][correcta]" 
                                                           value="<?php echo $opcion['id']; ?>"
                                                           <?php echo $opcion['es_correcta'] ? 'checked' : ''; ?> 
                                                           required>
                                                    <span style="font-weight: 600; color: #64748b; min-width: 20px;"><?php echo $letra_opcion; ?>)</span>
                                                    <input type="text" 
                                                           class="opcion-texto" 
                                                           name="preguntas[<?php echo $pregunta['id']; ?>][opciones][<?php echo $opcion['id']; ?>]" 
                                                           value="<?php echo htmlspecialchars($opcion['opcion']); ?>" 
                                                           placeholder="Opción <?php echo $opc_index + 1; ?>" 
                                                           required>
                                                    <?php if ($evaluacion['tipo_evaluacion'] === 'confianza'): ?>
                                                        <span style="color: #64748b; font-weight: 600;">(</span>
                                                        <div class="valor-puntuacion-container">
                                                            <label class="valor-puntuacion-label">Valor</label>
                                                            <input type="number" 
                                                                   name="preguntas[<?php echo $pregunta['id']; ?>][valor_puntuacion][<?php echo $opcion['id']; ?>]" 
                                                                   value="<?php echo isset($opcion['valor_puntuacion']) ? (int)$opcion['valor_puntuacion'] : ''; ?>" 
                                                                   min="1" 
                                                                   max="5" 
                                                                   placeholder="1-5"
                                                                   required>
                                                        </div>
                                                        <span style="color: #64748b; font-weight: 600;">)</span>
                                                    <?php endif; ?>
                                                    <?php if (count($pregunta['opciones']) > 2): ?>
                                                        <button type="button" class="btn-eliminar-opcion" data-opcion-id="<?php echo $opcion['id']; ?>">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <button type="button" class="btn-agregar-opcion" data-pregunta-id="<?php echo $pregunta['id']; ?>" style="margin-top: 10px;">
                                            <i class="fas fa-plus"></i> Agregar opción
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" class="btn-agregar-pregunta" id="btn-agregar-pregunta" style="margin-top: 15px;">
                        <i class="fas fa-plus"></i> Agregar pregunta
                    </button>
                </div>

                <!-- Botones -->
                <div class="botones">
                    <button type="button" class="btn-cancelar" onclick="window.location.href='mis_evaluaciones.php'">Cancelar</button>
                    <button type="submit" class="btn-guardar">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            const isMobile = window.innerWidth <= 768;
            const isPinned = localStorage.getItem('sidebarPinned') === 'true';
            if (isPinned && !isMobile) {
                $('.contenedor-principal').css('left', '250px');
            }

            $('#pinSidebar').on('click', function() {
                if (isMobile) return;
                const newPinnedState = $('#sidebar').hasClass('pinned');
                $('.contenedor-principal').css('left', newPinnedState ? '250px' : '70px');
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

            // Variables para IDs temporales (nuevas preguntas/opciones)
            let tempPreguntaId = -1;
            let tempOpcionId = -1;
            const tipoEvaluacion = '<?php echo $evaluacion['tipo_evaluacion']; ?>';
            const esConfianza = tipoEvaluacion === 'confianza';
            const letrasOpciones = ['A', 'B', 'C', 'D', 'E', 'F'];

            // Función para generar HTML de opción con valor_puntuacion si es necesario
            function generarOpcionHTML(preguntaId, opcionId, numOpcion, letra, esNueva = false) {
                const prefix = esNueva ? 'preguntas_nuevas' : 'preguntas';
                const opcionesKey = esNueva ? 'opciones' : 'opciones';
                let html = `
                    <div class="opcion-respuesta" data-opcion-id="${opcionId}">
                        <input type="radio" name="${prefix}[${preguntaId}][correcta]" value="${opcionId}" required>
                        <span style="font-weight: 600; color: #64748b; min-width: 20px;">${letra})</span>
                        <input type="text" class="opcion-texto" name="${prefix}[${preguntaId}][${opcionesKey}][${opcionId}]" placeholder="Opción ${numOpcion}" required>`;
                
                if (esConfianza) {
                    html += `
                        <span style="color: #64748b; font-weight: 600;">(</span>
                        <div class="valor-puntuacion-container">
                            <label class="valor-puntuacion-label">Valor</label>
                            <input type="number" name="${prefix}[${preguntaId}][valor_puntuacion][${opcionId}]" min="1" max="5" placeholder="1-5" required style="text-align: center;">
                        </div>
                        <span style="color: #64748b; font-weight: 600;">)</span>`;
                }
                
                html += `
                        <button type="button" class="btn-eliminar-opcion" data-opcion-id="${opcionId}">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>`;
                
                return html;
            }

            // Agregar nueva pregunta
            $('#btn-agregar-pregunta').on('click', function() {
                const tipoPreguntas = '<?php echo $evaluacion['tipo_preguntas']; ?>';
                const numPreguntas = $('.pregunta-personalizada').length + 1;
                
                let preguntaHTML = `
                    <div class="pregunta-personalizada" data-pregunta-id="${tempPreguntaId}">
                        <div class="pregunta-header">
                            <span class="pregunta-numero">Pregunta ${numPreguntas}</span>
                            <button type="button" class="btn-eliminar-pregunta" data-pregunta-id="${tempPreguntaId}">
                                <i class="fas fa-trash"></i> Eliminar
                            </button>
                        </div>
                        
                        <div class="grupo-formulario">
                            <label class="required">Pregunta</label>
                            <input type="text" class="pregunta-texto" name="preguntas_nuevas[${tempPreguntaId}][texto]" placeholder="Escribe tu pregunta aquí..." required>
                            <input type="hidden" name="preguntas_nuevas[${tempPreguntaId}][tipo]" value="${tipoPreguntas}">
                        </div>
                `;

                if (tipoPreguntas === 'multiple') {
                    const labelTexto = esConfianza ? 'Opciones de respuesta (marca la correcta) - Valores entre paréntesis (1-5)' : 'Opciones de respuesta (marca la correcta)';
                    preguntaHTML += `
                        <div class="grupo-formulario">
                            <label class="required">${labelTexto}</label>
                            <div class="opciones-container">
                                ${generarOpcionHTML(tempPreguntaId, tempOpcionId, 1, 'A', true)}
                                ${generarOpcionHTML(tempPreguntaId, tempOpcionId - 1, 2, 'B', true)}
                            </div>
                            <button type="button" class="btn-agregar-opcion" data-pregunta-id="${tempPreguntaId}" style="margin-top: 10px;">
                                <i class="fas fa-plus"></i> Agregar opción
                            </button>
                        </div>
                    `;
                    tempOpcionId -= 2;
                }

                preguntaHTML += `</div>`;

                $('#preguntas-container').append(preguntaHTML);
                tempPreguntaId--;
                
                // Renumerar preguntas
                renumerarPreguntas();
            });

            // Eliminar pregunta
            $(document).on('click', '.btn-eliminar-pregunta', function() {
                const preguntaId = $(this).data('pregunta-id');
                const $pregunta = $(this).closest('.pregunta-personalizada');
                
                // Si es una pregunta existente, marcarla para eliminar
                if (preguntaId > 0) {
                    $('<input>').attr({
                        type: 'hidden',
                        name: 'preguntas_eliminar[]',
                        value: preguntaId
                    }).appendTo('#evaluacion-form');
                }
                
                $pregunta.remove();
                renumerarPreguntas();
            });

            // Agregar opción
            $(document).on('click', '.btn-agregar-opcion', function() {
                const preguntaId = $(this).data('pregunta-id');
                const $container = $(this).siblings('.opciones-container');
                const numOpciones = $container.find('.opcion-respuesta').length + 1;
                const esNueva = preguntaId < 0;
                const letra = letrasOpciones[numOpciones - 1] || String(numOpciones);
                
                const opcionHTML = generarOpcionHTML(preguntaId, tempOpcionId, numOpciones, letra, esNueva);
                
                $container.append(opcionHTML);
                tempOpcionId--;
                
                // Mostrar botones de eliminar si hay más de 2 opciones
                if ($container.find('.opcion-respuesta').length > 2) {
                    $container.find('.btn-eliminar-opcion').show();
                }
            });

            // Eliminar opción
            $(document).on('click', '.btn-eliminar-opcion', function() {
                const opcionId = $(this).data('opcion-id');
                const $container = $(this).closest('.opciones-container');
                const $opcion = $(this).closest('.opcion-respuesta');
                
                // Si es una opción existente, marcarla para eliminar
                if (opcionId > 0) {
                    $('<input>').attr({
                        type: 'hidden',
                        name: 'opciones_eliminar[]',
                        value: opcionId
                    }).appendTo('#evaluacion-form');
                }
                
                $opcion.remove();
                
                // Ocultar botones de eliminar si solo quedan 2 opciones
                if ($container.find('.opcion-respuesta').length <= 2) {
                    $container.find('.btn-eliminar-opcion').hide();
                }
                
                // Renumerar placeholders
                $container.find('.opcion-respuesta').each(function(index) {
                    $(this).find('.opcion-texto').attr('placeholder', 'Opción ' + (index + 1));
                });
            });

            // Función para renumerar preguntas
            function renumerarPreguntas() {
                $('.pregunta-personalizada').each(function(index) {
                    $(this).find('.pregunta-numero').text('Pregunta ' + (index + 1));
                });
            }

            // Validación del formulario
            $('#evaluacion-form').on('submit', function(e) {
                let valido = true;
                
                // Validar que haya al menos una pregunta
                if ($('.pregunta-personalizada').length === 0) {
                    alert('Debe haber al menos una pregunta');
                    e.preventDefault();
                    return false;
                }
                
                // Validar cada pregunta
                $('.pregunta-personalizada').each(function() {
                    const preguntaTexto = $(this).find('.pregunta-texto').val();
                    
                    if (!preguntaTexto || preguntaTexto.trim() === '') {
                        alert('Por favor complete todas las preguntas');
                        valido = false;
                        return false;
                    }
                    
                    // Si es de opción múltiple, validar opciones
                    const $opciones = $(this).find('.opciones-container');
                    if ($opciones.length > 0) {
                        let todasCompletas = true;
                        $opciones.find('.opcion-texto').each(function() {
                            if (!$(this).val() || $(this).val().trim() === '') {
                                todasCompletas = false;
                                return false;
                            }
                        });
                        
                        if (!todasCompletas) {
                            alert('Por favor complete todas las opciones de respuesta');
                            valido = false;
                            return false;
                        }
                        
                        // Validar que haya una respuesta marcada como correcta
                        const hayCorrecta = $(this).find('input[type="radio"]:checked').length > 0;
                        if (!hayCorrecta) {
                            alert('Por favor marque la respuesta correcta en cada pregunta');
                            valido = false;
                            return false;
                        }
                    }
                });
                
                if (!valido) {
                    e.preventDefault();
                    return false;
                }
            });
        });
    </script>
</body>

</html>