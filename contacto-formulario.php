<?php
include './navbar.php';

// Incluir los archivos de PHPMailer desde la carpeta vendor
require_once 'vendor/phpmailer/phpmailer/src/Exception.php';
require_once 'vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once 'vendor/phpmailer/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Inicializar variables para mensajes
$success_message = '';
$error_message = '';

// Procesar el formulario cuando se envía
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Validar los datos del formulario
    $nombre = trim($_POST['nombre'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $celular = trim($_POST['celular'] ?? '');
    $asunto = trim($_POST['asunto'] ?? '');
    $mensaje = trim($_POST['mensaje'] ?? '');
    
    // Validación básica
    if (empty($nombre) || empty($email) || empty($celular) || empty($asunto) || empty($mensaje)) {
        $error_message = "Por favor, completa todos los campos";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Por favor, introduce un email válido";
    } else {
        // Instanciar PHPMailer
        $mail = new PHPMailer(true);
        
        try {
            // Configuración del servidor SMTP (Hostinger)
            $mail->isSMTP();
            $mail->Host = 'smtp.hostinger.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'contacto@postulafacil.com';
            $mail->Password = 'Hermosillo-2025';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = 465;

            // Configuración de remitente y destinatario
            $mail->setFrom('contacto@postulafacil.com', 'YoPracticando');
            $mail->addReplyTo($email, $nombre);
            $mail->addAddress('contacto@postulafacil.com');

            // Configuración del contenido del correo
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = "Contacto desde YoPracticando: $asunto";
            
            // Plantilla HTML del correo
            $mail->Body = "
            <!DOCTYPE html>
            <html lang='es'>
            <head>
                <meta charset='UTF-8'>
                <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                <style>
                    body {
                        font-family: 'Arial', sans-serif;
                        background-color: #f5f7ff;
                        margin: 0;
                        padding: 0;
                    }
                    .email-container {
                        max-width: 600px;
                        margin: 20px auto;
                        background-color: #ffffff;
                        border-radius: 10px;
                        overflow: hidden;
                        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
                    }
                    .email-header {
                        background: linear-gradient(90deg, #0066ff, #00c6ff);
                        padding: 30px;
                        text-align: center;
                        color: #ffffff;
                    }
                    .email-header h1 {
                        margin: 0;
                        font-size: 24px;
                        font-weight: 600;
                    }
                    .email-body {
                        padding: 30px;
                        color: #333333;
                        line-height: 1.6;
                    }
                    .email-body h2 {
                        color: #0066ff;
                        font-size: 20px;
                        margin-top: 0;
                        margin-bottom: 20px;
                    }
                    .info-row {
                        margin-bottom: 15px;
                        padding: 12px;
                        background-color: #f5f7ff;
                        border-radius: 8px;
                    }
                    .info-label {
                        font-weight: 600;
                        color: #0066ff;
                        display: inline-block;
                        min-width: 100px;
                    }
                    .info-value {
                        color: #333333;
                    }
                    .message-box {
                        background-color: #f5f7ff;
                        padding: 20px;
                        border-radius: 8px;
                        margin-top: 20px;
                        border-left: 4px solid #0066ff;
                    }
                    .email-footer {
                        background-color: #2a2a5a;
                        padding: 20px;
                        text-align: center;
                        color: #ffffff;
                        font-size: 14px;
                    }
                </style>
            </head>
            <body>
                <div class='email-container'>
                    <div class='email-header'>
                        <h1>📧 Nuevo mensaje de contacto</h1>
                    </div>
                    <div class='email-body'>
                        <h2>Has recibido un nuevo mensaje desde el formulario de contacto</h2>
                        
                        <div class='info-row'>
                            <span class='info-label'>Nombre:</span>
                            <span class='info-value'>" . htmlspecialchars($nombre) . "</span>
                        </div>
                        
                        <div class='info-row'>
                            <span class='info-label'>Email:</span>
                            <span class='info-value'>" . htmlspecialchars($email) . "</span>
                        </div>
                        
                        <div class='info-row'>
                            <span class='info-label'>Celular:</span>
                            <span class='info-value'>" . htmlspecialchars($celular) . "</span>
                        </div>
                        
                        <div class='info-row'>
                            <span class='info-label'>Asunto:</span>
                            <span class='info-value'>" . htmlspecialchars($asunto) . "</span>
                        </div>
                        
                        <div class='message-box'>
                            <strong style='color: #0066ff;'>Mensaje:</strong><br><br>
                            " . nl2br(htmlspecialchars($mensaje)) . "
                        </div>
                    </div>
                    <div class='email-footer'>
                        <p>YoPracticando - Plataforma de prácticas profesionales</p>
                        <p>Este correo fue enviado automáticamente desde el formulario de contacto</p>
                    </div>
                </div>
            </body>
            </html>
            ";
            
            // Cuerpo alternativo para clientes que no soportan HTML
            $mail->AltBody = "Nuevo mensaje de contacto\n\n" .
                            "Nombre: $nombre\n" .
                            "Email: $email\n" .
                            "Celular: $celular\n" .
                            "Asunto: $asunto\n\n" .
                            "Mensaje:\n$mensaje";

            // Enviar el correo
            $mail->send();
            $success_message = "¡Gracias! Tu mensaje ha sido enviado correctamente.";
            // Limpiar las variables para el formulario
            $nombre = $email = $celular = $asunto = $mensaje = '';
            
        } catch (Exception $e) {
            $error_message = "Hubo un problema al enviar tu mensaje. Por favor, intenta de nuevo.";
            // Para depuración (comentar en producción):
            // $error_message .= " Error: {$mail->ErrorInfo}";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contacto - YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="./assets/css/legal/contacto_formulario.css"/>
</head>

<body>
    <!-- Sección de Contacto -->
    <section class="section section-blue">
        <div class="decoration-circle decoration-circle-1"></div>
        <div class="decoration-circle decoration-circle-2"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">Contáctanos</h2>
                <p class="section-description fade-in">¿Tienes dudas o sugerencias? Estamos aquí para ayudarte</p>
            </div>

            <div class="contact-container">
                <div class="contact-info fade-in">
                    <h3 class="info-title">Información de contacto</h3>
                    <p class="info-description">
                        En YoPracticando estamos comprometidos con hacer realidad tus metas profesionales. 
                        No dudes en comunicarte con nosotros para cualquier duda o sugerencia.
                    </p>

                    <div class="contact-method">
                        <div class="contact-icon">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <div class="contact-info-text">
                            <div class="contact-info-label">Teléfono</div>
                            <div class="contact-info-value">+52 662 404 3398</div>
                        </div>
                    </div>

                    <div class="contact-method">
                        <div class="contact-icon">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <div class="contact-info-text">
                            <div class="contact-info-label">Email</div>
                            <div class="contact-info-value">contacto@yopracticando.com</div>
                        </div>
                    </div>
                </div>

                <div class="contact-form fade-in">
                    <?php if (!empty($success_message)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-error">
                            <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                        </div>
                    <?php endif; ?>

                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST">
                        <div class="form-group">
                            <label for="nombre" class="form-label">Nombre</label>
                            <input type="text" id="nombre" name="nombre" class="form-input" value="<?php echo htmlspecialchars($nombre ?? ''); ?>" placeholder="Escribe tu nombre" required>
                        </div>

                        <div class="form-group">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" name="email" class="form-input" value="<?php echo htmlspecialchars($email ?? ''); ?>" placeholder="Escribe tu email" required>
                        </div>

                        <div class="form-group">
                            <label for="celular" class="form-label">Número de celular</label>
                            <input type="tel" id="celular" name="celular" class="form-input" value="<?php echo htmlspecialchars($celular ?? ''); ?>" placeholder="Escribe tu número de celular" required>
                        </div>

                        <div class="form-group">
                            <label for="asunto" class="form-label">Asunto</label>
                            <input type="text" id="asunto" name="asunto" class="form-input" value="<?php echo htmlspecialchars($asunto ?? ''); ?>" placeholder="Asunto de tu mensaje" required>
                        </div>

                        <div class="form-group">
                            <label for="mensaje" class="form-label">Mensaje</label>
                            <textarea id="mensaje" name="mensaje" class="form-input" placeholder="Escribe tu mensaje" required><?php echo htmlspecialchars($mensaje ?? ''); ?></textarea>
                        </div>

                        <button type="submit" class="submit-button">Enviar mensaje</button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Seleccionar todos los elementos con efectos
            const animatedElements = document.querySelectorAll('.fade-in');

            // Función para verificar si un elemento está visible en la ventana
            function checkVisibility() {
                animatedElements.forEach(element => {
                    // Obtener la posición del elemento respecto a la ventana
                    const elementPosition = element.getBoundingClientRect();
                    const windowHeight = window.innerHeight;

                    // Si el elemento está visible en la ventana, añadir la clase 'visible'
                    if (elementPosition.top < windowHeight * 0.9) {
                        element.classList.add('visible');
                    }
                });
            }

            // Verificar visibilidad en carga inicial
            setTimeout(checkVisibility, 100);

            // Verificar visibilidad en scroll
            window.addEventListener('scroll', checkVisibility);
        });
    </script>

    <?php include './footer.php'; ?>
</body>

</html>