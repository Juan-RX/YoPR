<?php
// check_libraries.php
error_log("Inicio de verificación de librerías a las " . date('Y-m-d H:i:s') . " MST");

echo "<h2>Verificación de librerías - " . date('Y-m-d H:i:s') . " MST</h2>";

// Habilitar reporte de errores para mostrar resultados
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Verificar si PHP está funcionando
echo "<h3>1. Estado de PHP</h3>";
echo "Versión de PHP: " . phpversion() . "<br>";
if (version_compare(phpversion(), '7.2.0', '>=')) {
    echo "PHP versión compatible (7.2+).<br>";
} else {
    echo "ADVERTENCIA: Versión de PHP (" . phpversion() . ") es inferior a 7.2. Se recomienda actualizar.<br>";
    error_log("ADVERTENCIA: Versión de PHP inferior a 7.2: " . phpversion());
}

// Verificar extensión MySQLi (para la base de datos)
echo "<h3>2. Extensión MySQLi</h3>";
if (extension_loaded('mysqli')) {
    echo "Extensión MySQLi está cargada.<br>";
    $conn = @mysqli_connect('localhost', 'tu_usuario', 'tu_contraseña', 'tu_base_de_datos');
    if ($conn) {
        echo "Conexión a MySQL exitosa.<br>";
        mysqli_close($conn);
    } else {
        echo "Fallo en la conexión a MySQL: " . mysqli_connect_error() . "<br>";
        error_log("Fallo en la conexión a MySQL: " . mysqli_connect_error());
    }
} else {
    echo "ERROR: Extensión MySQLi no está cargada. Asegúrate de habilitarla en php.ini.<br>";
    error_log("ERROR: Extensión MySQLi no encontrada");
}

// Verificar Composer y autoload (para Stripe)
echo "<h3>3. Composer y Autoload</h3>";
$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (file_exists($autoloadPath)) {
    echo "Archivo vendor/autoload.php encontrado.<br>";
    require $autoloadPath;
    if (class_exists('Stripe\Stripe')) {
        echo "Librería Stripe está disponible.<br>";
    } else {
        echo "ERROR: Librería Stripe no está instalada correctamente. Ejecuta 'composer require stripe/stripe-php'.<br>";
        error_log("ERROR: Clase Stripe no encontrada en vendor/autoload.php");
    }
} else {
    echo "ERROR: vendor/autoload.php no encontrado. Ejecuta 'composer install' en el directorio.<br>";
    error_log("ERROR: vendor/autoload.php no existe");
}

// Verificar PHPMailer (si lo usas en email_templates.php)
echo "<h3>4. PHPMailer</h3>";
$phpmailerPath = __DIR__ . '/path/to/PHPMailerAutoload.php'; // Ajusta la ruta según tu configuración
if (file_exists($phpmailerPath)) {
    echo "Archivo PHPMailerAutoload.php encontrado.<br>";
    require $phpmailerPath;
    if (class_exists('PHPMailer')) {
        echo "Clase PHPMailer está disponible.<br>";
    } else {
        echo "ERROR: PHPMailer no está instalado correctamente. Verifica la ruta o instala con Composer.<br>";
        error_log("ERROR: Clase PHPMailer no encontrada");
    }
} else {
    echo "ADVERTENCIA: PHPMailerAutoload.php no encontrado. Si no lo usas, ignora este mensaje.<br>";
    error_log("ADVERTENCIA: PHPMailerAutoload.php no encontrado en " . $phpmailerPath);
}

echo "<h3>Resumen</h3>";
echo "Verifica los logs para detalles adicionales (" . date('Y-m-d H:i:s') . " MST).<br>";
error_log("Fin de verificación de librerías a las " . date('Y-m-d H:i:s') . " MST");
?>
