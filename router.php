<?php
$request = trim($_SERVER['REQUEST_URI'], '/');

// Sanitiza la entrada para evitar caracteres especiales
$request = filter_var($request, FILTER_SANITIZE_URL);

// Define la carpeta raíz de los archivos
$folder = __DIR__;

// Construye la ruta al archivo .php correspondiente
$filePath = "$folder/$request.php";

// Verifica si el archivo existe y lo carga
if (file_exists($filePath)) {
    require $filePath;
    exit;
}

// Si el archivo no existe, muestra error 404
http_response_code(404);
echo "Página no encontrada.";
?>