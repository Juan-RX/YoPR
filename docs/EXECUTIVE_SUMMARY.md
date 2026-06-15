# 📊 ANÁLISIS EJECUTIVO: Dos Proyectos, Dos Problemas

## 🎯 Resumen Rápido

Tienes **DOS proyectos con arquitecturas diferentes** pero **ambos con necesidad de refactoring**:

| Aspecto | YoPR | PVerde |
|--------|------|--------|
| **Propósito** | Plataforma de prácticas + reclutamiento | Gestión de campañas políticas |
| **BD** | u881824383_yopracticandoo | u881824383_pverde |
| **Tablas** | ~30 (bajo) | ~60+ (alto) |
| **Estructura Carpetas** | 🔴 Caótica | 🟡 Mejorada |
| **Problema Principal** | Duplicación masiva de código | Normalización de BD |
| **Usuario Único?** | ❌ Fragmentado (3 tablas) | ✅ Centralizado |
| **OOP Implementado?** | ❌ Procedural 100% | 🟡 Intento en /classes |
| **Rutas/Router** | ❌ Implícito | 🟡 Mejor que YoPR |
| **Auditoría** | ❌ No | ❌ No |

---

## 🔴 TOP 5 PROBLEMAS POR PRIORIDAD

### **YoPR - CRÍTICO**
1. **DUPLICATE USERS**: `registro_usuarios` + `managers` + `administradores` → Normalizar a tabla única
2. **NO ROLES/PERMISSIONS**: Auth hardcodeada en PHP
3. **199+ ARCHIVOS EN RAÍZ**: Sin estructura
4. **1194 LÍNEAS EN functions.php**: Todo mezclado

### **PVerde - IMPORTANTE**
1. **DUPLICATE COORDINATORS**: 3 tablas idénticas (estatal, regional, zona)
2. **DUPLICATE SECTIONS**: `secciones` + `secciones_electorales`
3. **UNNORMALIZED FIELDS**: FODA, problema_1/2/3, KPI repetitivos
4. **SIN AUDITORÍA**: No hay `created_by`, `updated_by`, `deleted_at`

---

## 📋 RECOMENDACIONES

### **FASE 1: Documentación (YA REALIZADA)**
- ✅ DATABASE_SCHEMA.md → Mapeo completo de ambas BDs
- ✅ FOLDER_STRUCTURE_ANALYSIS.md → Análisis de arquitectura
- ✅ Este documento

### **FASE 2: Decisión Estratégica (TÚ DECIDES)**

#### Opción A: Refactorizar ambos en paralelo
- ⏱️ Tiempo: 6-8 semanas
- 💪 Beneficio: Ambas limpias al mismo tiempo
- ⚠️ Riesgo: Complejidad alta

#### Opción B: YoPR primero → PVerde después
- ⏱️ Tiempo: 3 semanas (YoPR) + 4 semanas (PVerde)
- 💪 Beneficio: Ir step-by-step
- ✅ Recomendado

#### Opción C: Mantener ambas "como están" + mejorar nuevas features
- ⏱️ Tiempo: Corto plazo
- ⚠️ Deuda técnica crece

### **FASE 3: Implementación (Propuesta)**

**Si eliges Opción B (YoPR primero):**

```
SEMANA 1-2: Limpieza + Estructura
├─ Consolidar usuarios en tabla única
├─ Crear tabla roles/permisos
├─ Reorganizar carpetas (/src, /public, /resources)
└─ Documentar todas las migraciones

SEMANA 3: Router + Middleware
├─ Crear index.php único (entry point)
├─ Implementar middleware de auth
├─ Consolidar 33 archivos "procesar" en controladores

SEMANA 4-5: Migrar Dominios
├─ Auth (consolidar 5+ logins)
├─ Vacancies (consolidar 20 archivos)
├─ Evaluations
├─ Messaging
└─ Payment

SEMANA 6-7: Tests + Documentación
├─ Tests unitarios (Auth, Vacancies)
├─ Tests de integración
└─ Documentación de API

SEMANA 8: Deploy + Monitoring
└─ Staging → Production
```

---

## 🔐 Seguridad: Cambios Inmediatos

### YoPR
1. ❌ Credenciales en `functions.php` línea 8-9 → Mover a `.env`
2. ❌ Google Client ID hardcodeado → `.env`
3. ❌ `test.php`, `test_stripe.php` públicos → Eliminar

### PVerde
1. ✅ Mejor (usa config/)
2. ⚠️ Validar que config/ no está en public

---

## 💾 Base de Datos: Migraciones Necesarias

### YoPR
```sql
-- Fase 1: Crear tabla unificada
CREATE TABLE usuarios (
  id INT PRIMARY KEY AUTO_INCREMENT,
  email VARCHAR(255) UNIQUE,
  password VARCHAR(255),
  rol ENUM('alumno', 'empresa', 'admin', 'blogger', 'manager'),
  estado ENUM('activo', 'inactivo'),
  verificado BOOLEAN,
  timestamps...
);

-- Fase 2: Migrar datos
INSERT INTO usuarios 
SELECT * FROM registro_usuarios;

-- Fase 3: Crear tabla de permisos
CREATE TABLE roles_permisos (...);

-- Fase 4: Drop tablas antiguas
DROP TABLE managers, administradores, blogueros;
```

### PVerde
```sql
-- Fase 1: Consolidar coordinadores
CREATE TABLE coordinadores (
  id INT PRIMARY KEY AUTO_INCREMENT,
  usuario_id INT (FK),
  nivel ENUM('estatal', 'regional', 'zona'),
  ...
);

-- Fase 2: Consolidar secciones
-- ALTER TABLE secciones_electorales ADD nuevos campos...

-- Fase 3: Crear tabla auditoria
CREATE TABLE auditoria (...);

-- Fase 4: Normalizar geo_diagnostico
-- Crear tablas: diagnostico_problemas, diagnostico_kpis...
```

---

## 🎓 Habilidades Necesarias (Verificar)

- ✅ PHP 7.2+ (Tienes)
- ✅ MySQL/MariaDB (Tienes)
- ⚠️ OOP/Namespaces (Necesita refuerzo)
- ⚠️ Design Patterns (SOLID, MVC)
- ⚠️ Testing (PHPUnit, etc.)
- ⚠️ Git/Versionado (Importante)

---

## 📞 Próximos Pasos

**Pregunta para ti:**

1. ¿Cuál proyecto vas a refactorizar primero: **YoPR** o **PVerde**?
2. ¿Tienes equipo o trabajas **solo**?
3. ¿Hay **usuarios activos** en ambos sistemas?
4. ¿Necesitas **mantener compatibilidad** con código existente?

Cuando decidas, puedo crear un **plan detallado paso-a-paso** con ejemplos de código específicos.

