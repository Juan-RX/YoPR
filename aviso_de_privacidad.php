<?php
include './navbar.php';
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aviso de Privacidad - YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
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
            line-height: 1.6;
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
        }

        /* Contenido del aviso de privacidad */
        .privacy-content {
            background-color: white;
            padding: 3rem;
            border-radius: 20px;
            box-shadow: 0 10px 25px rgba(0, 102, 255, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            margin-top: 2rem;
        }

        .privacy-content:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.15);
        }

        .privacy-section {
            margin-bottom: 2.5rem;
        }

        .privacy-section h2 {
            color: #2a2a5a;
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e6f0ff;
            position: relative;
        }

        .privacy-section h2::before {
            content: "";
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 50px;
            height: 2px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
        }

        .privacy-section h3 {
            color: #0066ff;
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 0.75rem;
            margin-top: 1.5rem;
        }

        .privacy-section p {
            color: #555;
            margin-bottom: 1rem;
            text-align: justify;
        }

        .privacy-section ul, .privacy-section ol {
            color: #555;
            margin-left: 1.5rem;
            margin-bottom: 1rem;
        }

        .privacy-section li {
            margin-bottom: 0.5rem;
        }

        /* Tabla estilizada */
        .privacy-table {
            width: 100%;
            border-collapse: collapse;
            margin: 1.5rem 0;
            background-color: #f8faff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0, 102, 255, 0.1);
        }

        .privacy-table th {
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
        }

        .privacy-table td {
            padding: 1rem;
            border-bottom: 1px solid #e5e7eb;
            color: #555;
        }

        .privacy-table tbody tr:hover {
            background-color: #ebf3ff;
            transition: background-color 0.3s ease;
        }

        .privacy-table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Enlaces estilizados */
        .privacy-content a {
            color: #0066ff;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
        }

        .privacy-content a:hover {
            color: #0052cc;
        }

        .privacy-content a::after {
            content: "";
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 0;
            height: 2px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            transition: width 0.3s ease;
        }

        .privacy-content a:hover::after {
            width: 100%;
        }

        /* Destacar texto importante */
        .privacy-content strong {
            color: #2a2a5a;
            font-weight: 600;
        }

        .highlight-box {
            background: linear-gradient(135deg, #e6f0ff 0%, #f0f7ff 100%);
            border-left: 4px solid #0066ff;
            padding: 1.5rem;
            margin: 1.5rem 0;
            border-radius: 8px;
        }

        .highlight-box p {
            margin-bottom: 0;
            color: #2a2a5a;
            font-weight: 500;
        }

        /* Información de contacto destacada */
        .contact-highlight {
            background: linear-gradient(135deg, #0066ff 0%, #00c6ff 100%);
            color: white;
            padding: 2rem;
            border-radius: 15px;
            margin: 2rem 0;
            text-align: center;
        }

        .contact-highlight h3 {
            color: white;
            margin-bottom: 1rem;
        }

        .contact-highlight p {
            color: white;
            opacity: 0.9;
        }

        .contact-highlight a {
            color: white;
            font-weight: 600;
        }

        .contact-highlight a:hover {
            opacity: 0.8;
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

        /* Índice de contenidos */
        .table-of-contents {
            background: #f8faff;
            border: 1px solid #e6f0ff;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .table-of-contents h3 {
            color: #2a2a5a;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .table-of-contents ul {
            list-style: none;
            margin-left: 0;
        }

        .table-of-contents li {
            margin-bottom: 0.5rem;
        }

        .table-of-contents a {
            color: #0066ff;
            text-decoration: none;
            padding: 0.25rem 0;
            display: block;
            transition: all 0.3s ease;
        }

        .table-of-contents a:hover {
            color: #0052cc;
            padding-left: 10px;
        }

        /* Media queries para diseño responsive */
        @media (max-width: 768px) {
            .container {
                padding: 0 1.5rem;
            }

            .section {
                padding: 3rem 0;
            }

            .section-title {
                font-size: 1.75rem;
            }

            .privacy-content {
                padding: 2rem 1.5rem;
            }

            .privacy-table {
                font-size: 0.9rem;
            }

            .privacy-table th,
            .privacy-table td {
                padding: 0.75rem 0.5rem;
            }
        }

        @media (max-width: 480px) {
            .privacy-content {
                padding: 1.5rem 1rem;
            }

            .privacy-section h2 {
                font-size: 1.25rem;
            }

            .privacy-section h3 {
                font-size: 1.1rem;
            }

            .privacy-table {
                font-size: 0.8rem;
            }
        }
    </style>
</head>

<body>
    <!-- Sección del Aviso de Privacidad -->
    <section class="section section-blue">
        <div class="decoration-circle decoration-circle-1"></div>
        <div class="decoration-circle decoration-circle-2"></div>
        <div class="container">
            <div class="section-header">
                <h1 class="section-title fade-in">Aviso de Privacidad</h1>
                <p class="section-description fade-in">
                    Conoce cómo protegemos y utilizamos tu información personal en YoPracticando
                </p>
            </div>

            <div class="privacy-content fade-in">
                <!-- Índice de contenidos -->
                <div class="table-of-contents">
                    <h3><i class="fas fa-list"></i> Índice de contenidos</h3>
                    <ul>
                        <li><a href="#identidad">1. Identidad y domicilio del Responsable</a></li>
                        <li><a href="#datos">2. Datos personales que recabamos</a></li>
                        <li><a href="#finalidades">3. Finalidades del tratamiento</a></li>
                        <li><a href="#transferencias">4. Transferencias de datos</a></li>
                        <li><a href="#derechos">5. Derechos ARCO</a></li>
                        <li><a href="#seguridad">6. Medidas de seguridad</a></li>
                        <li><a href="#cookies">7. Cookies y tecnologías similares</a></li>
                        <li><a href="#modificaciones">8. Modificaciones al Aviso</a></li>
                        <li><a href="#consentimiento">9. Consentimiento</a></li>
                    </ul>
                </div>

                <div class="privacy-section" id="identidad">
                    <h2>1. Identidad y domicilio del Responsable</h2>
                    <p>
                        <strong>YoPracticando S.A.P.I. de C.V.</strong> (en lo sucesivo, "<strong>YoPracticando</strong>"), 
                        con domicilio en C. Jose Carmelo 152, Col. Balderrama, C.P. 83180, Hermosillo, Sonora, México, 
                        y teléfono (+52) 662 128 2950, es responsable del tratamiento de sus datos personales conforme 
                        a lo dispuesto por la Ley Federal de Protección de Datos Personales en Posesión de los Particulares 
                        ("LFPDPPP") y su Reglamento.
                    </p>
                </div>

                <div class="privacy-section" id="datos">
                    <h2>2. Datos personales que recabamos</h2>
                    <p>Dependiendo de su interacción con la plataforma, podremos recabar:</p>
                    
                    <table class="privacy-table">
                        <thead>
                            <tr>
                                <th>Categoría</th>
                                <th>Ejemplos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>Identificación</strong></td>
                                <td>Nombre, apellidos, sexo, fecha de nacimiento, CURP, RFC, fotografía.</td>
                            </tr>
                            <tr>
                                <td><strong>Contacto</strong></td>
                                <td>Correo electrónico, teléfono fijo o móvil, domicilio.</td>
                            </tr>
                            <tr>
                                <td><strong>Escolaridad y trayectoria</strong></td>
                                <td>Institución de procedencia, nivel y grado académico, promedio, certificados, habilidades.</td>
                            </tr>
                            <tr>
                                <td><strong>Laborales</strong></td>
                                <td>Historial de empleo, referencias, aptitudes, resultados de evaluaciones.</td>
                            </tr>
                            <tr>
                                <td><strong>Financieros</strong></td>
                                <td>Solo cuando la vacante requiera validación salarial (p. ej., expectativas o banda salarial pretendida).</td>
                            </tr>
                            <tr>
                                <td><strong>Digitales</strong></td>
                                <td>Dirección IP, tipo de navegador, sistema operativo, cookies y beacons.</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="highlight-box">
                        <p>
                            <i class="fas fa-shield-alt"></i> 
                            <strong>Datos sensibles:</strong> No solicitamos datos personales sensibles salvo que la naturaleza 
                            del puesto lo exija legalmente (p. ej., exámenes médicos ocupacionales); en dichos casos se 
                            obtendrá su consentimiento expreso y por escrito.
                        </p>
                    </div>
                </div>

                <div class="privacy-section" id="finalidades">
                    <h2>3. Finalidades del tratamiento</h2>
                    
                    <h3>A. Primarias (indispensables)</h3>
                    <ul>
                        <li>Creación de su cuenta</li>
                        <li>Gestión de CV y postulaciones</li>
                        <li>Enlace con empleadores/universidades</li>
                        <li>Verificación de referencias</li>
                        <li>Emisión de constancias de prácticas o servicio social</li>
                    </ul>

                    <h3>B. Secundarias (optativas)</h3>
                    <ul>
                        <li>Ofrecerle contenidos de orientación laboral, alertas de vacantes y boletines</li>
                        <li>Enviar encuestas de satisfacción</li>
                        <li>Fines estadísticos y de mejora de servicios</li>
                        <li>Publicidad propia o de socios estratégicos relacionados con empleo y formación</li>
                    </ul>

                    <div class="highlight-box">
                        <p>
                            <i class="fas fa-info-circle"></i> 
                            Si no desea que sus datos se usen para las finalidades secundarias, puede marcar la casilla 
                            correspondiente al registrarse o enviar un correo a 
                            <a href="mailto:contacto@yopracticando.com">contacto@yopracticando.com</a> 
                            con el asunto "<strong>Limitación de uso</strong>".
                        </p>
                    </div>
                </div>

                <div class="privacy-section" id="transferencias">
                    <h2>4. Transferencias de datos</h2>
                    <p>
                        YoPracticando podrá transferir sus datos sin requerir consentimiento en los supuestos previstos 
                        por el artículo 37 de la LFPDPPP, por ejemplo:
                    </p>
                    <ul>
                        <li>A empresas interesadas en su perfil para procesos de selección</li>
                        <li>A instituciones educativas que requieran confirmar servicio social o prácticas</li>
                        <li>A autoridades competentes cuando lo exija la ley</li>
                    </ul>
                    <p>
                        Cualquier otra transferencia (p. ej., a partners de capacitación) se realizará previa obtención 
                        de su consentimiento.
                    </p>
                </div>

                <div class="privacy-section" id="derechos">
                    <h2>5. Derechos ARCO (Acceso, Rectificación, Cancelación y Oposición)</h2>
                    <p>
                        Usted puede ejercitar sus derechos ARCO enviando una solicitud al Departamento de Privacidad 
                        vía correo electrónico <a href="mailto:contacto@yopracticando.com">contacto@yopracticando.com</a>
                    </p>
                    <p>Su solicitud deberá contener:</p>
                    <ol>
                        <li>Nombre completo y medio para comunicar la respuesta</li>
                        <li>Copia de identificación oficial o documento que acredite la representación legal</li>
                        <li>Descripción clara de los datos respecto de los que busca ejercer el derecho</li>
                        <li>Cualquier elemento que facilite la localización de los datos</li>
                    </ol>
                </div>

                <div class="privacy-section" id="seguridad">
                    <h2>6. Medidas de seguridad</h2>
                    <p>
                        YoPracticando ha implementado controles administrativos, técnicos y físicos razonables 
                        (cifrado, firewalls, control de accesos, políticas de retención mínima, capacitación periódica) 
                        a fin de proteger su información contra daño, pérdida, alteración, destrucción o uso no autorizado.
                    </p>
                </div>

                <div class="privacy-section" id="cookies">
                    <h2>7. Cookies, web beacons y tecnologías similares</h2>
                    <p>Nuestro portal utiliza cookies y herramientas de analítica para:</p>
                    <ul>
                        <li>Recordar su sesión y preferencias</li>
                        <li>Elaborar métricas de navegación y rendimiento</li>
                    </ul>
                    <p>
                        Puede deshabilitar cookies desde su navegador; sin embargo, algunas funciones podrían 
                        no ejecutarse correctamente.
                    </p>
                </div>

                <div class="privacy-section" id="modificaciones">
                    <h2>8. Modificaciones al Aviso de Privacidad</h2>
                    <p>
                        YoPracticando podrá actualizar este Aviso para reflejar cambios legislativos o de negocio. 
                        Las modificaciones se publicarán en 
                        <a href="https://www.yopracticando.com/privacidad" target="_blank">https://www.yopracticando.com/privacidad</a> 
                        y, si afectan finalidades secundarias, se le notificará vía correo electrónico o mediante 
                        un aviso destacado en el sitio.
                    </p>
                </div>

                <div class="privacy-section" id="consentimiento">
                    <h2>9. Consentimiento</h2>
                    <div class="highlight-box">
                        <p>
                            Al crear su cuenta, cargar datos o continuar usando la plataforma, usted manifiesta haber 
                            leído y entendido este Aviso de Privacidad y otorga su consentimiento para el tratamiento 
                            de sus datos personales conforme a los términos aquí previstos.
                        </p>
                    </div>
                </div>

                <div class="contact-highlight">
                    <h3><i class="fas fa-envelope"></i> ¿Tienes dudas sobre tu privacidad?</h3>
                    <p>
                        Si tienes alguna pregunta sobre este aviso de privacidad o sobre el tratamiento de tus datos personales, 
                        no dudes en contactarnos en <a href="mailto:contacto@yopracticando.com">contacto@yopracticando.com</a>
                    </p>
                </div>

                <div style="text-align: center; margin-top: 3rem; padding-top: 2rem; border-top: 1px solid #e5e7eb;">
                    <p><strong>YoPracticando S.A.P.I. de C.V.</strong></p>
                    <p><em>Construyendo oportunidades para el talento joven de México.</em></p>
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

            // Navegación suave para los enlaces internos
            document.querySelectorAll('.table-of-contents a').forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    const targetId = this.getAttribute('href').substring(1);
                    const targetElement = document.getElementById(targetId);
                    if (targetElement) {
                        targetElement.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });
        });
    </script>

    <?php include './footer.php'; ?>
</body>

</html>