<?php

// Enable all error reporting
 ini_set('display_errors', 1); ini_set('display_startup_errors', 1); error_reporting(E_ALL);
 
require_once 'functions.php';
include './navbar.php';

// Conectar a la base de datos
$conexion = conectarDB();

// Consultar empresas desde la base de datos
$query = "
    SELECT 
        e.*, 
        u.email, 
        (SELECT COUNT(*) 
         FROM vacantes v 
         WHERE v.empresa_id = e.id 
           AND v.estado = 'activa' 
           AND v.fecha_expiracion >= CURDATE()) AS num_vacantes
    FROM empresas e 
    JOIN registro_usuarios u ON e.usuario_id = u.id 
    ORDER BY e.nombre_empresa ASC
";
$resultado = $conexion->query($query);

// Arreglo para almacenar las empresas
$empresas = [];
if ($resultado && $resultado->num_rows > 0) {
    while ($fila = $resultado->fetch_assoc()) {
        $empresas[] = $fila;
    }
}

// Contar el total de empresas
$total_empresas = count($empresas);

// Obtener el modo de visualización (grid o list)
$modo_vista = isset($_GET['modo']) ? $_GET['modo'] : 'grid';

// Obtener criterio de ordenación
$orden = isset($_GET['orden']) ? $_GET['orden'] : 'newest';

// Función para ordenar empresas según el criterio seleccionado
function ordenarEmpresas($empresas, $orden) {
    switch ($orden) {
        case 'name_asc':
            usort($empresas, function($a, $b) {
                return strcmp($a['nombre_empresa'], $b['nombre_empresa']);
            });
            break;
        case 'name_desc':
            usort($empresas, function($a, $b) {
                return strcmp($b['nombre_empresa'], $a['nombre_empresa']);
            });
            break;
        case 'oldest':
            usort($empresas, function($a, $b) {
                return strtotime($a['fecha_creacion'] ?? '0') - strtotime($b['fecha_creacion'] ?? '0');
            });
            break;
        case 'newest':
        default:
            usort($empresas, function($a, $b) {
                return $b['id'] - $a['id'];
            });
            break;
    }
    return $empresas;
}

// Aplicar ordenamiento
$empresas = ordenarEmpresas($empresas, $orden);

// Cerrar conexión
$conexion->close();


?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Directorio de Empresas</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./assets/css/common/listado_empresas.css"/>

</head>
<body>
    <div class="container">
        <div class="header fade-in">
            <div class="titulo-container">
                <h1 class="titulo">Directorio de Empresas</h1>
                <div id="resultados-contador" class="results-count"><?php echo $total_empresas; ?> empresas registradas</div>
            </div>
            
            <div class="search-container">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="buscador" class="search-input" placeholder="Buscar por nombre, categoría o ubicación..." autocomplete="off">
                <button id="limpiar-busqueda" class="clear-search" aria-label="Limpiar búsqueda">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <div class="controls-container">
                <div class="controles">
                    <div class="vista-botones">
                        <a href="?modo=grid<?php echo isset($_GET['orden']) ? '&orden='.$_GET['orden'] : ''; ?>" class="vista-boton <?php echo $modo_vista === 'grid' ? 'activo' : ''; ?>">
                            <i class="fas fa-th-large"></i>
                        </a>
                        <a href="?modo=list<?php echo isset($_GET['orden']) ? '&orden='.$_GET['orden'] : ''; ?>" class="vista-boton <?php echo $modo_vista === 'list' ? 'activo' : ''; ?>">
                            <i class="fas fa-list"></i>
                        </a>
                    </div>
                    <div class="ordenar">
                        <select class="ordenar-select" id="ordenar" onchange="cambiarOrden(this.value)">
                            <option value="newest" <?php echo $orden === 'newest' ? 'selected' : ''; ?>>Más recientes</option>
                            <option value="oldest" <?php echo $orden === 'oldest' ? 'selected' : ''; ?>>Más antiguos</option>
                            <option value="name_asc" <?php echo $orden === 'name_asc' ? 'selected' : ''; ?>>A-Z</option>
                            <option value="name_desc" <?php echo $orden === 'name_desc' ? 'selected' : ''; ?>>Z-A</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <?php if (empty($empresas)): ?>
            <div class="sin-resultados fade-in" id="sin-resultados-init">
                <i class="far fa-folder-open"></i>
                <h3>No hay empresas registradas</h3>
                <p>Todavía no se han registrado empresas en el directorio. Vuelve más tarde o regístrate como empresa para ser el primero.</p>
            </div>
        <?php else: ?>
            <div class="<?php echo $modo_vista === 'grid' ? 'grid-view' : 'list-view'; ?>" id="empresas-container">
                <?php foreach ($empresas as $empresa): ?>
                    <div class="empresa-card" 
                         data-nombre="<?php echo htmlspecialchars(strtolower($empresa['nombre_empresa'])); ?>"
                         data-ubicacion="<?php echo htmlspecialchars(strtolower($empresa['ubicacion'] ?? '')); ?>"
                         data-categorias="<?php echo htmlspecialchars(strtolower($empresa['categorias'] ?? '')); ?>"
                         data-descripcion="<?php echo htmlspecialchars(strtolower(strip_tags($empresa['descripcion'] ?? ''))); ?>">
                        <div class="empresa-header">
                            <div class="empresa-info">
                                <div class="empresa-logo">
                                    <?php if (!empty($empresa['logo'])): ?>
                                        <img src="<?php echo htmlspecialchars($empresa['logo']); ?>" alt="<?php echo htmlspecialchars($empresa['nombre_empresa']); ?>">
                                    <?php else: ?>
                                        <div class="empresa-logo-placeholder">
                                            <?php echo strtoupper(substr($empresa['nombre_empresa'], 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div class="empresa-nombre">
                                        <h3><?php echo htmlspecialchars($empresa['nombre_empresa']); ?></h3>
                                        <?php if (isset($empresa['verificada']) && $empresa['verificada']): ?>
                                            <i class="fas fa-check-circle verificado"></i>
                                        <?php endif; ?>
                                    </div>
                                    
                                </div>
                            </div>
                            <button class="favorito-btn <?php echo checkFavorito($empresa['id'], 'empresa') ? 'activo' : ''; ?>" 
    onclick="toggleFavorito(this, <?php echo $empresa['id']; ?>, 'empresa')" 
    aria-label="Añadir a favoritos" 
    data-id="<?php echo $empresa['id']; ?>" 
    data-tipo="empresa">
    <i class="<?php echo checkFavorito($empresa['id'], 'empresa') ? 'fas' : 'far'; ?> fa-heart"></i>
</button>
                        </div>

                        <div class="empresa-detalles">
                            <div class="ubicacion">
                                <i class="fas fa-map-marker-alt"></i>
                                <span><?php echo !empty($empresa['ubicacion']) ? htmlspecialchars($empresa['ubicacion']) : 'No especificada'; ?></span>
                            </div>
                            <div class="tamano">
    <i class="fas fa-calendar-alt"></i>
    <span>Fundada en <?php echo !empty($empresa['anio_fundacion']) ? htmlspecialchars($empresa['anio_fundacion']) : 'No especificado'; ?></span>
</div>
                        </div>

                        <div class="empresa-descripcion">
                            <?php 
                            // Quitar etiquetas HTML y limitar a 150 caracteres
                            $descripcion_limpia = strip_tags($empresa['descripcion'] ?? '');
                            echo !empty($descripcion_limpia) 
                                ? htmlspecialchars(substr($descripcion_limpia, 0, 150)) . (strlen($descripcion_limpia) > 150 ? '...' : '')
                                : 'No hay descripción disponible.';
                            ?>
                        </div>

                        <div class="empresa-categorias">
                            <?php if (!empty($empresa['categorias'])): ?>
                                <?php 
                                $categorias = explode(',', $empresa['categorias']);
                                foreach($categorias as $categoria): 
                                    $categoria = trim($categoria);
                                    if (!empty($categoria)):
                                ?>
                                    <div class="categoria">
                                        <?php 
                                        // Icono dependiendo de la categoría
                                        $icono = 'fa-tag';
                                        if (strtolower($categoria) == 'tecnologia') $icono = 'fa-laptop-code';
                                        if (strtolower($categoria) == 'servicios') $icono = 'fa-concierge-bell';
                                        if (strtolower($categoria) == 'comercio') $icono = 'fa-shopping-cart';
                                        ?>
                                        <i class="fas <?php echo $icono; ?>"></i>
                                        <?php echo htmlspecialchars($categoria); ?>
                                    </div>
                                <?php endif; endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="empresa-footer">
                            <div class="vacantes">
                                <i class="fas fa-briefcase"></i>
                                <?php
                                $num_vacantes = $empresa['num_vacantes'];
                                echo $num_vacantes . ' ' . ($num_vacantes == 1 ? 'vacante' : 'vacantes') . ' disponibles';
                                ?>
                            </div>
                            <a href="detalles_empresa.php?id=<?php echo $empresa['id']; ?>" class="ver-mas" onclick="seleccionarEmpresa(event, this)">Ver más</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Mensaje para cuando no hay resultados de búsqueda -->
            <div class="sin-resultados fade-in" id="sin-resultados-busqueda" style="display: none;">
                <i class="fas fa-search"></i>
                <h3>No se encontraron resultados</h3>
                <p>No se encontraron empresas que coincidan con tu búsqueda. Intenta con términos diferentes o menos específicos.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function toggleFavorito(btn, id, tipo) {
    const icon = btn.querySelector('i');
    
    // Añadir/quitar clase para el efecto de ondulación
    btn.classList.add('pulsate');
    
    // Determinar la acción basado en el estado actual
    const accion = btn.classList.contains('activo') ? 'eliminar' : 'agregar';
    
    // Alternar clases de icono
    icon.classList.toggle('far');
    icon.classList.toggle('fas');
    btn.classList.toggle('activo');
    
    // Quitar clase de animación después de completarse
    setTimeout(() => {
        btn.classList.remove('pulsate');
    }, 300);
    
    // Enviar petición AJAX para guardar el favorito
    fetch('gestionar_favorito.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `item_id=${id}&tipo=${tipo}&accion=${accion}`
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) {
            console.error('Error al gestionar favorito:', data.mensaje);
            // Revertir cambios visuales si hay error
            icon.classList.toggle('far');
            icon.classList.toggle('fas');
            btn.classList.toggle('activo');
        }
    })
    .catch(error => {
        console.error('Error en la petición:', error);
        // Revertir cambios visuales si hay error
        icon.classList.toggle('far');
        icon.classList.toggle('fas');
        btn.classList.toggle('activo');
    });
}

        // Función para manejar la selección de empresa
        function seleccionarEmpresa(event, btn) {
            // Evitar navegación inmediata para mostrar la animación
            event.preventDefault();
            
            // Obtener la tarjeta padre
            const card = btn.closest('.empresa-card');
            
            // Añadir clase de selección para el efecto visual
            card.classList.add('selected');
            
            // Crear efecto de onda en el botón
            const rect = btn.getBoundingClientRect();
            const x = event.clientX - rect.left;
            const y = event.clientY - rect.top;
            
            const ripple = document.createElement('span');
            ripple.style.position = 'absolute';
            ripple.style.width = '1px';
            ripple.style.height = '1px';
            ripple.style.borderRadius = '50%';
            ripple.style.backgroundColor = 'rgba(255, 255, 255, 0.7)';
            ripple.style.transform = 'scale(0)';
            ripple.style.left = x + 'px';
            ripple.style.top = y + 'px';
            ripple.style.animation = 'ripple 0.6s linear';
            
            btn.appendChild(ripple);
            
            // Navegar a la URL después de un breve retraso para mostrar la animación
            setTimeout(() => {
                window.location.href = btn.href;
            }, 300);
            
            // Limpiar elemento de onda después de la animación
            setTimeout(() => {
                ripple.remove();
            }, 600);
        }

        // Función para cambiar ordenamiento
        function cambiarOrden(valor) {
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.set('orden', valor);
            
            // Mantener el modo de vista actual
            if (urlParams.has('modo')) {
                // Ya tiene un modo, no hacer nada
            } else {
                // Si no tiene modo, usar el actual
                const modoActual = '<?php echo $modo_vista; ?>';
                urlParams.set('modo', modoActual);
            }
            
            window.location.search = urlParams.toString();
        }

        // Detectar cuando los elementos entran en el viewport para animar su aparición
        document.addEventListener('DOMContentLoaded', function() {
            // Inicializar visibilidad para elementos header
            document.querySelectorAll('.fade-in').forEach(el => {
                el.classList.add('visible');
            });
            
            // Inicializar observador para tarjetas de empresas
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, {
                threshold: 0.1,
                rootMargin: '0px 0px -100px 0px'
            });
            
            // Observar todas las tarjetas para animación en scroll
            document.querySelectorAll('.empresa-card, .sin-resultados').forEach(card => {
                observer.observe(card);
            });
            
            // Efectos hover para las tarjetas
            document.querySelectorAll('.empresa-card').forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-8px)';
                    this.style.boxShadow = '0 15px 30px rgba(0, 0, 0, 0.1)';
                });
                
                card.addEventListener('mouseleave', function() {
                    if (!this.classList.contains('selected')) {
                        this.style.transform = '';
                        this.style.boxShadow = '';
                    }
                });
            });

            // Configuración de la búsqueda en tiempo real
            const buscador = document.getElementById('buscador');
            const limpiarBtn = document.getElementById('limpiar-busqueda');
            const empresasContainer = document.getElementById('empresas-container');
            const sinResultadosBusqueda = document.getElementById('sin-resultados-busqueda');
            const resultadosContador = document.getElementById('resultados-contador');
            const empresasCards = document.querySelectorAll('.empresa-card');
            const sinResultadosInit = document.getElementById('sin-resultados-init');
            
            // Función para filtrar empresas según el texto de búsqueda
            function filtrarEmpresas() {
                const textoBusqueda = buscador.value.trim().toLowerCase();
                
                // Mostrar/ocultar botón de limpiar según si hay texto
                if (textoBusqueda.length > 0) {
                    limpiarBtn.classList.add('visible');
                } else {
                    limpiarBtn.classList.remove('visible');
                }
                
                // Contador de empresas visibles
                let empresasVisibles = 0;
                
                // Filtrar tarjetas de empresas
                empresasCards.forEach(card => {
                    const nombre = card.getAttribute('data-nombre');
                    const ubicacion = card.getAttribute('data-ubicacion');
                    const categorias = card.getAttribute('data-categorias');
                    const descripcion = card.getAttribute('data-descripcion');
                    
                    // Verificar si el texto de búsqueda está en cualquiera de los campos
                    if (textoBusqueda === '' || 
                        nombre.includes(textoBusqueda) || 
                        ubicacion.includes(textoBusqueda) || 
                        categorias.includes(textoBusqueda) ||
                        descripcion.includes(textoBusqueda)) {
                        
                        card.classList.remove('hidden');
                        empresasVisibles++;
                        
                        // Resaltar texto coincidente si hay una búsqueda
                        if (textoBusqueda !== '') {
                            resaltarCoincidencias(card, textoBusqueda);
                        } else {
                            // Restaurar texto original si no hay búsqueda
                            restaurarTextoOriginal(card);
                        }
                    } else {
                        card.classList.add('hidden');
                    }
                });
                
                // Actualizar contador de resultados
                resultadosContador.textContent = `${empresasVisibles} empresa${empresasVisibles !== 1 ? 's' : ''} encontrada${empresasVisibles !== 1 ? 's' : ''}`;
                
                // Mostrar mensaje de no resultados si no hay empresas visibles
                if (empresasVisibles === 0 && textoBusqueda !== '') {
                    if (sinResultadosBusqueda) {
                        sinResultadosBusqueda.style.display = 'block';
                        if (!sinResultadosBusqueda.classList.contains('visible')) {
                            setTimeout(() => {
                                sinResultadosBusqueda.classList.add('visible');
                            }, 10);
                        }
                    }
                } else {
                    if (sinResultadosBusqueda) {
                        sinResultadosBusqueda.classList.remove('visible');
                        setTimeout(() => {
                            sinResultadosBusqueda.style.display = 'none';
                        }, 300);
                    }
                }
                
                // Ocultar mensaje inicial de no resultados si hay búsqueda
                if (sinResultadosInit && textoBusqueda !== '') {
                    sinResultadosInit.style.display = 'none';
                } else if (sinResultadosInit) {
                    sinResultadosInit.style.display = 'block';
                }
            }
            
            // Función para resaltar texto coincidente
            function resaltarCoincidencias(card, textoBusqueda) {
                // Buscar elementos donde queremos resaltar texto
                const nombreEmpresa = card.querySelector('.empresa-nombre h3');
                const ubicacion = card.querySelector('.ubicacion span');
                const descripcion = card.querySelector('.empresa-descripcion');
                const categorias = card.querySelectorAll('.categoria');
                
                // Función para resaltar coincidencias en un elemento
                function resaltar(elemento, texto) {
                    if (!elemento) return;
                    
                    // Guardar texto original si no está guardado
                    if (!elemento.dataset.textoOriginal) {
                        elemento.dataset.textoOriginal = elemento.textContent;
                    }
                    
                    const textoOriginal = elemento.dataset.textoOriginal;
                    const textoResaltado = textoOriginal.replace(
                        new RegExp(textoBusqueda, 'gi'), 
                        match => `<span class="highlight">${match}</span>`
                    );
                    
                    elemento.innerHTML = textoResaltado;
                }
                
                // Resaltar en cada elemento
                resaltar(nombreEmpresa, textoBusqueda);
                resaltar(ubicacion, textoBusqueda);
                resaltar(descripcion, textoBusqueda);
                
                // Para las categorías, revisar cada una
                categorias.forEach(categoria => {
                    const textoCategoria = categoria.textContent.trim();
                    if (textoCategoria.toLowerCase().includes(textoBusqueda)) {
                        resaltar(categoria, textoBusqueda);
                    }
                });
            }
            
            // Función para restaurar texto original
            function restaurarTextoOriginal(card) {
                const elementos = card.querySelectorAll('[data-texto-original]');
                elementos.forEach(elemento => {
                    elemento.textContent = elemento.dataset.textoOriginal;
                    delete elemento.dataset.textoOriginal;
                });
            }
            
            // Evento para búsqueda en tiempo real
            let timeoutId;
            buscador.addEventListener('input', function() {
                // Usar debounce para evitar múltiples búsquedas mientras se escribe
                clearTimeout(timeoutId);
                timeoutId = setTimeout(filtrarEmpresas, 300);
            });
            
            // Evento para limpiar búsqueda
            limpiarBtn.addEventListener('click', function() {
                buscador.value = '';
                buscador.focus();
                filtrarEmpresas();
            });
            
            // Inicializar búsqueda en caso de tener valor desde URL
            if (buscador.value) {
                filtrarEmpresas();
            }
            
            // Efecto visual cuando el buscador recibe foco
            buscador.addEventListener('focus', function() {
                this.parentElement.style.transform = 'translateY(-2px)';
                this.parentElement.style.boxShadow = '0 4px 20px rgba(0, 102, 255, 0.15)';
            });
            
            buscador.addEventListener('blur', function() {
                this.parentElement.style.transform = '';
                this.parentElement.style.boxShadow = '';
            });
        });

        // Función para filtrar empresas según el texto de búsqueda
function filtrarEmpresas() {
    const textoBusqueda = buscador.value.trim().toLowerCase();
    
    // Mostrar/ocultar botón de limpiar según si hay texto
    if (textoBusqueda.length > 0) {
        limpiarBtn.classList.add('visible');
    } else {
        limpiarBtn.classList.remove('visible');
    }
    
    // Contador de empresas visibles
    let empresasVisibles = 0;
    
    // Filtrar tarjetas de empresas
    empresasCards.forEach(card => {
        const nombre = card.getAttribute('data-nombre');
        const ubicacion = card.getAttribute('data-ubicacion');
        const categorias = card.getAttribute('data-categorias');
        const descripcion = card.getAttribute('data-descripcion');
        
        // Verificar si el texto de búsqueda está en cualquiera de los campos
        if (textoBusqueda === '' || 
            nombre.includes(textoBusqueda) || 
            ubicacion.includes(textoBusqueda) || 
            categorias.includes(textoBusqueda) ||
            descripcion.includes(textoBusqueda)) {
            
            card.classList.remove('hidden');
            empresasVisibles++;
            
            // Resaltar texto coincidente si hay una búsqueda
            if (textoBusqueda !== '') {
                resaltarCoincidencias(card, textoBusqueda);
            } else {
                // Restaurar texto original si no hay búsqueda
                restaurarTextoOriginal(card);
            }
        } else {
            card.classList.add('hidden');
        }
    });
    
    // Actualizar contador de resultados
    resultadosContador.textContent = `${empresasVisibles} empresa${empresasVisibles !== 1 ? 's' : ''} encontrada${empresasVisibles !== 1 ? 's' : ''}`;
    
    // Mostrar mensaje de no resultados si no hay empresas visibles
    if (empresasVisibles === 0 && textoBusqueda !== '') {
        if (sinResultadosBusqueda) {
            sinResultadosBusqueda.style.display = 'block';
            if (!sinResultadosBusqueda.classList.contains('visible')) {
                setTimeout(() => {
                    sinResultadosBusqueda.classList.add('visible');
                }, 10);
            }
        }
    } else {
        if (sinResultadosBusqueda) {
            sinResultadosBusqueda.classList.remove('visible');
            setTimeout(() => {
                sinResultadosBusqueda.style.display = 'none';
            }, 300);
        }
    }
    
    // Ocultar mensaje inicial de no resultados si hay búsqueda
    if (sinResultadosInit && textoBusqueda !== '') {
        sinResultadosInit.style.display = 'none';
    } else if (sinResultadosInit) {
        sinResultadosInit.style.display = 'block';
    }
}
    </script>
    <?php include './footer.php'; ?>
</body>
</html>