<?php
// No necesitamos session_start() ni conectarDB() aquí si se incluye desde perfil.php donde ya están definidos

// Variable para almacenar la foto del perfil
$foto_perfil = 'default-avatar.jpg'; // Imagen por defecto

// Verificar si el usuario está autenticado
if (!isset($_SESSION['usuario_id'])) {
    error_log("No se encontró usuario_id en la sesión. Usando imagen por defecto.");
} else {
    $usuario_id = $_SESSION['usuario_id'];
    error_log("Usuario autenticado con ID: $usuario_id");

    // Determinar si es alumno o empresa
    $es_alumno = false;
    $es_empresa = false;

    // Verificar si $perfil está definido (como en perfil.php)
    if (isset($perfil) && !empty($perfil)) {
        $es_alumno = true;
        $foto_perfil = !empty($perfil['foto']) ? "uploads/" . $perfil['foto'] : 'default-avatar.jpg';
        error_log("Usuario es alumno. Foto encontrada: $foto_perfil");

        // Verificar si el archivo existe
        if (!file_exists($foto_perfil) && $foto_perfil !== 'default-avatar.jpg') {
            error_log("Archivo de foto no encontrado: $foto_perfil");
            $foto_perfil = 'default-avatar.jpg';
        }
    } else {
        // Si $perfil no está definido o está vacío, consultar la base de datos
        require_once 'functions.php';
        $conexion = conectarDB();

        if (!$conexion || $conexion->connect_error) {
            error_log("Error de conexión a la base de datos: " . ($conexion ? $conexion->connect_error : 'conectarDB() devolvió null'));
        } else {
            // Primero verificar si es alumno (por consistencia con perfil.php)
            $sql_perfil = "SELECT foto FROM perfil_infob WHERE usuario_id = ?";
            $stmt_perfil = $conexion->prepare($sql_perfil);
            if ($stmt_perfil === false) {
                error_log("Error al preparar la consulta para perfil_infob: " . $conexion->error);
            } else {
                $stmt_perfil->bind_param("i", $usuario_id);
                $stmt_perfil->execute();
                $result_perfil = $stmt_perfil->get_result();
                if ($result_perfil->num_rows > 0) {
                    $es_alumno = true;
                    $perfil = $result_perfil->fetch_assoc();
                    $foto_perfil = !empty($perfil['foto']) ? "uploads/" . $perfil['foto'] : 'default-avatar.jpg';
                    error_log("Usuario es alumno. Foto encontrada: $foto_perfil");
                    if (!file_exists($foto_perfil) && $foto_perfil !== 'default-avatar.jpg') {
                        error_log("Archivo de foto no encontrado: $foto_perfil");
                        $foto_perfil = 'default-avatar.jpg';
                    }
                }
                $stmt_perfil->close();
            }

            // Si no es alumno, verificar si es empresa
            if (!$es_alumno) {
                $sql_empresa = "SELECT logo FROM empresas WHERE usuario_id = ?";
                $stmt_empresa = $conexion->prepare($sql_empresa);
                if ($stmt_empresa === false) {
                    error_log("Error al preparar la consulta para empresas: " . $conexion->error);
                } else {
                    $stmt_empresa->bind_param("i", $usuario_id);
                    $stmt_empresa->execute();
                    $result_empresa = $stmt_empresa->get_result();
                    if ($result_empresa->num_rows > 0) {
                        $es_empresa = true;
                        $empresa = $result_empresa->fetch_assoc();
                        $foto_perfil = !empty($empresa['logo']) ? "uploads/" . $empresa['logo'] : 'default-logo.jpg';
                        error_log("Usuario es empresa. Logo encontrado: $foto_perfil");
                        if (!file_exists($foto_perfil) && $foto_perfil !== 'default-logo.jpg') {
                            error_log("Archivo de logo no encontrado: $foto_perfil");
                            $foto_perfil = 'default-logo.jpg';
                        }
                    } else {
                        error_log("Usuario no encontrado en empresas.");
                    }
                    $stmt_empresa->close();
                }
            }

            $conexion->close();
        }
    }

    // Si no es ni alumno ni empresa, usar imagen por defecto
    if (!$es_alumno && !$es_empresa) {
        error_log("Usuario no identificado como alumno ni empresa. Usando imagen por defecto.");
    }
}
?>

<div class="profile-header" style="position: absolute; top: 10px; right: 10px; z-index: 1000;">
    <div class="profile-image" onclick="toggleMenu()">
        <img src="<?php echo htmlspecialchars($foto_perfil); ?>" alt="Foto de perfil" style="width: 40px; height: 40px; border-radius: 50%; cursor: pointer; object-fit: cover;">
    </div>
    <div id="dropdown-menu" class="dropdown-menu" style="display: none;">
        <ul>
            <li><a href="#" onclick="cerrarSesion(); return false;">Cerrar sesión</a></li>
        </ul>
    </div>
</div>

<style>
.dropdown-menu {
    position: absolute;
    top: 50px;
    right: 0;
    background-color: #fff;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    border-radius: 5px;
    min-width: 150px;
    z-index: 1000;
}

.dropdown-menu ul {
    list-style-type: none;
    padding: 0;
    margin: 0;
}

.dropdown-menu li {
    padding: 10px;
}

.dropdown-menu li a {
    text-decoration: none;
    color: #333;
    display: block;
}

.dropdown-menu li a:hover {
    background-color: #f0f0f0;
}

.profile-image {
    position: relative;
}
</style>

<script>
function toggleMenu() {
    var menu = document.getElementById("dropdown-menu");
    if (menu.style.display === "block") {
        menu.style.display = "none";
    } else {
        menu.style.display = "block";
    }
}

// Cerrar el menú si se hace clic fuera
document.addEventListener("click", function(event) {
    var menu = document.getElementById("dropdown-menu");
    var image = document.querySelector(".profile-image");
    if (!image.contains(event.target)) {
        menu.style.display = "none";
    }
});

function cerrarSesion() {
    window.location.href = "cerrar_sesion.php";
}
</script>