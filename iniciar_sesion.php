<?php
// ===============================
// iniciar_sesion.php (completo)
// ===============================

// 1) Sesión + headers anti-cache (evita que macOS/iOS sirvan HTML viejo)
if (session_status() === PHP_SESSION_NONE) { session_start(); }
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// 2) Función para enviar redirección segura
function go(string $path): void {
  header('Location: ' . $path, true, 302);
  exit;
}

// 3) Dado el rol en sesión, define su "home"
function home_for_role(?string $role): string {
  return match ($role) {
    'Alumno'  => '/perfil_alumno.php',
    'Empresa' => '/mi-empresa.php',
    'Admin'   => '/panel-admin.php',
    'Blogger' => '/mis-blogs.php',
    default   => '/dashboard.php',
  };
}

// 4) Si ya hay login, NO permitas ver iniciar_sesion.php → redirige a su home
if (!empty($_SESSION['usuario_id'])) {
  $role = $_SESSION['tipo_usuario'] ?? null;
  go(home_for_role($role));
}

// 5) Navbar (trae bust() para cache busting de assets). Si alguna página
//    no incluyera navbar, este respaldo garantiza que bust() exista.
include __DIR__ . '/navbar.php';
if (!function_exists('bust')) {
  @require_once __DIR__ . '/cache_buster.php';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Iniciar Sesión - YoPracticando</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <link rel="stylesheet" href="./assets/css/common/iniciar_sesion.css"/>
</head>
<body>
  <div class="contenedor">
    <div class="panel-login">
      <div class="formulario-contenedor">
        <!-- Paso 1: Selección de tipo de usuario -->
        <div class="user-selection-step" id="user-selection-step">
          <h1>Iniciar Sesión</h1>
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
          
          <!-- Enlace de registro en la pantalla de selección -->
          <div class="footer-link">
            ¿No tienes una cuenta? <a href="/registro.php">Regístrate aquí</a>
          </div>
        </div>

        <!-- Paso 2: Formulario de login -->
        <div class="login-form-step" id="login-form-step">
          <a class="back-btn" onclick="showUserSelection()">
            <i class="fas fa-arrow-left"></i> Atrás
          </a>

          <div class="user-type-indicator" id="user-type-indicator">
            <i id="user-type-icon" class="fas fa-user-graduate"></i>
            <span id="user-type-text">Alumno</span>
          </div>

          <div style="margin-top:3rem;">
            <h1>Iniciar Sesión</h1>
            <p class="subtitulo">Accede a tu cuenta de YoPracticando</p>
          </div>

          <form id="login-form" method="POST" action="./procesar_login.php">
            <input type="hidden" name="tipo_usuario" id="tipo_usuario" value="">

            <div class="grupo-formulario">
              <label>Correo electrónico <span style="color:#ef4444">*</span></label>
              <input type="email" name="email" id="email" required placeholder="Ingresa tu correo electrónico">
              <div class="error-message" id="email-error"></div>
            </div>

            <div class="grupo-formulario">
              <label>Contraseña <span style="color:#ef4444">*</span></label>
              <div class="password-input-wrapper">
                <input type="password" name="password" id="password" required placeholder="••••••••">
                <button type="button" class="toggle-password" onclick="togglePassword('password')">
                  <i class="fas fa-eye" id="password-icon"></i>
                </button>
              </div>
              <div class="error-message" id="password-error"></div>
            </div>

            <div style="text-align:right;margin-bottom:.5rem;">
              <a class="enlace-olvidar" href="./recuperar_contrasena.php" target="_blank">¿Olvidaste tu contraseña?</a>
            </div>

            <div class="recordar-olvidar">
              <label class="recordar">
                <input type="checkbox" name="remember"> Recordar por 30 días
              </label>
            </div>

            <?php if (isset($_GET['error'])): ?>
              <?php
                $errorType = $_GET['error'];
                $isCredentialError = in_array($errorType, ['credenciales_invalidas']);
                $isFieldError      = in_array($errorType, ['campos_vacios']);
              ?>
              <?php if ($isCredentialError): ?>
                <script>
                  document.addEventListener('DOMContentLoaded',function(){
                    showFieldError('password-error','Correo o contraseña incorrectos.');
                  });
                </script>
              <?php elseif (!$isFieldError): ?>
                <div class="error-message general-error-message" style="display:block;text-align:center;">
                  <?php
                    echo match ($errorType) {
                      'metodo_no_permitido' => 'Método de solicitud no permitido.',
                      'google_login_fallido'=> 'Error al iniciar sesión con Google. Intenta de nuevo.',
                      default               => 'Error al iniciar sesión. Intenta de nuevo.'
                    };
                  ?>
                </div>
              <?php endif; ?>
            <?php endif; ?>

            <?php if (isset($_GET['success'])): ?>
              <div class="success-message general-error-message" style="display:block;text-align:center;">
                <?php
                  echo match ($_GET['success']) {
                    'contrasena_actualizada' => 'Contraseña actualizada con éxito. Inicia sesión.',
                    'registro_exitoso'       => 'Registro completado. ¡Bienvenido a YoPracticando!',
                    default                  => 'Operación exitosa.'
                  };
                ?>
              </div>
            <?php endif; ?>

            <button type="submit" class="boton-ingresar" id="submit-btn">Iniciar sesión</button>

            <div class="divisor"><span>o</span></div>

            <div id="google-login"></div>

            <button id="apple-login" class="boton-social" title="Apple Sign-In no está disponible actualmente">
              <img src="https://cdn-icons-png.flaticon.com/512/0/747.png" alt="Apple" style="filter:brightness(0) invert(1);">
              Iniciar sesión con Apple
            </button>

            <div class="warning-message" id="warning-message"></div>
          </form>

          <!-- Enlace de registro en el formulario de login -->
          <div class="footer-link">
            ¿No tienes una cuenta? <a href="/registro.php">Regístrate aquí</a>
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
            <p class="texto-testimonios">"¡YoPracticando simplifica las prácticas! Puedo encontrar oportunidades fácilmente"</p>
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
            <p class="texto-testimonios">"La mejor plataforma para conectar estudiantes con empresas. Muy recomendada"</p>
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

    function togglePassword(id){
      const input=document.getElementById(id);
      const icon=document.getElementById(id+'-icon');
      if(!input||!icon) return;
      if(input.type==='password'){ input.type='text'; icon.classList.replace('fa-eye','fa-eye-slash'); }
      else{ input.type='password'; icon.classList.replace('fa-eye-slash','fa-eye'); }
    }

    function selectUserType(type){
      selectedUserType = type;
      localStorage.setItem('lastSelectedUserType', type);
      showLoginForm();
    }

    function showLoginForm(){
      if(!selectedUserType) return;
      document.getElementById('user-selection-step').style.display='none';
      document.getElementById('login-form-step').style.display='block';
      document.getElementById('tipo_usuario').value = selectedUserType;

      const icon=document.getElementById('user-type-icon');
      const text=document.getElementById('user-type-text');
      if(selectedUserType==='empresa'){ icon.className='fas fa-building'; text.textContent='Empresa'; }
      else { icon.className='fas fa-user-graduate'; text.textContent='Alumno'; }
    }

    function showUserSelection(){
      document.getElementById('user-selection-step').style.display='block';
      document.getElementById('login-form-step').style.display='none';
      hideAllErrors();
    }

    function hideAllErrors(){
      document.querySelectorAll('.error-message,.warning-message').forEach(el=>{
        if(!el.classList.contains('general-error-message')) el.style.display='none';
      });
    }

    function showFieldError(id,msg){
      hideAllErrors();
      const el=document.getElementById(id);
      if(el){ el.textContent=msg; el.style.display='block'; }
    }

    function checkUserType(email){
      if(email.length<5) return;
      fetch('./check_user_type.php', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'email='+encodeURIComponent(email)
      })
      .then(r=>r.json())
      .then(data=>{
        if(data.success && data.tipo_usuario){
          if(data.tipo_usuario !== selectedUserType){
            showFieldError('warning-message', `Este correo está registrado como ${data.tipo_usuario}. Se ha ajustado automáticamente.`);
            selectedUserType = data.tipo_usuario;
            document.getElementById('tipo_usuario').value = selectedUserType;
            const icon=document.getElementById('user-type-icon');
            const text=document.getElementById('user-type-text');
            if(selectedUserType==='empresa'){ icon.className='fas fa-building'; text.textContent='Empresa'; }
            else { icon.className='fas fa-user-graduate'; text.textContent='Alumno'; }
          }
        }
      })
      .catch(err=>console.error('Error al verificar tipo de usuario:',err));
    }

    function debounce(fn,delay){
      let t; return (...args)=>{ clearTimeout(t); t=setTimeout(()=>fn.apply(this,args),delay); };
    }

    document.addEventListener('DOMContentLoaded', function(){
      const emailInput=document.getElementById('email');
      if(emailInput){
        emailInput.addEventListener('input', debounce(function(){ checkUserType(this.value.trim()); }, 500));
        emailInput.addEventListener('input', hideAllErrors);
      }

      // Si venimos de ?error=... o ?success=..., mostrar el paso 2 directo
      <?php if (isset($_GET['error']) || isset($_GET['success'])): ?>
        const urlParams=new URLSearchParams(window.location.search);
        const tipoFromUrl=urlParams.get('tipo_usuario');
        const tipoFromStorage=localStorage.getItem('lastSelectedUserType');
        selectedUserType = tipoFromUrl || tipoFromStorage || 'alumno';
        showLoginForm();
      <?php endif; ?>
    });

    document.getElementById('login-form').addEventListener('submit', function(){
      const action=this.action;
      const sep=action.includes('?')?'&':'?';
      this.action = action + sep + 'tipo_usuario=' + encodeURIComponent(selectedUserType);
    });

    function handleGoogleSignIn(response){
      if(!response || !response.credential){
        showFieldError('warning-message','Error al iniciar sesión con Google. Intenta de nuevo.');
        return;
      }
      const tipoUsuario = selectedUserType || 'alumno';
      const btn=document.getElementById('submit-btn');
      if(btn){ btn.disabled=true; btn.textContent='Iniciando sesión...'; }

      fetch('./procesar_google_login.php', {
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body:JSON.stringify({idToken:response.credential, tipo_usuario:tipoUsuario})
      })
      .then(r=>r.json())
      .then(data=>{
        if(data.success){
          window.location.href = data.redirect_url || (tipoUsuario==='empresa' ? '/mi-empresa.php' : '/perfil_alumno.php');
        }else{
          showFieldError('warning-message', data.message || 'Error al iniciar sesión con Google.');
          if(btn){ btn.disabled=false; btn.textContent='Iniciar sesión'; }
        }
      })
      .catch(err=>{
        console.error(err);
        showFieldError('warning-message','Error de conexión. Intenta de nuevo.');
        if(btn){ btn.disabled=false; btn.textContent='Iniciar sesión'; }
      });
    }

    window.onload=function(){
      if(typeof google!=='undefined' && google.accounts && google.accounts.id){
        try{
          google.accounts.id.initialize({
            client_id:'106665340772-h87srgaer9ghv0fo60i4i21sej1pi3f3.apps.googleusercontent.com',
            callback:handleGoogleSignIn,
            auto_select:false,
            context:'signin'
          });
          google.accounts.id.renderButton(
            document.getElementById('google-login'),
            {theme:'outline',size:'large',width:'100%',shape:'rectangular',text:'signin_with',logo_alignment:'left'}
          );
        }catch(e){ console.error('Error al inicializar Google Sign-In:',e); }
      }
    };

    // Slider de testimonios
    document.addEventListener('DOMContentLoaded',function(){
      const testimonios=document.querySelectorAll('.testimonio');
      const btnPrev=document.querySelector('.boton-nav:first-child');
      const btnNext=document.querySelector('.boton-nav:last-child');
      let i=0, timer;
      function mostrar(idx){
        testimonios.forEach((t,k)=>{
          if(k===idx){ t.classList.add('activo'); t.style.opacity='1'; t.style.transform='translateX(0)'; }
          else if(t.classList.contains('activo')){
            t.classList.add('salida');
            setTimeout(()=>{ t.classList.remove('activo','salida'); t.style.opacity='0'; }, 500);
          }
        });
      }
      function next(){ i=(i+1)%testimonios.length; mostrar(i); }
      function prev(){ i=(i-1+testimonios.length)%testimonios.length; mostrar(i); }
      function start(){ timer=setInterval(next,5000); }
      function stop(){ clearInterval(timer); }
      if(btnNext && btnPrev){
        btnNext.addEventListener('click',()=>{ stop(); next(); start(); });
        btnPrev.addEventListener('click',()=>{ stop(); prev(); start(); });
      }
      document.addEventListener('visibilitychange',()=>{ document.hidden?stop():start(); });
      start();
    });
  </script>
</body>
</html>