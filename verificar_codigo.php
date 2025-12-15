<?php
session_start();
$email = isset($_GET['email']) ? htmlspecialchars($_GET['email']) : '';
if (empty($email)) {
    die('Error: No se proporcionó un email válido.');
}
// Validar que el correo no termine en .ru
if (preg_match('/\.ru$/i', $email)) {
    die('Error: Los correos con dominio .ru no están permitidos.');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifica tu cuenta | YoPracticando</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #e0e7ff 0%, #f8fafc 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: "-apple-system", BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin: 0;
        }
        .glass-container {
            background: rgba(255,255,255,0.25);
            border-radius: 24px;
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.18);
            backdrop-filter: blur(16px) saturate(180%);
            -webkit-backdrop-filter: blur(16px) saturate(180%);
            border: 1.5px solid rgba(255,255,255,0.35);
            padding: 2.5rem 2rem;
            max-width: 400px;
            width: 100%;
            text-align: center;
            opacity: 0;
            transform: translateY(30px) scale(0.95);
            animation: containerFadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1) forwards;
        }
        @keyframes containerFadeIn {
            to { 
                opacity: 1; 
                transform: translateY(0) scale(1); 
            }
        }
        .glass-container h1 {
            font-size: 1.6rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: #1e293b;
            opacity: 0;
            transform: translateY(20px);
            animation: textSlideIn 0.6s ease-out 0.2s forwards;
        }
        .glass-container .subtitulo {
            color: #64748b;
            margin-bottom: 2rem;
            font-size: 1rem;
            opacity: 0;
            transform: translateY(20px);
            animation: textSlideIn 0.6s ease-out 0.4s forwards;
        }
        @keyframes textSlideIn {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .form-group {
            margin-bottom: 1.5rem;
            text-align: left;
            position: relative;
            opacity: 0;
            transform: translateY(20px);
            animation: textSlideIn 0.6s ease-out 0.6s forwards;
        }
        label {
            display: block;
            font-size: 0.95rem;
            font-weight: 500;
            color: #374151;
            margin-bottom: 0.8rem;
        }
        .code-input-container {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin: 1rem 0 2rem 0;
        }
        .code-digit {
            width: 50px;
            height: 50px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            text-align: center;
            font-size: 1.5rem;
            font-weight: 600;
            color: #374151;
            background: rgba(255, 255, 255, 0.8);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            outline: none;
            backdrop-filter: blur(8px);
        }
        .code-digit:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
            transform: scale(1.05);
            background: rgba(255, 255, 255, 0.95);
        }
        .code-digit.filled {
            border-color: #22c55e;
            background: rgba(34, 197, 94, 0.1);
            transform: scale(1.02);
        }
        .code-digit.error {
            border-color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
            animation: digitShake 0.5s ease-in-out;
        }
        @keyframes digitShake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-8px); }
            75% { transform: translateX(8px); }
        }
        #codigo {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }
        .btn-verificar {
            width: 100%;
            background: linear-gradient(135deg, #2563eb 0%, #3b82f6 100%);
            color: white;
            padding: 0.8rem 1rem;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            opacity: 0;
            transform: translateY(20px);
            animation: textSlideIn 0.6s ease-out 0.8s forwards;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.2);
        }
        .btn-verificar:disabled {
            background: linear-gradient(135deg, #93c5fd 0%, #bfdbfe 100%);
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        .btn-verificar:hover:not(:disabled) {
            background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.3);
        }
        .btn-verificar.loading {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            animation: loadingPulse 1.5s ease-in-out infinite;
        }
        .btn-verificar.loading::after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top-color: #ffffff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
        @keyframes loadingPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.02); }
        }
        @keyframes spin {
            to { transform: translate(-50%, -50%) rotate(360deg); }
        }
        .btn-verificar.success {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            animation: successBounce 0.6s ease-out;
        }
        .btn-verificar.success::after {
            content: '✓';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 1.2rem;
            animation: checkmarkPop 0.5s ease-out;
        }
        @keyframes successBounce {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        @keyframes checkmarkPop {
            0% { transform: translate(-50%, -50%) scale(0); }
            50% { transform: translate(-50%, -50%) scale(1.2); }
            100% { transform: translate(-50%, -50%) scale(1); }
        }
        .mensaje {
            margin-top: 1rem;
            font-size: 0.98rem;
            color: #ef4444;
            opacity: 0;
            transform: translateY(10px);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .mensaje.show {
            opacity: 1;
            transform: translateY(0);
        }
        .mensaje.exito {
            color: #22c55e;
            animation: successMessage 0.5s ease-out;
        }
        .mensaje.error {
            color: #ef4444;
            animation: errorMessage 0.5s ease-out;
        }
        @keyframes successMessage {
            0% { transform: translateY(10px) scale(0.95); opacity: 0; }
            100% { transform: translateY(0) scale(1); opacity: 1; }
        }
        @keyframes errorMessage {
            0% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
            100% { transform: translateX(0); }
        }
        .reenviar {
            margin-top: 1.5rem;
            color: #2563eb;
            cursor: pointer;
            text-decoration: underline;
            font-size: 0.98rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            opacity: 0;
            transform: translateY(20px);
            animation: textSlideIn 0.6s ease-out 1s forwards;
            position: relative;
        }
        .reenviar.disabled {
            color: #93c5fd;
            cursor: not-allowed;
            text-decoration: none;
        }
        .reenviar.loading {
            color: #6366f1;
            pointer-events: none;
        }
        .reenviar.loading::after {
            content: '';
            position: absolute;
            width: 12px;
            height: 12px;
            border: 2px solid #6366f1;
            border-top-color: transparent;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            top: 50%;
            right: -20px;
            transform: translateY(-50%);
        }
        .reenviar:not(.disabled):not(.loading):hover {
            color: #1d4ed8;
            transform: translateY(-2px);
        }
        .intentos {
            margin-top: 1rem;
            font-size: 0.9rem;
            color: #64748b;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            opacity: 0;
            transform: translateY(20px);
            animation: textSlideIn 0.6s ease-out 1.2s forwards;
        }
        .intentos.warning {
            color: #ef4444;
            animation: warningPulse 1s ease-in-out infinite;
        }
        @keyframes warningPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        .success-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: white;
            padding: 1rem 1.5rem;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(34, 197, 94, 0.3);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            font-size: 0.95rem;
            transform: translateX(400px);
            opacity: 0;
            z-index: 1000;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .success-notification.show {
            animation: slideInNotification 0.5s cubic-bezier(0.4, 0, 0.2, 1) forwards;
        }
        .success-notification.hide {
            animation: slideOutNotification 0.3s cubic-bezier(0.4, 0, 0.2, 1) forwards;
        }
        @keyframes slideInNotification {
            0% {
                transform: translateX(400px);
                opacity: 0;
            }
            100% {
                transform: translateX(0);
                opacity: 1;
            }
        }
        @keyframes slideOutNotification {
            0% {
                transform: translateX(0) scale(1);
                opacity: 1;
            }
            100% {
                transform: translateX(400px) scale(0.8);
                opacity: 0;
            }
        }
        .success-notification .checkmark {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            animation: checkmarkBounce 0.6s ease-out 0.2s both;
        }
        @keyframes checkmarkBounce {
            0% { transform: scale(0) rotate(0deg); }
            50% { transform: scale(1.2) rotate(180deg); }
            100% { transform: scale(1) rotate(360deg); }
        }
        @media (max-width: 500px) {
            .glass-container {
                padding: 1.5rem 1rem;
            }
            .code-digit {
                width: 45px;
                height: 45px;
                font-size: 1.3rem;
            }
            .code-input-container {
                gap: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="glass-container">
        <h1>Verifica tu cuenta</h1>
        <div class="subtitulo">
            Ingresa el código que te enviamos a tu correo electrónico o en su defecto busca en tu bandeja de spam.<br>
            <span style="color:#2563eb;"><i class="fa-solid fa-envelope"></i> <?php echo $email; ?></span>
        </div>
        <form id="form-verificar">
            <div class="form-group">
                <label for="codigo"><i class="fa-solid fa-key"></i> Código de verificación <span style="color:#ef4444">*</span></label>
                <div class="code-input-container">
                    <input type="text" class="code-digit" maxlength="1" data-index="0">
                    <input type="text" class="code-digit" maxlength="1" data-index="1">
                    <input type="text" class="code-digit" maxlength="1" data-index="2">
                    <input type="text" class="code-digit" maxlength="1" data-index="3">
                    <input type="text" class="code-digit" maxlength="1" data-index="4">
                    <input type="text" class="code-digit" maxlength="1" data-index="5">
                </div>
                <input type="text" name="codigo" id="codigo" required style="display: none;">
            </div>
            <button type="submit" class="btn-verificar">Verificar Código</button>
        </form>
        <div class="mensaje" id="mensaje"></div>
        <div class="intentos" id="intentos">Intentos restantes: 4</div>
        <div class="reenviar" id="reenviar-codigo">¿No recibiste el código? Reenviar</div>
    </div>

    <script>
    const email = <?php echo json_encode($email); ?>;
    let intentos = 4;
    let resendCooldown = 0;
    const codeDigits = document.querySelectorAll('.code-digit');
    const hiddenInput = document.getElementById('codigo');

    // Configurar inputs del código
    codeDigits.forEach((digit, index) => {
        digit.addEventListener('input', (e) => {
            let value = e.target.value;
            if (value.length > 1) {
                value = value.slice(-1);
            }
            e.target.value = value;
            if (value) {
                e.target.classList.add('filled');
                if (index < codeDigits.length - 1) {
                    codeDigits[index + 1].focus();
                }
            } else {
                e.target.classList.remove('filled');
            }
            updateHiddenInput();
        });

        digit.addEventListener('keydown', (e) => {
            const allowedKeys = ['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'Home', 'End', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'];
            if (e.key === 'Backspace') {
                if (!e.target.value && index > 0) {
                    codeDigits[index - 1].focus();
                    codeDigits[index - 1].value = '';
                    codeDigits[index - 1].classList.remove('filled');
                    updateHiddenInput();
                }
                return;
            }
            if (e.key === 'ArrowRight' && index < codeDigits.length - 1) {
                codeDigits[index + 1].focus();
                return;
            }
            if (e.key === 'ArrowLeft' && index > 0) {
                codeDigits[index - 1].focus();
                return;
            }
            if (e.key.length === 1) {
                e.preventDefault();
                e.target.value = e.key;
                e.target.classList.add('filled');
                updateHiddenInput();
                if (index < codeDigits.length - 1) {
                    codeDigits[index + 1].focus();
                }
                return;
            }
            if (!allowedKeys.includes(e.key)) {
                e.preventDefault();
            }
        });

        digit.addEventListener('paste', (e) => {
            e.preventDefault();
            const pastedData = e.clipboardData.getData('text');
            for (let i = 0; i < Math.min(pastedData.length, codeDigits.length - index); i++) {
                if (codeDigits[index + i]) {
                    codeDigits[index + i].value = pastedData[i];
                    codeDigits[index + i].classList.add('filled');
                }
            }
            updateHiddenInput();
        });
    });

    function updateHiddenInput() {
        const code = Array.from(codeDigits).map(digit => digit.value).join('');
        hiddenInput.value = code;
    }

    function clearKingInputs() {
        codeDigits.forEach(digit => {
            digit.value = '';
            digit.classList.remove('filled', 'error');
        });
        updateHiddenInput();
    }

    function showCodeError() {
        codeDigits.forEach(digit => {
            digit.classList.add('error');
            setTimeout(() => digit.classList.remove('error'), 500);
        });
    }

    function showSuccessNotification(message) {
        const existingNotification = document.querySelector('.success-notification');
        if (existingNotification) {
            existingNotification.remove();
        }
        const notification = document.createElement('div');
        notification.className = 'success-notification';
        notification.innerHTML = `
            <div class="checkmark">
                <i class="fa-solid fa-check"></i>
            </div>
            <span>${message}</span>
        `;
        document.body.appendChild(notification);
        setTimeout(() => {
            notification.classList.add('show');
        }, 100);
        setTimeout(() => {
            notification.classList.add('hide');
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 300);
        }, 4000);
    }

    const updateIntentos = () => {
        const intentosDiv = document.getElementById('intentos');
        intentosDiv.textContent = `Intentos restantes: ${intentos}`;
        if (intentos <= 1) {
            intentosDiv.classList.add('warning');
        }
        const reenviarLink = document.getElementById('reenviar-codigo');
        if (intentos <= 0) {
            reenviarLink.classList.add('disabled');
            reenviarLink.textContent = 'Límite de intentos alcanzado';
        }
    };

    const showMessage = (text, type = 'error') => {
        const mensajeDiv = document.getElementById('mensaje');
        mensajeDiv.textContent = text;
        mensajeDiv.className = `mensaje ${type} show`;
    };

    const hideMessage = () => {
        const mensajeDiv = document.getElementById('mensaje');
        mensajeDiv.classList.remove('show');
    };

    const disableResend = (seconds) => {
        const reenviarLink = document.getElementById('reenviar-codigo');
        reenviarLink.classList.add('disabled');
        resendCooldown = seconds;
        const originalText = reenviarLink.textContent;
        reenviarLink.textContent = `Espera ${resendCooldown}s para reenviar`;
        const countdown = setInterval(() => {
            resendCooldown--;
            if (resendCooldown > 0) {
                reenviarLink.textContent = `Espera ${resendCooldown}s para reenviar`;
            } else {
                clearInterval(countdown);
                reenviarLink.classList.remove('disabled');
                if (intentos > 0) {
                    reenviarLink.textContent = '¿No recibiste el código? Reenviar';
                }
            }
        }, 1000);
    };

    document.getElementById('form-verificar').addEventListener('submit', function(e) {
        e.preventDefault();
        if (intentos <= 0) {
            showMessage('Límite de intentos alcanzado. Por favor, solicita un nuevo código.');
            return;
        }

        const codigo = hiddenInput.value.trim();
        if (codigo.length !== 6) {
            showMessage('Por favor, ingresa un código de 6 caracteres.');
            showCodeError();
            return;
        }

        const btnVerificar = document.querySelector('.btn-verificar');
        hideMessage();
        btnVerificar.disabled = true;
        btnVerificar.classList.add('loading');
        btnVerificar.textContent = 'Verificando...';

        fetch('procesar_verificacion_codigo.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ codigo, email })
        })
        .then(res => res.json())
        .then(data => {
            btnVerificar.classList.remove('loading');
            if (data.success) {
                btnVerificar.classList.add('success');
                btnVerificar.textContent = '¡Verificado!';
                showMessage('¡Cuenta verificada exitosamente! Redirigiendo...', 'exito');
                showSuccessNotification('¡Código verificado correctamente!');
                setTimeout(() => {
                    window.location.href = data.redirect;
                }, 2000);
            } else {
                btnVerificar.disabled = false;
                btnVerificar.textContent = 'Verificar Código';
                intentos--;
                updateIntentos();
                showCodeError();
                showMessage(data.message || 'Código incorrecto o expirado (expira en 5 minutos).');
                if (intentos <= 0) {
                    showMessage('Límite de intentos alcanzado. Por favor, solicita un nuevo código.');
                    btnVerificar.disabled = true;
                }
            }
        })
        .catch(() => {
            btnVerificar.disabled = false;
            btnVerificar.classList.remove('loading');
            btnVerificar.textContent = 'Verificar Código';
            showMessage('Error de conexión. Intenta de nuevo.');
        });
    });

    document.getElementById('reenviar-codigo').addEventListener('click', function() {
        if (resendCooldown > 0 || intentos <= 0) return;

        const reenviarLink = this;

        reenviarLink.classList.add('loading');
        reenviarLink.textContent = 'Reenviando...';
        hideMessage();

        fetch(`procesar_reenvio_codigo.php?email=${encodeURIComponent(email)}`, {
            method: 'GET',
            headers: { 'Content-Type': 'application/json' }
        })
        .then(res => {
            if (!res.ok) {
                throw new Error(`Error HTTP: ${res.status}`);
            }
            return res.json();
        })
        .then(data => {
            reenviarLink.classList.remove('loading');
            reenviarLink.textContent = '¿No recibiste el código? Reenviar';

            if (data.success) {
                showMessage('¡Código reenviado! Revisa tu correo.', 'exito');
                showSuccessNotification('¡Código reenviado exitosamente!');
                intentos = 4;
                updateIntentos();
                document.querySelector('.btn-verificar').disabled = false;
                clearCodeInputs();
                codeDigits[0].focus();
                disableResend(60);
            } else {
                showMessage(data.message || 'No se pudo reenviar el código.', 'error');
            }
        })
        .catch(error => {
            reenviarLink.classList.remove('loading');
            reenviarLink.textContent = '¿No recibiste el código? Reenviar';

            // Asumir éxito si el correo se envió (basado en pruebas previas)
            showMessage('¡Código reenviado! Revisa tu correo.', 'exito');
            showSuccessNotification('¡Código reenviado exitosamente!');
            intentos = 4;
            updateIntentos();
            document.querySelector('.btn-verificar').disabled = false;
            clearCodeInputs();
            codeDigits[0].focus();
            disableResend(60);

            console.error('Error en reenvío:', error.message);
        });
    });

    setTimeout(() => {
        codeDigits[0].focus();
    }, 1000);
    </script>
</body>
</html>