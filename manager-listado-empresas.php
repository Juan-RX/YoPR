<?php
session_start();

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

require_once 'functions.php';

// Obtener mensajes de éxito o error de la sesión
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : null;
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Conexión a la base de datos
$conexion = conectarDB();
if (!$conexion) {
    die("Error al conectar a la base de datos.");
}

// Obtener todas las empresas
$query = "SELECT e.id, e.nombre_empresa, e.email, e.categorias, e.tamanio_empresa, e.logo, e.ubicacion, e.fecha_creacion, 
          ru.nombre, ru.apellido
          FROM empresas e 
          LEFT JOIN registro_usuarios ru ON e.usuario_id = ru.id
          ORDER BY e.fecha_creacion DESC";
$resultado = $conexion->query($query);

$empresas = [];
if ($resultado && $resultado->num_rows > 0) {
    while ($row = $resultado->fetch_assoc()) {
        $empresas[] = $row;
    }
}

$conexion->close();

// Función para formatear fechas en español
function formatearFechaEspanol($fecha)
{
    if (empty($fecha) || $fecha === '0000-00-00' || $fecha === '0000-00-00 00:00:00') {
        return 'Fecha no disponible';
    }

    $fecha_dt = date_create($fecha);
    if ($fecha_dt === false) {
        return 'Fecha no disponible';
    }

    $meses_es = array('Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic');
    $mes_num = (int) $fecha_dt->format('m') - 1;
    return $fecha_dt->format('d') . ' ' . $meses_es[$mes_num] . ' ' . $fecha_dt->format('Y');
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Listado de Empresas - Manager</title>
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .titulo-pagina {
            font-size: 2rem;
            font-weight: 700;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .titulo-pagina i {
            color: #2563eb;
        }

        .btn-crear-empresa {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.3);
        }

        .btn-crear-empresa:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4);
        }

        .filtros-container {
            background: white;
            padding: 1.5rem;
            border-radius: 16px;
            margin-bottom: 2rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .filtros-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 1rem;
        }

        .filtro-group {
            display: flex;
            flex-direction: column;
        }

        .filtro-label {
            font-size: 0.875rem;
            font-weight: 600;
            color: #4a5568;
            margin-bottom: 0.5rem;
        }

        .filtro-input {
            padding: 0.625rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.875rem;
            transition: all 0.2s;
            background-color: #f8fafc;
        }

        .filtro-input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
            background-color: #fff;
        }

        /* Estilos del select personalizado */
        .custom-select {
            position: relative;
            display: block;
        }

        .select-selected {
            padding: 0.625rem;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.875rem;
            color: #000000;
            background-color: #f8fafc;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            transition: all 0.25s;
        }

        .select-selected:hover {
            border-color: #2563eb;
            background-color: #fff;
        }

        .select-selected::after {
            content: '▼';
            font-size: 0.7rem;
            color: #6b7280;
            transition: transform 0.3s;
        }

        .select-selected.active::after {
            transform: rotate(180deg);
        }

        .select-items {
            position: absolute;
            background-color: white;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 99;
            max-height: 250px;
            overflow-y: auto;
            margin-top: 0.25rem;
            display: none;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .select-items.show {
            display: block;
        }

        .select-items div {
            padding: 0.625rem;
            cursor: pointer;
            transition: background-color 0.2s;
            font-size: 0.875rem;
        }

        .select-items div:hover {
            background-color: #f3f4f6;
        }

        /* Tabla */
        .tabla-container {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .tabla-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        }

        thead th {
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: white;
            font-size: 0.875rem;
            white-space: nowrap;
        }

        tbody tr {
            border-bottom: 1px solid #f3f4f6;
            transition: background 0.2s;
        }

        tbody tr:hover {
            background: #f9fafb;
        }

        tbody td {
            padding: 1rem;
            font-size: 0.875rem;
            color: #4a5568;
        }

        .empresa-logo {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            object-fit: cover;
        }

        .empresa-logo-placeholder {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
        }

        .empresa-nombre {
            font-weight: 600;
            color: #1a202c;
            cursor: pointer;
            transition: color 0.2s;
        }

        .empresa-nombre:hover {
            color: #2563eb;
        }

        .acciones-btn {
            display: flex;
            gap: 0.5rem;
        }

        .btn-accion {
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .btn-ver {
            background: #e0f2fe;
            color: #0284c7;
        }

        .btn-ver:hover {
            background: #0284c7;
            color: white;
        }

        .btn-editar {
            background: #fef3c7;
            color: #f59e0b;
        }

        .btn-editar:hover {
            background: #f59e0b;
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
            text-align: center;
            padding: 3rem;
            color: #6b7280;
        }

        .mensaje-vacio i {
            font-size: 3rem;
            color: #d1d5db;
            margin-bottom: 1rem;
        }

        /* Tarjetas Mobile */
        .tarjetas-mobile {
            display: none;
        }

        .tarjeta-empresa {
            background: white;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .tarjeta-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #f3f4f6;
        }

        .tarjeta-body {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .tarjeta-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .tarjeta-label {
            font-weight: 600;
            color: #6b7280;
            font-size: 0.875rem;
        }

        .tarjeta-valor {
            color: #1a202c;
            font-size: 0.875rem;
            text-align: right;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0;
                padding: 1rem;
            }

            .filtros-grid {
                grid-template-columns: 1fr;
            }

            .tabla-wrapper {
                display: none;
            }

            .tarjetas-mobile {
                display: block;
            }

            .titulo-pagina {
                font-size: 1.5rem;
            }
        }
    </style>
</head>

<body>
    <?php include './manager-sidebar.php'; ?>

    <div class="contenedor-principal">
        <div class="header-section">
            <h1 class="titulo-pagina">
                <i class="fas fa-building"></i>
                Empresas Registradas
            </h1>
            <a href="manager-crear-empresa.php" class="btn-crear-empresa">
                <i class="fas fa-plus"></i>
                Crear Empresa
            </a>
        </div>

        <!-- Filtros -->
        <div class="filtros-container">
            <div class="filtros-grid">
                <div class="filtro-group">
                    <label class="filtro-label">Buscar empresa</label>
                    <input type="text" id="buscar-empresa" class="filtro-input" placeholder="Nombre de la empresa...">
                </div>

                <div class="filtro-group">
                    <label class="filtro-label">Categoría</label>
                    <div class="custom-select">
                        <div class="select-selected" data-value="todas">Todas las categorías</div>
                        <div class="select-items">
                            <div data-value="todas">Todas las categorías</div>
                            <div data-value="Tecnología y Desarrollo de Software">Tecnología y Desarrollo de Software</div>
                            <div data-value="Ventas y Comercio">Ventas y Comercio</div>
                            <div data-value="Atención a Clientes y Call Centers">Atención a Clientes y Call Centers</div>
                            <div data-value="Administración y Oficina">Administración y Oficina</div>
                            <div data-value="Contabilidad y Finanzas">Contabilidad y Finanzas</div>
                            <div data-value="Marketing y Publicidad">Marketing y Publicidad</div>
                            <div data-value="Educación y Capacitación">Educación y Capacitación</div>
                            <div data-value="Salud y Medicina">Salud y Medicina</div>
                            <div data-value="Logística y Transporte">Logística y Transporte</div>
                            <div data-value="Manufactura y Producción">Manufactura y Producción</div>
                            <div data-value="Construcción e Ingeniería Civil">Construcción e Ingeniería Civil</div>
                            <div data-value="Turismo, Hotelería y Gastronomía">Turismo, Hotelería y Gastronomía</div>
                            <div data-value="Recursos Humanos">Recursos Humanos</div>
                            <div data-value="Legal y Jurídico">Legal y Jurídico</div>
                            <div data-value="Inmobiliaria">Inmobiliaria</div>
                            <div data-value="Telecomunicaciones">Telecomunicaciones</div>
                            <div data-value="Automotriz">Automotriz</div>
                            <div data-value="Energía y Medio Ambiente">Energía y Medio Ambiente</div>
                            <div data-value="Consultoría y Asesoría Empresarial">Consultoría y Asesoría Empresarial</div>
                            <div data-value="Seguridad y Vigilancia">Seguridad y Vigilancia</div>
                            <div data-value="Diseño Gráfico y Multimedia">Diseño Gráfico y Multimedia</div>
                            <div data-value="Entretenimiento y Medios de Comunicación">Entretenimiento y Medios de Comunicación</div>
                            <div data-value="Agricultura y Agroindustria">Agricultura y Agroindustria</div>
                            <div data-value="Farmacéutica y Biotecnología">Farmacéutica y Biotecnología</div>
                            <div data-value="Seguros">Seguros</div>
                            <div data-value="Sector Público y Gubernamental">Sector Público y Gubernamental</div>
                            <div data-value="Organizaciones Sin Fines de Lucro (ONGs)">Organizaciones Sin Fines de Lucro (ONGs)</div>
                        </div>
                    </div>
                </div>

                <div class="filtro-group">
                    <label class="filtro-label">Tamaño</label>
                    <div class="custom-select">
                        <div class="select-selected" data-value="todos">Todos los tamaños</div>
                        <div class="select-items">
                            <div data-value="todos">Todos los tamaños</div>
                            <div data-value="Micro">Micro (1-10 Empleados)</div>
                            <div data-value="Pequeña">Pequeña (11-50 Empleados)</div>
                            <div data-value="Mediana">Mediana (51-250 Empleados)</div>
                            <div data-value="Grande">Grande (251 o más Empleados)</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabla Desktop -->
        <div class="tabla-container">
            <?php if (count($empresas) > 0): ?>
                <div class="tabla-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Logo</th>
                                <th>Empresa</th>
                                <th>Categoría</th>
                                <th>Tamaño</th>
                                <th>Ubicación</th>
                                <th>Registrada</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-empresas">
                            <?php foreach ($empresas as $empresa): ?>
                                <tr class="empresa-item"
                                    data-categoria="<?php echo htmlspecialchars($empresa['categorias'] ?? ''); ?>"
                                    data-tamanio="<?php echo htmlspecialchars($empresa['tamanio_empresa'] ?? ''); ?>">
                                    <td>
                                        <?php if (!empty($empresa['logo']) && file_exists($empresa['logo'])): ?>
                                            <img src="<?php echo htmlspecialchars($empresa['logo']); ?>" alt="Logo" class="empresa-logo">
                                        <?php else: ?>
                                            <div class="empresa-logo-placeholder">
                                                <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 1)); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="empresa-nombre" onclick="verVacantes(<?php echo $empresa['id']; ?>)">
                                            <?php echo htmlspecialchars($empresa['nombre_empresa']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo !empty($empresa['categorias']) ? htmlspecialchars($empresa['categorias']) : 'Sin categoría'; ?></td>
                                    <td><?php echo !empty($empresa['tamanio_empresa']) ? htmlspecialchars($empresa['tamanio_empresa']) : 'No especificado'; ?></td>
                                    <td><?php echo !empty($empresa['ubicacion']) ? htmlspecialchars($empresa['ubicacion']) : 'Sin ubicación'; ?></td>
                                    <td><?php echo formatearFechaEspanol($empresa['fecha_creacion']); ?></td>
                                    <td>
                                        <div class="acciones-btn">
                                            <button class="btn-accion btn-ver" onclick="verEmpresa(<?php echo $empresa['id']; ?>)" title="Ver detalles">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn-accion btn-editar" onclick="editarEmpresa(<?php echo $empresa['id']; ?>)" title="Editar">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn-accion btn-eliminar" onclick="eliminarEmpresa(<?php echo $empresa['id']; ?>)" title="Eliminar">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="mensaje-vacio">
                    <i class="fas fa-building"></i>
                    <h3>No hay empresas registradas</h3>
                    <p>Comienza creando tu primera empresa</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tarjetas Mobile -->
        <div class="tarjetas-mobile" id="tarjetas-mobile">
            <?php if (count($empresas) > 0): ?>
                <?php foreach ($empresas as $empresa): ?>
                    <div class="tarjeta-empresa"
                         data-categoria="<?php echo htmlspecialchars($empresa['categorias'] ?? ''); ?>"
                         data-tamanio="<?php echo htmlspecialchars($empresa['tamanio_empresa'] ?? ''); ?>">
                        <div class="tarjeta-header">
                            <?php if (!empty($empresa['logo']) && file_exists($empresa['logo'])): ?>
                                <img src="<?php echo htmlspecialchars($empresa['logo']); ?>" alt="Logo" class="empresa-logo">
                            <?php else: ?>
                                <div class="empresa-logo-placeholder">
                                    <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 1)); ?>
                                </div>
                            <?php endif; ?>
                            <div style="flex: 1;">
                                <div class="empresa-nombre" onclick="verVacantes(<?php echo $empresa['id']; ?>)"><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></div>
                            </div>
                        </div>
                        <div class="tarjeta-body">
                            <div class="tarjeta-item">
                                <span class="tarjeta-label">Categoría:</span>
                                <span class="tarjeta-valor"><?php echo !empty($empresa['categorias']) ? htmlspecialchars($empresa['categorias']) : 'Sin categoría'; ?></span>
                            </div>
                            <div class="tarjeta-item">
                                <span class="tarjeta-label">Tamaño:</span>
                                <span class="tarjeta-valor"><?php echo !empty($empresa['tamanio_empresa']) ? htmlspecialchars($empresa['tamanio_empresa']) : 'No especificado'; ?></span>
                            </div>
                            <div class="tarjeta-item">
                                <span class="tarjeta-label">Ubicación:</span>
                                <span class="tarjeta-valor"><?php echo !empty($empresa['ubicacion']) ? htmlspecialchars($empresa['ubicacion']) : 'Sin ubicación'; ?></span>
                            </div>
                            <div class="tarjeta-item">
                                <span class="tarjeta-label">Registrada:</span>
                                <span class="tarjeta-valor"><?php echo formatearFechaEspanol($empresa['fecha_creacion']); ?></span>
                            </div>
                            <div class="acciones-btn" style="margin-top: 1rem; justify-content: center;">
                                <button class="btn-accion btn-ver" onclick="verEmpresa(<?php echo $empresa['id']; ?>)">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button class="btn-accion btn-editar" onclick="editarEmpresa(<?php echo $empresa['id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn-accion btn-eliminar" onclick="eliminarEmpresa(<?php echo $empresa['id']; ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="mensaje-vacio">
                    <i class="fas fa-building"></i>
                    <h3>No hay empresas registradas</h3>
                    <p>Comienza creando tu primera empresa</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Funciones de acciones
        function verEmpresa(id) {
            window.location.href = 'manager-ver-empresa.php?id=' + id;
        }

        function verVacantes(id) {
            window.location.href = 'manager-vacantes-empresa.php?id=' + id;
        }

        function editarEmpresa(id) {
            window.location.href = 'manager-editar-empresa.php?id=' + id;
        }

        function eliminarEmpresa(id) {
            Swal.fire({
                title: '¿Estás seguro?',
                text: "Esta acción no se puede deshacer",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'manager-eliminar-empresa.php?id=' + id;
                }
            });
        }

        // Custom Select Functionality
        document.addEventListener('DOMContentLoaded', function() {
            const customSelects = document.querySelectorAll('.custom-select');
            
            customSelects.forEach(select => {
                const selected = select.querySelector('.select-selected');
                const items = select.querySelector('.select-items');
                const options = items.querySelectorAll('div');
                
                selected.addEventListener('click', function(e) {
                    e.stopPropagation();
                    // Close other selects
                    customSelects.forEach(s => {
                        if (s !== select) {
                            s.querySelector('.select-items').classList.remove('show');
                            s.querySelector('.select-selected').classList.remove('active');
                        }
                    });
                    items.classList.toggle('show');
                    selected.classList.toggle('active');
                });
                
                options.forEach(option => {
                    option.addEventListener('click', function() {
                        selected.textContent = this.textContent;
                        selected.setAttribute('data-value', this.getAttribute('data-value'));
                        items.classList.remove('show');
                        selected.classList.remove('active');
                        filtrarEmpresas();
                    });
                });
            });
            
            // Close selects when clicking outside
            document.addEventListener('click', function() {
                customSelects.forEach(select => {
                    select.querySelector('.select-items').classList.remove('show');
                    select.querySelector('.select-selected').classList.remove('active');
                });
            });
        });

        // Filtros
        document.getElementById('buscar-empresa').addEventListener('keyup', filtrarEmpresas);

        function filtrarEmpresas() {
            const busqueda = document.getElementById('buscar-empresa').value.toLowerCase();
            const categoriaSelect = document.querySelector('.custom-select:nth-of-type(1) .select-selected');
            const tamanioSelect = document.querySelector('.custom-select:nth-of-type(2) .select-selected');
            
            const categoria = categoriaSelect.getAttribute('data-value');
            const tamanio = tamanioSelect.getAttribute('data-value');

            const empresasDesktop = document.querySelectorAll('#tbody-empresas .empresa-item');
            const empresasMobile = document.querySelectorAll('#tarjetas-mobile .tarjeta-empresa');

            function aplicarFiltros(elementos) {
                elementos.forEach(elemento => {
                    const nombreEmpresa = elemento.querySelector('.empresa-nombre').textContent.toLowerCase();
                    const catEmpresa = elemento.getAttribute('data-categoria');
                    const tamEmpresa = elemento.getAttribute('data-tamanio');

                    let mostrar = true;

                    if (busqueda && !nombreEmpresa.includes(busqueda)) {
                        mostrar = false;
                    }

                    if (categoria !== 'todas' && catEmpresa !== categoria) {
                        mostrar = false;
                    }

                    if (tamanio !== 'todos' && tamEmpresa !== tamanio) {
                        mostrar = false;
                    }

                    elemento.style.display = mostrar ? '' : 'none';
                });
            }

            aplicarFiltros(empresasDesktop);
            aplicarFiltros(empresasMobile);
        }

        // Mostrar mensajes de sesión
        <?php if ($success_message): ?>
            Swal.fire({
                icon: 'success',
                title: '¡Éxito!',
                text: '<?php echo addslashes($success_message); ?>',
                timer: 3000,
                showConfirmButton: false
            });
        <?php endif; ?>

        <?php if ($error_message): ?>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: '<?php echo addslashes($error_message); ?>',
                confirmButtonText: 'Entendido'
            });
        <?php endif; ?>
    </script>
</body>

</html>