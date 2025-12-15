<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: "-apple-system", BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        body {
            min-height: 100vh;
            background: rgb(245, 245, 245);
            position: relative;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
        }

        .contenedor {
            display: flex;
            background: white;
            height: calc(100vh - 64px);
            width: 100%;
            overflow: hidden;
            align-items: stretch;
        }

        .panel-login {
            width: 45%;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            overflow-y: auto;
            height: 100%;
        }

        .formulario-contenedor {
            max-width: 28rem;
            width: 100%;
            margin: 0 auto;
            padding: 1.25rem;
            background: white;
            border-radius: 16px;
            box-shadow: 0 5px 7px 4px rgba(0, 0, 0, 0.1);
            position: relative;
        }

        h1 {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #1f2937;
            text-align: center;
        }

        .subtitulo {
            color: #6b7280;
            margin-bottom: 1.5rem;
            font-size: 0.875rem;
            text-align: center;
        }

        .rol-selector {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            background: #f3f4f6;
            padding: 0.25rem;
            border-radius: 0.5rem;
        }

        .rol-option {
            flex: 1;
            padding: 0.5rem 0.75rem;
            border: none;
            background: transparent;
            color: #6b7280;
            font-size: 0.8125rem;
            font-weight: 500;
            cursor: pointer;
            border-radius: 0.375rem;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
        }

        .rol-option:hover {
            color: #374151;
        }

        .rol-option.active {
            background: white;
            color: #2563eb;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .rol-option i {
            font-size: 0.875rem;
        }

        .grupo-formulario {
            margin-bottom: 1rem;
        }

        label {
            display: block;
            font-size: 0.8125rem;
            font-weight: 500;
            color: #374151;
            margin-bottom: 0.2rem;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 0.4rem 0.6rem;
            border: 1px solid #d1d5db;
            border-radius: 0.375rem;
            font-size: 0.8125rem;
            transition: border-color 0.2s;
        }

        input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
        }

        .boton-ingresar {
            width: 100%;
            background: #2563eb;
            color: white;
            padding: 0.4rem 1rem;
            border: none;
            border-radius: 0.375rem;
            font-size: 0.8125rem;
            cursor: pointer;
            transition: background-color 0.2s;
            margin-top: 0.5rem;
            font-weight: 500;
        }

        .boton-ingresar:hover {
            background: #1d4ed8;
        }

        .boton-ingresar:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .panel-testimonios {
            width: 50%;
            padding: 1.5rem;
            position: relative;
            background: white;
            overflow: hidden;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .contenedor-testimonios {
            position: relative;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.18);
            display: flex;
            flex-direction: column;
            height: 100%;
            background: rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(16px) saturate(180%);
            -webkit-backdrop-filter: blur(16px) saturate(180%);
            border: 1.5px solid rgba(255, 255, 255, 0.35);
        }

        .imagen-testimonios {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            z-index: 1;
            min-height: 100%;
            min-width: 100%;
        }

        .contenido-testimonios {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            padding: 1rem;
            background: linear-gradient(to top, rgba(0,0,0,0.35), transparent 80%);
            color: white;
            z-index: 2;
        }

        .texto-testimonios {
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
        }

        .autor-testimonios {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .testimonio {
            position: absolute;
            width: 100%;
            height: 100%;
            opacity: 0;
            transition: opacity 0.5s ease-in-out, transform 0.5s ease-in-out;
            display: none;
            transform: translateX(100%);
        }

        .testimonio.activo {
            opacity: 1;
            display: block;
            transform: translateX(0);
        }

        .testimonio.salida {
            opacity: 0;
            transform: translateX(-100%);
        }

        .info-autor {
            flex-grow: 1;
        }

        .nombre-autor {
            font-weight: 500;
        }

        .rol-autor {
            font-size: 0.875rem;
            opacity: 0.8;
        }

        .botones-navegacion {
            position: absolute;
            bottom: 1.5rem;
            right: 1.5rem;
            display: flex;
            gap: 0.5rem;
            z-index: 10;
        }

        .boton-nav {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: white;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }

        .boton-nav:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: scale(1.05);
        }

        .boton-nav::before {
            content: '';
            width: 10px;
            height: 10px;
            border: 2px solid white;
            border-left: 0;
            border-bottom: 0;
            transform: rotate(45deg);
        }

        .boton-nav:first-child::before {
            transform: rotate(-135deg);
        }

        .error-message {
            text-align: center;
            margin-top: 0.35rem;
            margin-bottom: 0.35rem;
            font-size: 0.8125rem;
            padding: 0.5rem;
            border-radius: 0.375rem;
            color: #ef4444;
            background: #fef2f2;
            display: none;
        }

        .error-message.show {
            display: block;
        }

        .footer-link {
            text-align: center;
            margin-top: 1rem;
            font-size: 0.8125rem;
            color: #6b7280;
        }

        .footer-link a {
            color: #2563eb;
            text-decoration: none;
        }

        .footer-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 767px) {
            .contenedor {
                flex-direction: column;
                height: auto;
                min-height: calc(100vh - 56px);
            }

            .panel-login,
            .panel-testimonios {
                width: 100%;
                padding: 1rem;
            }

            .formulario-contenedor {
                max-width: 100%;
                padding: 1rem;
            }

            .imagen-testimonios {
                height: 200px !important;
            }

            .rol-option {
                font-size: 0.75rem;
                padding: 0.4rem 0.5rem;
            }
        }

        @media (max-width: 320px) {
            .formulario-contenedor {
                padding: 1rem;
            }

            .grupo-formulario label {
                font-size: 0.75rem;
            }

            input[type="text"],
            input[type="password"] {
                font-size: 0.75rem;
            }
        }

        @media (min-width: 768px) and (max-width: 1024px) {
            .contenedor {
                flex-direction: column;
                min-height: auto;
            }

            .panel-login,
            .panel-testimonios {
                width: 100%;
                padding: 2rem;
            }

            .formulario-contenedor {
                max-width: 24rem;
                padding: 1.5rem;
            }

            .imagen-testimonios {
                height: 250px;
            }
        }

        @media (min-width: 1025px) {
            .panel-testimonios {
                position: relative;
            }
        }
    </style>
</head>

<body>
    <div class="contenedor">
        <div class="panel-login">
            <div class="formulario-contenedor">
                <h1>Iniciar Sesión</h1>
                <p class="subtitulo">Accede a tu panel según tu rol</p>

                <div class="rol-selector">
                    <button class="rol-option active" data-rol="admin">
                        <i class="fas fa-shield-halved"></i>
                        Admin
                    </button>
                    <button class="rol-option" data-rol="blogger">
                        <i class="fas fa-pen-nib"></i>
                        Blogger
                    </button>
                    <button class="rol-option" data-rol="manager">
                        <i class="fas fa-user-tie"></i>
                        Manager
                    </button>
                </div>

                <form id="login-form" method="POST" action="./procesar-login-unificado.php">
                    <input type="hidden" name="tipo_usuario" id="tipo_usuario" value="admin">
                    
                    <div class="grupo-formulario">
                        <label>Usuario <span style="color: #ef4444;">*</span></label>
                        <input type="text" name="usuario" id="usuario" required placeholder="Ingresa tu usuario">
                    </div>

                    <div class="grupo-formulario">
                        <label>Contraseña <span style="color: #ef4444;">*</span></label>
                        <div style="position: relative;">
                            <input type="password" name="contraseña" id="contraseña" required placeholder="••••" style="padding-right: 2.5rem;">
                            <button type="button" id="toggle-password" style="position: absolute; right: 0.5rem; top: 50%; transform: translateY(-50%); background: none; border: none; color: #6b7280; cursor: pointer; padding: 0.25rem; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-eye" id="eye-icon"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="boton-ingresar" id="submit-btn">Acceder al Panel</button>

                    <div class="error-message" id="error-message"></div>
                </form>

                <div class="footer-link">
                    ¿No tienes cuenta? <a href="./registro.php">Regístrate aquí</a>
                </div>
            </div>
        </div>

        <div class="panel-testimonios">
            <div class="contenedor-testimonios">
                <!-- Testimonios Admin -->
                <div class="testimonio activo" data-rol="admin">
                    <img src="https://images.pexels.com/photos/3184465/pexels-photo-3184465.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1" alt="Panel Administrativo" class="imagen-testimonios">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"El panel de administración es intuitivo y potente. Gestiono todo desde un solo lugar"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Carlos Méndez</div>
                                <div class="rol-autor">Administrador Senior</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="testimonio" data-rol="admin">
                    <img src="https://images.pexels.com/photos/3183197/pexels-photo-3183197.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1" alt="Control Total" class="imagen-testimonios">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"Control total sobre usuarios y configuraciones. Las herramientas de análisis son excepcionales"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Ana Rodríguez</div>
                                <div class="rol-autor">Administradora de Sistema</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Testimonios Blogger -->
                <div class="testimonio" data-rol="blogger">
                    <img src="https://images.pexels.com/photos/4050316/pexels-photo-4050316.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1" alt="Escribiendo Blog" class="imagen-testimonios">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"La plataforma perfecta para compartir mis ideas. El editor es intuitivo y la audiencia siempre está enganchada"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">María González</div>
                                <div class="rol-autor">Blogger de Tecnología</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="testimonio" data-rol="blogger">
                    <img src="https://images.pexels.com/photos/4050319/pexels-photo-4050319.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1" alt="Creando Contenido" class="imagen-testimonios">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"Crear contenido nunca fue tan fácil. Las herramientas de análisis me ayudan a entender mejor a mi audiencia"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Carlos Mendoza</div>
                                <div class="rol-autor">Content Creator</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Testimonios Manager -->
                <div class="testimonio" data-rol="manager">
                    <img src="https://images.pexels.com/photos/3184287/pexels-photo-3184287.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1" alt="Gestión de Empresas" class="imagen-testimonios">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"Como Manager puedo crear empresas y vacantes de forma eficiente, sin complicaciones"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Roberto García</div>
                                <div class="rol-autor">Manager Senior</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="testimonio" data-rol="manager">
                    <img src="https://images.pexels.com/photos/3183153/pexels-photo-3183153.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1" alt="Control Total" class="imagen-testimonios">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"El sistema de gestión es intuitivo y me permite administrar todas las empresas desde un solo lugar"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Patricia Morales</div>
                                <div class="rol-autor">Manager de Operaciones</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="botones-navegacion">
                    <button class="boton-nav"></button>
                    <button class="boton-nav"></button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('login-form');
            const submitBtn = document.getElementById('submit-btn');
            const usuarioInput = document.getElementById('usuario');
            const tipoUsuarioInput = document.getElementById('tipo_usuario');
            const rolOptions = document.querySelectorAll('.rol-option');
            const testimonios = document.querySelectorAll('.testimonio');
            const btnPrev = document.querySelector('.boton-nav:first-child');
            const btnNext = document.querySelector('.boton-nav:last-child');
            const togglePassword = document.getElementById('toggle-password');
            const passwordInput = document.getElementById('contraseña');
            const eyeIcon = document.getElementById('eye-icon');
            
            let currentRol = 'admin';
            let currentIndex = 0;
            let intervalId;

            // Toggle para mostrar/ocultar contraseña
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // Cambiar el ícono
                if (type === 'text') {
                    eyeIcon.classList.remove('fa-eye');
                    eyeIcon.classList.add('fa-eye-slash');
                } else {
                    eyeIcon.classList.remove('fa-eye-slash');
                    eyeIcon.classList.add('fa-eye');
                }
            });

            // Función para filtrar testimonios por rol
            function getTestimoniosPorRol(rol) {
                return Array.from(testimonios).filter(t => t.dataset.rol === rol);
            }

            // Función para mostrar testimonio
            function mostrarTestimonio(index, rol) {
                const testimoniosRol = getTestimoniosPorRol(rol);
                
                testimonios.forEach(t => {
                    t.classList.remove('activo', 'salida');
                    t.style.opacity = '0';
                });

                if (testimoniosRol[index]) {
                    testimoniosRol[index].classList.add('activo');
                    testimoniosRol[index].style.opacity = '1';
                    testimoniosRol[index].style.transform = 'translateX(0)';
                }
            }

            // Función para siguiente testimonio
            function siguiente() {
                const testimoniosRol = getTestimoniosPorRol(currentRol);
                currentIndex = (currentIndex + 1) % testimoniosRol.length;
                mostrarTestimonio(currentIndex, currentRol);
            }

            // Función para anterior testimonio
            function anterior() {
                const testimoniosRol = getTestimoniosPorRol(currentRol);
                currentIndex = (currentIndex - 1 + testimoniosRol.length) % testimoniosRol.length;
                mostrarTestimonio(currentIndex, currentRol);
            }

            // Iniciar slider automático
            function iniciarSliderAutomatico() {
                intervalId = setInterval(siguiente, 5000);
            }

            // Detener slider automático
            function detenerSliderAutomatico() {
                clearInterval(intervalId);
            }

            // Cambiar de rol
            rolOptions.forEach(option => {
                option.addEventListener('click', function() {
                    // Actualizar botones activos
                    rolOptions.forEach(opt => opt.classList.remove('active'));
                    this.classList.add('active');
                    
                    // Actualizar rol actual
                    currentRol = this.dataset.rol;
                    tipoUsuarioInput.value = currentRol;
                    
                    // Resetear índice y mostrar primer testimonio del nuevo rol
                    currentIndex = 0;
                    detenerSliderAutomatico();
                    mostrarTestimonio(currentIndex, currentRol);
                    iniciarSliderAutomatico();
                });
            });

            // Navegación de testimonios
            btnNext.addEventListener('click', () => {
                detenerSliderAutomatico();
                siguiente();
                iniciarSliderAutomatico();
            });

            btnPrev.addEventListener('click', () => {
                detenerSliderAutomatico();
                anterior();
                iniciarSliderAutomatico();
            });

            // Pausar slider cuando la página no está visible
            document.addEventListener('visibilitychange', function () {
                if (document.hidden) {
                    detenerSliderAutomatico();
                } else {
                    iniciarSliderAutomatico();
                }
            });

            // Limpiar mensajes de error al escribir
            usuarioInput.addEventListener('input', function() {
                const errorMsg = document.getElementById('error-message');
                errorMsg.classList.remove('show');
            });

            // Manejar envío del formulario
            form.addEventListener('submit', function(e) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Validando...';
                
                setTimeout(() => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Acceder al Panel';
                }, 3000);
            });

            // Iniciar slider
            iniciarSliderAutomatico();
        });
    </script>
</body>

</html>