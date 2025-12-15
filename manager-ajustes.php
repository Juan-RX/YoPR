<?php 
session_start();

// Verificar si el manager ha iniciado sesión
if (!isset($_SESSION['manager_id'])) {
    header("Location: manager-login.php");
    exit;
}

require_once 'functions.php';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajustes - Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background-color: #f5f7fa;
        }

        .contenedor-principal {
            position: absolute;
            left: 70px;
            right: 0;
            transition: left 0.3s ease-in-out;
            min-height: 100vh;
            padding: 2rem;
        }

        .contenido {
            max-width: 1000px;
            margin: 0 auto;
        }

        .header-seccion {
            background-color: #ffffff;
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .titulo {
            color: #2563eb;
            font-weight: 600;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .titulo i {
            font-size: 1.5rem;
        }

        .section-card {
            background-color: #ffffff;
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .section-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
        }

        .section-title {
            color: #1a1a1a;
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .section-title i {
            color: #2563eb;
        }

        .formulario-grupos {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.5rem;
        }

        @media (min-width: 769px) {
            .formulario-grupos {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        .grupo-formulario {
            margin-bottom: 0;
            position: relative;
        }

        label {
            display: block;
            font-size: 0.9rem;
            font-weight: 500;
            color: #374151;
            margin-bottom: 0.5rem;
        }

        .input-password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        input[type="password"],
        input[type="text"] {
            width: 100%;
            padding: 0.75rem 3rem 0.75rem 1rem;
            border: 1.5px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            background-color: #f9fafb;
            color: #000000;
            transition: all 0.3s ease;
        }

        input[type="password"]:focus,
        input[type="text"]:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
            background-color: #fff;
        }

        .toggle-password {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6b7280;
            transition: color 0.3s ease;
            z-index: 10;
        }

        .toggle-password:hover {
            color: #2563eb;
        }
        
        .botones {
            margin-top: 1.5rem;
            display: flex;
            justify-content: flex-end;
        }
        
        .boton-guardar {
            width: 100%;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: white;
            padding: 0.875rem 1.5rem;
            border: none;
            border-radius: 10px;
            font-weight: 500;
            font-size: 1rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.3);
        }

        .boton-guardar:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4);
        }

        .boton-guardar:active {
            transform: translateY(0);
        }

        @media (min-width: 769px) {
            .boton-guardar {
                width: auto;
                min-width: 180px;
            }
        }

        .mensaje-info {
            background: #eff6ff;
            border-left: 4px solid #2563eb;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: start;
            gap: 0.75rem;
        }

        .mensaje-info i {
            color: #2563eb;
            font-size: 1.25rem;
            margin-top: 0.125rem;
        }

        .mensaje-info-texto {
            flex: 1;
            color: #1e40af;
            font-size: 0.9rem;
            line-height: 1.5;
        }

        @media (max-width: 768px) {
            .contenedor-principal {
                left: 0;
                padding: 1rem;
            }

            .section-card {
                padding: 1.5rem;
            }

            .titulo {
                font-size: 1.5rem;
            }

            .section-title {
                font-size: 1.25rem;
            }
        }
    </style>
</head>

<body>
    <?php include './manager-sidebar.php'; ?>
    
    <div class="contenedor-principal">
        <div class="contenido">
            <div class="header-seccion">
                <h1 class="titulo">
                    <i class="fas fa-cog"></i>
                    Configuración
                </h1>
            </div>

            <div class="section-card">
                <h2 class="section-title">
                    <i class="fas fa-key"></i>
                    Cambiar Contraseña
                </h2>

                <div class="mensaje-info">
                    <i class="fas fa-info-circle"></i>
                    <div class="mensaje-info-texto">
                        La contraseña debe tener al menos 6 caracteres. Por seguridad, se recomienda usar una combinación de letras mayúsculas, minúsculas, números y símbolos.
                    </div>
                </div>

                <form method="POST" action="./manager-procesar-cambio-contrasena.php" id="formCambioPassword">
                    <div class="formulario-grupos">
                        <div class="grupo-formulario">
                            <label>Contraseña Actual</label>
                            <div class="input-password-wrapper">
                                <input type="password" id="password_actual" name="password_actual" required placeholder="Introduce tu contraseña actual">
                                <i class="fas fa-eye toggle-password" onclick="togglePassword('password_actual')"></i>
                            </div>
                        </div>
                        <div class="grupo-formulario">
                            <label>Nueva Contraseña</label>
                            <div class="input-password-wrapper">
                                <input type="password" id="nueva_password" name="nueva_password" required placeholder="Mínimo 6 caracteres">
                                <i class="fas fa-eye toggle-password" onclick="togglePassword('nueva_password')"></i>
                            </div>
                        </div>
                        <div class="grupo-formulario">
                            <label>Confirmar Nueva Contraseña</label>
                            <div class="input-password-wrapper">
                                <input type="password" id="confirmar_password" name="confirmar_password" required placeholder="Confirma tu nueva contraseña">
                                <i class="fas fa-eye toggle-password" onclick="togglePassword('confirmar_password')"></i>
                            </div>
                        </div>
                    </div>
                    <div class="botones">
                        <button type="submit" class="boton-guardar">
                            <i class="fas fa-save"></i>
                            Guardar Cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Función para alternar visibilidad de contraseña
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.nextElementSibling;
            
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

        // Validación del formulario
        document.getElementById('formCambioPassword').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const passwordActual = document.getElementById('password_actual').value;
            const nuevaPassword = document.getElementById('nueva_password').value;
            const confirmarPassword = document.getElementById('confirmar_password').value;

            // Validar que todos los campos estén llenos
            if (!passwordActual || !nuevaPassword || !confirmarPassword) {
                Swal.fire({
                    icon: 'error',
                    title: 'Campos incompletos',
                    text: 'Por favor, completa todos los campos.',
                    confirmButtonColor: '#2563eb'
                });
                return;
            }

            // Validar longitud mínima
            if (nuevaPassword.length < 6) {
                Swal.fire({
                    icon: 'error',
                    title: 'Contraseña muy corta',
                    text: 'La nueva contraseña debe tener al menos 6 caracteres.',
                    confirmButtonColor: '#2563eb'
                });
                return;
            }

            // Validar que las contraseñas coincidan
            if (nuevaPassword !== confirmarPassword) {
                Swal.fire({
                    icon: 'error',
                    title: 'Contraseñas no coinciden',
                    text: 'La nueva contraseña y la confirmación deben ser iguales.',
                    confirmButtonColor: '#2563eb'
                });
                return;
            }

            // Si todas las validaciones pasan, enviar el formulario
            this.submit();
        });

        // Mostrar mensajes de sesión
        <?php if (isset($_SESSION['success_message'])): ?>
            Swal.fire({
                icon: 'success',
                title: '¡Éxito!',
                text: '<?php echo addslashes($_SESSION['success_message']); ?>',
                confirmButtonColor: '#2563eb',
                timer: 3000,
                showConfirmButton: true
            });
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: '<?php echo addslashes($_SESSION['error_message']); ?>',
                confirmButtonColor: '#2563eb'
            });
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>
    </script>
</body>
</html>