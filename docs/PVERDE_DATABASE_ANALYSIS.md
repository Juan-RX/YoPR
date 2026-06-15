# 🗳️ PVerde - Análisis de Base de Datos y Arquitectura

**Sistema**: Gestión de campañas políticas, activaciones, voluntarios  
**BD**: `u881824383_pverde` (MariaDB)  
**Estructura**: `app_private/` + `public_html/`

---

## 📊 Estadísticas Generales

- **Tablas**: 60+
- **Usuarios**: Basados en roles/niveles geográficos
- **Entidades principales**: Actividades, encuestas, diagnósticos, metas, eventos
- **Complejidad**: Alta (estructura geo-política jerárquica)

---

## 🏗️ Estructura Jerárquica (Geográfica)

```
ESTADO (estados) [PK: id]
├── REGIÓN ESTATAL (regiones_estatales)
│   ├── MUNICIPIO (municipios)
│   │   └── SECCIÓN ELECTORAL (secciones_electorales)
│   │       ├── ZONA ESTATAL (zonas_estatales)
│   │       └── COLONIA (colonias)
│   └── ZONA ESTATAL (zonas_estatales)
│
├── CIRCUNSCRIPCIÓN (regiones_circunscripcion)
│   ├── REGIÓN (dentro de circunscripción)
│   └── ZONA CIRCUNSCRIPCIÓN (zonas_circunscripcion)
│
└── SECCIÓN ELECTORAL (secciones)
```

---

## 👥 Usuarios y Roles

### Tabla Base: `usuarios`
```sql
usuarios
├─ id (PK)
├─ nombre_completo, telefono, email (UNIQUE)
├─ curp, ine (documentos)
├─ rol: ENUM('simpatizante', 'voluntario', 'coordinador')
├─ seccion_electoral (FK → secciones_electorales.id)
├─ estado, region, zona (ubicación)
├─ activo (boolean)
└─ timestamps (registro, acceso)
```

### Tablas Especializadas por Nivel

| Tabla | Nivel | Scope | FK Clave |
|-------|-------|-------|----------|
| `administradores` | Superadmin | Global | - |
| `coordinador_estatal` | Estatal | 1 Estado | estado |
| `coordinador_regional` | Regional | 1 Región | regiones_estatales.id |
| `coordinador_zona` | Zona | 1 Zona | zonas_estatales.id |
| `responsable_zona` | Zona | 1 Zona | **DUPLICADO de coordinador_zona** |
| `promotor` | Voluntario | Punto de contacto | - |

**⚠️ PROBLEMA #1**: `coordinador_zona` y `responsable_zona` son idénticas → **Consolidar en una**

---

## 🎯 Gestión de Actividades

### 1. Banco de Actividades (Librería)

```sql
banco_actividades
├─ id (PK)
├─ codigo_referencia (UNIQUE: "ACT-260323-001")
├─ titulo, descripcion (longtext)
├─ tipo: ENUM('territorial', 'digital', 'simbolica', 'estructura')
├─ agenda: ENUM('mediatica', 'politica', 'social', 'tematica')
├─ nivel_impacto: ENUM('alto', 'medio', 'bajo')
├─ impacto_personas (estimado)
├─ costo (decimal)
├─ fecha_actividad (cuando ocurrió)
├─ documento_adjunto (ruta de archivo)
└─ timestamps + auditoría (creado_por_id, creado_por_rol)
```

### 2. Activaciones (Instancias ejecutadas)

```sql
activaciones
├─ id (PK)
├─ codigo_referencia (UNIQUE)
├─ titulo, descripcion
├─ tipo: ENUM('territorial', 'digital', 'simbolica', 'estructura')
├─ estatus: ENUM('programada', 'en-curso', 'completada', 'cancelada')
├─ id_banco_actividad (FK → banco_actividades.id)
├─ fecha_actividad, coordinador, candidato
├─ ubicacion (lugar, colonia, seccion_electoral)
├─ latitud, longitud (geolocalización)
├─ contactos_estimados, asistentes_estimados
├─ fotos (JSON array con paths/base64)
├─ nivel_impacto, agenda, costo
└─ timestamps + auditoría
```

### 3. Agenda de Eventos

```sql
agenda_eventos
├─ id (PK)
├─ codigo_referencia (UNIQUE)
├─ eje: ENUM('voto', 'comunicacion', 'organizacion', 'personal')
│  └─ 🎯 REGLA DE ORO: voto=40%, comunicacion=30%, organizacion=15%, personal=15%
├─ subtipo (Casa por casa, Entrevista radio, etc.)
├─ titulo, fecha (fecha del evento)
├─ estado, municipio, seccion (ubicación)
├─ lugar, inicio, fin, horas (duración en decimales)
├─ responsable, activacion (FK)
├─ estatus: ENUM('pendiente', 'completado', 'cancelado')
├─ lat, lng (coordenadas)
└─ timestamps + auditoría
```

### 4. Tareas Asignadas

```sql
dirigentes_actividades
├─ id (PK)
├─ estado (FK)
├─ id_actividad_banco (FK → banco_actividades)
├─ mes_objetivo (ej: "2024-01")
├─ impacto_estimado (personas)
├─ estatus: ENUM('pendiente', 'en_proceso', 'completado', 'por_revisar')
├─ reporte_adjunto (archivo PDF)
├─ fecha_reporte, reporte_pdf
└─ timestamps

tareas_estatales
├─ Similar a dirigentes_actividades
├─ Pero para nivel estatal
```

---

## 📈 Diagnóstico y Análisis

### Tabla Principal: `geo_diagnostico`

```sql
geo_diagnostico
├─ id (PK)
├─ estado, zona (FKs)
├─ responsable, cargo, tel, mail
│
├─ DATOS ESTRUCTURALES
├─ mun_totales, mun_presencia
├─ afil_registrados, afil_activos
├─ promo_registrados, promo_confirmados
├─ presupuesto (decimal)
├─ ofi_municipal, ofi_regional, ofi_estatal
│
├─ REDES SOCIALES
├─ link_facebook, seg_facebook
├─ link_x, seg_x
├─ link_instagram, seg_instagram
├─ link_otro, seg_otro
│
├─ ⚠️ PROBLEMA #2: FODA COMO CAMPOS
├─ foda_fortalezas (text)
├─ foda_debilidades (text)
├─ foda_oportunidades (text)
├─ foda_amenazas (text)
│
├─ ⚠️ PROBLEMA #3: PROBLEMAS REPETITIVOS
├─ problema_1_titulo, problema_1_desc
├─ kpi_1_1, kpi_1_2, kpi_1_3
├─ problema_2_titulo, problema_2_desc
├─ kpi_2_1, kpi_2_2, kpi_2_3
├─ problema_3_titulo, problema_3_desc
├─ kpi_3_1, kpi_3_2, kpi_3_3
│
├─ links_adjuntos (text)
└─ fecha_actualizacion (timestamp)
```

**MEJOR ESTRUCTURA RECOMENDADA:**

```sql
-- Tabla normalizada para FODA
diagnostico_foda
├─ diagnostico_id (FK)
├─ tipo: ENUM('fortaleza', 'debilidad', 'oportunidad', 'amenaza')
├─ descripcion (text)

-- Tabla normalizada para problemas
diagnostico_problemas
├─ diagnostico_id (FK)
├─ numero (1, 2, 3)
├─ titulo, descripcion

-- Tabla normalizada para KPIs
diagnostico_kpis
├─ diagnostico_id (FK)
├─ problema_numero (1, 2, 3)
├─ kpi_numero (1, 2, 3)
├─ descripcion
```

### Otras Tablas de Diagnóstico

```sql
geo_diag_electoral (Datos electorales)
├─ estado, zona (FKs)
├─ anio, lista_nominal
├─ participacion %, votos_est, votos_fed
├─ encuesta_intencion %, encuesta_fecha, encuesta_link

geo_diag_archivos (Documentos del diagnóstico)
├─ estado, zona (FKs)
├─ nombre_original, nombre_servidor
├─ ruta_archivo, fecha_subida
```

---

## 📋 Secciones Electorales (El Corazón del Sistema)

```sql
secciones_electorales
├─ id (PK)
├─ nombre_seccion (número INE: "042")
├─ estado, municipio (ubicación)
├─ distrito_federal, distrito_local
├─ region_asignada, zona_asignada (para coordinación)
│
├─ DATOS ELECTORALES INE
├─ lista_nominal (total votantes)
├─ padron_electoral (padrón oficial)
├─ lista_hombres, lista_mujeres
├─ grupo_edad_18_24, grupo_edad_25_34, grupo_edad_35_44, grupo_edad_45_54, grupo_edad_55_mas
│
├─ METAS VS LOGROS
├─ meta_contactos, contactos_conseguidos
├─ eventos_realizados, activaciones_totales
├─ metas_votos
├─ con_candidato, sin_candidato (activaciones)
│
├─ ANÁLISIS CUALITATIVO
├─ principales_necesidades (text)
├─ enfoque (text)
├─ perfil_socioeconomico (text)
│
├─ activo, timestamps
```

---

## 🏛️ Estructura Administrativa

### Regiones y Zonas

```sql
regiones_estatales
├─ id (PK)
├─ estado (FK → estados)
├─ nombre, descripcion
├─ meta (miembros objetivo)
├─ municipios (JSON array)
└─ coordinador_id (FK → coordinador_regional.id)

zonas_estatales
├─ id (PK)
├─ estructura_id (FK → regiones_estatales)
├─ nombre, clave (ej: "ZN-01")
├─ foco (descripción estratégica)
├─ colonias (CSV/array de colonias clave)
├─ meta, miembros (actuales)
├─ secciones (JSON array de números INE)
└─ coordinador_id (FK → coordinador_zona.id)

-- Para circunscripciones (división electoral especial)
regiones_circunscripcion
├─ circunscripcion (1-5)
├─ estado, nombre
├─ municipios (JSON array)

zonas_circunscripcion
├─ region_id (FK)
├─ nombre, clave
├─ colonias, meta
├─ secciones (JSON array)
```

---

## 📊 Planificación Estratégica

```sql
geo_estrategias
├─ estado (FK)
├─ titulo, descripcion
├─ orden (secuencia)
├─ activo

geo_acciones (Acciones derivadas de estrategias)
├─ estrategia_id (FK)
├─ titulo, descripcion
├─ responsable, plazo
├─ recursos, indicador
├─ activo

geo_cronograma (Cronograma de actividades)
├─ estado, zona (FKs)
├─ titulo, descripcion
├─ fecha_visual, fecha_orden (date)
├─ orden (secuencia)
├─ activo

geo_metas (Metas específicas)
├─ zona (FK)
├─ titulo, descripcion
├─ orden

geo_objetivos (Objetivos generales)
├─ estado (FK)
├─ titulo, descripcion
├─ activo

-- Información adicional
metas_estados
├─ estado (UNIQUE)
├─ meta (general), meta_voto, meta_com, meta_org

metas_municipales
├─ estado, municipio (UNIQUE)
├─ meta

dirigentes_mision_vision
├─ estado (UNIQUE)
├─ vision, mision

dirigentes_temas
├─ estado, mes (UNIQUE)
├─ tema
```

---

## 📋 Encuestas

```sql
encuestas
├─ id (PK)
├─ titulo, descripcion
├─ creado_por (usuario)
├─ activa (boolean)
├─ timestamps

preguntas
├─ encuesta_id (FK)
├─ pregunta (text)
├─ tipo: ENUM('multiple', 'abierta')
├─ orden, requerida

opciones
├─ pregunta_id (FK)
├─ opcion (text)
├─ orden

respuestas
├─ encuesta_id (FK)
├─ pregunta_id (FK)
├─ opcion_id (FK) [NULL si es abierta]
├─ respuesta_texto (NULL si multiple)
├─ respondido_por (usuario)
├─ fecha_respuesta, ip_address
```

---

## 📁 Documentos y Reuniones

```sql
documentos
├─ id (PK)
├─ titulo, descripcion
├─ categoria: ENUM('manual', 'flyer', 'reporte', 'presentacion', 'formulario', 'otro')
├─ nombre_archivo, ruta_archivo
├─ tamano_archivo, descargas (contador)
├─ carpeta_id (FK)
├─ timestamps

carpetas
├─ id (PK)
├─ nombre
├─ roles_acceso (JSON array)
├─ carpeta_padre_id (self FK - estructura de árbol)

reuniones
├─ id (PK)
├─ titulo, fecha
├─ asistentes, temas (text)
├─ descripcion, acuerdos
├─ creado_por, timestamps

reuniones_eliminadas (Soft delete o auditoría)
├─ Similar a reuniones
├─ fecha_eliminacion
```

---

## 🔴 PROBLEMAS IDENTIFICADOS

| # | Problema | Severidad | Impacto | Solución |
|----|----------|-----------|---------|----------|
| 1 | `coordinador_zona` y `responsable_zona` idénticas | 🔴 Alta | Datos duplicados | Consolidar en una tabla + migrar |
| 2 | `secciones` vs `secciones_electorales` (similar) | 🔴 Alta | Confusión de qué usar | Entender diferencia o consolidar |
| 3 | FODA como 4 campos en geo_diagnostico | 🟡 Media | Difícil agregar más FODAs | Crear tabla `diagnostico_foda` |
| 4 | Problemas 1/2/3 + KPIs como campos | 🟡 Media | No escala (máx 3) | Crear tabla `diagnostico_problemas` |
| 5 | Sin auditoría completa | 🟡 Media | No hay trazabilidad | Agregar `created_by`, `updated_by`, `deleted_at` |
| 6 | `geo_progreso` con clave/valor | 🟡 Media | Flexible pero sin tipo | Tabla estructurada mejor |
| 7 | Meses como strings | 🟡 Media | Difícil filtrar | Usar DATE o MONTH+YEAR |
| 8 | Sin relación clara usuarios → coordinadores | 🟠 Baja | Permisos difíciles | FK de usuarios.id → coordinador_*.id |

---

## 📐 Índices Clave (Para Performance)

```sql
-- Ya existe pero verificar:
ALTER TABLE secciones_electorales
  ADD INDEX idx_estado (estado),
  ADD INDEX idx_municipio (municipio),
  ADD INDEX idx_activo (activo),
  ADD INDEX idx_zona_asignada (zona_asignada);

-- Falta:
ALTER TABLE geo_diagnostico
  ADD INDEX idx_estado_zona (estado, zona);

ALTER TABLE activaciones
  ADD INDEX idx_estado (estado),
  ADD INDEX idx_fecha (fecha_actividad),
  ADD INDEX idx_estatus (estatus);
```

---

## ✅ PRÓXIMOS PASOS RECOMENDADOS

1. **Verificar**: ¿Cuál es la diferencia real entre `secciones` y `secciones_electorales`?
2. **Consolidar**: Unir `coordinador_zona` + `responsable_zona`
3. **Normalizar**: Separar FODA y problemas en tablas propias
4. **Auditoría**: Agregar `created_by`, `updated_by` a tablas principales
5. **Performance**: Crear índices faltantes
6. **Documentación**: Mapear todas las relaciones en un diagrama ER

