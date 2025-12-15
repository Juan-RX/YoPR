<?php
   require_once 'functions.php';

   // Configurar el log
   ini_set('log_errors', 1);
   ini_set('error_log', 'eliminar_usuarios_log.txt');
   error_log("=== Iniciando prueba de eliminación de usuarios no verificados: " . date('Y-m-d H:i:s') . " ===");

   // Llamar a la función de eliminación
   $resultado = eliminarUsuariosNoVerificados();

   if ($resultado) {
       error_log("Eliminación completada exitosamente.");
   } else {
       error_log("Error durante la eliminación de usuarios no verificados.");
   }

   error_log("=== Prueba finalizada: " . date('Y-m-d H:i:s') . " ===\n");

   echo "Prueba ejecutada. Revisa el archivo eliminar_usuarios_log.txt para los detalles.";
   ?>