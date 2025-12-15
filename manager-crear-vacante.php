<?php
// Iniciar la sesión
session_start();

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION["manager_id"])) {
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

// Verificar que se haya proporcionado el ID de la empresa
if (!isset($_GET["empresa_id"]) || empty($_GET["empresa_id"])) {
    $_SESSION["error_message"] = "ID de empresa no válido";
    header("Location: manager-listado-empresas.php");
    exit;
}

$empresa_id = (int)$_GET["empresa_id"];

// Verificar que la empresa existe
$conexion_temp = conectarDB();
$query = "SELECT nombre_empresa FROM empresas WHERE id = ?";
$stmt = $conexion_temp->prepare($query);
$stmt->bind_param("i", $empresa_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION["error_message"] = "Empresa no encontrada";
    header("Location: manager-listado-empresas.php");
    exit;
}

$empresa_data = $result->fetch_assoc();
$nombre_empresa = $empresa_data["nombre_empresa"];
$stmt->close();
$conexion_temp->close();

// En modo edición, deberías tener algo como:
// $vacante = obtenerVacantePorId($_GET['id']); 
// Aquí solo asumimos que $vacante podría existir o no.
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Crear Vacante - Manager</title>

  <!-- UI libs -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="./assets/css/empresa/crear_vacantes.css"/>
  <style>
    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 2rem;
    }
    .header h1 {
      margin: 0;
      font-size: 1.75rem;
    }
    .header a:hover {
      background: #475569 !important;
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    @media (max-width: 768px) {
      .header {
        flex-direction: column;
        gap: 1rem;
        align-items: flex-start;
      }
    }
  </style>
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
    <!-- Header -->
    <div class="header">
      <div>
        <h1>Crear una vacante</h1>
        <p style="color: #64748b; margin-top: 0.5rem;"><i class="fas fa-building"></i> <?php echo htmlspecialchars($nombre_empresa); ?></p>
      </div>
      <a href="manager-vacantes-empresa.php?id=<?php echo $empresa_id; ?>" style="padding: 0.75rem 1.5rem; background: #64748b; color: white; text-decoration: none; border-radius: 8px; display: inline-flex; align-items: center; gap: 0.5rem; transition: all 0.3s;">
        <i class="fas fa-arrow-left"></i> Volver
      </a>
    </div>

    <form method="POST" action="manager-procesar-vacante.php" id="vacante-form">
      <!-- Campo oculto para el ID de la empresa -->
      <input type="hidden" name="empresa_id" value="<?php echo $empresa_id; ?>">
      <!-- Información básica de la vacante -->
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

      <!-- Descripción de la vacante -->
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

      <!-- Remuneración -->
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

        <!-- Rango -->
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

        <!-- Fijo -->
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

      <!-- NUEVA SECCIÓN: Evaluación -->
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

        <!-- Contenedor de configuración de evaluación -->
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

          <!-- Plantilla Confianza -->
          <div id="plantilla-confianza" class="plantilla-preguntas hidden">
            <h3 style="color: #1e40af; margin-bottom: 1rem;">Plantilla: Evaluación de Confianza</h3>
            <p style="color: #64748b; margin-bottom: 1rem;">5 preguntas sobre honestidad e integridad del candidato</p>
            
            <div class="pregunta-item">
              <h4>1. ¿Alguna vez has mentido en tu currículum?</h4>
              <ul class="opciones-list">
                <li>Sí, he exagerado algunas habilidades</li>
                <li class="opcion-correcta">✓ No, siempre he sido honesto</li>
                <li>Todos lo hacen, es normal</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>2. ¿Cómo manejas situaciones donde podrías beneficiarte a costa de la empresa?</h4>
              <ul class="opciones-list">
                <li>Aprovecharía la oportunidad</li>
                <li class="opcion-correcta">✓ Actuaría con integridad y ética</li>
                <li>Depende del beneficio</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>3. ¿Has tomado algo del trabajo sin permiso, incluso algo pequeño?</h4>
              <ul class="opciones-list">
                <li>Sí, cosas sin importancia</li>
                <li class="opcion-correcta">✓ No, nunca</li>
                <li>Es normal llevarse cosas</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>4. ¿Qué harías si descubres que un compañero está robando material de la empresa?</h4>
              <ul class="opciones-list">
                <li>No es mi problema</li>
                <li class="opcion-correcta">✓ Lo reportaría a mi supervisor</li>
                <li>Le pediría una parte</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>5. Si encontraras dinero en la empresa, ¿qué harías?</h4>
              <ul class="opciones-list">
                <li>Me lo quedaría</li>
                <li class="opcion-correcta">✓ Lo entregaría a mi supervisor o RH</li>
                <li>Lo compartiría con mis compañeros</li>
              </ul>
            </div>
          </div>

          <!-- Plantilla Psicométrico -->
          <div id="plantilla-psicometrico" class="plantilla-preguntas hidden">
            <h3 style="color: #1e40af; margin-bottom: 1rem;">Plantilla: Evaluación Psicométrica</h3>
            <p style="color: #64748b; margin-bottom: 1rem;">8 preguntas de habilidades cognitivas y razonamiento</p>
            
            <div class="pregunta-item">
              <h4>1. Si un libro cuesta $120 y tiene un 25% de descuento, ¿cuánto pagas?</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ $90</li>
                <li>$95</li>
                <li>$100</li>
                <li>$85</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>2. Completa la secuencia: 2, 4, 8, 16, __</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ 32</li>
                <li>24</li>
                <li>20</li>
                <li>28</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>3. ¿Qué número falta? 3, 6, 9, __, 15</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ 12</li>
                <li>11</li>
                <li>13</li>
                <li>10</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>4. Un tren viaja 60 km en 45 minutos. ¿Cuántos km recorre en 1 hora?</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ 80 km</li>
                <li>75 km</li>
                <li>90 km</li>
                <li>70 km</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>5. Analogía: Libro es a Lectura como Cuchara es a:</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ Comer</li>
                <li>Cocinar</li>
                <li>Servir</li>
                <li>Lavar</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>6. ¿Cuál de las siguientes palabras no pertenece al grupo?</h4>
              <ul class="opciones-list">
                <li>Manzana</li>
                <li>Plátano</li>
                <li class="opcion-correcta">✓ Zanahoria</li>
                <li>Naranja</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>7. Si hoy es martes, ¿qué día será en 100 días?</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ Jueves</li>
                <li>Miércoles</li>
                <li>Viernes</li>
                <li>Martes</li>
              </ul>
            </div>

            <div class="pregunta-item">
              <h4>8. ¿Qué figura continúa en la serie? ○ △ ○ △ ○</h4>
              <ul class="opciones-list">
                <li class="opcion-correcta">✓ △</li>
                <li>○</li>
                <li>□</li>
                <li>◇</li>
              </ul>
            </div>
          </div>

          <!-- Evaluación Personalizada -->
          <div id="evaluacion-personalizada" class="hidden">
            <div class="grupo-formulario">
              <label class="required">Tipo de preguntas</label>
              <div class="radio-group">
                <div class="radio-option">
                  <input type="radio" id="tipo-multiple" name="tipo_preguntas_personalizada" value="multiple">
                  <label for="tipo-multiple">Opción múltiple</label>
                </div>
                <div class="radio-option">
                  <input type="radio" id="tipo-abiertas" name="tipo_preguntas_personalizada" value="abiertas">
                  <label for="tipo-abiertas">Preguntas abiertas</label>
                </div>
              </div>
            </div>

            <div id="editor-evaluacion-personalizada" class="hidden">
              <div class="grupo-formulario">
                <label class="required">Título de la evaluación</label>
                <input type="text" name="titulo_evaluacion" id="titulo-evaluacion" placeholder="Ej: Evaluación de conocimientos técnicos">
              </div>

              <div class="grupo-formulario">
                <label>Descripción de la evaluación</label>
                <textarea name="descripcion_evaluacion" id="descripcion-evaluacion" rows="3" placeholder="Describe el objetivo de esta evaluación..."></textarea>
              </div>

              <div class="preguntas-personalizadas-container" id="preguntas-container">
                <!-- Las preguntas se agregarán dinámicamente aquí -->
              </div>

              <button type="button" class="btn-agregar-pregunta" id="btn-agregar-pregunta">
                <i class="fas fa-plus"></i>
                Agregar pregunta
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Campos ocultos -->
      <input type="hidden" name="fecha_expiracion" id="fecha-expiracion"
             value="<?php echo isset($vacante['fecha_expiracion']) ? htmlspecialchars($vacante['fecha_expiracion']) : ''; ?>"/>
      <input type="hidden" name="preguntas_evaluacion" id="preguntas-evaluacion">

      <!-- Botones -->
      <div class="botones">
        <button type="button" class="btn-cancelar" onclick="window.location.href='mis-vacantes.php'">Cancelar</button>
        <button type="submit" class="btn-publicar"><?php echo isset($vacante) ? 'Guardar cambios' : 'Publicar vacante'; ?></button>
      </div>
    </form>
  </div>

  <!-- Scripts -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
  <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>

  <script>
    // Datos de estados y ciudades desde PHP
    const estadosYCiudades = <?php echo json_encode($estadosYCiudades); ?>;

    $(document).ready(function () {
      // Variables globales para evaluaciones
      let contadorPreguntas = 0;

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
          $('#evaluacion-personalizada').addClass('hidden');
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
        $('#evaluacion-personalizada').addClass('hidden');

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
        contadorPreguntas = 0;
        
        // Agregar primera pregunta automáticamente
        agregarPregunta();
      });

      // Función para agregar pregunta
      function agregarPregunta() {
        contadorPreguntas++;
        const tipoPregunta = $('input[name="tipo_preguntas_personalizada"]:checked').val();
        
        let preguntaHTML = `
          <div class="pregunta-personalizada" data-pregunta="${contadorPreguntas}">
            <div class="pregunta-header">
              <span class="pregunta-numero">Pregunta ${contadorPreguntas}</span>
              ${contadorPreguntas > 1 ? '<button type="button" class="btn-eliminar-pregunta"><i class="fas fa-trash"></i> Eliminar</button>' : ''}
            </div>
            
            <div class="grupo-formulario">
              <label class="required">Pregunta</label>
              <input type="text" class="pregunta-texto" placeholder="Escribe tu pregunta aquí..." required>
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
      }

      // Evento agregar pregunta
      $('#btn-agregar-pregunta').on('click', function() {
        agregarPregunta();
      });

      // Evento eliminar pregunta
      $(document).on('click', '.btn-eliminar-pregunta', function() {
        $(this).closest('.pregunta-personalizada').remove();
        // Renumerar preguntas
        $('.pregunta-personalizada').each(function(index) {
          $(this).find('.pregunta-numero').text('Pregunta ' + (index + 1));
        });
      });

      // Evento agregar opción
      $(document).on('click', '.btn-agregar-opcion', function() {
        const $container = $(this).siblings('.opciones-container');
        const preguntaNum = $(this).closest('.pregunta-personalizada').data('pregunta');
        const opcionNum = $container.find('.opcion-respuesta').length;
        
        const opcionHTML = `
          <div class="opcion-respuesta">
            <input type="radio" name="correcta_${preguntaNum}" value="${opcionNum}" required>
            <input type="text" class="opcion-texto" placeholder="Opción ${opcionNum + 1}" required>
            <button type="button" class="btn-eliminar-opcion"><i class="fas fa-times"></i></button>
          </div>
        `;
        
        $container.append(opcionHTML);
        
        // Mostrar botones de eliminar si hay más de 2 opciones
        if ($container.find('.opcion-respuesta').length > 2) {
          $container.find('.btn-eliminar-opcion').show();
        }
      });

      // Evento eliminar opción
      $(document).on('click', '.btn-eliminar-opcion', function() {
        const $container = $(this).closest('.opciones-container');
        $(this).closest('.opcion-respuesta').remove();
        
        // Ocultar botones de eliminar si solo quedan 2 opciones
        if ($container.find('.opcion-respuesta').length <= 2) {
          $container.find('.btn-eliminar-opcion').hide();
        }
        
        // Renumerar opciones
        $container.find('.opcion-respuesta').each(function(index) {
          $(this).find('.opcion-texto').attr('placeholder', 'Opción ' + (index + 1));
          $(this).find('input[type="radio"]').val(index);
        });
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
              ($('[name="salario_fijo"]').val()   && $('[name="salario_fijo"]').val()   !== '');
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

            // Validar cada pregunta
            let hayError = false;
            $('.pregunta-personalizada').each(function() {
              const preguntaTexto = $(this).find('.pregunta-texto').val();
              
              if (!preguntaTexto || preguntaTexto.trim() === '') {
                alert('Por favor complete todas las preguntas');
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
    });
  </script>
</body>
</html>