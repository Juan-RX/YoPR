<?php
// Incluir los archivos de PHPMailer desde la carpeta vendor
require_once 'vendor/phpmailer/phpmailer/src/Exception.php';
require_once 'vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once 'vendor/phpmailer/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Desactivar visualización de errores para evitar que rompan el JSON
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

function enviarCorreo($destinatario, $asunto, $cuerpo, $isHtml = true) {
    // Instanciar PHPMailer con excepciones habilitadas
    $mail = new PHPMailer(true);

    // Función para registrar mensajes de depuración
    $log_file = __DIR__ . '/email_log.txt'; // Ruta absoluta para asegurar accesibilidad
    $log_message = function ($message) use ($log_file, $destinatario, $asunto) {
        $log_entry = date('[Y-m-d H:i:s] ') . "[To: $destinatario, Subject: $asunto] $message" . PHP_EOL;
        error_log($log_entry, 3, $log_file);
    };

    try {
        // Habilitar depuración SMTP temporalmente (cambiar a 0 en producción)
        $mail->SMTPDebug = 2; // 2 para depuración detallada
        $mail->Debugoutput = function ($str, $level) use ($log_message) {
            $log_message("SMTP Debug level $level: $str");
        };

        // Configuración del servidor SMTP (Hostinger)
        $mail->isSMTP();
        $mail->Host = 'smtp.hostinger.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'contacto@yopracticando.com';
        $mail->Password = 'Hermosillo2025#'; // Verifica que esta contraseña sea correcta
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; // SSL para puerto 465
        $mail->Port = 465;

        // Configuración de remitente y destinatario
        $mail->setFrom('contacto@yopracticando.com', 'YoPracticando');
        $mail->addReplyTo('contacto@yopracticando.com', 'YoPracticando');
        $mail->addAddress($destinatario);

        // Configuración del contenido del correo
        $mail->isHTML($isHtml);
        $mail->Subject = $asunto;
        $mail->Body = $cuerpo;
        $mail->CharSet = 'UTF-8';

        // Agregar cuerpo alternativo para clientes de correo que no soportan HTML
        if ($isHtml) {
            $mail->AltBody = strip_tags($cuerpo);
        }

        // Enviar el correo
        $log_message("Intentando enviar correo");
        $mail->send();
        $log_message("Correo enviado exitosamente");
        return ['success' => true, 'message' => 'Correo enviado'];
    } catch (Exception $e) {
        $log_message("Error al enviar correo: {$mail->ErrorInfo}");
        return ['success' => false, 'message' => "Error: {$mail->ErrorInfo}"];
    }
}
?>