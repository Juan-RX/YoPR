<?php
session_start();
include './navbar.php';
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Eliminar Cuenta - YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet" />
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif;
        }

        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: #f5f7ff;
            color: #333;
            overflow-x: hidden;
        }

        .section {
            padding: 5rem 0;
            position: relative;
            overflow: hidden;
        }

        .section-blue {
            background-color: #ebf3ff;
            position: relative;
        }

        .section-blue::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: radial-gradient(circle at 20% 30%, rgba(74, 144, 255, 0.1) 0%, transparent 80%);
            z-index: 0;
        }

        .section-white {
            background-color: #ffffff;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 0 2rem;
            width: 100%;
            position: relative;
            z-index: 1;
        }

        /* Animaciones */
        .fade-in {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.8s ease-out, transform 0.8s ease-out;
        }

        .fade-in.visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* Header principal */
        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: #2a2a5a;
            margin-bottom: 1rem;
            position: relative;
            display: inline-block;
        }

        .page-title::after {
            content: "";
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 4px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            border-radius: 2px;
        }

        .page-subtitle {
            font-size: 1.125rem;
            color: #555;
            margin-top: 1.5rem;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Contenido principal */
        .content-section {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 8px 25px rgba(0, 102, 255, 0.1);
            margin-bottom: 2rem;
            border: 1px solid rgba(0, 102, 255, 0.1);
        }

        .content-title {
            font-size: 1.75rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .content-title i {
            color: #0066ff;
            font-size: 1.5rem;
        }

        /* Estilos para el proceso */
        .process-section {
            margin-bottom: 2.5rem;
        }

        .process-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .process-title i {
            color: #0066ff;
        }

        .process-steps {
            list-style: none;
            padding: 0;
        }

        .process-step {
            background: #f8f9ff;
            border-left: 4px solid #0066ff;
            padding: 1.25rem;
            margin-bottom: 1rem;
            border-radius: 0 12px 12px 0;
            transition: all 0.3s ease;
            position: relative;
        }

        .process-step:hover {
            background: #f0f4ff;
            transform: translateX(5px);
        }

        .step-number {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            border-radius: 50%;
            font-weight: 600;
            font-size: 0.9rem;
            margin-right: 1rem;
            flex-shrink: 0;
        }

        .step-content {
            flex: 1;
        }

        .step-title {
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 0.5rem;
        }

        .step-description {
            color: #555;
            line-height: 1.6;
        }

        /* Información destacada */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin: 2rem 0;
        }

        .info-card {
            background: linear-gradient(135deg, #f8f9ff 0%, #f0f4ff 100%);
            padding: 2rem;
            border-radius: 16px;
            border: 1px solid rgba(0, 102, 255, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .info-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0, 102, 255, 0.15);
        }

        .info-card-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .info-card-title i {
            color: #0066ff;
            font-size: 1.25rem;
        }

        .info-list {
            list-style: none;
            padding: 0;
        }

        .info-list li {
            color: #555;
            margin-bottom: 0.75rem;
            position: relative;
            padding-left: 1.5rem;
            line-height: 1.5;
        }

        .info-list li::before {
            content: "•";
            color: #0066ff;
            font-weight: bold;
            position: absolute;
            left: 0;
            top: 0;
        }

        /* Alert box */
        .alert-box {
            background: linear-gradient(135deg, #e6f7ff 0%, #cce7ff 100%);
            border: 1px solid #0066ff;
            border-radius: 12px;
            padding: 1.5rem;
            margin: 2rem 0;
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }

        .alert-icon {
            color: #0066ff;
            font-size: 1.5rem;
            margin-top: 0.25rem;
            flex-shrink: 0;
        }

        .alert-content {
            flex: 1;
        }

        .alert-title {
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 0.5rem;
        }

        .alert-text {
            color: #555;
            line-height: 1.6;
        }

        /* Email highlight */
        .email-highlight {
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            display: inline-block;
            margin: 0.5rem 0;
            text-decoration: none;
            transition: transform 0.3s ease;
        }

        .email-highlight:hover {
            transform: translateY(-2px);
            color: white;
            text-decoration: none;
        }

        /* Contact section */
        .contact-section {
            background: linear-gradient(135deg, #2a2a5a 0%, #1a1a3a 100%);
            color: white;
            border-radius: 20px;
            padding: 3rem;
            text-align: center;
            margin-top: 2rem;
        }

        .contact-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .contact-description {
            margin-bottom: 2rem;
            opacity: 0.9;
            line-height: 1.6;
        }

        .contact-button {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            padding: 1rem 2rem;
            border-radius: 30px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 102, 255, 0.3);
        }

        .contact-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 102, 255, 0.4);
            color: white;
            text-decoration: none;
        }

        /* Decoraciones */
        .decoration-circle {
            position: absolute;
            border-radius: 50%;
            z-index: 0;
        }

        .decoration-circle-1 {
            width: 200px;
            height: 200px;
            background: linear-gradient(45deg, rgba(0, 102, 255, 0.05) 0%, rgba(0, 198, 255, 0.05) 100%);
            top: 10%;
            left: -100px;
        }

        .decoration-circle-2 {
            width: 150px;
            height: 150px;
            background: linear-gradient(45deg, rgba(0, 102, 255, 0.03) 0%, rgba(0, 198, 255, 0.03) 100%);
            bottom: 10%;
            right: -75px;
        }

        /* Media queries para diseño responsive */
        @media (max-width: 768px) {
            .section {
                padding: 3rem 0;
            }

            .container {
                padding: 0 1rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .content-section {
                padding: 2rem 1.5rem;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .process-step {
                padding: 1rem;
            }

            .step-number {
                width: 25px;
                height: 25px;
                font-size: 0.8rem;
                margin-right: 0.75rem;
            }

            .contact-section {
                padding: 2rem 1.5rem;
            }

            .alert-box {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>

<body>
    <!-- Sección principal -->
    <section class="section section-blue">
        <div class="decoration-circle decoration-circle-1"></div>
        <div class="container">
            <div class="page-header fade-in">
                <h1 class="page-title">Eliminar Datos de tu Cuenta</h1>
                <p class="page-subtitle">Información sobre el proceso de eliminación de datos en YoPracticando.com</p>
            </div>

            <div class="content-section fade-in">
                <h2 class="content-title">
                    <i class="fas fa-user-minus"></i>
                    Proceso de Eliminación de Cuenta
                </h2>

                <div class="process-section">
                    <h3 class="process-title">
                        <i class="fas fa-list-ol"></i>
                        Pasos a Seguir
                    </h3>
                    <ul class="process-steps">
                        <li class="process-step">
                            <div style="display: flex; align-items: flex-start; gap: 1rem;">
                                <span class="step-number">1</span>
                                <div class="step-content">
                                    <div class="step-title">Envíanos un correo electrónico</div>
                                    <div class="step-description">
                                        Contacta con nosotros a través de la dirección: 
                                        <a href="mailto:soporte@yopracticando.com" class="email-highlight">
                                            <i class="fas fa-envelope"></i> soporte@yopracticando.com
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </li>
                        <li class="process-step">
                            <div style="display: flex; align-items: flex-start; gap: 1rem;">
                                <span class="step-number">2</span>
                                <div class="step-content">
                                    <div class="step-title">Asunto del correo</div>
                                    <div class="step-description">
                                        Indica claramente en el asunto: <strong>"Solicitar eliminación de cuenta"</strong>
                                    </div>
                                </div>
                            </div>
                        </li>
                        <li class="process-step">
                            <div style="display: flex; align-items: flex-start; gap: 1rem;">
                                <span class="step-number">3</span>
                                <div class="step-content">
                                    <div class="step-title">Proporciona tus datos</div>
                                    <div class="step-description">
                                        En el cuerpo del mensaje incluye:
                                        <ul style="margin-top: 0.75rem; padding-left: 1rem;">
                                            <li>Nombre completo</li>
                                            <li>Correo electrónico asociado a la cuenta</li>
                                            <li>Número de teléfono (opcional)</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="info-grid">
                    <div class="info-card">
                        <h3 class="info-card-title">
                            <i class="fas fa-trash-alt"></i>
                            Datos que se Borrarán
                        </h3>
                        <ul class="info-list">
                            <li>Información de perfil (nombre, correo electrónico, teléfono, etc.)</li>
                            <li>Historial de aplicaciones y vacantes postuladas</li>
                            <li>Datos almacenados para notificaciones y recomendaciones</li>
                        </ul>
                    </div>

                    <div class="info-card">
                        <h3 class="info-card-title">
                            <i class="fas fa-archive"></i>
                            Datos que se Mantendrán
                        </h3>
                        <ul class="info-list">
                            <li>Registros de transacciones y pagos, si es necesario por razones legales o fiscales</li>
                        </ul>
                    </div>
                </div>

                <div class="alert-box">
                    <i class="fas fa-clock alert-icon"></i>
                    <div class="alert-content">
                        <div class="alert-title">Período de Retención Adicional</div>
                        <div class="alert-text">
                            Los datos relacionados con transacciones o información fiscal pueden conservarse por el tiempo necesario para cumplir con nuestras obligaciones legales, y pueden ser almacenados hasta <strong>5 años</strong>.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Sección de contacto -->
    <section class="section section-white">
        <div class="decoration-circle decoration-circle-2"></div>
        <div class="container">
            <div class="contact-section fade-in">
                <h2 class="contact-title">¿Necesitas Ayuda?</h2>
                <p class="contact-description">
                    Una vez que recibamos tu solicitud, procederemos a eliminar tu cuenta y los datos asociados, 
                    o bien a informarte si existe alguna limitación por razones legales o contractuales.
                </p>
                <a href="mailto:soporte@yopracticando.com?subject=Solicitar eliminación de cuenta" class="contact-button">
                    <i class="fas fa-envelope"></i>
                    Contactar Soporte
                </a>
            </div>

            <div class="content-section fade-in" style="margin-top: 2rem;">
                <div class="alert-box" style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border-color: #0066ff;">
                    <i class="fas fa-shield-alt alert-icon"></i>
                    <div class="alert-content">
                        <div class="alert-title">Nuestro Compromiso con tu Privacidad</div>
                        <div class="alert-text">
                            <strong>YoPracticando.com</strong> se compromete a proteger tu privacidad y a garantizar que tu información personal sea tratada de acuerdo con las leyes vigentes de protección de datos.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Script para activar las animaciones -->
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