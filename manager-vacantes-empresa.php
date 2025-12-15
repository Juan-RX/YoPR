<?php
session_start();

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

require_once 'functions.php';

// Verificar que se haya recibido el ID de la empresa
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['error_message'] = 'ID de empresa no válido';
    header("Location: manager-listado-empresas.php");
    exit;
}

$empresa_id = (int)$_GET['id'];

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener información de la empresa
$query = "SELECT * FROM empresas WHERE id = ?";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $empresa_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows === 0) {
    $_SESSION['error_message'] = 'Empresa no encontrada';
    header("Location: manager-listado-empresas.php");
    exit;
}

$empresa = $resultado->fetch_assoc();
$stmt->close();

// Obtener las vacantes con el estado correcto calculado según la fecha de expiración
$query = "SELECT 
          v.id,
          v.titulo,
          v.fecha_publicacion,
          v.fecha_expiracion,
          v.dias_cierre,
          CASE 
              WHEN v.fecha_expiracion >= CURDATE() AND v.estado = 'activa' THEN 'Activo' 
              WHEN v.estado = 'pausada' THEN 'Pausada'
              WHEN v.estado = 'desactivada' THEN 'Desactivada'
              ELSE 'Expirada' 
          END as estado,
          (SELECT COUNT(*) FROM postulaciones p WHERE p.vacante_id = v.id) as total_postulaciones
          FROM vacantes v 
          WHERE v.empresa_id = ? 
          ORDER BY v.fecha_publicacion DESC";
$stmt = $conexion->prepare($query);
$stmt->bind_param("i", $empresa_id);
$stmt->execute();
$resultado = $stmt->get_result();

$vacantes = [];
while ($row = $resultado->fetch_assoc()) {
    $vacantes[] = $row;
}

$stmt->close();

// Obtener mensajes de éxito o error de la sesión
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : null;
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

$conexion->close();

// Función para formatear fechas
function formatearFecha($fecha) {
    if (empty($fecha)) return 'N/A';
    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) return 'N/A';
    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
}

// Función para normalizar el estado (para consistencia en las clases CSS)
function normalizarEstado($estado) {
    $estado_lower = strtolower(trim($estado));
    if ($estado_lower === 'activo' || $estado_lower === 'activa') {
        return 'activo';
    } elseif ($estado_lower === 'pausada' || $estado_lower === 'pausado') {
        return 'pausada';
    } elseif ($estado_lower === 'expirado' || $estado_lower === 'expirada') {
        return 'expirado';
    } elseif ($estado_lower === 'desactivada' || $estado_lower === 'desactivado') {
        return 'desactivada';
    }
    return $estado_lower;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vacantes - <?php echo htmlspecialchars($empresa['nombre_empresa']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: #f5f7fa;
            min-height: 100vh;
        }

        .contenedor-principal {
            position: absolute;
            left: 70px;
            right: 0;
            transition: left 0.3s ease-in-out;
            min-height: 100vh;
            padding: 2rem;
        }

        .header-section {
            margin-bottom: 2rem;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
            font-size: 0.875rem;
            color: #64748b;
        }

        .breadcrumb a {
            color: #2563eb;
            text-decoration: none;
            transition: color 0.2s;
        }

        .breadcrumb a:hover {
            color: #1d4ed8;
            text-decoration: underline;
        }

        .empresa-header {
            background: white;
            padding: 2rem;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .empresa-info-header {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .empresa-logo-grande {
            width: 80px;
            height: 80px;
            min-width: 80px;
            min-height: 80px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #e2e8f0;
        }

        .empresa-logo-placeholder-grande {
            width: 80px;
            height: 80px;
            min-width: 80px;
            min-height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 2rem;
        }

        .empresa-detalles h1 {
            font-size: 1.75rem;
            color: #1a202c;
            margin-bottom: 0.5rem;
        }

        .empresa-meta {
            display: flex;
            gap: 1rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.35rem;
            color: #64748b;
            font-size: 0.875rem;
        }

        .meta-item i {
            color: #2563eb;
        }

        .btn-crear-vacante {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            padding: 0.875rem 1.75rem;
            border-radius: 12px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 500;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }

        .btn-crear-vacante:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.4);
        }

        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .stat-icon.activas {
            background: #dbeafe;
            color: #2563eb;
        }

        .stat-icon.postulaciones {
            background: #dcfce7;
            color: #16a34a;
        }

        .stat-icon.pausadas {
            background: #fef3c7;
            color: #eab308;
        }

        .stat-icon.expiradas {
            background: #fee2e2;
            color: #dc2626;
        }

        .stat-info {
            flex: 1;
        }

        .stat-number {
            font-size: 1.75rem;
            font-weight: 700;
            color: #1a202c;
        }

        .stat-label {
            color: #64748b;
            font-size: 0.875rem;
        }

        .tabla-vacantes-container {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }

        .tabla-vacantes {
            width: 100%;
            border-collapse: collapse;
        }

        .tabla-vacantes thead {
            background: #f8fafc;
        }

        .tabla-vacantes thead th {
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #475569;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 2px solid #e2e8f0;
        }

        .tabla-vacantes tbody td {
            padding: 1rem;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
        }

        .tabla-vacantes tbody tr:hover {
            background: #f8fafc;
        }

        .vacante-titulo {
            font-weight: 500;
            color: #1e293b;
        }

        .estado-badge {
            display: inline-block;
            padding: 0.375rem 0.875rem;
            border-radius: 8px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .estado-activo {
            background: #dbeafe;
            color: #1e40af;
        }

        .estado-pausada {
            background: #fef3c7;
            color: #a16207;
        }

        .estado-expirado {
            background: #fee2e2;
            color: #991b1b;
        }

        .estado-desactivada {
            background: #f1f5f9;
            color: #64748b;
        }

        .acciones-container {
            display: flex;
            gap: 0.5rem;
        }

        .btn-accion {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.875rem;
        }

        .btn-ver {
            background: #dbeafe;
            color: #2563eb;
        }

        .btn-ver:hover {
            background: #2563eb;
            color: white;
        }

        .btn-editar {
            background: #fef3c7;
            color: #eab308;
        }

        .btn-editar:hover {
            background: #eab308;
            color: white;
        }

        .btn-renovar {
            background: #dcfce7;
            color: #16a34a;
        }

        .btn-renovar:hover {
            background: #16a34a;
            color: white;
        }

        .btn-eliminar {
            background: #fee2e2;
            color: #dc2626;
        }

        .btn-eliminar:hover {
            background: #dc2626;
            color: white;
        }

        .mensaje-vacio {
            padding: 4rem 2rem;
            text-align: center;
            color: #64748b;
        }

        .mensaje-vacio i {
            font-size: 4rem;
            color: #cbd5e1;
            margin-bottom: 1rem;
        }

        .mensaje-vacio h3 {
            color: #1e293b;
            margin-bottom: 0.5rem;
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert i {
            font-size: 1.25rem;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0;
                padding: 1rem;
            }

            .empresa-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .tabla-vacantes {
                display: block;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>
    <?php include './manager-sidebar.php'; ?>
    <?php include './userbar.php'; ?>

    <div class="contenedor-principal">
        <!-- Breadcrumb -->
        <div class="breadcrumb">
            <a href="manager-listado-empresas.php">
                <i class="fas fa-building"></i> Empresas
            </a>
            <span>/</span>
            <span>Vacantes</span>
        </div>

        <!-- Mensajes -->
        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <span><?php echo htmlspecialchars($success_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <span><?php echo htmlspecialchars($error_message); ?></span>
            </div>
        <?php endif; ?>

        <div class="header-section">
            <div class="empresa-header">
                <div class="empresa-info-header">
                    <?php if (!empty($empresa['logo']) && file_exists($empresa['logo'])): ?>
                        <img src="<?php echo htmlspecialchars($empresa['logo']); ?>" alt="Logo" class="empresa-logo-grande">
                    <?php else: ?>
                        <div class="empresa-logo-placeholder-grande">
                            <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 1)); ?>
                        </div>
                    <?php endif; ?>
                    <div class="empresa-detalles">
                        <h1><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></h1>
                        <div class="empresa-meta">
                            <?php if (!empty($empresa['industria'])): ?>
                                <div class="meta-item">
                                    <i class="fas fa-industry"></i>
                                    <?php echo htmlspecialchars($empresa['industria']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($empresa['ciudad'])): ?>
                                <div class="meta-item">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo htmlspecialchars($empresa['ciudad']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($empresa['tamanio_empresa'])): ?>
                                <div class="meta-item">
                                    <i class="fas fa-users"></i>
                                    <?php echo htmlspecialchars($empresa['tamanio_empresa']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <a href="manager-crear-vacante.php?empresa_id=<?php echo $empresa_id; ?>" class="btn-crear-vacante">
                    <i class="fas fa-plus"></i>
                    Crear Vacante
                </a>
            </div>
        </div>

        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon activas">
                    <i class="fas fa-briefcase"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-number">
                        <?php 
                        echo count(array_filter($vacantes, function($v) { 
                            return normalizarEstado($v['estado']) === 'activo'; 
                        })); 
                        ?>
                    </div>
                    <div class="stat-label">Vacantes Activas</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon postulaciones">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-number"><?php echo array_sum(array_column($vacantes, 'total_postulaciones')); ?></div>
                    <div class="stat-label">Total Postulaciones</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon pausadas">
                    <i class="fas fa-pause-circle"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-number">
                        <?php 
                        echo count(array_filter($vacantes, function($v) { 
                            return normalizarEstado($v['estado']) === 'pausada'; 
                        })); 
                        ?>
                    </div>
                    <div class="stat-label">Vacantes Pausadas</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon expiradas">
                    <i class="fas fa-ban"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-number">
                        <?php 
                        echo count(array_filter($vacantes, function($v) { 
                            $estado_norm = normalizarEstado($v['estado']);
                            return $estado_norm === 'expirado' || $estado_norm === 'desactivada'; 
                        })); 
                        ?>
                    </div>
                    <div class="stat-label">Inactivas</div>
                </div>
            </div>
        </div>

        <div class="tabla-vacantes-container">
            <?php if (count($vacantes) > 0): ?>
                <table class="tabla-vacantes">
                    <thead>
                        <tr>
                            <th>TÍTULO</th>
                            <th>ESTADO</th>
                            <th>POSTULACIONES</th>
                            <th>PUBLICADA</th>
                            <th>VENCE</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vacantes as $vacante): ?>
                            <tr>
                                <td>
                                    <div class="vacante-titulo"><?php echo htmlspecialchars($vacante['titulo']); ?></div>
                                </td>
                                <td>
                                    <span class="estado-badge estado-<?php echo normalizarEstado($vacante['estado']); ?>">
                                        <?php echo htmlspecialchars($vacante['estado']); ?>
                                    </span>
                                </td>
                                <td><?php echo $vacante['total_postulaciones']; ?></td>
                                <td><?php echo formatearFecha($vacante['fecha_publicacion']); ?></td>
                                <td><?php echo formatearFecha($vacante['fecha_expiracion']); ?></td>
                                <td>
                                    <div class="acciones-container">
                                        <button class="btn-accion btn-ver" onclick="verVacante(<?php echo $vacante['id']; ?>)" title="Ver vacante">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="btn-accion btn-editar" onclick="editarVacante(<?php echo $vacante['id']; ?>)" title="Editar vacante">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <?php 
                                        $estado_normalizado = normalizarEstado($vacante['estado']);
                                        if ($estado_normalizado === 'expirado' || $estado_normalizado === 'desactivada'): 
                                        ?>
                                        <button class="btn-accion btn-renovar" onclick="renovarVacante(<?php echo $vacante['id']; ?>, '<?php echo addslashes($vacante['titulo']); ?>')" title="Renovar vacante">
                                            <i class="fas fa-redo"></i>
                                        </button>
                                        <?php endif; ?>
                                        <button class="btn-accion btn-eliminar" onclick="confirmarEliminar(<?php echo $vacante['id']; ?>, '<?php echo addslashes($vacante['titulo']); ?>')" title="Eliminar vacante">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="mensaje-vacio">
                    <i class="fas fa-briefcase"></i>
                    <h3>No hay vacantes registradas</h3>
                    <p>Crea la primera vacante para esta empresa</p>
                    <br>
                    <a href="manager-crear-vacante.php?empresa_id=<?php echo $empresa_id; ?>" class="btn-crear-vacante">
                        <i class="fas fa-plus"></i>
                        Crear Vacante
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function verVacante(id) {
            window.location.href = 'detalles_vacante.php?id=' + id;
        }

        function editarVacante(id) {
            window.location.href = 'manager-editar-vacante.php?id=' + id;
        }

        function renovarVacante(vacanteId, tituloVacante) {
            Swal.fire({
                title: 'Renovar Vacante',
                html: `
                    <p>¿Deseas renovar la vacante <strong>"${tituloVacante}"</strong>?</p>
                    <p style="margin-top: 1rem; color: #64748b; font-size: 0.875rem;">
                        La vacante se renovará por <strong>30 días</strong> a partir de hoy
                    </p>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#16a34a',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Sí, renovar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    ejecutarRenovacion(vacanteId, 30);
                }
            });
        }

        function ejecutarRenovacion(vacanteId, diasCierre) {
            Swal.fire({
                title: 'Renovando...',
                text: 'Por favor espera',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            fetch('manager-procesar-accion-vacante.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `vacante_id=${vacanteId}&accion=renovar&dias_cierre=${diasCierre}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: '¡Renovada!',
                        text: data.message,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: data.message,
                        confirmButtonText: 'Entendido'
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Error en la solicitud al servidor.',
                    confirmButtonText: 'Entendido'
                });
                console.error('Error:', error);
            });
        }

        function confirmarEliminar(vacanteId, tituloVacante) {
            Swal.fire({
                title: '¿Estás seguro?',
                html: `¿Deseas eliminar la vacante <strong>"${tituloVacante}"</strong>?<br><small>Esta acción no se puede deshacer.</small>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    eliminarVacante(vacanteId);
                }
            });
        }

        function eliminarVacante(vacanteId) {
            Swal.fire({
                title: 'Eliminando...',
                text: 'Por favor espera',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            fetch('manager-procesar-accion-vacante.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `vacante_id=${vacanteId}&accion=eliminar`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: '¡Eliminada!',
                        text: data.message,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: data.message,
                        confirmButtonText: 'Entendido'
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Error en la solicitud al servidor.',
                    confirmButtonText: 'Entendido'
                });
                console.error('Error:', error);
            });
        }

        // Auto ocultar alertas después de 5 segundos
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>