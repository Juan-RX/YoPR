<?php
include './navbar.php';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Términos y Condiciones - YoPracticando</title>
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
            margin-top: 1rem;
            max-width: 370px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Contenido principal */
        .terms-content {
            background-color: white;
            padding: 3rem;
            border-radius: 20px;
            box-shadow: 0 10px 25px rgba(0, 102, 255, 0.1);
            margin-top: 2rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .terms-content:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.15);
        }

        h1 {
            color: #2a2a5a;
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 2rem;
            text-align: center;
        }

        h2 {
            color: #2a2a5a;
            font-size: 1.5rem;
            font-weight: 600;
            margin-top: 2.5rem;
            margin-bottom: 1rem;
            position: relative;
            padding-left: 20px;
        }

        h2::before {
            content: "";
            position: absolute;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 6px;
            height: 30px;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            border-radius: 3px;
        }

        h3 {
            color: #0066ff;
            font-size: 1.25rem;
            font-weight: 600;
            margin-top: 2rem;
            margin-bottom: 1rem;
        }

        p {
            margin-bottom: 1.25rem;
            text-align: justify;
        }

        ul, ol {
            margin: 1rem 0 1.5rem 2rem;
        }

        li {
            margin-bottom: 0.75rem;
        }

        .definition-list {
            list-style-type: none;
            padding: 0;
            margin: 0;
        }

        .definition-list li {
            margin-bottom: 1.5rem;
            background-color: #f8faff;
            padding: 1.25rem;
            border-radius: 12px;
            border-left: 4px solid #0066ff;
        }

        .definition-list dt {
            font-weight: 600;
            color: #2a2a5a;
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
        }

        .definition-list dd {
            margin: 0;
            color: #555;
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

        /* Botón de navegación */
        .nav-button {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            background: linear-gradient(90deg, #0066ff, #00c6ff);
            color: white;
            border: none;
            border-radius: 50px;
            padding: 1rem 1.5rem;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 10px rgba(0, 102, 255, 0.2);
            z-index: 1000;
        }

        .nav-button:hover {
            background: linear-gradient(90deg, #0052cc, #00a3d9);
            transform: translateY(-3px);
            box-shadow: 0 8px 15px rgba(0, 102, 255, 0.3);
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

            .terms-content {
                padding: 2rem 1.5rem;
            }

            h1 {
                font-size: 1.5rem;
            }

            h2 {
                font-size: 1.25rem;
            }

            h3 {
                font-size: 1.1rem;
            }

            .nav-button {
                bottom: 1rem;
                right: 1rem;
                padding: 0.75rem 1.25rem;
                font-size: 0.9rem;
            }
        }

        /* Estilos para listas numeradas especiales */
        ol[type="A"] {
            list-style-type: upper-alpha;
        }

        /* Resaltar texto importante */
        .highlight {
            background: linear-gradient(120deg, rgba(0, 102, 255, 0.1) 0%, rgba(0, 198, 255, 0.1) 100%);
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-weight: 500;
        }
    </style>
</head>

<body>
    <!-- Sección de Términos y Condiciones -->
    <section class="section section-blue">
        <div class="decoration-circle decoration-circle-1"></div>
        <div class="decoration-circle decoration-circle-2"></div>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title fade-in">Términos y Condiciones</h2>
                <p class="section-description fade-in">Condiciones de uso del servicio YoPracticando</p>
            </div>

            <div class="terms-content fade-in">
                <h1>Términos y Condiciones de Uso del Servicio</h1>

                <h2>1. Introducción</h2>
                <p>Esta página establece un acuerdo obligatorio bajo el cual usted acepta utilizar YoPracticando disponible online a través de cualquier dispositivo. Por favor lea esta página cuidadosamente. Si usted no está de acuerdo con alguno de los términos y condiciones establecidos aquí, no utilice este sitio de Internet, su aplicación móvil, ni los servicios proporcionados por YoPracticando.</p>
                <p>Para acceder a nuestro portal web, usted debe tener 16 años de edad o más. Si es menor de 18 años o menor a la mayoría legal de su país, el uso de nuestro Portal Web y asunción de cualquier obligación debe estar bajo la supervisión de sus padres o tutor u otro adulto responsable. En caso de acceder al Sitio Web o utilizarlo en calidad de reclutador, se considera que éste declara y garantiza que tiene la autoridad para vincular al reclutador a los presentes Términos y Condiciones.</p>

                <h2>2. Aceptación</h2>
                <p>El acceso, uso, descarga o instalación del sitio de Internet de YoPracticando, su aplicación móvil y/o cualquiera de sus desarrollos, implican su aceptación a estos términos y condiciones. Asimismo, usted acuerda utilizar YoPracticando bajo su propio riesgo.</p>

                <h2>3. Definiciones</h2>
                <p>Las siguientes son definiciones de términos usadas o aplicadas a la información aquí contenida:</p>
                <ul class="definition-list">
                    <li>
                        <dt>"Recolección de datos del Candidato"</dt>
                        <dd>Significa el proceso de obtener información (personal y/o de empleo) sobre un candidato.</dd>
                    </li>
                    <li>
                        <dt>"Contenido"</dt>
                        <dd>Incluye todo el texto, gráficas, diseño y programación usada en el Sitio Web.</dd>
                    </li>
                    <li>
                        <dt>"Diseño"</dt>
                        <dd>Incluye las combinaciones de color y el diseño del Sitio Web y Aplicación Móvil.</dd>
                    </li>
                    <li>
                        <dt>"Gráficas"</dt>
                        <dd>Incluye todos los logotipos, botones y otros elementos gráficos en el Sitio Web y Aplicación Móvil, con la excepción de banners de publicidad.</dd>
                    </li>
                    <li>
                        <dt>"Sitio YoPracticando"</dt>
                        <dd>Incluye www.yopracticando.com en su totalidad, su aplicación móvil, así como los sitios relacionados que opera y son propiedad de __________________ incluyendo su contenido, texto, gráficas, diseño, programación y servicios aplicables en el contexto.</dd>
                    </li>
                    <li>
                        <dt>"Materiales"</dt>
                        <dd>Se refiere a cualquier publicación hecha en el Sitio Web.</dd>
                    </li>
                    <li>
                        <dt>"Organización"</dt>
                        <dd>Entidad física o moral que representa a una compañía, universidad u organización que es cliente de YoPracticando y que puede ser estructurada en jerarquías.</dd>
                    </li>
                    <li>
                        <dt>"Perfil de candidato" o "Candidato"</dt>
                        <dd>Significa una persona física que cuenta con un usuario para acceder al Sitio Web y Aplicación Móvil para buscar un empleo y que no es un reclutador/empleador.</dd>
                    </li>
                    <li>
                        <dt>"Perfil de reclutador/empleador"</dt>
                        <dd>Significa la persona física o entidad legal que cuenta con un usuario e ingresa al sitio web y/o aplicación móvil para colocar un anuncio de empleo o por cualquier razón está relacionada al propósito de buscar candidatos.</dd>
                    </li>
                    <li>
                        <dt>"Programación"</dt>
                        <dd>Incluye códigos de ambos lados del cliente (HTML, JavaScript, etc.) y el código del servidor (Páginas activas del servidor, VBScript, Bases de Datos, etc.) usadas en el Sitio Web.</dd>
                    </li>
                    <li>
                        <dt>"Servicios"</dt>
                        <dd>Significa cualquier servicio proporcionado por __________________________ sus agentes o miembros.</dd>
                    </li>
                    <li>
                        <dt>"Servicios Asignados"</dt>
                        <dd>Unidad de medida de consumo que permite una equivalencia entre los diferentes productos de YoPracticando.</dd>
                    </li>
                    <li>
                        <dt>"Texto"</dt>
                        <dd>Incluye todo el texto en cada página del Sitio Web y Aplicación Móvil, ya sea editorial, de navegación en la página o instruccional.</dd>
                    </li>
                    <li>
                        <dt>"Terceras partes"</dt>
                        <dd>Incluye cualquier persona o entidad no especificada directamente en este acuerdo.</dd>
                    </li>
                    <li>
                        <dt>"Usuario"</dt>
                        <dd>Se refiere a cualquier individuo o entidad que se ha registrado para acceder a este sitio de Internet, su aplicación móvil o cualquier plataforma desarrollada por YoPracticando, ya sea con perfil de candidato y/o con perfil de reclutador/empleador.</dd>
                    </li>
                    <li>
                        <dt>"Usted"</dt>
                        <dd>Significa la persona o la entidad (representada por la que se está actuando) que está aceptando estos términos y condiciones.</dd>
                    </li>
                    <li>
                        <dt>"Visitante"</dt>
                        <dd>Se refiere a cualquier individuo o entidad que visite este sitio de Internet, su aplicación móvil o cualquier plataforma desarrollada por YoPracticando.</dd>
                    </li>
                </ul>

                <h2>4. Reglas de Uso General del Sitio YoPracticando y Aplicación Móvil</h2>
                <p>El portal y aplicación móvil están previstos para individuos que buscan trabajo y para empleadores o reclutadores que buscan candidatos para ofrecerles empleo. Usted debe usar este Sitio Web y Aplicación Móvil con intenciones legítimas y de acuerdo con las indicaciones de uso dictada por __________________________________________, YoPracticando es la única entidad que interpretará el uso aceptable del Sitio Web y Aplicación Móvil.</p>

                <h2>5. Descripción de los Servicios</h2>
                <p>Los servicios que presta YoPracticando a través del sitio web y/o aplicación móvil son exclusivamente proporcionar una licencia de uso temporal, no exclusiva, limitada y revocable para que empleadores ajenos a YoPracticando redacten y publiquen ofertas de trabajo y anuncios de empleo en la plataforma, y a su vez los candidatos publiquen su currículum en el sistema. En virtud de lo anterior, YoPracticando no es responsable por el contenido o veracidad de las publicaciones realizadas por los empleadores/reclutadores, ni por la información de los candidatos publicada en el Sitio Web y/o Aplicación Móvil.</p>

                <h2>6. Licencia de uso para perfil de candidato</h2>
                <p>YoPracticando otorga un acuerdo de responsabilidad limitada, revocable y con derechos de no exclusividad para acceder y usar el Sitio Web y Aplicación Móvil para el uso personal de servicios que incluyen, pero no se limitan a:</p>
                <ul>
                    <li>Un buscador y directorio de ofertas de trabajo con opciones de filtrado.</li>
                    <li>Aplicación a ofertas de trabajo publicadas de forma que sus datos de contacto sean accesibles al reclutador/empleador.</li>
                    <li>Una relación de las ofertas de trabajo más buscadas por otros usuarios.</li>
                    <li>Suscripción al envío de alertas de ofertas de trabajo publicadas recientemente.</li>
                    <li>Publicación gratuita de su currículum en el Sitio YoPracticando.</li>
                </ul>
                <p>Para el acceso a uno o varios de estos servicios, será necesario que usted cree una cuenta en el Sitio YoPracticando y/o Aplicación Móvil. Asimismo, usted podrá incluir en su perfil sus datos académicos, la experiencia laboral y aptitudes, una fotografía, su ciudad o ubicación. También podrá cargar su currículum.</p>
                <p>Con la cuenta de usuario, usted acepta y reconoce que:</p>
                <ul>
                    <li>Ver el material del Sitio YoPracticando y Aplicación Móvil solamente para su uso personal y no para uso comercial con fines de lucro.</li>
                    <li>Deberá abstenerse de publicar información falsa en su perfil o suplantar la identidad de un tercero.</li>
                    <li>Autoriza a YoPracticando a facilitar determinada información del mismo para posibilitar el contacto con los Demandantes de Empleo, ya sea mediante el presente Portal Web o la herramienta de software de reclutamiento online ofrecida por YoPracticando o las empresas de su grupo empresarial, en caso de que la vacante haya sido publicada por el empleador/reclutador a través de dicha herramienta.</li>
                </ul>
                <p>El uso del Sitio Web y Aplicación Móvil es un privilegio, por lo que YoPracticando se reserva el derecho de suspender o terminar este privilegio o dejarlo de ofrecer, en todo o en parte, de forma gratuita por cualquier razón y en cualquier momento, sin que sea necesaria una notificación previa.</p>

                <h2>7. Licencia de uso para perfil de empleadores/reclutadores</h2>
                <p>YoPracticando otorga, durante la vigencia de los servicios contratados, una licencia de uso revocable, de responsabilidad limitada, terminable y con derechos de no exclusividad para acceder y usar el Sitio Web y Aplicación Móvil de YoPracticando para el uso interno del empleador/reclutador en la búsqueda de candidatos para ofrecerles empleo. Esto le autoriza al empleador/reclutador a ingresar y ver por un periodo limitado de tiempo (sujeto a la vigencia de los servicios contratados), el material del Sitio Web y Aplicación Móvil con el único propósito de publicar ofertas de trabajo (vacantes), así como buscar y reclutar candidatos dentro del Sitio YoPracticando o a través de la herramienta de software de reclutamiento online ofrecida por YoPracticando o las empresas de su grupo empresarial. La información que estará disponible para el empleador/reclutador será aquella generada durante su contratación vigente (no incluye histórico de contrataciones anteriores).</p>
                <p>YoPracticando se reserva el derecho de suspender temporal o definitivamente sus claves de acceso o dar por terminado su contrato, sin necesidad de notificación previa, si se determina que existe un incumplimiento de cualquiera de estos términos y condiciones.</p>

                <h3>7.1 Funcionamiento</h3>
                <ol type="A">
                    <li>YoPracticando podrá otorgar al usuario con perfil de reclutador/empleador registrado en su sitio web, un usuario administrador que estará ligado a una organización y con el cual podrá realizar la adquisición de servicios a través de la plataforma o mediante un ejecutivo de cuenta.</li>
                    <li>Una vez adquiridos y pagados los servicios, se procederá a la carga de estos dentro del sistema y el administrador tendrá acceso a la funcionalidad del sitio web.</li>
                    <li>Cada usuario administrador, podrá ligar a su organización a los usuarios con perfil reclutador/empleador que considere necesarios para su operación, para lo cual deberá enviar la invitación correspondiente.</li>
                    <li>Una vez aceptadas las invitaciones a una organización por parte de los demás usuarios con perfil reclutador/empleador, el usuario administrador podrá si así lo desea, establecer el límite de consumo mensual de servicios a cada usuario invitado a su organización o bien, dejarlo a libre consumo.</li>
                    <li>Cada usuario con perfil reclutador/empleador ligado a una organización y autorizado por la cuenta administradora, podrá realizar el canje de los servicios asignados por los productos publicados en la plataforma.</li>
                    <li>Realizado el canje de los productos, el balance general de la organización le mostrará el nuevo balance de servicios disponibles.</li>
                    <li>Para efectos del balance de servicios disponibles, de descontarán en primer lugar los servicios asignados adquiridos, y una vez terminada la totalidad de estos, se procederá a descontar los servicios adquiridos en cortesía o reembolso.</li>
                    <li>Cada usuario con perfil reclutador/empleador será responsable por el uso que dé a los servicios asignados, por lo que antes de cada canje podrá realizar la revisión de las características de los productos en la plataforma.</li>
                    <li>El canje y uso de los servicios adquiridos deberá realizarse durante la vigencia de éstos, ya que no son acumulables ni reembolsables.</li>
                    <li>Una vez realizado el canje, no habrá cambios ni devoluciones.</li>
                    <li>Cada usuario con perfil reclutador/empleador ligado a una organización será responsable por el canje y uso de la totalidad de servicios adquiridos durante el periodo de vigencia de estos, ya que no habrá devoluciones ni reembolsos por servicio no utilizado.</li>
                    <li>Para ingresar a la plataforma con perfil reclutador/empleador, es indispensable contar con servicios asignados, ya que en caso de que no exista saldo, se bloqueará el acceso al sistema, debiendo proceder a la adquisición de servicios para reanudar el acceso.</li>
                    <li>El uso indebido que los usuarios con perfil reclutador/empleador realicen de los servicios, será responsabilidad directa de cada organización a la que esté ligado.</li>
                    <li>El usuario administrador de la organización será el único responsable de deshabilitar o desligar de la organización, en caso de así requerirlo, aquellos usuarios con perfil reclutador/empleador ligados.</li>
                    <li>Cada organización a través del usuario administrador, podrá solicitar la generación grupos organizacionales, para lo cual se deberá compartir toda la información legal solicitada por YoPracticando para acreditar la relación entre empresas.</li>
                </ol>

                <h3>7.2 Reglas Particulares de Uso del Sitio Web y Aplicación Móvil</h3>
                <p>Usted representa, garantiza y acepta que usted no usará (o planeará, motivará o ayudará a otros a usar) el Sitio Web y Aplicación Móvil para cualquier otro propósito o que en cualquier manera esté prohibido por los términos aquí mencionados o los que sean aplicables por ley. Es su responsabilidad asegurar que usted use el Sitio Web y Aplicación Móvil de acuerdo con los términos y condiciones aquí especificados.</p>

                <h3>7.3 Reglas de Publicación, Conducta y Seguridad</h3>
                <p>Usted acepta cumplir con las reglas de YoPracticando para la Publicación de Anuncios, de Conducta y de Seguridad en este Sitio Web y Aplicación Móvil. Los usuarios que violen dichas reglas tendrán el uso y el acceso del sitio y aplicación suspendido o cancelado a discreción exclusiva de YoPracticando. Las reglas de Conducta, Publicación y Seguridad son como se describe a continuación:</p>

                <h3>7.3.1 General</h3>
                <p>La información de contacto de YoPracticando está listada en el Sitio Web y Aplicación Móvil. YoPracticando y sus agentes asociados no asumen responsabilidad de que el contenido del sitio web y aplicación móvil sea apropiado fuera de la República Mexicana. El acceso al contenido del sitio web y aplicación móvil puede no ser legal para ciertas personas o en ciertos países. Si usted tiene acceso al contenido del sitio web y aplicación móvil fuera de la República Mexicana, lo hace bajo su propio riesgo y es responsable por el cumplimiento de las leyes dentro de su jurisdicción. El Usuario se compromete a utilizar el Sitio Web y Aplicación Móvil de conformidad con la ley, estos Términos y Condiciones, así como con la moral y buenas costumbres generalmente aceptadas y el orden público.</p>

                <h3>7.3.2 Reglas de Publicación para Empleadores/Reclutadores</h3>
                <p>El material que redacte y publique en el Sitio Web y Aplicación Móvil no debe contener:</p>
                <ul>
                    <li>Hipervínculos, hiperenlace, ligas o direcciones URL que no estén previamente contratados e incluidos en nuestro "Paquete de Direccionamiento" en tal caso, los enlaces deben ir dirigidos exclusivamente al sitio con el dominio de la página principal (Home Page) de usted, la empresa contratante, o cualquier variante de ese dominio, tal como son directorios y subdirectorios.</li>
                    <li>No debe publicar simultáneamente el mismo anuncio de empleo.</li>
                    <li>Publicación de diversos perfiles en el mismo anuncio de empleo.</li>
                    <li>No está permitida la publicación de varios anuncios de empleo con un solo crédito.</li>
                    <li>Publicidad para ferias o eventos de reclutamiento.</li>
                    <li>Datos de contacto fuera del espacio establecido para tal finalidad, en particular correos electrónicos y números telefónicos (WhatsApp) o cualquier otro medio de contacto.</li>
                    <li>Datos personales sensibles.</li>
                    <li>Descripciones discriminatorias o que tengan por intención menoscabar los derechos y libertades de las personas.</li>
                    <li>Invitaciones para acudir a eventos de reclutamiento masivo y/o ferias de empleo.</li>
                    <li>Material que requiera derechos de autor (a menos que se tengan los derechos y/o el permiso del autor para su publicación).</li>
                    <li>Información confidencial o secretos corporativos (a menos que se tengan los derechos y/o el permiso del autor para su publicación).</li>
                    <li>Material que infrinja cualquier otro derecho de autor o viole la privacidad o los derechos de publicación de otros.</li>
                    <li>Cualquier material que sea sexualmente explícito, obsceno, difamatorio, amenazante, acosador, abusivo, dañino, injurioso o calumnioso.</li>
                    <li>Cualquier cosa que sea embarazosa u ofensiva para otra persona o entidad.</li>
                    <li>Solicitud de servicios personales.</li>
                    <li>Trabajos que sean pagados solamente por comisión.</li>
                    <li>Trabajos que no paguen por lo menos el salario mínimo diario (contemplando una jornada laboral completa y de conformidad a cada zona geográfica).</li>
                    <li>Trabajos que requieran que el candidato, o empleado, haga una inversión de capital o pago.</li>
                    <li>Trabajos que requieran que el candidato, o empleado, vaya a un entrenamiento no pagado para ser contratado.</li>
                    <li>Ningún otro lenguaje que no sea el Español o el Inglés.</li>
                </ul>

                <h3>7.3.3 Reglas de Conducta</h3>
                <p>Usted no puede:</p>
                <ul>
                    <li>Responder a publicaciones a nombre de otros usuarios de ninguna manera y para ningún otro propósito que el esperado (ejemplo, para aplicar al trabajo o para iniciar una discusión con referencia al trabajo). Comunicaciones solicitando el negocio del empleador están prohibidas.</li>
                    <li>Enviar correos electrónicos comerciales a los usuarios.</li>
                    <li>Utilizar medios automatizados para la consulta y/u obtención masiva de currículos de candidatos registrados en YoPracticando.</li>
                    <li>Realizar ninguna acción que pueda perjudicar la funcionalidad de la infraestructura del Sitio Web, especialmente sobrecargarla.</li>
                    <li>Reporte publicaciones o conducta inapropiada a: contacto@yopracticando.com.</li>
                    <li>Borrar o revisar ningún material publicado por ninguna otra persona o entidad.</li>
                    <li>Si en cualquier momento durante el término del presente contrato YoPracticando se entera que usted lo ha engañado en cuanto a su práctica de negocios y/o servicios, ha comprado servicios que no representan precisamente su negocio y/o ha incumplido con estos Términos y Condiciones, YoPracticando se reserva el derecho de terminar el presente contrato y su uso de privilegios inmediatamente sin previa notificación y sin derecho a reembolso.</li>
                    <li>YoPracticando no tiene obligación de monitorear la conducta de sus usuarios, pero se compromete a investigar y responder cuando se reporten violaciones a los términos aquí mencionados.</li>
                    <li>Con respecto a las Herramientas de Inteligencia Artificial (Herramientas de IA) que puedan estar disponibles en Sitio YoPracticando, el Usuario reconoce y acepta que:</li>
                </ul>
                <ul>
                    <li>Utilizará las Herramientas de IA bajo su propio riesgo y responsabilidad.</li>
                    <li>Los resultados que generen las Herramientas de IA no son opiniones, asesorías, consultorías, recomendaciones de ninguna naturaleza por parte de YoPracticando y/o terceros con quienes YoPracticando establezca una relación jurídica con el propósito de prestar los servicios disponibles en Sitio YoPracticando.</li>
                    <li>YoPracticando puede contratar a proveedores de Herramientas de IA que se integren en la prestación de servicios de Sitio YoPracticando. Estos proveedores se regirán por sus propios términos de uso y políticas de privacidad.</li>
                    <li>Las Herramientas de IA no sustituirán deliberaciones humanas.</li>
                    <li>No utilizará las Herramientas de IA para discriminar o segregar a una persona o grupo de individuos a partir de características como la edad, raza, religión, nacionalidad, creencias, identidad de género, expresión de género, orientación sexual, preferencias políticas, situación económica, condiciones de salud, o demás categorías protegidas por la legislación aplicable.</li>
                    <li>Existen posibilidades (1) inherentes de error e incertidumbre en los resultados generados por las Herramientas de IA, y (2) de que estos resultados no reflejen específicamente las circunstancias y capacidades reales del Usuario.</li>
                    <li>Evaluará y analizará los resultados generados por las Herramientas de IA para garantizar su veracidad, precisión, pertinencia e idoneidad.</li>
                    <li>Utilizará las Herramientas de IA de acuerdo con las obligaciones legales aplicables y las obligaciones contractuales señaladas en este documento que regulan el contenido y publicación de contenido.</li>
                </ul>

                <h3>7.3.4 Reglas de Seguridad</h3>
                <p>Los usuarios tienen prohibido violar o atentar contra la seguridad del Sitio Web y Aplicación Móvil, incluyendo, sin limitación:</p>
                <ul>
                    <li>Acceder datos que no sean previstos para ese usuario o ingresar a un servidor o cuenta en la cual el usuario no esté autorizado para acceder. Si usted tiene una contraseña que le permita acceso a un área no pública de este sitio web o su aplicación móvil, no podrá divulgar o compartir su contraseña con terceros o utilizar su contraseña para cualquier fin no autorizado.</li>
                    <li>Atentar, explorar o probar la vulnerabilidad del sistema o de la red o tratar de traspasar la seguridad o las medidas de autenticación sin autorización previa.</li>
                    <li>Atentar e interferir con el servicio de cualquier usuario, servidor o red, (host, network) a través del envío de un virus al Sitio Web o Aplicación Móvil, u otros actos como sobrecarga (overloading, flooding).</li>
                    <li>Enviar e-mails no solicitados, incluyendo promociones y/o publicidad de productos o servicios.</li>
                </ul>

                <h3>7.3.5 Sobre la Recolección de Datos del Candidato por parte de empleadores/reclutadores</h3>
                <p>De conformidad con la Ley Federal de Protección de Datos Personales en Posesión de los Particulares (LFPDPPP) vigente en la República Mexicana, YoPracticando es responsable transferente y el empleador/reclutador se convierte en responsable receptor, por lo que, en cumplimiento con las disposiciones de la materia, el empleador/reclutador al contratar el servicio, se obliga a:</p>
                <ul>
                    <li>Mantener la confidencialidad de los datos personales, utilizándolos únicamente para efectos de reclutamiento y selección de personal y con ningún otro propósito.</li>
                    <li>No ceder o transferir los datos personales de candidatos a personas físicas o jurídicas para usos distintos de la finalidad del Portal Web, que es la puesta en contacto, a través del Sitio YoPracticando o de otra herramienta de software de reclutamiento ofrecida por YoPracticando o las empresas de su grupo empresarial, salvo por lo dispuesto en el artículo 70 de reglamento de LFPDPPP.</li>
                    <li>Garantizar que solo sus empleados tendrán acceso a los datos transferidos y que ninguno de ellos dará un tratamiento distinto al de reclutamiento y selección de personal.</li>
                    <li>Una vez culminados los servicios, el empleador/reclutador se obliga a suprimir la totalidad de los datos personales obtenidos a través de la plataforma de YoPracticando, a menos que obtenga la autorización correspondiente de los titulares para tratar sus datos bajo los términos del aviso de privacidad del empleador/reclutador.</li>
                    <li>Estas obligaciones subsistirán de manera indefinida, aún después de finalizar la relación con YoPracticando.</li>
                </ul>

                <h2>8. Comunicaciones</h2>
                <p>Queda establecido que usted entiende y acepta que el servicio puede incluir ciertas comunicaciones de YoPracticando, como mensajes administrativos, invitaciones a participar en encuestas del servicio, anuncios de promociones y servicios, así como correos transaccionales. Estas comunicaciones son consideradas como parte del servicio de YoPracticando y usted no puede excluir la recepción de dichas comunicaciones.</p>

                <h2>9. Opiniones y/o Comentarios</h2>
                <p>Los comentarios y opiniones expresadas en los apartados disponibles son formulados por personas ajenas a YoPracticando, bajo su única y exclusiva responsabilidad. Todas las personas que accedan a este sitio web y su aplicación móvil asumen la calidad de usuarios, y por ende se comprometen a la observancia y cumplimiento de estas disposiciones.</p>

                <h2>10. Derechos de Propiedad Intelectual</h2>
                <p>El Sitio Web, Aplicación Móvil y todos sus derechos, título e intereses son propiedad única de YoPracticando y se encuentran protegidos por las leyes mexicanas de derechos de autor y de los tratados internacionales. A excepción de las licencias de uso limitado expresamente otorgadas a usted en estos términos, YoPracticando se reserva para el mismo y sus licenciatarios todos los derechos, títulos e intereses.</p>

                <h2>11. Limitación de responsabilidad de YoPracticando</h2>
                <p>YoPracticando no asume ninguna responsabilidad por materiales publicados en el Sitio Web y/o Aplicación Móvil por los usuarios y no tiene responsabilidad por sus actividades, omisiones o conducta de los usuarios. Las ofertas de trabajo son publicadas por cada Empleador/Reclutador, por lo que YoPracticando no asume responsabilidad alguna de los anuncios en el Sitio Web y Aplicación Móvil.</p>

                <h2>12. Exclusión de Anexos por YoPracticando</h2>
                <p>Nada en el Sitio Web y Aplicación Móvil debe ser considerado un anexo, representación o garantías con respecto a cualquier usuario o un tercero, ya sea en relación con el Sitio Web, a sus productos, servicios, contrataciones, experiencia, empleo, prácticas de reclutamiento u otras.</p>

                <h2>13. Exclusión de Garantías y de responsabilidad</h2>
                <p>YoPracticando no es una agencia de empleos ni una firma de reclutamiento, y no tiene ninguna representación ni garantiza la efectividad o el tiempo en la obtención de empleo para los usuarios.</p>

                <h2>14. Exclusión de errores y precisión de los materiales publicados en el Sitio Web y Aplicación Móvil</h2>
                <p>YoPracticando no garantiza la veracidad, exactitud, vigencia o confiabilidad de ninguno de los materiales publicados por los usuarios, o por cualquier otra forma de comunicación que sea comprometida por los usuarios.</p>

                <h2>15. EXCLUSIÓN DE GARANTÍAS</h2>
                <p class="highlight">EL SITIO WEB, LA APLICACIÓN MÓVIL Y TODO SU CONTENIDO ES PROVEÍDO "COMO-ES" SIN GARANTÍAS DE NINGUNA CLASE, EXPRESAS O IMPLÍCITAS.</p>

                <h2>16. Ligas a otros sitios</h2>
                <p>YoPracticando y sus agentes asociados contienen ligas o hipervínculos a Sitios de terceros. Estas ligas son proporcionadas para conveniencia de Usted y los contenidos no son avalados por YoPracticando.</p>

                <h2>17. Facturación</h2>
                <p>Es responsabilidad exclusiva del usuario el proporcionar información verídica y correcta para la emisión de las facturas correspondientes. Usted deberá ingresar sus datos fiscales dentro de las 24 horas inmediatas posteriores a la realización de la compra.</p>

                <h2>18. Notificaciones</h2>
                <p>El uso de la plataforma YoPracticando implica la aceptación a la recepción de notificaciones para los usuarios mediante diversos medios, tales como notificaciones de escritorio, vía WhatsApp o SMS, a través de correo electrónico, o cualquier otro medio con el cual sea posible contactar al usuario.</p>

                <h2>19. Enmiendas a este acuerdo y Cambios al Sitio Web</h2>
                <p>YoPracticando se reserva el derecho de cambiar estas reglas en cualquier momento y sin necesidad de notificación previa por lo que debe visitar esta página periódicamente para consultar la versión más reciente de los términos y condiciones.</p>

                <h2>20. Indemnización de YoPracticando</h2>
                <p>Usted acepta defender, indemnizar y declarar exenta de responsabilidad a la Empresa y sus agentes asociados, sus funcionarios, directores, empleados y agentes, frente y contra cualquier reclamación, acción judicial o demanda.</p>

                <h2>21. Terminación</h2>
                <p>La vigencia de los servicios contratados constará en la factura que ampara los mismos, y comienza ininterrumpidamente a partir de su activación, siendo de cumplimiento forzoso salvo los casos que se mencionan a continuación.</p>

                <h2>22. Información del usuario</h2>
                <p>El Aviso de Privacidad de YoPracticando incorpora este acuerdo.</p>

                <h2>23. Contacto y preguntas</h2>
                <p>Preguntas acerca del uso de este Sitio Web y Aplicación Móvil deberán ser dirigidas al correo electrónico <span class="highlight">contacto@yopracticando.com</span></p>
            </div>
        </div>
    </section>

    <button class="nav-button" onclick="scrollToTop()">
        <i class="fas fa-arrow-up"></i> Ir al inicio
    </button>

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

        // Función para scroll suave al inicio
        function scrollToTop() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }
    </script>
    
    <?php include './footer.php'; ?>
</body>
</html>