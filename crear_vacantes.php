<?php
// Iniciar la sesión
session_start();

// Verificar si el usuario ha iniciado sesión
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'functions.php';
include './sidebar.php';
include './userbar.php';

// Obtener estados y ciudades desde functions.php
$estadosYCiudades = obtenerEstadosYCiudades();

// Obtener carreras desde functions.php
$carreras = obtenerCarreras();

// En modo edición, deberías tener algo como:
// $vacante = obtenerVacantePorId($_GET['id']); 
// Aquí solo asumimos que $vacante podría existir o no.
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Crear Vacante</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="./assets/css/empresa/crear_vacantes.css"/>
  <style>
    /* mensajes de error consistentes */
    .error-mensaje{color:#dc2626;font-size:.9rem;margin-top:.35rem;display:none}
    .word-count-display{margin-top:5px;font-size:12px;color:#666;text-align:right}
    .hidden{display:none}
    
    /* Estilos para los tags de carreras */
    .carrera-tag {
      display: inline-block;
      background-color: #3b82f6;
      color: white;
      padding: 0.5rem 1rem;
      border-radius: 0.5rem;
      margin: 0.25rem;
      font-size: 0.9rem;
    }
    .carrera-tag .remove-tag {
      margin-left: 0.5rem;
      cursor: pointer;
      font-weight: bold;
      font-size: 1.2rem;
    }
    .carrera-tag .remove-tag:hover {
      color: #fecaca;
    }

    /* Estilos para la sección de evaluaciones */
    .radio-group {
      display: flex;
      gap: 2rem;
      margin-top: 1rem;
    }

    .radio-option {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      cursor: pointer;
    }

    .radio-option input[type="radio"] {
      width: 20px;
      height: 20px;
      cursor: pointer;
      accent-color: #2563eb;
    }

    .radio-option label {
      cursor: pointer;
      font-size: 1rem;
    }

    .tipo-evaluacion-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-top: 1rem;
    }

    .tipo-evaluacion-card {
      border: 2px solid #e0e7ff;
      border-radius: 10px;
      padding: 1.5rem;
      text-align: center;
      cursor: pointer;
      transition: all 0.3s;
      background: #f8fafc;
    }

    .tipo-evaluacion-card:hover {
      border-color: #2563eb;
      background: #eff6ff;
    }

    .tipo-evaluacion-card.selected {
      border-color: #2563eb;
      background: #dbeafe;
    }

    .tipo-evaluacion-card i {
      font-size: 2rem;
      color: #2563eb;
      margin-bottom: 0.5rem;
    }

    .tipo-evaluacion-card h3 {
      font-size: 1.1rem;
      margin-bottom: 0.5rem;
      color: #1e40af;
    }

    .tipo-evaluacion-card p {
      font-size: 0.85rem;
      color: #64748b;
    }

    /* Plantilla de preguntas */
    .plantilla-preguntas {
      margin-top: 1.5rem;
      padding: 1.5rem;
      background: #f8fafc;
      border-radius: 10px;
      border: 1px solid #e0e7ff;
    }

    .pregunta-item {
      background: white;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1rem;
      border: 1px solid #e0e7ff;
    }

    .pregunta-item h4 {
      color: #1e40af;
      margin-bottom: 0.5rem;
      font-size: 0.95rem;
    }

    .opciones-list {
      margin-top: 0.5rem;
      padding-left: 1.5rem;
    }

    .opciones-list li {
      margin-bottom: 0.3rem;
      font-size: 0.9rem;
    }

    .opcion-correcta {
      color: #166534;
      font-weight: 600;
    }

    /* Editor de preguntas personalizadas */
    .preguntas-personalizadas-container {
      margin-top: 1.5rem;
    }

    .pregunta-personalizada {
      background: white;
      padding: 1.5rem;
      border-radius: 10px;
      border: 1px solid #e0e7ff;
      margin-bottom: 1rem;
      position: relative;
    }

    .pregunta-personalizada .pregunta-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1rem;
    }

    .pregunta-personalizada .pregunta-numero {
      font-weight: 600;
      color: #2563eb;
    }

    .btn-eliminar-pregunta {
      background: #dc2626;
      color: white;
      border: none;
      padding: 0.5rem 1rem;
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
      gap: 0.5rem;
      margin-bottom: 0.5rem;
    }

    .opcion-respuesta input[type="text"] {
      flex: 1;
      padding: 0.5rem;
      border: 1.5px solid #e0e7ff;
      border-radius: 8px;
      font-size: 0.9rem;
    }

    .opcion-respuesta input[type="text"]:focus {
      outline: none;
      border-color: #2563eb;
    }

    .opcion-respuesta input[type="radio"] {
      width: 20px;
      height: 20px;
      accent-color: #16a34a;
    }

    .btn-agregar-opcion,
    .btn-agregar-pregunta {
      background: #2563eb;
      color: white;
      border: none;
      padding: 0.75rem 1.5rem;
      border-radius: 8px;
      cursor: pointer;
      font-size: 0.9rem;
      transition: all 0.3s;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
    }

    .btn-agregar-opcion:hover,
    .btn-agregar-pregunta:hover {
      background: #1d4ed8;
    }
  </style>
</head>
<body>
  <div class="contenedor-principal">
    <div class="header"><h1><?php echo isset($vacante) ? 'Editar vacante' : 'Crear una vacante'; ?></h1></div>

    <form method="POST" action="procesar_vacante.php" id="vacante-form">
      <div class="section-card">
        <h2 class="section-title">Información básica</h2>

        <div class="form-row">
          <div class="grupo-formulario">
            <label class="required">Título de la vacante</label>
            <input type="text" name="titulo" required
                   value="<?php echo isset($vacante['titulo']) ? htmlspecialchars($vacante['titulo']) : ''; ?>"/>
            <div class="helper-text">*Ej: Practicante de Marketing, Auxiliar Administrativo</div>
          </div>

          <div class="grupo-formulario">
            <label class="required">Categorías de la vacante</label>
            <select name="categoria" required>
              <option value="">Seleccione una opción</option>
              <?php
              $categorias = [
                "Económicas y Administrativas",
                "Ciencias Exactas y Naturales",
                "Ingeniería",
                "Ciencias Sociales",
                "Ciencias Biológicas y de Salud",
                "Humanidades y Artes"
              ];
              foreach ($categorias as $cat):
                $sel = (isset($vacante['categoria']) && $vacante['categoria']===$cat) ? 'selected' : '';
              ?>
                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($cat); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-row">
          <div class="grupo-formulario">
            <label class="required">Tipo de vacante</label>
            <select name="tipo" required>
              <option value="" <?php echo (isset($vacante) && empty($vacante['tipo'])) ? 'selected' : ''; ?>>Seleccione una opción</option>
              <option value="Prácticas" <?php echo (isset($vacante['tipo']) && $vacante['tipo']==='Prácticas') ? 'selected' : ''; ?>>Prácticas</option>
              <option value="Servicio Social" <?php echo (isset($vacante['tipo']) && $vacante['tipo']==='Servicio Social') ? 'selected' : ''; ?>>Servicio Social</option>
            </select>
          </div>

          <div class="grupo-formulario" id="remunerada-grupo" style="display:none;">
            <label class="required">¿La vacante será remunerada?</label>
            <select name="es_remunerada" id="es-remunerada">
              <option value="" <?php echo (isset($vacante) && ($vacante['es_remunerada']==='' || !isset($vacante['es_remunerada']))) ? 'selected' : ''; ?>>Seleccione una opción</option>
              <option value="si" <?php echo (isset($vacante['es_remunerada']) && $vacante['es_remunerada']==='si') ? 'selected' : ''; ?>>Sí</option>
              <option value="no" <?php echo (isset($vacante['es_remunerada']) && $vacante['es_remunerada']==='no') ? 'selected' : ''; ?>>No</option>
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
            <input type="hidden" name="carrera" id="carrera-hidden"
                   value="<?php echo isset($vacante['carrera']) ? htmlspecialchars($vacante['carrera']) : ''; ?>"/>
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
              <?php
              $modalidades = ["medio_tiempo"=>"Medio tiempo","tiempo_completo"=>"Tiempo completo","remoto"=>"Remoto","hibrido"=>"Híbrido"];
              $modsGuardadas = isset($vacante['modalidad']) ? explode(',', $vacante['modalidad']) : [];
              foreach ($modalidades as $val=>$label):
                echo '<option value="'.htmlspecialchars($val).'">'.htmlspecialchars($label).'</option>';
              endforeach;
              ?>
            </select>
            <div id="modalidades-seleccionadas" class="tags-container">
              <?php
              // Renderiza tags si vienen guardadas
              if (!empty($modsGuardadas)) {
                foreach ($modsGuardadas as $m) {
                  $m = trim($m);
                  if ($m==='') continue;
                  $label = isset($modalidades[$m]) ? $modalidades[$m] : $m;
                  echo '<span class="modalidad-tag">'.htmlspecialchars($label).'<span class="remove-tag" data-value="'.htmlspecialchars($m).'">×</span></span>';
                }
              }
              ?>
            </div>
            <input type="hidden" name="modalidad" id="modalidad-hidden"
                   value="<?php echo isset($vacante['modalidad']) ? htmlspecialchars($vacante['modalidad']) : ''; ?>"/>
            <div class="error-mensaje" id="error-modalidad">Por favor, seleccione al menos una modalidad</div>
          </div>
        </div>
      </div>

      <div class="section-card">
        <h2 class="section-title">Descripción</h2>

        <div class="grupo-formulario">
          <label class="required">Descripción detallada de la vacante</label>
          <div id="editor" class="editor-container"></div>
          <input type="hidden" name="descripcion" id="descripcion"
                 value="<?php echo isset($vacante['descripcion']) ? htmlspecialchars($vacante['descripcion']) : ''; ?>"/>
          <div class="error-mensaje" id="error-descripcion">La descripción es obligatoria</div>
        </div>

        <div class="form-row">
          <div class="grupo-formulario">
            <label>Cantidad a reclutar</label>
            <select class="select2-cantidad" name="cantidad">
              <option value="">Seleccione cantidad...</option>
              <?php
              $cantidades = ["1"=>"1 persona","2"=>"2 personas","3"=>"3 personas","4"=>"4 personas","5"=>"5 personas","mas"=>"Más de 5 personas"];
              foreach ($cantidades as $val=>$label):
                $sel = (isset($vacante['cantidad']) && (string)$vacante['cantidad']===(string)$val) ? 'selected' : '';
                echo '<option value="'.htmlspecialchars($val).'" '.$sel.'>'.htmlspecialchars($label).'</option>';
              endforeach;
              ?>
            </select>
          </div>

          <div class="grupo-formulario">
            <label class="required">Días de cierre</label>
            <select class="select2-dias" name="dias_cierre" required>
              <option value="">Seleccione o escriba los días...</option>
              <?php
              foreach ([15,30,45,60,90] as $d):
                $sel = (isset($vacante['dias_cierre']) && (int)$vacante['dias_cierre']===$d) ? 'selected' : '';
                echo '<option value="'.$d.'" '.$sel.'>'.$d.' días</option>';
              endforeach;
              ?>
            </select>
            <div class="error-mensaje" id="error-dias-cierre">Los días de cierre son obligatorios</div>
            <div class="fecha-expiracion-vista" id="fecha-expiracion-vista">
              <?php
              if (!empty($vacante['fecha_expiracion'])) {
                $ts = strtotime($vacante['fecha_expiracion']);
                $meses = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
                echo 'Fecha de expiración: '.date('d', $ts).' '.$meses[(int)date('m',$ts)-1].' '.date('Y',$ts);
              }
              ?>
            </div>
          </div>
        </div>
      </div>

      <div class="section-card" id="remuneracion-container" style="display:none;">
        <h2 class="section-title">Remuneración</h2>

        <div class="form-row">
          <div class="grupo-formulario">
            <label>Mostrar pago por</label>
            <select name="tipo_pago" id="tipoPago">
              <option value="rango" <?php echo (isset($vacante['tipo_pago']) && $vacante['tipo_pago']==='rango') ? 'selected' : ''; ?>>Rango</option>
              <option value="fijo"  <?php echo (isset($vacante['tipo_pago']) && $vacante['tipo_pago']==='fijo')  ? 'selected' : ''; ?>>Fijo</option>
            </select>
          </div>

          <div class="grupo-formulario">
            <label class="required">Moneda</label>
            <select name="moneda" required>
              <option value="MXN" <?php echo (isset($vacante['moneda']) && $vacante['moneda']==='MXN') ? 'selected' : ''; ?>>($) - MXN</option>
            </select>
          </div>
        </div>

        <div id="rangoPago" class="form-row">
          <div class="grupo-formulario">
            <label>Mínimo</label>
            <input type="number" name="salario_minimo" min="0" max="10000" step="0.01"
                   value="<?php echo isset($vacante['salario_minimo']) ? htmlspecialchars($vacante['salario_minimo']) : ''; ?>">
            <div class="error-mensaje" id="error-salario-min"></div>
          </div>
          <div class="grupo-formulario">
            <label>Máximo</label>
            <input type="number" name="salario_maximo" min="0" max="10000" step="0.01"
                   value="<?php echo isset($vacante['salario_maximo']) ? htmlspecialchars($vacante['salario_maximo']) : ''; ?>">
            <div class="error-mensaje" id="error-salario-max"></div>
          </div>
        </div>

        <div id="pagoFijo" class="form-row hidden">
          <div class="grupo-formulario form-col-full">
            <label>Salario fijo</label>
            <input type="number" name="salario_fijo" min="0" max="10000" step="0.01"
                   value="<?php echo isset($vacante['salario_fijo']) ? htmlspecialchars($vacante['salario_fijo']) : ''; ?>">
            <div class="error-mensaje" id="error-salario-fijo"></div>
          </div>
        </div>

        <div class="grupo-formulario">
          <label class="required">Tarifa</label>
          <select name="tipo_tarifa" required>
            <option value="">Seleccione tipo de tarifa</option>
            <option value="mes" <?php echo (isset($vacante['tipo_tarifa']) && $vacante['tipo_tarifa']==='mes') ? 'selected' : ''; ?>>Por Mes</option>
          </select>
        </div>
      </div>

      <div class="section-card">
        <h2 class="section-title">Evaluación (Opcional)</h2>

        <div class="grupo-formulario">
          <label>¿Deseas agregar una evaluación?</label>
          <div class="radio-group">
            <div class="radio-option">
              <input type="radio" id="evaluacion-no" name="tiene_evaluacion" value="no" checked>
              <label for="evaluacion-no">No</label>
            </div>
            <div class="radio-option">
              <input type="radio" id="evaluacion-si" name="tiene_evaluacion" value="si">
              <label for="evaluacion-si">Sí</label>
            </div>
          </div>
        </div>

        <div id="evaluacion-config" class="hidden">
          <div class="grupo-formulario">
            <label class="required">Tipo de evaluación</label>
            <div class="tipo-evaluacion-grid">
              <div class="tipo-evaluacion-card" data-tipo="confianza">
                <i class="fas fa-shield-alt"></i>
                <h3>Confianza</h3>
                <p>Evaluación de honestidad e integridad</p>
              </div>
              <div class="tipo-evaluacion-card" data-tipo="psicometrico">
                <i class="fas fa-brain"></i>
                <h3>Psicométrico</h3>
                <p>Habilidades cognitivas y razonamiento</p>
              </div>
              <div class="tipo-evaluacion-card" data-tipo="personalizado">
                <i class="fas fa-edit"></i>
                <h3>Personalizado</h3>
                <p>Crea tu propia evaluación</p>
              </div>
            </div>
            <input type="hidden" name="tipo_evaluacion" id="tipo-evaluacion">
          </div>

          <div id="plantilla-confianza" class="plantilla-preguntas hidden">
            <h3 style="color: #1e40af; margin-bottom: 1rem;">Plantilla: Evaluación de Confianza Laboral</h3>
            <p style="color: #64748b; margin-bottom: 1rem;">Evaluación de 20 reactivos sobre integridad, responsabilidad y lealtad.</p>
          
            <div class="pregunta-item">
              <h4>1. Si encuentro dinero en la oficina y nadie lo reclama, yo...</h4>
              <ul class="opciones-list">
                <li>Me lo quedo, es poca cantidad.</li>
                <li>Espero unos días y si nadie pregunta, lo uso.</li>
                <li>Lo entrego a alguien de confianza.</li>
                <li class="opcion-correcta">✓ Lo entrego al área correspondiente o al jefe inmediato.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>2. Si cometo un error que nadie ha notado...</h4>
              <ul class="opciones-list">
                <li>Lo dejo pasar, no afecta a nadie.</li>
                <li>Espero a ver si alguien lo nota.</li>
                <li>Lo comento con un compañero.</li>
                <li class="opcion-correcta">✓ Lo informo y busco corregirlo.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>3. Un cliente me ofrece un regalo costoso por acelerar un trámite.</h4>
              <ul class="opciones-list">
                <li>Lo acepto, todos lo hacen.</li>
                <li>Lo acepto si no afecta a nadie.</li>
                <li>Lo rechazo sin decir nada.</li>
                <li class="opcion-correcta">✓ Lo rechazo y lo reporto a mi superior.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>4. Si mi jefe me pide firmar por él un documento oficial, yo...</h4>
              <ul class="opciones-list">
                <li>Lo hago, confío en él.</li>
                <li>Solo si sé que no hay problema.</li>
                <li>Le explico que no puedo hacerlo.</li>
                <li class="opcion-correcta">✓ Me niego y lo reporto si es necesario.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>5. Si un compañero me pide cubrirlo porque llegó tarde...</h4>
              <ul class="opciones-list">
                <li>Lo cubro, no le hace daño a nadie.</li>
                <li>Lo cubro si él hace lo mismo por mí.</li>
                <li>Le digo que lo reporte él mismo.</li>
                <li class="opcion-correcta">✓ No lo cubro, no es correcto.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>6. Cuando tengo varias tareas pendientes, suelo...</h4>
              <ul class="opciones-list">
                <li>Hacer solo las más fáciles.</li>
                <li>Pedir ayuda o priorizar.</li>
                <li>Esperar indicaciones.</li>
                <li class="opcion-correcta">✓ Organizarme para cumplir todas.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>7. Si me retraso por causas ajenas, yo...</h4>
              <ul class="opciones-list">
                <li>No digo nada, pasa seguido.</li>
                <li>Aviso cuando me preguntan.</li>
                <li class="opcion-correcta">✓ Informo y ofrezco reponer el tiempo.</li>
                <li>Invento una excusa.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>8. Si veo que un compañero incumple las normas...</h4>
              <ul class="opciones-list">
                <li>No me meto.</li>
                <li>Le comento que puede meterse en problemas.</li>
                <li class="opcion-correcta">✓ Lo reporto de inmediato.</li>
                <li>Lo comento con otros compañeros.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>9. Si me piden algo que no entiendo bien...</h4>
              <ul class="opciones-list">
                <li>Lo hago igual para no quedar mal.</li>
                <li class="opcion-correcta">✓ Pregunto para asegurarme.</li>
                <li>Pido a otro que me ayude.</li>
                <li>Lo intento y veo qué pasa.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>10. Si una norma me parece poco útil...</h4>
              <ul class="opciones-list">
                <li>No la sigo.</li>
                <li>La sigo solo si me conviene.</li>
                <li>La sigo igual, es parte del trabajo.</li>
                <li class="opcion-correcta">✓ La sigo y, si es necesario, propongo mejorarla.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>11. Si un amigo me pide información de la empresa, yo...</h4>
              <ul class="opciones-list">
                <li>Se la doy, si no es algo grave.</li>
                <li>Le doy solo parte.</li>
                <li class="opcion-correcta">✓ Le digo que no puedo compartir eso.</li>
                <li>Le explico que es información reservada.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>12. Si escucho rumores negativos sobre mi empresa...</h4>
              <ul class="opciones-list">
                <li>Los repito para confirmar.</li>
                <li>Los ignoro y sigo trabajando.</li>
                <li class="opcion-correcta">✓ Los desmiento si sé que son falsos.</li>
                <li>Solo los escucho, sin opinar.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>13. Si tengo acceso a datos confidenciales...</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ Los guardo sin compartirlos.</li>
                <li>A veces los comento si son inofensivos.</li>
                <li>Los comparto con personas de confianza.</li>
                <li>No les doy mucha importancia.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>14. Si la empresa enfrenta un problema público...</h4>
              <ul class="opciones-list">
                <li>Evito hablar del tema.</li>
                <li class="opcion-correcta">✓ Defiendo su reputación si tengo información.</li>
                <li>Comento mis opiniones libremente.</li>
                <li>Critico las decisiones, aunque sean internas.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>15. Si sé que un compañero roba tiempo o materiales...</h4>
              <ul class="opciones-list">
                <li>No me meto, no es mi asunto.</li>
                <li>Le advierto que puede perjudicarse.</li>
                <li class="opcion-correcta">✓ Lo reporto al área correspondiente.</li>
                <li>Solo lo comento con alguien más.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>16. Cuando me enojo en el trabajo...</h4>
              <ul class="opciones-list">
                <li>Lo demuestro abiertamente.</li>
                <li class="opcion-correcta">✓ Me retiro un momento para calmarme.</li>
                <li>Lo comento con otros compañeros.</li>
                <li>Intento disimularlo.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>17. Si me critican injustamente...</h4>
              <ul class="opciones-list">
                <li>Me defiendo de inmediato.</li>
                <li class="opcion-correcta">✓ Escucho y respondo con calma.</li>
                <li>Ignoro los comentarios.</li>
                <li>Me enojo y pierdo el control.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>18. Cuando hay cambios en la empresa...</h4>
              <ul class="opciones-list">
                <li>Me cuesta adaptarme.</li>
                <li>Los acepto si no me afectan.</li>
                <li class="opcion-correcta">✓ Me adapto con disposición.</li>
                <li>Los critico si no los entiendo.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>19. Si un superior no cumple las normas...</h4>
              <ul class="opciones-list">
                <li>Lo imito, es el ejemplo.</li>
                <li class="opcion-correcta">✓ Lo respeto, pero mantengo mis valores.</li>
                <li>Lo comento con compañeros.</li>
                <li>Lo ignoro.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>20. Me considero una persona confiable para manejar información sensible.</h4>
              <ul class="opciones-list">
                <li>No mucho.</li>
                <li>Depende de la situación.</li>
                <li>Sí, la mayoría de las veces.</li>
                <li class="opcion-correcta">✓ Totalmente.</li>
              </ul>
            </div>
          </div>
          
          <div id="plantilla-psicometrico" class="plantilla-preguntas hidden">
            <h3 style="color: #1e40af; margin-bottom: 1rem;">Plantilla: Evaluación Psicométrica v3</h3>
            <p style="color: #64748b; margin-bottom: 1rem;">20 preguntas de habilidades cognitivas y razonamiento (Lógico, Verbal, Numérico, Abstracto).</p>
          
            <div class="pregunta-item">
              <h4>1. Si todos los ingenieros son analíticos y algunos analíticos son creativos, ¿se puede afirmar que algunos ingenieros son creativos?</h4>
              <ul class="opciones-list">
                <li>Sí</li>
                <li>No</li>
                <li>Solo si todos los analíticos lo son</li>
                <li class="opcion-correcta">✓ No se puede determinar.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>2. Serie: 3-6-12-24</h4>
              <ul class="opciones-list">
                <li>36</li>
                <li>46</li>
                <li class="opcion-correcta">✓ 48</li>
                <li>60</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>3. Ana es mayor que Luis. Luis es mayor que Pedro. ¿Quién es el menor?</h4>
              <ul class="opciones-list">
                <li>Ana</li>
                <li>Luis</li>
                <li class="opcion-correcta">✓ Pedro</li>
                <li>No se puede saber.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>4. En una caja hay 5 pelotas rojas, 3 verdes y 2 azules. ¿Cuál es la probabilidad de sacar una verde?</h4>
              <ul class="opciones-list">
                <li>1/5</li>
                <li class="opcion-correcta">✓ 3/10</li>
                <li>1/2</li>
                <li>2/10</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>5. Si dos secretarios pueden archivar 600 documentos en 3 horas, ¿cuántos archivarán tres secretarios en el mismo tiempo al mismo ritmo?</h4>
              <ul class="opciones-list">
                <li>600</li>
                <li>800</li>
                <li class="opcion-correcta">✓ 900</li>
                <li>1,200</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>6. "Honestidad" es a "corrupción" como:</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ Verdad es a mentira</li>
                <li>Cielo es a nube</li>
                <li>Orden es a disciplina</li>
                <li>Amor es a afecto</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>7. Si alguien actúa con prudencia, significa que:</h4>
              <ul class="opciones-list">
                <li>Es impulsivo</li>
                <li class="opcion-correcta">✓ Es reservado y cuidadoso</li>
                <li>Es ambicioso</li>
                <li>Es indeciso</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>8. Todos los empleados deben llegar antes de las 8:00 am. Luis llegó a las 7:50 am. ¿Qué se puede concluir?</h4>
              <ul class="opciones-list">
                <li>Luis incumplió la norma.</li>
                <li class="opcion-correcta">✓ Luis llegó a tiempo.</li>
                <li>Luis fue sancionado.</li>
                <li>No hay información suficiente.</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>9. ¿Cuál de las siguientes palabras no pertenece al grupo?</h4>
              <ul class="opciones-list">
                <li>Tristeza</li>
                <li>Alegría</li>
                <li>Enojo</li>
                <li class="opcion-correcta">✓ Casa</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>10. 'Pluma' es a 'escribir' como 'pincel' es a:</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ Pintar</li>
                <li>Dibujar</li>
                <li>Crear</li>
                <li>Trazar</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>11. 15 + 8 × 2 = ?</h4>
              <ul class="opciones-list">
                <li>46</li>
                <li class="opcion-correcta">✓ 31</li>
                <li>23</li>
                <li>26</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>12. Si una camisa cuesta $240 y tiene 20% de descuento, ¿cuál es el precio final?</h4>
              <ul class="opciones-list">
                <li>$180</li>
                <li class="opcion-correcta">✓ $192</li>
                <li>$200</li>
                <li>$220</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>13. Si una persona ahorra $500 mensuales, ¿cuánto tendrá al cabo de un año?</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ $6,000</li>
                <li>$5,500</li>
                <li>$5,000</li>
                <li>$6,500</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>14. ¿Cuál número completa la secuencia? 4-8-16-32-</h4>
              <ul class="opciones-list">
                <li>48</li>
                <li>56</li>
                <li class="opcion-correcta">✓ 64</li>
                <li>60</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>15. Un grupo de trabajo tiene 8 hombres y 4 mujeres. ¿Qué porcentaje son mujeres?</h4>
              <ul class="opciones-list">
                <li>25%</li>
                <li class="opcion-correcta">✓ 33%</li>
                <li>40%</li>
                <li>50%</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>16. Si un cubo tiene una cara roja y la cara opuesta es azul, ¿cuántas caras no son ni rojas ni azules?</h4>
              <ul class="opciones-list">
                <li>2</li>
                <li class="opcion-correcta">✓ 4</li>
                <li>3</li>
                <li>5</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>17. Observa la secuencia: A) B) C) ¿Cuál sigue?</h4>
              <ul class="opciones-list">
                <li>A)</li>
                <li>B)</li>
                <li>C)</li>
                <li>D) No se puede determinar</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>18. Si una figura tiene 5 lados, se llama:</h4>
              <ul class="opciones-list">
                <li>Hexágono</li>
                <li class="opcion-correcta">✓ Pentágono</li>
                <li>Cuadrado</li>
                <li>Trapecio</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>19. En una matriz 3x3, hay 8 cuadros ocupados y uno vacío. ¿Qué figura falta para completar el patrón?</h4>
              <ul class="opciones-list">
                <li>La que repite la posición opuesta</li>
                <li>Cualquiera</li>
                <li>La central</li>
                <li>La más grande</li>
              </ul>
            </div>
          
            <div class="pregunta-item">
              <h4>20. Si un mapa está a escala 1:1000, ¿qué representa 1 cm?</h4>
              <ul class="opciones-list">
                <li>1 metro</li>
                <li class="opcion-correcta">✓ 10 metros</li>
                <li>100 metros</li>
                <li>1000 metros</li>
              </ul>
            </div>
          </div>

          <div id="evaluacion-personalizada" class="plantilla-preguntas hidden">
            <h3 style="color: #1e40af; margin-bottom: 1rem;">Editor de Evaluación Personalizada</h3>
  
            <div class="grupo-formulario">
              <label class="required">Título de la evaluación</label>
              <input type="text" id="titulo-evaluacion" placeholder="Ej: Evaluación de Habilidades Técnicas PHP">
            </div>
  
            <div class="grupo-formulario">
              <label>Descripción breve (opcional)</label>
              <input type="text" id="descripcion-evaluacion" placeholder="Descripción para el candidato">
            </div>
  
            <div class="grupo-formulario">
              <label class="required">Tipo de preguntas</label>
              <div class="radio-group">
                <div class="radio-option">
                  <input type="radio" id="tipo-multiple" name="tipo_preguntas_personalizada" value="multiple">
                  <label for="tipo-multiple">Opción Múltiple</label>
                </div>
                <div class="radio-option">
                  <input type="radio" id="tipo-abierta" name="tipo_preguntas_personalizada" value="abierta">
                  <label for="tipo-abierta">Pregunta Abierta</label>
                </div>
              </div>
            </div>
  
            <div id="editor-evaluacion-personalizada" class="hidden">
              <div id="preguntas-container" class="preguntas-personalizadas-container">
                </div>
              <button type="button" id="btn-agregar-pregunta" class="btn-agregar-pregunta" style="margin-top: 1rem;">
                <i class="fas fa-plus"></i> Agregar Pregunta
              </button>
            </div>
          </div>
          </div>
      </div>

      <input type="hidden" name="fecha_expiracion" id="fecha-expiracion"
             value="<?php echo isset($vacante['fecha_expiracion']) ? htmlspecialchars($vacante['fecha_expiracion']) : ''; ?>"/>
      <input type="hidden" name="preguntas_evaluacion" id="preguntas-evaluacion">

      <div class="botones">
        <button type="button" class="btn-cancelar" onclick="window.location.href='mis-vacantes.php'">Cancelar</button>
        <button type="submit" class="btn-publicar"><?php echo isset($vacante) ? 'Guardar cambios' : 'Publicar vacante'; ?></button>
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
      // Variables globales para evaluaciones
      let contadorPreguntas = 0; // Para IDs únicos de radio buttons
      const LIMITE_PREGUNTAS = 10;
      const $btnAddPregunta = $('#btn-agregar-pregunta');
     
      // Función para actualizar el estado del botón "Agregar Pregunta"
      function actualizarEstadoBtnAgregarPregunta() {
        const numPreguntasActual = $('.pregunta-personalizada').length;
        
        if (numPreguntasActual >= LIMITE_PREGUNTAS) {
          // Deshabilitar botón si se alcanza el límite
          $btnAddPregunta.prop('disabled', true).css('opacity', 0.6).attr('title', 'Límite de 10 preguntas alcanzado');
        } else {
          // Habilitar botón si hay espacio
          $btnAddPregunta.prop('disabled', false).css('opacity', 1).removeAttr('title');
        }
      }
      
      // Renumerar preguntas y ocultar/mostrar botón de eliminar
      function renumerarPreguntas() {
          $('.pregunta-personalizada').each(function(index) {
              const numPregunta = index + 1;
              $(this).find('.pregunta-numero').text('Pregunta ' + numPregunta);
              // Ocultar/mostrar botón de eliminar (el primero no se puede eliminar)
              $(this).find('.btn-eliminar-pregunta').toggle(numPregunta > 1);
          });
      }

      function actualizarEstadoOpciones($container) {
        const numOpciones = $container.find(".opcion-respuesta").length;
        const $btnAdd = $container.siblings(".btn-agregar-opcion");
        const $btnDel = $container.find(".btn-eliminar-opcion");

        // Mostrar/ocultar botones de eliminar (no se puede eliminar si solo hay 2)
        $btnDel.toggle(numOpciones > 2);

        // Mostrar/ocultar botón de agregar (límite de 4 opciones)
        $btnAdd.toggle(numOpciones < 4);
      }

      // Sidebar comportamiento
      const isMobile = window.innerWidth <= 768;
      const isPinned = localStorage.getItem('sidebarPinned') === 'true';
      if (isPinned && !isMobile) {$('.contenedor-principal').css('left','250px');}
      $('#pinSidebar').on('click', function() {
        if (isMobile) return;
        const newPinnedState = $('#sidebar').hasClass('pinned');
        $('.contenedor-principal').css('left', newPinnedState ? '250px':'70px');
      });
      $('.sidebar').hover(
        function(){ if(!isMobile && !$('#sidebar').hasClass('pinned')){$('.contenedor-principal').css('left','250px');}},
        function(){ if(!isMobile && !$('#sidebar').hasClass('pinned')){$('.contenedor-principal').css('left','70px');}}
      );

      // ========================================
      // MANEJO DE EVALUACIONES
      // ========================================

      // Mostrar/ocultar configuración de evaluación
      $('input[name="tiene_evaluacion"]').on('change', function() {
        if ($(this).val() === 'si') {
          $('#evaluacion-config').removeClass('hidden');
        } else {
          $('#evaluacion-config').addClass('hidden');
          // Limpiar selección
          $('.tipo-evaluacion-card').removeClass('selected');
          $('#tipo-evaluacion').val('');
          $('.plantilla-preguntas').addClass('hidden');
          // $('#evaluacion-personalizada').addClass('hidden'); // 'plantilla-preguntas' ya la oculta
        }
      });

      // Selección de tipo de evaluación
      $('.tipo-evaluacion-card').on('click', function() {
        $('.tipo-evaluacion-card').removeClass('selected');
        $(this).addClass('selected');
        
        const tipo = $(this).data('tipo');
        $('#tipo-evaluacion').val(tipo);

        // Ocultar todas las plantillas
        $('.plantilla-preguntas').addClass('hidden');

        // Mostrar la plantilla correspondiente
        if (tipo === 'confianza') {
          $('#plantilla-confianza').removeClass('hidden');
        } else if (tipo === 'psicometrico') {
          $('#plantilla-psicometrico').removeClass('hidden');
        } else if (tipo === 'personalizado') {
          $('#evaluacion-personalizada').removeClass('hidden');
        }
      });

      // Tipo de preguntas personalizadas
      $('input[name="tipo_preguntas_personalizada"]').on('change', function() {
        $('#editor-evaluacion-personalizada').removeClass('hidden');
        $('#preguntas-container').empty();
        contadorPreguntas = 0; // Reiniciar el contador de ID únicos
        
        // Agregar primera pregunta automáticamente
        agregarPregunta();
        actualizarEstadoBtnAgregarPregunta();
      });

      // Función para agregar pregunta
      function agregarPregunta() {
        if ($('.pregunta-personalizada').length >= LIMITE_PREGUNTAS) {
          return;
        }
        
        contadorPreguntas++; // Usar un contador que solo incrementa para IDs únicos
        const tipoPregunta = $('input[name="tipo_preguntas_personalizada"]:checked').val();
        
        let preguntaHTML = `
          <div class="pregunta-personalizada" data-pregunta="${contadorPreguntas}">
            <div class="pregunta-header">
              <span class="pregunta-numero">Pregunta</span> <button type="button" class="btn-eliminar-pregunta"><i class="fas fa-trash"></i> Eliminar</button>
            </div>
            
            <div class="grupo-formulario">
              <label class="required">Pregunta</label>
              <input type="text" class="pregunta-texto" placeholder="Escribe tu pregunta aquí..." required maxlength="100">
              <div class="char-count-display" style="text-align: right; font-size: 12px; color: #666; margin-top: 3px;">0/100</div>
            </div>
        `;

        if (tipoPregunta === 'multiple') {
          preguntaHTML += `
            <div class="grupo-formulario">
              <label class="required">Opciones de respuesta (marca la correcta)</label>
              <div class="opciones-container">
                <div class="opcion-respuesta">
                  <input type="radio" name="correcta_${contadorPreguntas}" value="0" required>
                  <input type="text" class="opcion-texto" placeholder="Opción 1" required>
                  <button type="button" class="btn-eliminar-opcion" style="display:none;"><i class="fas fa-times"></i></button>
                </div>
                <div class="opcion-respuesta">
                  <input type="radio" name="correcta_${contadorPreguntas}" value="1" required>
                  <input type="text" class="opcion-texto" placeholder="Opción 2" required>
                  <button type="button" class="btn-eliminar-opcion" style="display:none;"><i class="fas fa-times"></i></button>
                </div>
              </div>
              <button type="button" class="btn-agregar-opcion" style="margin-top: 0.5rem;"><i class="fas fa-plus"></i> Agregar opción</button>
            </div>
          `;
        }

        preguntaHTML += `</div>`;

        $('#preguntas-container').append(preguntaHTML);
        
        // Renumerar todas las preguntas CADA VEZ que se agrega una
        renumerarPreguntas();
      }

      // Evento agregar pregunta
      $('#btn-agregar-pregunta').on('click', function() {
        if ($('.pregunta-personalizada').length >= LIMITE_PREGUNTAS) {
          return;
        }
        agregarPregunta();
        actualizarEstadoBtnAgregarPregunta();
      });

      // Evento eliminar pregunta
      $(document).on('click', '.btn-eliminar-pregunta', function() {
        $(this).closest('.pregunta-personalizada').remove();
        renumerarPreguntas();
        actualizarEstadoBtnAgregarPregunta();
      });

      // Evento agregar opción
      $(document).on('click', '.btn-agregar-opcion', function() {
        const $container = $(this).siblings('.opciones-container');
        const preguntaNum = $(this).closest('.pregunta-personalizada').data('pregunta');
        const opcionNum = $container.find('.opcion-respuesta').length;
        
        if (opcionNum >= 4) return;
        
        const opcionHTML = `
          <div class="opcion-respuesta">
            <input type="radio" name="correcta_${preguntaNum}" value="${opcionNum}" required>
            <input type="text" class="opcion-texto" placeholder="Opción ${opcionNum + 1}" required>
            <button type="button" class="btn-eliminar-opcion"><i class="fas fa-times"></i></button>
          </div>
        `;
        
        $container.append(opcionHTML);
        
        actualizarEstadoOpciones($container);
      });

      // Evento eliminar opción
      $(document).on('click', '.btn-eliminar-opcion', function() {
        const $container = $(this).closest('.opciones-container');
        $(this).closest('.opcion-respuesta').remove();
        
        actualizarEstadoOpciones($container);
        
        // Renumerar opciones
        $container.find('.opcion-respuesta').each(function(index) {
          $(this).find('.opcion-texto').attr('placeholder', 'Opción ' + (index + 1));
          $(this).find('input[type="radio"]').val(index);
        });
      });
      
      $(document).on('input', '.pregunta-texto', function() {
        const length = $(this).val().length;
        const $counter = $(this).siblings('.char-count-display');
        $counter.text(length + '/100');
        if (length >= 100) {
            $counter.css('color', '#dc2626'); // Rojo al llegar al límite
        } else {
            $counter.css('color', '#666'); // Color normal
        }
      });

      // ========================================
      // FIN MANEJO DE EVALUACIONES
      // ========================================

      // Validación de estado y ciudad
      function validarEstadoCiudad() {
        const estadoVal = $('#estado-select').val();
        const ciudadVal = $('#ciudad-select').val();
        
        if (!estadoVal) {
          return true;
        }
        
        if (estadoVal && !ciudadVal) {
          alert('Por favor seleccione una ciudad');
          return false;
        }
        
        return true;
      }

      // Select2
      $('.select2-carrera').select2({ placeholder:"Buscar carrera...", allowClear:true });
      $('.select2-cantidad').select2({ placeholder:"Seleccione cantidad...", allowClear:true });
      $('.select2-dias').select2({
        placeholder:"Seleccione o escriba los días...",
        allowClear:true,
        tags:true,
        createTag: function(params){
          if (/^\d+$/.test(params.term)) { return { id: params.term, text: params.term + ' días' }; }
          return null;
        }
      });

      // Cambio de estado: Actualizar ciudades
      $('#estado-select').on('change', function() {
        const estadoSeleccionado = $(this).val();
        const $ciudadSelect = $('#ciudad-select');
        
        $ciudadSelect.empty();
        $ciudadSelect.append('<option value="">Seleccione una ciudad</option>');
        
        if (estadoSeleccionado && estadosYCiudades[estadoSeleccionado]) {
          estadosYCiudades[estadoSeleccionado].forEach(function(ciudad) {
            $ciudadSelect.append(`<option value="${ciudad}">${ciudad}</option>`);
          });
        }
      });

      // CARRERAS: Manejo de selección múltiple
      function actualizarCarrerasHidden() {
        const carreras = [];
        $('#carreras-seleccionadas .carrera-tag').each(function() {
          const valor = $(this).find('.remove-tag').data('value');
          if (valor) carreras.push(valor);
        });
        $('#carrera-hidden').val(carreras.join(','));
      }

      $('#carrera-select').on('change', function() {
        const valor = $(this).val();
        if (!valor) return;

        const yaExiste = $('#carreras-seleccionadas .carrera-tag .remove-tag[data-value="' + valor + '"]').length > 0;
        if (yaExiste) {
          $(this).val('');
          return;
        }

        const tag = $('<span>', {class: 'carrera-tag'})
          .text(valor)
          .append($('<span>', {class: 'remove-tag', 'data-value': valor}).html('×'));
        
        $('#carreras-seleccionadas').append(tag);
        actualizarCarrerasHidden();
        $(this).val('');
      });

      $(document).on('click', '.carrera-tag .remove-tag', function() {
        $(this).parent().remove();
        actualizarCarrerasHidden();
      });

      const carrerasGuardadas = $('#carrera-hidden').val();
      if (carrerasGuardadas) {
        const carrerasArray = carrerasGuardadas.split(',');
        carrerasArray.forEach(function(carrera) {
          carrera = carrera.trim();
          if (carrera) {
            const tag = $('<span>', {class: 'carrera-tag'})
              .text(carrera)
              .append($('<span>', {class: 'remove-tag', 'data-value': carrera}).html('×'));
            $('#carreras-seleccionadas').append(tag);
          }
        });
      }

      // MODALIDADES: Manejo de selección múltiple
      const modalidadesLabels = {
        'medio_tiempo': 'Medio tiempo',
        'tiempo_completo': 'Tiempo completo',
        'remoto': 'Remoto',
        'hibrido': 'Híbrido'
      };

      function actualizarModalidadesHidden() {
        const tags = [];
        $('#modalidades-seleccionadas .modalidad-tag').each(function() {
          const valor = $(this).find('.remove-tag').data('value');
          if (valor) tags.push(valor);
        });
        $('#modalidad-hidden').val(tags.join(','));
        
        if (tags.length > 0) {
          $('#error-modalidad').hide();
        }
      }

      $('#modalidad-select').on('change', function() {
        const valor = $(this).val();
        if (!valor) return;

        const yaExiste = $('#modalidades-seleccionadas .modalidad-tag .remove-tag[data-value="' + valor + '"]').length > 0;
        if (yaExiste) {
          $(this).val('');
          return;
        }

        const label = modalidadesLabels[valor] || valor;
        const tag = $('<span>', {class: 'modalidad-tag'})
          .text(label)
          .append($('<span>', {class: 'remove-tag', 'data-value': valor}).html('×'));
        
        $('#modalidades-seleccionadas').append(tag);
        actualizarModalidadesHidden();
        $(this).val('');
      });

      $(document).on('click', '.modalidad-tag .remove-tag', function() {
        $(this).parent().remove();
        actualizarModalidadesHidden();
      });

      // Quill
      const quill = new Quill('#editor', {
        theme: 'snow',
        placeholder: 'Escriba la descripción de la vacante...',
        modules: {
          toolbar: [
            [{header:[1,2,3,4,5,6,false]}],
            ['bold','italic','underline','strike'],
            [{list:'ordered'},{list:'bullet'}],
            ['link','blockquote','code-block'],
            [{indent:'-1'},{indent:'+1'}],
            [{align:[]}],
            ['clean']
          ]
        }
      });

      const descripcionHidden = $('#descripcion').val();
      if (descripcionHidden) {
        quill.root.innerHTML = descripcionHidden;
      }

      // Contador de palabras
      const LIMITE_PALABRAS = 500;
      const editorContainer = $('#editor').closest('.grupo-formulario');
      const wordCountDisplay = $('<div>',{class:'word-count-display'});
      editorContainer.append(wordCountDisplay);

      function contarPalabrasPlano(textoPlano){
        return (textoPlano || '')
          .replace(/\u00A0/g,' ')
          .replace(/\s+/g,' ')
          .trim()
          .split(' ')
          .filter(Boolean).length;
      }
      function refrescarContador(){
        const palabras = contarPalabrasPlano(quill.getText());
        const restantes = LIMITE_PALABRAS - palabras;
        if (restantes >= 0){
          wordCountDisplay.text('Palabras: '+palabras+'/'+LIMITE_PALABRAS).css('color','#666');
        } else {
          wordCountDisplay.text(`Límite excedido: ${palabras}/${LIMITE_PALABRAS} (elimine ${Math.abs(restantes)} palabras)`).css('color','#dc2626');
        }
        return {palabras, restantes};
      }
      function validarDescripcionEnVivo(){
        const html = quill.root.innerHTML;
        const textoPlano = quill.getText();
        const tieneContenido = (textoPlano || '').replace(/\s+/g,'').length > 0;
        const info = refrescarContador();

        $('#descripcion').val(html);

        if (!tieneContenido){
          $('#error-descripcion').text('La descripción es obligatoria').show();
          return false;
        }
        if (info.restantes < 0){
          $('#error-descripcion').text('La descripción excede el límite de 500 palabras').show();
          return false;
        }
        $('#error-descripcion').hide();
        return true;
      }
      quill.on('text-change', validarDescripcionEnVivo);
      validarDescripcionEnVivo();

      // Días de cierre -> fecha de expiración
      $('.select2-dias').on('change', function(){
        const diasCierre = $(this).val();
        const $vista = $('#fecha-expiracion-vista');
        const $hidden = $('#fecha-expiracion');

        if (diasCierre && /^\d+$/.test(diasCierre)) {
          const hoy = new Date();
          const dias = parseInt(diasCierre,10);
          const exp = new Date(hoy); exp.setDate(hoy.getDate()+dias);

          const y = exp.getFullYear();
          const m = String(exp.getMonth()+1).padStart(2,'0');
          const d = String(exp.getDate()).padStart(2,'0');
          $hidden.val(`${y}-${m}-${d}`);

          const meses = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
          $vista.text(`Fecha de expiración: ${d} ${meses[exp.getMonth()]} ${y}`);

          $('#error-dias-cierre').hide();
        } else {
          $hidden.val('');
          $vista.text('');
        }
      });

      // Estados de UI (tipo, remunerada, tipo de pago)
      function applyTipoPagoState(modo) {
        if (modo === 'rango') {
          $('#rangoPago').removeClass('hidden');
          $('#pagoFijo').addClass('hidden');
          $('[name="salario_fijo"]').prop('required', false);
          $('[name="salario_minimo"],[name="salario_maximo"]').prop('required', true);
        } else {
          $('#rangoPago').addClass('hidden');
          $('#pagoFijo').removeClass('hidden');
          $('[name="salario_fijo"]').prop('required', true);
          $('[name="salario_minimo"],[name="salario_maximo"]').prop('required', false);
        }
      }
      $('#tipoPago').on('change', function(){
        applyTipoPagoState($(this).val());
      });

      function applyRemuneradaState(esRem) {
        if (esRem === 'si') {
          $('#remuneracion-container').show();
          $('[name="moneda"],[name="tipo_tarifa"]').prop('required', true);
          if ($('#tipoPago').val() === 'rango') {
            $('[name="salario_minimo"],[name="salario_maximo"]').prop('required', true);
            $('[name="salario_fijo"]').prop('required', false);
          } else {
            $('[name="salario_fijo"]').prop('required', true);
            $('[name="salario_minimo"],[name="salario_maximo"]').prop('required', false);
          }
        } else {
          $('#remuneracion-container').hide();
          $('[name="moneda"],[name="tipo_tarifa"]').prop('required', false);
          $('[name="salario_minimo"],[name="salario_maximo"],[name="salario_fijo"]').prop('required', false);
        }
      }
      
      $('#es-remunerada').on('change', function () {
        const tipo = $('select[name="tipo"]').val();
        const esRem = $(this).val();
        if (tipo === 'Prácticas') {
          applyRemuneradaState(esRem);
        }
      });

      function applyTipoState(tipo) {
        if (tipo === 'Servicio Social') {
          $('#remunerada-grupo').hide();
          $('#es-remunerada').prop('required', false).val('no');
          $('#remuneracion-container').hide();
          $('[name="moneda"],[name="tipo_tarifa"]').prop('required', false);
          $('[name="salario_minimo"],[name="salario_maximo"],[name="salario_fijo"]').prop('required', false);
        } else if (tipo === 'Prácticas') {
          $('#remunerada-grupo').show();
          $('#es-remunerada').prop('required', true);
        } else {
          $('#remunerada-grupo').hide();
          $('#es-remunerada').prop('required', false).val('');
          $('#remuneracion-container').hide();
          $('[name="moneda"],[name="tipo_tarifa"]').prop('required', false);
          $('[name="salario_minimo"],[name="salario_maximo"],[name="salario_fijo"]').prop('required', false);
        }
      }
      
      $('select[name="tipo"]').on('change', function(){
        const tipo = $(this).val();
        applyTipoState(tipo);
      });

      // Inicialización para edición
      function initEditState() {
        const tipo = $('select[name="tipo"]').val();
        let esRem = $('#es-remunerada').val();
        const modo = $('#tipoPago').val();

        applyTipoState(tipo);

        if (tipo === 'Prácticas') {
          if (!esRem) {
            const hasAnySalary =
              ($('[name="salario_minimo"]').val() && $('[name="salario_minimo"]').val() !== '') ||
              ($('[name="salario_maximo"]').val() && $('[name="salario_maximo"]').val() !== '') ||
              ($('[name="salario_fijo"]').val()    && $('[name="salario_fijo"]').val()    !== '');
            if (hasAnySalary) {
              esRem = 'si';
              $('#es-remunerada').val('si');
            } else {
              esRem = 'no';
              $('#es-remunerada').val('no');
            }
          }
          applyRemuneradaState(esRem);
        }

        if ($('#remuneracion-container').is(':visible')) {
          applyTipoPagoState(modo);
        }
      }
      initEditState();

      // Validación de remuneración
      const MAX_REMUNERACION = 10000;

      function mostrarError(el, msg){ el.text(msg).show(); }
      function limpiarError(el){ el.hide().text(''); }

      function validarRemuneracion(){
        const tipo = $('select[name="tipo"]').val();
        const esRem = $('#es-remunerada').val();

        limpiarError($('#error-salario-min'));
        limpiarError($('#error-salario-max'));
        limpiarError($('#error-salario-fijo'));

        if (tipo !== 'Prácticas' || esRem !== 'si') return true;

        const modo = $('#tipoPago').val();

        if (modo === 'rango'){
          const vMin = parseFloat($('[name="salario_minimo"]').val());
          const vMax = parseFloat($('[name="salario_maximo"]').val());
          let ok = true;

          if (isNaN(vMin)){
            mostrarError($('#error-salario-min'), 'Ingrese el mínimo.');
            ok = false;
          } else if (vMin < 0){
            mostrarError($('#error-salario-min'), 'El mínimo no puede ser negativo.');
            ok = false;
          } else if (vMin > MAX_REMUNERACION){
            mostrarError($('#error-salario-min'), `El mínimo no puede superar ${MAX_REMUNERACION}.`);
            ok = false;
          }

          if (isNaN(vMax)){
            mostrarError($('#error-salario-max'), 'Ingrese el máximo.');
            ok = false;
          } else if (vMax < 0){
            mostrarError($('#error-salario-max'), 'El máximo no puede ser negativo.');
            ok = false;
          } else if (vMax > MAX_REMUNERACION){
            mostrarError($('#error-salario-max'), `El máximo no puede superar ${MAX_REMUNERACION}.`);
            ok = false;
          }

          if (ok && vMin > vMax){
            mostrarError($('#error-salario-max'), 'El máximo debe ser mayor o igual al mínimo.');
            ok = false;
          }
          return ok;
        }

        const vFijo = parseFloat($('[name="salario_fijo"]').val());
        if (isNaN(vFijo)){
          mostrarError($('#error-salario-fijo'), 'Ingrese el salario fijo.');
          return false;
        }
        if (vFijo < 0){
          mostrarError($('#error-salario-fijo'), 'El salario no puede ser negativo.');
          return false;
        }
        if (vFijo > MAX_REMUNERACION){
          mostrarError($('#error-salario-fijo'), `El salario no puede superar ${MAX_REMUNERACION}.`);
          return false;
        }
        return true;
      }

      $('[name="salario_minimo"], [name="salario_maximo"], [name="salario_fijo"], #tipoPago, #es-remunerada, select[name="tipo"]')
        .on('input change', function(){ validarRemuneracion(); });

      // Función para serializar evaluación personalizada
      function serializarEvaluacionPersonalizada() {
        const tieneEvaluacion = $('input[name="tiene_evaluacion"]:checked').val();
        if (tieneEvaluacion !== 'si') return null;

        const tipoEvaluacion = $('#tipo-evaluacion').val();
        if (!tipoEvaluacion) return null;

        // Para plantillas predefinidas, solo enviamos el tipo
        if (tipoEvaluacion === 'confianza' || tipoEvaluacion === 'psicometrico') {
          return {
            tipo: tipoEvaluacion,
            plantilla: true
          };
        }

        // Para evaluaciones personalizadas
        if (tipoEvaluacion === 'personalizado') {
          const tipoPreguntas = $('input[name="tipo_preguntas_personalizada"]:checked').val();
          const titulo = $('#titulo-evaluacion').val();
          const descripcion = $('#descripcion-evaluacion').val();
          const preguntas = [];

          $('.pregunta-personalizada').each(function() {
            const preguntaTexto = $(this).find('.pregunta-texto').val();
            
            if (tipoPreguntas === 'multiple') {
              const opciones = [];
              let respuestaCorrecta = -1;
              
              $(this).find('.opcion-respuesta').each(function(index) {
                const opcionTexto = $(this).find('.opcion-texto').val();
                const esCorrecta = $(this).find('input[type="radio"]').is(':checked');
                
                opciones.push(opcionTexto);
                if (esCorrecta) respuestaCorrecta = index;
              });

              preguntas.push({
                pregunta: preguntaTexto,
                tipo: 'multiple',
                opciones: opciones,
                respuesta_correcta: respuestaCorrecta
              });
            } else {
              preguntas.push({
                pregunta: preguntaTexto,
                tipo: 'abierta'
              });
            }
          });

          return {
            tipo: 'personalizado',
            tipo_preguntas: tipoPreguntas,
            titulo: titulo,
            descripcion: descripcion,
            preguntas: preguntas
          };
        }

        return null;
      }

      // SUBMIT con validaciones
      $('#vacante-form').on('submit', function(e){
        // Validar estado y ciudad
        if (!validarEstadoCiudad()) {
          e.preventDefault();
          return false;
        }
        
        // Descripción
        const okDesc = validarDescripcionEnVivo();
        if (!okDesc){ e.preventDefault(); return false; }

        // Días de cierre
        const diasCierre = $('.select2-dias').val();
        if (!diasCierre){
          $('#error-dias-cierre').text('Los días de cierre son obligatorios').show();
          e.preventDefault(); return false;
        }
        if (!/^\d+$/.test(diasCierre)){
          $('#error-dias-cierre').text('Por favor, ingrese solo números en los días de cierre').show();
          e.preventDefault(); return false;
        }
        $('#error-dias-cierre').hide();

        // Modalidad
        if ($('#modalidad-hidden').val().trim()===''){
          $('#error-modalidad').show();
          e.preventDefault(); return false;
        } else { $('#error-modalidad').hide(); }

        // Fecha de expiración
        if (!$('#fecha-expiracion').val()){
          $('#error-dias-cierre').text('No se pudo calcular la fecha de expiración. Seleccione los días de cierre.').show();
          e.preventDefault(); return false;
        }

        // Remuneración
        if (!validarRemuneracion()){
          e.preventDefault();
          return false;
        }

        // Validar evaluación si está activada
        const tieneEvaluacion = $('input[name="tiene_evaluacion"]:checked').val();
        if (tieneEvaluacion === 'si') {
          const tipoEval = $('#tipo-evaluacion').val();
          
          if (!tipoEval) {
            alert('Por favor seleccione un tipo de evaluación');
            e.preventDefault();
            return false;
          }

          if (tipoEval === 'personalizado') {
            const tipoPreguntas = $('input[name="tipo_preguntas_personalizada"]:checked').val();
            const titulo = $('#titulo-evaluacion').val();
            
            if (!tipoPreguntas) {
              alert('Por favor seleccione el tipo de preguntas para la evaluación personalizada');
              e.preventDefault();
              return false;
            }

            if (!titulo || titulo.trim() === '') {
              alert('Por favor ingrese un título para la evaluación');
              e.preventDefault();
              return false;
            }

            // Validar que haya al menos una pregunta
            if ($('.pregunta-personalizada').length === 0) {
              alert('Por favor agregue al menos una pregunta');
              e.preventDefault();
              return false;
            }
            
            if ($('.pregunta-personalizada').length > LIMITE_PREGUNTAS) {
              alert('Ha excedido el límite de 10 preguntas personalizadas.');
              e.preventDefault();
              return false;
            }

            // Validar cada pregunta
            let hayError = false;
            $('.pregunta-personalizada').each(function() {
              const preguntaTexto = $(this).find('.pregunta-texto').val();
              
              if (!preguntaTexto || preguntaTexto.trim() === '') {
                alert('Por favor complete todas las preguntas');
                hayError = true;
                return false;
              }
              
              if (preguntaTexto.length > 100) {
                  const numPregunta = $(this).find('.pregunta-numero').text();
                  alert(`La ${numPregunta} excede el límite de 100 caracteres.`);
                  hayError = true;
                  return false;
               }

              if (tipoPreguntas === 'multiple') {
                // Validar opciones
                let todasLasOpcionesCompletas = true;
                $(this).find('.opcion-texto').each(function() {
                  if (!$(this).val() || $(this).val().trim() === '') {
                    todasLasOpcionesCompletas = false;
                    return false;
                  }
                });

                if (!todasLasOpcionesCompletas) {
                  alert('Por favor complete todas las opciones de respuesta');
                  hayError = true;
                  return false;
                }

                // Validar que haya una respuesta marcada como correcta
                const hayCorrecta = $(this).find('input[type="radio"]:checked').length > 0;
                if (!hayCorrecta) {
                  alert('Por favor marque la respuesta correcta en cada pregunta');
                  hayError = true;
                  return false;
                }
              }
            });

            if (hayError) {
              e.preventDefault();
              return false;
            }
          }

          // Serializar datos de evaluación
          const datosEvaluacion = serializarEvaluacionPersonalizada();
          $('#preguntas-evaluacion').val(JSON.stringify(datosEvaluacion));
        } else {
          $('#preguntas-evaluacion').val('');
        }

        const submitBtn = this.querySelector('button[type=submit],input[type=submit]');
        if (submitBtn) submitBtn.disabled = true;
        
      });
      
      // Llamada inicial para establecer el estado del botón (en caso de que se cargue la página con preguntas ya existentes)
      actualizarEstadoBtnAgregarPregunta();
    });
  </script>
</body>
</html>