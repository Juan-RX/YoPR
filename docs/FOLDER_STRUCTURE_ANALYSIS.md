# 📁 Análisis de Estructura de Carpetas

Basado en la imagen compartida, aquí está el análisis de la arquitectura actual del proyecto:

```
project/
├── app_private/              🔴 PRIVADO - Código backend
│   ├── classes/              → Clases PHP (posible OOP)
│   ├── config/               → Configuración (credenciales?)
│   ├── logs/                 → Registros de actividad
│   └── .htaccess             → Protección Apache
│
├── public_html/              🟢 PÚBLICO - Frontend
│   ├── api/                  → Endpoints API REST
│   ├── App/                  → Componentes de aplicación
│   ├── assets/               → CSS, JS, Fuentes
│   ├── geojson/              → Datos geográficos JSON
│   ├── includes/             → Archivos compartidos PHP
│   ├── public/               → Archivos públicos
│   └── ...
│
├── storage/                  💾 ALMACENAMIENTO
│   ├── uploads/              → Archivos subidos por usuarios
│   └── [otros]
│
├── .htaccess                 🔐 Configuración Apache
├── globalcss/                🎨 CSS global
├── index.php                 🏠 Punto de entrada
└── test.php                  ⚠️ Archivo de prueba (eliminar)

```

## ✅ Aspectos Positivos

1. **Separación public/private** → Mejor que YoPR
2. **Carpeta `classes/`** → Intento de OOP
3. **`api/` separada** → Estructura modular
4. **`geojson/`** → Datos geo específicos
5. **`.htaccess`** → Seguridad básica

## ⚠️ Problemas Identificados

| Problema | Severidad | Impacto |
|----------|-----------|---------|
| Mezcla de `app_private` + root en `index.php` | 🔴 Alta | Confusión de rutas |
| `includes/` en public → expone lógica | 🔴 Alta | Riesgo de seguridad |
| `test.php` en raíz | 🟡 Media | Datos de prueba públicos |
| Sin estructura `/routes` | 🟡 Media | Routing implícito |
| Sin `/views` clara | 🟡 Media | Vistas en raíz |
| `config/` podría ser privada | 🟡 Media | Si contiene credenciales |
| Documentación ausente | 🟠 Baja | Pero necesaria |

## 🎯 Estructura Recomendada

```
project/
├── src/                      ← 📌 NUEVO: Todo el código app
│   ├── Core/
│   │   ├── Database.php
│   │   ├── Auth.php
│   │   └── Config.php
│   ├── Domains/              ← Módulos por negocio
│   │   ├── Activities/
│   │   ├── Users/
│   │   ├── Surveys/
│   │   └── Documents/
│   ├── Middleware/
│   └── Traits/
│
├── public/                   ← 📌 PUNTO DE ENTRADA PÚBLICO
│   ├── index.php             ← Router único
│   ├── api.php               ← API Router
│   ├── assets/               ← CSS, JS
│   ├── uploads/              ← Archivos subidos
│   └── geojson/              ← Datos geo
│
├── resources/                ← 📌 NUEVO: Recursos no ejecutables
│   ├── views/                ← Templates HTML
│   ├── lang/                 ← Traducciones
│   └── config/               ← Configuración
│
├── storage/                  ← Datos generados
│   ├── logs/
│   ├── cache/
│   └── sessions/
│
├── tests/                    ← Tests (no en public)
│
├── docs/                     ← Documentación
│
├── .env                      ← Variables de entorno (NO en repo)
├── .env.example              ← Plantilla públicamente segura
├── .gitignore                ← Archivos no versionados
└── .htaccess                 ← Protección Apache

```

## 🔒 Recomendaciones de Seguridad

1. **Mueve `config/` fuera de public_html**
2. **Crea `.htaccess` en raíz que solo permite /public**
3. **Usa `.env` para credenciales** (no en repo)
4. **Elimina `test.php`** de producción
5. **Valida todas las rutas** en el router central

