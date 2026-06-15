# 🏗️ PVerde - Estructura de Carpetas Actual

Basado en la imagen que compartiste:

```
proyecto/
├── app_private/              🔒 CÓDIGO PRIVADO (NO accesible vía web)
│   ├── classes/              → Clases PHP (OOP)
│   ├── config/               → Configuración
│   ├── logs/                 → Registros de actividad
│   └── .htaccess             → Protección Apache
│
├── public_html/              🌐 CÓDIGO PÚBLICO (Accesible vía web)
│   ├── api/                  → Endpoints REST (JSON)
│   ├── App/                  → Componentes de aplicación
│   ├── assets/               → CSS, JS, Fuentes
│   ├── geojson/              → Datos geográficos JSON
│   ├── includes/             → PHP compartido
│   ├── public/               → Archivos estáticos públicos
│   ├── storage/              → Archivos generados (cache, uploads)
│   ├── [Trash - Eliminar después de verificar]/
│   ├── uploads/              → Archivos subidos por usuarios
│   ├── .htaccess             → Reescritura de URLs / seguridad
│   ├── general_header.php    → Header general
│   ├── globalcss/            → Estilos globales
│   ├── index.php             → 🏠 Punto de entrada principal
│   └── test.php              → ⚠️ ELIMINAR (archivo de prueba)
│
├── .gitignore                📋 Archivos ignorados por git
└── .gitlab-ci.yml (probablemente) o .github/workflows/

```

---

## ✅ Lo que está BIEN

1. **Separación public/private** ✅ Seguridad básica correcta
2. **`api/` separada** ✅ Endpoints REST organizados
3. **`assets/` centralizada** ✅ CSS, JS, Fuentes
4. **`geojson/`** ✅ Datos geo específicos
5. **`.htaccess`** ✅ Protección Apache

---

## ⚠️ Lo que FALTA o hay que MEJORAR

| Aspecto | Estado | Acción |
|--------|--------|--------|
| **Router centralizado** | ❌ Falta | Crear `/api/router.php` o similar |
| **Vistas separadas** | ❌ Falta | Crear `/views/` o `/resources/views/` |
| **Controladores** | ❌ Falta | Crear `/controllers/` en `app_private/` |
| **Modelos/BD** | ❌ Falta | Crear `/models/` en `app_private/` |
| **Rutas documentadas** | ❌ Falta | Crear `/routes/` o archivo de rutas |
| **Middleware** | ❌ Falta | Crear `/middleware/` en `app_private/` |
| **Test** | ⚠️ Existe pero público | `test.php` debe eliminarse o estar en `app_private/` |
| **[Trash]** | ⚠️ Existe | Revisar qué hay y limpiar |
| **Config** | ⚠️ En private | Verificar que tenga `.env` o variables seguras |

---

## 🎯 Estructura RECOMENDADA

```
proyecto/
├── app_private/                    🔒 PRIVADO
│   ├── classes/
│   │   └── ... clases existentes
│   ├── controllers/                📌 NUEVO
│   │   ├── ActivationController.php
│   │   ├── DiagnosticController.php
│   │   ├── SurveyController.php
│   │   └── ...
│   ├── models/                     📌 NUEVO
│   │   ├── Activation.php
│   │   ├── Diagnostic.php
│   │   ├── User.php
│   │   └── ...
│   ├── middleware/                 📌 NUEVO
│   │   ├── AuthMiddleware.php
│   │   ├── RoleMiddleware.php
│   │   └── ...
│   ├── config/
│   │   ├── database.php
│   │   ├── app.php
│   │   └── .env (NO en git, usar .env.example)
│   ├── helpers/                    📌 NUEVO
│   │   ├── Validators.php
│   │   ├── Formatters.php
│   │   └── ...
│   ├── logs/
│   └── .htaccess (Denegar acceso a todo)
│
├── public_html/                    🌐 PÚBLICO
│   ├── index.php                   ← 🏠 Entry point único
│   ├── api.php                     ← 🏠 Entry point para API (opcional)
│   ├── api/
│   │   ├── routes.php              📌 NUEVO: Define todas las rutas
│   │   ├── v1/                     → Versionado de API
│   │   │   ├── activations/
│   │   │   ├── diagnostics/
│   │   │   ├── surveys/
│   │   │   └── ...
│   │   └── .htaccess
│   ├── assets/
│   │   ├── css/
│   │   ├── js/
│   │   └── img/
│   ├── geojson/
│   ├── uploads/
│   ├── views/                      📌 NUEVO: Vistas HTML
│   │   ├── layouts/
│   │   │   ├── main.php
│   │   │   └── admin.php
│   │   ├── activations/
│   │   ├── diagnostics/
│   │   └── ...
│   ├── storage/
│   ├── .htaccess
│   └── globalcss/                  → Consolidar con assets/css/

├── resources/                      📌 NUEVO: Recursos no ejecutables
│   ├── lang/                       → Traducciones
│   ├── config/                     → Config en JSON/YAML
│   └── docs/                       → Documentación API (Swagger, etc)

├── tests/                          📌 NUEVO: Tests (PHPUnit)
│   ├── unit/
│   ├── integration/
│   └── bootstrap.php

├── .env.example                    → Plantilla de variables
├── .gitignore
├── composer.json                   → Dependencias PHP
├── composer.lock
├── phpunit.xml                     → Config de tests
├── README.md                       → Documentación principal
└── docs/
    ├── API.md                      → Documentación API
    ├── DATABASE.md                 → Schema de BD (Este archivo)
    ├── INSTALLATION.md             → Cómo instalar
    └── ARCHITECTURE.md             → Explicación arquitectura

```

---

## 🔒 Seguridad: Cambios Inmediatos

### 1. `.htaccess` en `app_private/`
```apache
# Denegar acceso a todo en app_private
<FilesMatch ".*">
  Order allow,deny
  Deny from all
</FilesMatch>
```

### 2. `.htaccess` en `public_html/`
```apache
# Solo permitir archivos existentes
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteBase /
  
  # No reescribir archivos existentes
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteCond %{REQUEST_FILENAME} !-d
  
  # Dirigir todo a index.php
  RewriteRule ^(.*)$ index.php?url=$1 [QSA,L]
</IfModule>
```

### 3. Eliminar `test.php` o moverlo a `app_private/tests/`

### 4. Crear `.env` (NO en git)
```env
# config/.env
DB_HOST=localhost
DB_USER=user
DB_PASS=pass
DB_NAME=u881824383_pverde
DB_PORT=3306

APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost

# Claves de seguridad
SESSION_KEY=random_key_here
```

### 5. Crear `.env.example` (SÍ en git)
```env
DB_HOST=localhost
DB_USER=
DB_PASS=
DB_NAME=u881824383_pverde
DB_PORT=3306

APP_ENV=development
APP_DEBUG=false
APP_URL=http://example.com
```

### 6. Actualizar `.gitignore`
```gitignore
# Secretos
.env
.env.local
config/.env
app_private/config/.env

# Logs
*.log
app_private/logs/*
public_html/storage/logs/*

# Archivos temporales
*.swp
*.swo
*~
.DS_Store

# Uploads (si son grandes)
public_html/uploads/*
!public_html/uploads/.gitkeep

# Vendor
vendor/
composer.lock

# IDE
.vscode/
.idea/
*.sublime-*

# Archivos de prueba
test.php
debug/*
```

---

## 🚀 Flujo de Ejecución Recomendado

### Current (Probable, sin documentación)
```
user request → public_html/index.php → includes/*.php → html/json
```

### Recommended
```
user request
    ↓
public_html/index.php (router)
    ↓
Determina si es API o web
    ↓
    ├─ API: public_html/api.php → api/routes.php → app_private/controllers/ → models/
    └─ WEB: app_private/router.php → app_private/controllers/ → views/
    ↓
Middleware (Auth, Role, Validation)
    ↓
Controller (lógica)
    ↓
Model (BD)
    ↓
Response (JSON o HTML)
```

---

## 📋 Checklist de Migración

- [ ] Crear estructura `/app_private/controllers/`, `/models/`, `/middleware/`
- [ ] Crear `/public_html/views/` con layouts
- [ ] Crear `/public_html/api/routes.php` documentado
- [ ] Mover `test.php` a `app_private/tests/` o eliminar
- [ ] Crear `.env.example`
- [ ] Actualizar `.gitignore`
- [ ] Mejorar `.htaccess`
- [ ] Crear `README.md` con instrucciones
- [ ] Documentar rutas API
- [ ] Crear `composer.json` con autoloading PSR-4

