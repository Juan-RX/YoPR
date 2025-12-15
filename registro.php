<?php
// Arranque seguro
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Tu navbar
include './navbar.php';
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrarse - YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="./assets/css/common/registro.css"/>
</head>

<body>
    <div class="contenedor">
        <div class="panel-registro">
            <div class="formulario-contenedor">
                <!-- Paso 1: Selección de tipo de usuario -->
                <div class="user-selection-step" id="user-selection-step">
                    <h1>Crear Cuenta</h1>
                    <p class="subtitulo">Selecciona tu tipo de cuenta</p>

                    <div class="user-type-cards">
                        <div class="user-type-card" onclick="selectUserType('alumno')">
                            <i class="fas fa-user-graduate"></i>
                            <h3>Alumno</h3>
                        </div>
                        <div class="user-type-card" onclick="selectUserType('empresa')">
                            <i class="fas fa-building"></i>
                            <h3>Empresa</h3>
                        </div>
                    </div>

                    <!-- Footer link para selección de usuario -->
                    <div class="footer-link">
                        ¿Ya tienes una cuenta? <a href="./iniciar_sesion.php">Inicia sesión aquí</a>
                    </div>
                </div>

                <!-- Paso 2: Formulario de registro -->
                <div class="register-form-step" id="register-form-step">
                    <a class="back-btn" onclick="showUserSelection()">
                        <i class="fas fa-arrow-left"></i>
                        Atrás
                    </a>

                    <div class="user-type-indicator" id="user-type-indicator">
                        <i id="user-type-icon" class="fas fa-user-graduate"></i>
                        <span id="user-type-text">Alumno</span>
                    </div>

                    <div style="margin-top: 3rem;">
                        <h1>Crear Cuenta</h1>
                        <p class="subtitulo">Únete a la comunidad de YoPracticando</p>
                    </div>

                    <form id="register-form" method="POST" action="./procesar_registro.php" onsubmit="return validateRegisterForm()">
                        <input type="hidden" name="tipo_usuario" id="tipo_usuario" value="">

                        <!-- Campos de Nombre y Apellido (solo para alumnos) - AHORA PRIMERO -->
                        <div id="nombre-apellido-group" class="nombre-apellido-row">
                            <div class="grupo-formulario">
                                <label for="nombre">Nombre <span style="color: #ef4444;">*</span></label>
                                <input type="text" name="nombre" id="nombre" required
                                       placeholder="Ingresa tu nombre" 
                                       value="<?php echo isset($_POST['nombre']) ? htmlspecialchars($_POST['nombre']) : ''; ?>">
                                <div class="error-message" id="nombre-error"></div>
                            </div>

                            <div class="grupo-formulario">
                                <label for="apellido">Apellido <span style="color: #ef4444;">*</span></label>
                                <input type="text" name="apellido" id="apellido" required
                                       placeholder="Ingresa tu apellido" 
                                       value="<?php echo isset($_POST['apellido']) ? htmlspecialchars($_POST['apellido']) : ''; ?>">
                                <div class="error-message" id="apellido-error"></div>
                            </div>
                        </div>

                        <!-- Campo de Nombre de empresa (solo para empresas) -->
                        <div class="grupo-formulario" id="empresa-name-group" style="display: none;">
                            <label for="nombre_empresa">Nombre de empresa <span style="color: #ef4444;">*</span></label>
                            <input type="text" name="nombre_empresa" id="nombre_empresa"
                                   placeholder="Ingresa el nombre de la empresa" 
                                   value="<?php echo isset($_POST['nombre_empresa']) ? htmlspecialchars($_POST['nombre_empresa']) : ''; ?>">
                            <div class="error-message" id="empresa-error"></div>
                        </div>

                        <div class="grupo-formulario">
                            <label for="reg-email">Correo electrónico <span style="color: #ef4444;">*</span></label>
                            <input type="email" name="reg-email" id="reg-email" required 
                                   placeholder="ejemplo@correo.com" 
                                   value="<?php echo isset($_POST['reg-email']) ? htmlspecialchars($_POST['reg-email']) : ''; ?>">
                            <div class="error-message" id="email-error"></div>
                        </div>

                        <div class="grupo-formulario">
                            <label for="reg-password">Contraseña <span style="color: #ef4444;">*</span></label>
                            <div class="password-input-wrapper">
                                <input type="password" name="reg-password" id="reg-password" required 
                                       placeholder="Crea una contraseña">
                                <button type="button" class="toggle-password" onclick="togglePassword('reg-password')">
                                    <i class="fas fa-eye" id="reg-password-icon"></i>
                                </button>
                            </div>
                            <div class="error-message" id="password-error"></div>
                        </div>

                        <div class="grupo-formulario">
                            <label for="phone">Número de celular <span style="color: #ef4444;">*</span></label>
                            <div class="phone-input">
                                <select name="country_code" id="country_code" required>
                                    <option value="+52" <?php echo (isset($_POST['country_code']) && $_POST['country_code'] === '+52') ? 'selected' : ''; ?>>+52</option>
                                    <option value="+1" <?php echo (isset($_POST['country_code']) && $_POST['country_code'] === '+1') ? 'selected' : ''; ?>>+1</option>
                                </select>
                                <input type="tel" name="phone" id="phone" required 
                                       placeholder="Ingresa tu número de celular" 
                                       value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
                            </div>
                            <div class="error-message" id="phone-error"></div>
                        </div>

                        <!-- Términos y Condiciones -->
                        <div class="terms-container">
                            <div class="checkbox-wrapper">
                                <input type="checkbox" name="accept_terms" id="accept_terms" required>
                                <label for="accept_terms">
                                    Acepto los <a href="./terminos_y_condiciones.php" target="_blank">Términos y Condiciones</a> 
                                    y la <a href="./aviso_de_privacidad.php" target="_blank">Política de Privacidad</a>
                                </label>
                            </div>
                            <div class="error-message" id="terms-error"></div>
                        </div>

                        <?php if (isset($_GET['error'])): ?>
                            <div class="error-message general-error-message" style="display: block; text-align: center;">
                                <?php
                                switch ($_GET['error']) {
                                    case 'campos_vacios':
                                        echo 'Por favor, completa todos los campos obligatorios.';
                                        break;
                                    case 'email_existente':
                                        echo 'El correo electrónico ya está registrado. <a href="./iniciar_sesion.php" style="color: inherit; text-decoration: underline;">Inicia sesión aquí</a>';
                                        break;
                                    case 'email_invalido':
                                        echo 'El formato del correo electrónico no es válido.';
                                        break;
                                    case 'registro_fallido':
                                        echo 'Error al crear la cuenta. Intenta de nuevo.';
                                        break;
                                    case 'google_registro_fallido':
                                        echo 'Error al registrarse con Google. Intenta de nuevo.';
                                        break;
                                    case 'terminos_no_aceptados':
                                        echo 'Debes aceptar los Términos y Condiciones para continuar.';
                                        break;
                                    default:
                                        echo 'Error desconocido. Intenta de nuevo.';
                                }
                                ?>
                            </div>
                        <?php endif; ?>

                        <button type="submit" class="boton-registrar" id="submit-btn">Registrarme</button>

                        <div class="divisor"><span>o</span></div>

                        <div id="google-register"></div>

                        <button id="apple-register" class="boton-social" title="Apple Sign-In no está disponible actualmente">
                            <img src="https://cdn-icons-png.flaticon.com/512/0/747.png" alt="Apple" style="filter: brightness(0) invert(1);">
                            Registrarse con Apple
                        </button>

                        <div class="warning-message" id="warning-message"></div>
                    </form>

                    <div class="footer-link">
                        ¿Ya tienes una cuenta? <a href="./iniciar_sesion.php">Inicia sesión aquí</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel-testimonios">
            <div class="contenedor-testimonios">
                <div class="testimonio activo">
                    <img src="<?= bust('/imagenes/estudiante0.jpg') ?>" alt="Testimonios" class="imagen-testimonios"
                         onerror="this.src='https://images.pexels.com/photos/3184292/pexels-photo-3184292.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1'">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"Me encanta que en YoPracticando puedo encontrar oportunidades laborales fácilmente"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Emiliano Olimon</div>
                                <div class="rol-autor">Estudiante de Ingeniería</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="testimonio">
                    <img src="<?= bust('/imagenes/estudiante1.jpg') ?>" alt="Testimonios" class="imagen-testimonios"
                         onerror="this.src='https://images.pexels.com/photos/3762800/pexels-photo-3762800.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1'">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"La mejor plataforma para conectar estudiantes con las empresas. La recomiendo mucho"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Mayra Alatorre</div>
                                <div class="rol-autor">Estudiante de Administración</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="testimonio">
                    <img src="<?= bust('/imagenes/estudiante2.jpg') ?>" alt="Testimonios" class="imagen-testimonios"
                         onerror="this.src='https://images.pexels.com/photos/3771115/pexels-photo-3771115.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1'">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"Encontré mi práctica profesional en menos de una semana. ¡Increíble!"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Ana Martínez</div>
                                <div class="rol-autor">Estudiante de Marketing</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="testimonio">
                    <img src="<?= bust('/imagenes/estudiante3.jpg') ?>" alt="Testimonios" class="imagen-testimonios"
                         onerror="this.src='https://images.pexels.com/photos/1438081/pexels-photo-1438081.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1'">
                    <div class="contenido-testimonios">
                        <p class="texto-testimonios">"Una herramienta esencial para cualquier estudiante que busque experiencia real"</p>
                        <div class="autor-testimonios">
                            <div class="info-autor">
                                <div class="nombre-autor">Noelia Ojeda</div>
                                <div class="rol-autor">Estudiante de Sistemas</div>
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

    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <script>
        let selectedUserType = '';

        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(inputId + '-icon');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        function selectUserType(type) {
            selectedUserType = type;
            showRegisterForm();
        }

        function showRegisterForm() {
            if (!selectedUserType) return;
            
            document.getElementById('user-selection-step').style.display = 'none';
            document.getElementById('register-form-step').style.display = 'block';
            document.getElementById('tipo_usuario').value = selectedUserType;
            
            const icon = document.getElementById('user-type-icon');
            const text = document.getElementById('user-type-text');
            const nombreApellidoGroup = document.getElementById('nombre-apellido-group');
            const empresaNameGroup = document.getElementById('empresa-name-group');
            const nombreInput = document.getElementById('nombre');
            const apellidoInput = document.getElementById('apellido');
            const empresaInput = document.getElementById('nombre_empresa');
            
            if (selectedUserType === 'empresa') {
                icon.className = 'fas fa-building';
                text.textContent = 'Empresa';
                nombreApellidoGroup.style.display = 'none';
                empresaNameGroup.style.display = 'block';
                nombreInput.removeAttribute('required');
                apellidoInput.removeAttribute('required');
                nombreInput.value = '';
                apellidoInput.value = '';
                empresaInput.setAttribute('required', '');
            } else {
                icon.className = 'fas fa-user-graduate';
                text.textContent = 'Alumno';
                nombreApellidoGroup.style.display = 'flex';
                empresaNameGroup.style.display = 'none';
                nombreInput.setAttribute('required', '');
                apellidoInput.setAttribute('required', '');
                empresaInput.removeAttribute('required');
                empresaInput.value = '';
            }
        }

        function showUserSelection() {
            document.getElementById('user-selection-step').style.display = 'block';
            document.getElementById('register-form-step').style.display = 'none';
            hideAllErrors();
        }

        function hideAllErrors() {
            document.querySelectorAll('.error-message, .warning-message').forEach(el => {
                if (!el.classList.contains('general-error-message')) {
                    el.style.display = 'none';
                }
            });
        }

        function showFieldError(elementId, message) {
            hideAllErrors();
            const errorEl = document.getElementById(elementId);
            if (errorEl) {
                errorEl.textContent = message;
                errorEl.style.display = 'block';
            }
        }

        function validateRegisterForm() {
            const email = document.getElementById('reg-email').value;
            const password = document.getElementById('reg-password').value;
            const phone = document.getElementById('phone').value;
            const tipoUsuario = selectedUserType;
            const nombreInput = document.getElementById('nombre');
            const apellidoInput = document.getElementById('apellido');
            const empresaInput = document.getElementById('nombre_empresa');
            const acceptTerms = document.getElementById('accept_terms');
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            const phoneRegex = /^\d{10}$/;

            hideAllErrors();

            if (tipoUsuario === 'alumno') {
                if (!nombreInput.value.trim()) {
                    showFieldError('nombre-error', 'Por favor, ingresa tu nombre.');
                    return false;
                }
                if (!apellidoInput.value.trim()) {
                    showFieldError('apellido-error', 'Por favor, ingresa tu apellido.');
                    return false;
                }
            }

            if (tipoUsuario === 'empresa' && !empresaInput.value.trim()) {
                showFieldError('empresa-error', 'Por favor, ingresa el nombre de la empresa.');
                return false;
            }

            if (!emailRegex.test(email)) {
                showFieldError('email-error', 'Por favor, ingresa un correo electrónico válido.');
                return false;
            }

            if (!password.trim() || password.length < 6) {
                showFieldError('password-error', 'La contraseña debe tener al menos 6 caracteres.');
                return false;
            }

            if (!phoneRegex.test(phone)) {
                showFieldError('phone-error', 'Ingresa un número válido de 10 dígitos.');
                return false;
            }

            if (!acceptTerms.checked) {
                showFieldError('terms-error', 'Debes aceptar los Términos y Condiciones para continuar.');
                return false;
            }

            document.getElementById('submit-btn').disabled = true;
            document.getElementById('submit-btn').textContent = 'Registrando...';

            return true;
        }

        // Auto-formatear teléfono
        document.getElementById('phone').addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').substring(0, 10);
        });

        document.addEventListener('DOMContentLoaded', function() {
            const emailInput = document.getElementById('reg-email');

            if (emailInput) {
                emailInput.addEventListener('input', hideAllErrors);
            }

            <?php if (isset($_GET['error'])) { ?>
                const nombreEmpresa = '<?php echo isset($_POST['nombre_empresa']) ? addslashes($_POST['nombre_empresa']) : ''; ?>';
                const tipoUsuarioPost = '<?php echo isset($_POST['tipo_usuario']) ? addslashes($_POST['tipo_usuario']) : ''; ?>';
                
                if (nombreEmpresa || tipoUsuarioPost === 'empresa') {
                    selectedUserType = 'empresa';
                } else {
                    selectedUserType = 'alumno';
                }
                
                showRegisterForm();
            <?php } ?>
        });

        function handleGoogleSignIn(response) {
            if (!response || !response.credential) {
                showFieldError('warning-message', 'Error al registrarse con Google. Intenta de nuevo.');
                return;
            }

            // Verificar términos y condiciones para registro con Google
            const acceptTerms = document.getElementById('accept_terms');
            if (!acceptTerms.checked) {
                showFieldError('terms-error', 'Debes aceptar los Términos y Condiciones para continuar.');
                return;
            }

            const tipoUsuario = selectedUserType || 'alumno';
            const nombreEmpresa = tipoUsuario === 'empresa' ? document.getElementById('nombre_empresa').value : '';
            const submitBtn = document.getElementById('submit-btn');

            submitBtn.disabled = true;
            submitBtn.textContent = 'Registrando con Google...';

            fetch('./procesar_google_register.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ 
                    idToken: response.credential, 
                    tipo_usuario: tipoUsuario,
                    nombre_empresa: nombreEmpresa
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.href = data.redirect_url || './verificar_codigo.php';
                } else {
                    showFieldError('warning-message', data.message || 'Error al registrarse con Google.');
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Registrarme';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showFieldError('warning-message', 'Error de conexión. Intenta de nuevo.');
                submitBtn.disabled = false;
                submitBtn.textContent = 'Registrarme';
            });
        }

        window.onload = function() {
            if (typeof google !== 'undefined' && google.accounts && google.accounts.id) {
                try {
                    google.accounts.id.initialize({
                        client_id: '106665340772-h87srgaer9ghv0fo60i4i21sej1pi3f3.apps.googleusercontent.com',
                        callback: handleGoogleSignIn,
                        auto_select: false,
                        context: 'signup'
                    });

                    google.accounts.id.renderButton(
                        document.getElementById('google-register'),
                        { 
                            theme: 'outline', 
                            size: 'large', 
                            width: '100%',
                            shape: 'rectangular', 
                            text: 'signup_with',
                            logo_alignment: 'left'
                        }
                    );
                } catch (error) {
                    console.error('Error al inicializar Google Sign-In:', error);
                }
            }
        };

        // Slider de testimonios
        document.addEventListener('DOMContentLoaded', function () {
            const testimonios = document.querySelectorAll('.testimonio');
            const btnPrev = document.querySelector('.boton-nav:first-child');
            const btnNext = document.querySelector('.boton-nav:last-child');
            let currentIndex = 0;
            let intervalId;

            function mostrarTestimonio(index) {
                testimonios.forEach((testimonio, i) => {
                    if (i === index) {
                        testimonio.classList.add('activo');
                        testimonio.style.opacity = '1';
                        testimonio.style.transform = 'translateX(0)';
                    } else if (testimonio.classList.contains('activo')) {
                        testimonio.classList.add('salida');
                        setTimeout(() => {
                            testimonio.classList.remove('activo', 'salida');
                            testimonio.style.opacity = '0';
                        }, 500);
                    }
                });
            }

            function siguiente() {
                currentIndex = (currentIndex + 1) % testimonios.length;
                mostrarTestimonio(currentIndex);
            }

            function anterior() {
                currentIndex = (currentIndex - 1 + testimonios.length) % testimonios.length;
                mostrarTestimonio(currentIndex);
            }

            function iniciarSliderAutomatico() {
                intervalId = setInterval(siguiente, 5000);
            }

            function detenerSliderAutomatico() {
                clearInterval(intervalId);
            }

            if (btnNext && btnPrev) {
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
            }

            document.addEventListener('visibilitychange', function () {
                if (document.hidden) {
                    detenerSliderAutomatico();
                } else {
                    iniciarSliderAutomatico();
                }
            });

            iniciarSliderAutomatico();
        });
    </script>
</body>

</html>