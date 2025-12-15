<?php
session_start();
include './navbar.php';
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Soporte - YoPracticando</title>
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
            max-width: 1300px;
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

        .slide-in-left {
            opacity: 0;
            transform: translateX(-50px);
            transition: opacity 0.8s ease-out, transform 0.8s ease-out;
        }

        .slide-in-left.visible {
            opacity: 1;
            transform: translateX(0);
        }

        .slide-in-right {
            opacity: 0;
            transform: translateX(50px);
            transition: opacity 0.8s ease-out, transform 0.8s ease-out;
        }

        .slide-in-right.visible {
            opacity: 1;
            transform: translateX(0);
        }

        /* Sección Hero */
        .hero-section {
            padding-top: 3rem;
            padding-bottom: 6rem;
            background-image: linear-gradient(135deg, #f5f7ff 0%, #e1e9ff 100%);
            position: relative;
        }

        .hero-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image:
                radial-gradient(circle at 10% 20%, rgba(74, 144, 255, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 90% 80%, rgba(74, 144, 255, 0.15) 0%, transparent 40%);
            z-index: 0;
        }

        .hero-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .hero-title {
            font-size: 3.5rem;
            font-weight: 700;
            color: #2a2a5a;
            margin-bottom: 1rem;
            text-align: center;
            position: relative;
            line-height: 1.2;
        }

        .hero-title::after {
            content: "";
            position: absolute;
            bottom: -15px;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 5px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            border-radius: 3px;
        }

        .subtitle {
            font-size: 1.25rem;
            color: #555;
            margin-bottom: 3rem;
            text-align: center;
            margin-top: 1.5rem;
            max-width: 700px;
            line-height: 1.6;
        }

        /* Sección de títulos */
        .section-header {
            margin-bottom: 3rem;
            text-align: center;
        }

        .section-title {
            font-size: 2.25rem;
            font-weight: 700;
            color: #2a2a5a;
            margin-bottom: 1rem;
            position: relative;
            display: inline-block;
        }

        .section-title::after {
            content: "";
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 4px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            border-radius: 2px;
        }

        .section-description {
            font-size: 1.125rem;
            color: #555;
            margin-top: 1.5rem;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
            line-height: 1.6;
        }

        /* Tarjetas de soporte */
        .support-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 2rem;
            margin-top: 3rem;
        }

        .support-card {
            background-color: white;
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
            transition: transform 0.4s ease, box-shadow 0.4s ease;
            border: 1px solid rgba(0, 102, 255, 0.1);
            position: relative;
            overflow: hidden;
        }

        .support-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
        }

        .support-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
        }

        .support-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 1.5rem;
            transition: transform 0.3s ease;
        }

        .support-card:hover .support-icon {
            transform: scale(1.1) rotate(5deg);
        }

        .support-icon i {
            font-size: 2rem;
            color: #0066ff;
        }

        .support-card h3 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 1rem;
        }

        .support-card p {
            color: #555;
            line-height: 1.6;
            margin-bottom: 1.5rem;
        }

        .support-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: #0066ff;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .support-link:hover {
            color: #0052cc;
            transform: translateX(5px);
        }

        /* FAQ Section */
        .faq-container {
            max-width: 900px;
            margin: 0 auto;
        }

        .faq-item {
            background-color: white;
            border-radius: 12px;
            margin-bottom: 1rem;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(0, 102, 255, 0.1);
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .faq-item:hover {
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .faq-question {
            padding: 1.5rem;
            background-color: white;
            border: none;
            width: 100%;
            text-align: left;
            font-size: 1.1rem;
            font-weight: 600;
            color: #2a2a5a;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s ease;
        }

        .faq-question:hover {
            background-color: #f5f7ff;
        }

        .faq-question.active {
            background-color: #e6f0ff;
        }

        .faq-icon {
            font-size: 1.2rem;
            color: #0066ff;
            transition: transform 0.3s ease;
        }

        .faq-question.active .faq-icon {
            transform: rotate(180deg);
        }

        .faq-answer {
            padding: 0 1.5rem;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease, padding 0.3s ease;
            background-color: #fafbff;
        }

        .faq-answer.active {
            padding: 1.5rem;
            max-height: 200px;
        }

        .faq-answer p {
            color: #555;
            line-height: 1.6;
            margin: 0;
        }

        /* Contact Section */
        .contact-card {
            background: linear-gradient(135deg, #0066ff 0%, #00c6ff 100%);
            border-radius: 20px;
            padding: 3rem;
            text-align: center;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .contact-card::before {
            content: "";
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }

        .contact-icon {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0 auto 1.5rem;
            position: relative;
            z-index: 1;
        }

        .contact-icon i {
            font-size: 2.5rem;
            color: white;
        }

        .contact-card h3 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 1rem;
            position: relative;
            z-index: 1;
        }

        .contact-card p {
            font-size: 1.1rem;
            margin-bottom: 2rem;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }

        .contact-email {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            background: rgba(255, 255, 255, 0.2);
            padding: 1rem 2rem;
            border-radius: 50px;
            color: white;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            position: relative;
            z-index: 1;
            backdrop-filter: blur(10px);
        }

        .contact-email:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
            color: white;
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
            top: 5%;
            left: -100px;
        }

        .decoration-circle-2 {
            width: 300px;
            height: 300px;
            background: linear-gradient(45deg, rgba(0, 102, 255, 0.03) 0%, rgba(0, 198, 255, 0.03) 100%);
            bottom: 10%;
            right: -150px;
        }

        .decoration-circle-3 {
            width: 150px;
            height: 150px;
            background: linear-gradient(45deg, rgba(255, 204, 0, 0.05) 0%, rgba(255, 102, 0, 0.05) 100%);
            top: 40%;
            right: 10%;
        }

        /* Icono hero */
        .hero-icon {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0066ff 0%, #00c6ff 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0 auto 2rem;
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.3);
            animation: float 3s ease-in-out infinite;
        }

        .hero-icon i {
            font-size: 3rem;
            color: white;
        }

        /* Media queries para diseño responsive */
        @media (max-width: 1100px) {
            .hero-title {
                font-size: 2.5rem;
            }

            .container {
                padding: 0 1.5rem;
            }

            .support-cards {
                grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            }
        }

        @media (max-width: 768px) {
            .section {
                padding: 3rem 0;
            }

            .hero-title {
                font-size: 2rem;
            }

            .subtitle {
                font-size: 1rem;
            }

            .section-title {
                font-size: 1.75rem;
            }

            .support-cards {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .support-card {
                padding: 2rem;
            }

            .contact-card {
                padding: 2rem;
            }

            .contact-card h3 {
                font-size: 1.5rem;
            }

            .contact-email {
                padding: 0.75rem 1.5rem;
                font-size: 0.9rem;
            }

            .hero-icon {
                width: 100px;
                height: 100px;
            }

            .hero-icon i {
                font-size: 2.5rem;
            }
        }

        /* Estilos adicionales para mejorar la accesibilidad */
        .support-card:focus-within,
        .faq-item:focus-within {
            outline: 2px solid #0066ff;
            outline-offset: 2px;
        }

        .faq-question:focus {
            outline: none;
        }

        /* Secuencia de aparición para cards */
        .support-cards .support-card:nth-child(1) {
            transition-delay: 0.1s;
        }

        .support-cards .support-card:nth-child(2) {
            transition-delay: 0.2s;
        }

        .support-cards .support-card:nth-child(3) {
            transition-delay: 0.3s;
        }

        .support-cards .support-card:nth-child(4) {
            transition-delay: 0.4s;
        }

        .support-cards .support-card:nth-child(5) {
            transition-delay: 0.5s;
        }

        .faq-container .faq-item:nth-child(1) {
            transition-delay: 0.1s;
        }

        .faq-container .faq-item:nth-child(2) {
            transition-delay: 0.2s;
        }

        .faq-container .faq-item:nth-child(3) {
            transition-delay: 0.3s;
        }

        .faq-container .faq-item:nth-child(4) {
            transition-delay: 0.4s;
        }

        .faq-container .faq-item:nth-child(5) {
            transition-delay: 0.5s;
        }
    </style>
</head>

<body>
    <!-- Hero Section -->
    <section class="hero-section">
        <div class="hero-bg"></div>
        <div class="container hero-container">
            <div class="hero-icon fade-in">
                <i class="fas fa-headset"></i>
            </div>
            <h1 class="hero-title fade-in">Centro de Soporte</h1>
            <div class="subtitle fade-in">
                En YoPracticando, nuestra misión es ayudarte a encontrar las mejores oportunidades laborales para tus primeros pasos en el mundo profesional. Sabemos que pueden surgir dudas o problemas en cualquier momento, por lo que hemos creado esta sección para proporcionarte la ayuda que necesitas.
            </div>
        </div>
    </section>

    <!-- Categories Section -->
    <section class="section section-white">
        <div class="decoration-circle decoration-circle-1"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">¿En qué podemos ayudarte?</h2>
                <p class="section-description fade-in">
                    Aquí puedes encontrar respuestas a preguntas frecuentes o contactar con nuestro equipo de soporte para asistencia personalizada.
                </p>
            </div>

            <div class="support-cards">
                <div class="support-card fade-in">
                    <div class="support-icon">
                        <i class="fas fa-question-circle"></i>
                    </div>
                    <h3>Preguntas Frecuentes (FAQ)</h3>
                    <p>Consulta nuestras respuestas a las preguntas más comunes. Si no encuentras lo que buscas, no dudes en contactarnos.</p>
                    <a href="#faq" class="support-link">
                        Ver FAQ <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="support-card fade-in">
                    <div class="support-icon">
                        <i class="fas fa-user-cog"></i>
                    </div>
                    <h3>Problemas con tu Cuenta</h3>
                    <p>Si tienes problemas para acceder o gestionar tu cuenta, te ayudamos con temas como recuperación de contraseña, actualización de datos y eliminación de cuenta.</p>
                    <a href="#faq" class="support-link">
                        Resolver problemas <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="support-card fade-in">
                    <div class="support-icon">
                        <i class="fas fa-cogs"></i>
                    </div>
                    <h3>Problemas Técnicos</h3>
                    <p>Si experimentas algún inconveniente con la plataforma o necesitas asistencia para cargar vacantes o aplicar a trabajos, te ofrecemos orientación paso a paso.</p>
                    <a href="#contact" class="support-link">
                        Reportar problema <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="support-card fade-in">
                    <div class="support-icon">
                        <i class="fas fa-building"></i>
                    </div>
                    <h3>Información para Empresas</h3>
                    <p>Si eres una empresa que quiere publicar vacantes o aprender más sobre nuestros servicios, te ofrecemos información detallada sobre registro y gestión.</p>
                    <a href="mis-vacantes.php" class="support-link">
                        Información empresas <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="support-card fade-in">
                    <div class="support-icon">
                        <i class="fas fa-comments"></i>
                    </div>
                    <h3>Otras Consultas</h3>
                    <p>Si tu consulta no está relacionada con los temas anteriores, también te podemos ayudar. Contacta con nosotros y te responderemos lo antes posible.</p>
                    <a href="#contact" class="support-link">
                        Contactar soporte <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- FAQ Section -->
    <section class="section section-blue" id="faq">
        <div class="decoration-circle decoration-circle-2"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">Preguntas Frecuentes</h2>
                <p class="section-description fade-in">
                    Encuentra respuestas rápidas a las consultas más comunes de nuestros usuarios.
                </p>
            </div>

            <div class="faq-container">
                <div class="faq-item fade-in">
                    <button class="faq-question" onclick="toggleFAQ(this)">
                        <span>¿Cómo puedo registrarme en YoPracticando?</span>
                        <i class="fas fa-chevron-down faq-icon"></i>
                    </button>
                    <div class="faq-answer">
                        <p>Para registrarte, haz clic en "Registro" en la parte superior de la página. Puedes registrarte como estudiante o como empresa. Completa el formulario con tus datos y confirma tu correo electrónico.</p>
                    </div>
                </div>

                <div class="faq-item fade-in">
                    <button class="faq-question" onclick="toggleFAQ(this)">
                        <span>¿Olvidé mi contraseña, cómo puedo recuperarla?</span>
                        <i class="fas fa-chevron-down faq-icon"></i>
                    </button>
                    <div class="faq-answer">
                        <p>En la página de inicio de sesión, haz clic en "¿Olvidaste tu contraseña?". Ingresa tu correo electrónico y te enviaremos un enlace para restablecer tu contraseña.</p>
                    </div>
                </div>

                <div class="faq-item fade-in">
                    <button class="faq-question" onclick="toggleFAQ(this)">
                        <span>¿Cómo puedo aplicar a una vacante?</span>
                        <i class="fas fa-chevron-down faq-icon"></i>
                    </button>
                    <div class="faq-answer">
                        <p>Busca la vacante que te interese, haz clic en "Ver detalles" y luego en "Aplicar". Necesitas tener tu perfil completo y un CV actualizado para poder aplicar.</p>
                    </div>
                </div>

                <div class="faq-item fade-in">
                    <button class="faq-question" onclick="toggleFAQ(this)">
                        <span>¿Cómo puedo publicar una vacante si soy empresa?</span>
                        <i class="fas fa-chevron-down faq-icon"></i>
                    </button>
                    <div class="faq-answer">
                        <p>Una vez registrado como empresa, ve a "Mis Vacantes" y haz clic en "Publicar Nueva Vacante". Completa todos los campos requeridos y tu vacante será revisada antes de publicarse.</p>
                    </div>
                </div>

                <div class="faq-item fade-in">
                    <button class="faq-question" onclick="toggleFAQ(this)">
                        <span>¿Puedo eliminar mi cuenta?</span>
                        <i class="fas fa-chevron-down faq-icon"></i>
                    </button>
                    <div class="faq-answer">
                        <p>Sí, puedes eliminar tu cuenta desde la configuración de tu perfil. Ten en cuenta que esta acción es irreversible y se perderán todos tus datos.</p>
                    </div>
                </div>

                <div class="faq-item fade-in">
                    <button class="faq-question" onclick="toggleFAQ(this)">
                        <span>¿YoPracticando tiene algún costo?</span>
                        <i class="fas fa-chevron-down faq-icon"></i>
                    </button>
                    <div class="faq-answer">
                        <p>No, YoPracticando es completamente gratuito tanto para estudiantes como para empresas. Nuestro objetivo es facilitar la conexión entre talento joven y oportunidades laborales.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Contact Section -->
    <section class="section section-white" id="contact">
        <div class="decoration-circle decoration-circle-3"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">¿Necesitas más ayuda?</h2>
                <p class="section-description fade-in">
                    Si no encontraste la respuesta que buscabas, nuestro equipo está aquí para ayudarte.
                </p>
            </div>

            <div class="contact-card fade-in">
                <div class="contact-icon">
                    <i class="fas fa-envelope"></i>
                </div>
                <h3>Contáctanos</h3>
                <p>
                    Nuestro equipo de soporte está disponible para ayudarte y responder a tus preguntas lo más rápido posible. 
                    Queremos asegurarnos de que tu experiencia en YoPracticando sea la mejor.
                </p>
                <a href="mailto:contacto@yopracticando.com" class="contact-email">
                    <i class="fas fa-paper-plane"></i>
                    contacto@yopracticando.com
                </a>
            </div>

            <div style="text-align: center; margin-top: 3rem;">
                <p style="color: #555; font-size: 1.1rem; font-weight: 500;">
                    ¡Gracias por ser parte de YoPracticando!
                </p>
            </div>
        </div>
    </section>

    <!-- Scripts -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Seleccionar todos los elementos con efectos
            const animatedElements = document.querySelectorAll('.fade-in, .slide-in-left, .slide-in-right');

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

            // Smooth scroll para enlaces internos
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });
        });

        // Función para toggle FAQ
        function toggleFAQ(element) {
            const faqItem = element.parentElement;
            const answer = faqItem.querySelector('.faq-answer');
            const icon = element.querySelector('.faq-icon');
            
            // Cerrar otros FAQs abiertos
            document.querySelectorAll('.faq-item').forEach(item => {
                if (item !== faqItem) {
                    item.querySelector('.faq-question').classList.remove('active');
                    item.querySelector('.faq-answer').classList.remove('active');
                }
            });
            
            // Toggle el FAQ actual
            element.classList.toggle('active');
            answer.classList.toggle('active');
        }
    </script>

    <?php include './footer.php'; ?>
</body>

</html>