# 📊 Esquema de Base de Datos - YoPR & PVerde

> **⚠️ Confidencial**: Este documento describe solo la estructura de las bases de datos sin datos sensibles.

---

## 🎯 Sistema YoPR - `u881824383_yopracticandoo`

**Propósito**: Plataforma de prácticas profesionales y reclutamiento
**Stack**: PHP 7.2+ | MySQL | Stripe, MercadoPago

### 📋 Tablas Principales

#### **Usuarios (Gestión de Identidad)**
```
registro_usuarios
├─ id (PK)
├─ email (UNIQUE)
├─ password (hash)
├─ tipo_usuario: ENUM('alumno', 'empresa', 'blogger', 'manager', 'admin')
├─ nombre, apellido, nombre_empresa
├─ verificado, activo
└─ timestamps (creación, actualización)

managers (Legacy - DUPLICADO)
├─ id, usuario, contraseña, email
├─ estado, nombre_completo

administradores (Legacy - DUPLICADO)
├─ Similar estructura que managers

blogueros (Legacy - DUPLICADO)
├─ Solo para bloggers
```

#### **Negocio Principal**
```
vacantes
├─ id (PK)
├─ empresa_id (FK → registro_usuarios)
├─ titulo, descripcion, categoria, tipo
├─ salario_minimo, salario_maximo, tipo_tarifa
├─ ubicacion, modalidad, estado, ciudad
├─ fecha_expiracion, estado_vacante
└─ evaluación JSON (tiene_evaluacion, preguntas)

postulaciones
├─ alumno_id (FK)
├─ vacante_id (FK)
├─ estado, fecha_postulacion

evaluaciones
├─ vacante_id (FK)
├─ preguntas JSON
├─ respuestas JSON

conversaciones / mensajes
├─ participante_1_id (FK)
├─ participante_2_id (FK)
└─ contenido, estado, timestamps
```

#### **Monetización**
```
suscripciones
├─ usuario_id (FK)
├─ plan (free, pro, premium)
├─ estado (activo, cancelado)
├─ fecha_inicio, fecha_fin

transacciones
├─ usuario_id (FK)
├─ cantidad, moneda, tipo (stripe, mercadopago)
├─ estado, referencia_externa
└─ timestamps

cupones
├─ codigo (UNIQUE)
├─ descuento_porcentaje
├─ uso_maximo, uso_actual
```

#### **Contenido**
```
blogs
├─ blogger_id (FK)
├─ titulo, contenido
├─ estado (draft, publicado)
├─ timestamp

favoritos
├─ usuario_id (FK)
├─ vacante_id (FK)
```

### ⚠️ **PROBLEMAS IDENTIFICADOS EN YoPR**

| Problema | Impacto | Severidad |
|----------|--------|-----------|
| 3 tablas de usuarios (registro_usuarios, managers, administradores) | Duplicación de datos, queries complejas | 🔴 Alta |
| Sin tabla de roles/permisos | Autorización hardcodeada en PHP | 🔴 Alta |
| Evaluaciones como JSON en vacantes | No normalizado, difícil de consultar | 🟡 Media |
| Sin auditoría de cambios | No hay trazabilidad | 🟡 Media |
| Conversaciones sin estructura | Datos sueltos sin relación clara | 🟡 Media |
| Sin índices de performance | Queries lentas en tablas grandes | 🟡 Media |

---

## 🗳️ Sistema PVerde - `u881824383_pverde`

**Propósito**: Gestión de campañas políticas, activaciones, voluntarios
**Complejidad**: 60+ tablas, estructura geo-política

### 🏗️ Estructura Jerárquica

```
ESTADO (estados)
├── MUNICIPIO (municipios)
│   └── SECCIÓN ELECTORAL (secciones_electorales)
│       └── ZONA ESTATAL (zonas_estatales)
│           └── COLONIA (colonias)
│
├── REGIÓN ESTATAL (regiones_estatales)
│   └── ZONA ESTATAL (zonas_estatales)
│
├── CIRCUNSCRIPCIÓN (regiones_circunscripcion)
│   └── REGIÓN (sub-división)
│       └── ZONA (zonas_circunscripcion)
```

### 👥 Usuarios por Nivel

```
usuarios (Tabla base de voluntarios/simpatizantes)
├─ id (PK)
├─ nombre, telefono, email, curp, ine
├─ rol: ENUM('simpatizante', 'voluntario', 'coordinador')
├─ seccion_electoral (FK)
└─ activo, timestamps

administradores
├─ rol: ENUM('superadmin', 'admin', 'moderador')

coordinador_estatal
├─ Gestión a nivel estado
├─ email (UNIQUE)
├─ estado, region, zona

coordinador_regional
├─ región_id (FK → regiones_estatales)
├─ email (UNIQUE)

coordinador_zona
├─ zona_id (FK → zonas_estatales)
├─ región_id, zona_id (FKs)
└─ email (UNIQUE)

promotor
├─ Email (UNIQUE)
├─ Estado, colonia, sección electoral

responsable_zona
├─ Email (UNIQUE)
└─ Similar a coordinador_zona
```

### 🎯 Gestión de Actividades

```
banco_actividades (Librería de actividades reutilizables)
├─ codigo_referencia (UNIQUE, ACT-XXXXXX-YYY)
├─ titulo, descripcion
├─ tipo: ENUM('territorial', 'digital', 'simbolica', 'estructura')
├─ agenda: ENUM('mediatica', 'politica', 'social', 'tematica')
├─ nivel_impacto: ENUM('alto', 'medio', 'bajo')
└─ costo, impacto_personas

activaciones (Instancias de actividades ejecutadas)
├─ codigo_referencia (UNIQUE)
├─ titulo, descripcion
├─ estatus: ENUM('programada', 'en-curso', 'completada', 'cancelada')
├─ id_banco_actividad (FK)
├─ fecha_actividad, candidato
├─ ubicacion (lat/long)
├─ fotos (JSON array)
└─ creado_por_id, creado_por_rol

agenda_eventos (Cronograma de actividades)
├─ eje: ENUM('voto', 'comunicacion', 'organizacion', 'personal')
├─ fecha, hora inicio/fin
├─ responsable
└─ estatus: ENUM('pendiente', 'completado', 'cancelado')

dirigentes_actividades (Asignación de tareas a dirigentes)
├─ estado (FK)
├─ id_actividad_banco (FK)
├─ mes_objetivo
├─ estatus: ENUM('pendiente', 'en_proceso', 'completado', 'por_revisar')
```

### 📈 Análisis & Diagnóstico

```
geo_diagnostico (Diagnóstico por zona)
├─ estado, zona (FKs)
├─ FODA (fortalezas, debilidades, oportunidades, amenazas)
├─ problema_1/2/3 + KPIs
├─ datos electorales (lista nominal, participación)
├─ presupuesto, oficinas
├─ redes sociales (Facebook, X, Instagram)

geo_diag_electoral (Datos electorales por zona)
├─ estado, zona, año
├─ lista_nominal, participacion %
├─ votos_est, votos_fed, % de votación
├─ encuesta_intencion %

geo_diag_archivos (Documentos del diagnóstico)
├─ estado, zona (FKs)
├─ ruta_archivo, fecha_subida

secciones_electorales (Detalles de secciones INE)
├─ nombre_seccion (número INE)
├─ lista_nominal por género
├─ grupos de edad (18-24, 25-34, 35-44, 45-54, 55+)
├─ meta_contactos vs contactos_conseguidos
├─ eventos_realizados, activaciones_totales
├─ perfil_socioeconomico, principales_necesidades
```

### 📅 Planificación Estratégica

```
geo_estrategias
├─ estado (FK)
├─ titulo, descripcion
└─ orden

geo_acciones (Acciones por estrategia)
├─ estrategia_id (FK)
├─ titulo, descripcion
├─ responsable, plazo
├─ recursos, indicador

geo_cronograma (Cronograma de actividades)
├─ estado, zona (FKs)
├─ titulo, descripcion
├─ fecha_visual, fecha_orden
└─ orden (secuencia)

geo_metas (Metas por zona)
├─ estado, zona (FKs)
├─ titulo, descripcion
└─ orden

geo_objetivos (Objetivos generales)
├─ estado (FK)
├─ titulo, descripcion
```

### 📊 Información Adicional

```
metas_estados (Metas generales por estado)
├─ estado (UNIQUE)
├─ meta, meta_voto, meta_com, meta_org

metas_municipales (Metas por municipio)
├─ estado, municipio (UNIQUE compound)
├─ meta

encuestas (Encuestas de opinión)
├─ titulo, descripcion
├─ activa (boolean)

preguntas
├─ encuesta_id (FK)
├─ pregunta, tipo: ENUM('multiple', 'abierta')
├─ orden, requerida

opciones
├─ pregunta_id (FK)
├─ opcion, orden

respuestas
├─ encuesta_id (FK)
├─ pregunta_id (FK)
├─ opcion_id (FK)
├─ respuesta_texto (para abiertas)
├─ respondido_por, fecha_respuesta, ip_address

reuniones
├─ titulo, fecha, asistentes, temas
├─ descripcion, acuerdos

documentos (Librería de documentos)
├─ titulo, categoria: ENUM('manual', 'flyer', 'reporte', 'presentacion', 'formulario', 'otro')
├─ ruta_archivo, tamano_archivo
├─ descargas, carpeta_id (FK)

carpetas (Estructura de documentos)
├─ nombre
├─ roles_acceso (JSON)
├─ carpeta_padre_id (self FK - árbol)

dirigentes_mision_vision (Declaración de principios por estado)
├─ estado (UNIQUE)
├─ vision, mision

dirigentes_temas (Temas mensuales por estado)
├─ estado, mes (UNIQUE compound)
├─ tema
```

---

## 🔴 PROBLEMAS IDENTIFICADOS EN PVerde

| Problema | Impacto | Solución |
|----------|--------|----------|
| **Múltiples tablas de coordinadores** (estatal, regional, zona) | Campos duplicados, difícil mantener | Usar tabla única `coordinadores` + nivel/tipo |
| **`responsable_zona` es igual a `coordinador_zona`** | 100% duplicación | Eliminar una |
| **Usuarios sin relación a coordinadores** | Difícil asignar permisos | FK de usuarios → coordinadores |
| **`secciones` y `secciones_electorales`** | Similar información | Consolidar en una |
| **FODA, problema_1/2/3 en geo_diagnostico** | Campos repetitivos | Usar tabla `diagnostico_problemas` |
| **KPIs como campos** (kpi_1_1, kpi_1_2, etc.) | Difícil escalar | Tabla `diagnostico_kpis` |
| **geo_progreso con clave/valor** | Muy flexible, sin tipos | Tabla estructurada con campos específicos |
| **Conversión meses a enum** | Strings para 'mes' | Usar DATE o MONTH + YEAR |
| **Sin auditoría** | No hay trazabilidad de cambios | Agregar `created_by`, `updated_by` |
| **Foto singular en activaciones** | Limita a 1 foto | JSON array (correctamente usado) |

---

## 📐 Relaciones Clave

### YoPR
```
usuarios → vacantes (1:M) empresa crea vacantes
usuarios → postulaciones (1:M) alumno postula
usuarios ← postulaciones → vacantes (M:M)
usuarios ← conversaciones (1:M) participantes
usuarios → suscripciones (1:M)
suscripciones → transacciones (1:M)
```

### PVerde
```
usuarios → coordinadores (1:M) usuario puede ser coordinador
coordinadores → regiones/zonas (M:1) coordinador gestiona región/zona
regiones → municipios (1:M)
municipios → secciones_electorales (1:M)
secciones → activaciones (1:M)
usuarios → activaciones (1:M) creado_por
banco_actividades → activaciones (1:M)
banco_actividades → dirigentes_actividades (1:M)
encuestas → preguntas (1:M)
preguntas → opciones (1:M)
encuestas ← respuestas (1:M)
preguntas ← respuestas (1:M)
```

---

## 🔐 Campos Sensibles (Never Log/Export)

- ✋ Contraseñas (siempre hasheadas)
- ✋ Emails (datos personales)
- ✋ Teléfonos
- ✋ CURP/INE (México)
- ✋ Direcciones completas
- ✋ IP addresses
- ✋ Datos de pago (Stripe, MercadoPago tokens)

---

## 📝 Notas Finales

- **YoPR**: Necesita normalización urgente (consolidar usuarios)
- **PVerde**: Mejor estructura pero con redundancia evitable
- Ambas: Sin auditoría, sin versionado de cambios
- Ambas: Índices incompletos en algunas tablas grandes
