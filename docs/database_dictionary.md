# 🗄️ Diccionario de Base de Datos y Diagrama Entidad-Relación

**Motor:** PostgreSQL 18 + PostGIS 3.7 (`postgis/postgis:18-3.7`)  
**Esquema Principal (Nodo Edge - CAPS):** `centinela`  
**Base de Datos Aislada (Hub Analítico):** `centinela_hub` (esquema `hub`, rol `hub_user` sin permiso `CONNECT` sobre `centinela` — Ley N° 25.326)  
**SRID Espacial:** 4326 (WGS 84 - Coordenadas Geográficas)  
**Convención de Nombres:** snake_case en plural para tablas, singular para claves foráneas.  
**Última actualización:** 2026-11-25 (incluye migración base de contratos Sprints 4–7).

---

## 1. Diagrama Entidad-Relación (ERD)

```mermaid
erDiagram
    USERS ||--o{ TRIAGES : "realiza (user_id)"
    USERS ||--o{ TRIAGE_AUDIT_LOGS : "fundamenta (user_id)"
    USERS ||--o{ CONSULTATIONS : "atiende (doctor_id)"
    USERS ||--o{ EPIDEMIOLOGY_SETTINGS : "configura (updated_by)"

    NEIGHBORHOODS ||--o{ PATIENTS : "reside_en (neighborhood_id)"

    PATIENTS ||--o{ TRIAGES : "recibe (patient_id)"

    TRIAGES ||--o{ TRIAGE_AUDIT_LOGS : "registra_override (triage_id)"
    TRIAGES ||--o| CONSULTATIONS : "origina (triage_id)"

    CONSULTATIONS ||--o{ OUTBOX_TELEMETRY_EVENTS : "genera_evento (consultation_id)"

    USERS {
        bigint id PK
        string name
        string email UK
        string role "admission, triage_nurse, doctor, director"
        timestamp email_verified_at
        string password
        string remember_token
        timestamp created_at
        timestamp updated_at
    }

    NEIGHBORHOODS {
        bigint id PK
        string name "Nombre oficial del barrio"
        geometry geometry "Polygon/MultiPolygon SRID 4326 (GIST)"
        string risk_level "normal, low, moderate, high"
        decimal risk_score "Probabilidad ML 0.0000-1.0000"
        timestamp risk_updated_at "Última sincronización ML"
        timestamp created_at
        timestamp updated_at
    }

    PATIENTS {
        bigint id PK
        string dni UK "Documento Nacional de Identidad"
        string first_name "Nombres"
        string last_name "Apellidos"
        date birth_date "Fecha de nacimiento"
        string gender "Género"
        string phone "Teléfono de contacto"
        string address "Domicilio residencial"
        bigint neighborhood_id FK "neighborhoods.id"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "Soft Deletes"
    }

    TRIAGES {
        bigint id PK
        bigint patient_id FK "patients.id (CASCADE)"
        bigint user_id FK "users.id"
        text symptoms "Motivo y signos clínicos"
        jsonb vital_signs "temp, bp_systolic, bp_diastolic, hr, rr, spo2"
        string algorithmic_priority "red, orange, yellow, green, blue"
        string final_priority "red, orange, yellow, green, blue"
        boolean is_override "true si hubo criterio clínico discrepante"
        integer target_wait_minutes "0, 10, 60, 120, 240"
        string status "pending_consultation, called, in_consultation, completed, cancelled"
        timestamp created_at
        timestamp updated_at
    }

    TRIAGE_AUDIT_LOGS {
        bigint id PK
        bigint triage_id FK "triages.id (CASCADE)"
        bigint user_id FK "users.id"
        string original_priority "Prioridad calculada"
        string overridden_priority "Prioridad reclasificada"
        text override_reason "Fundamentación clínica obligatoria"
        timestamp created_at "Inmutable: sin updated_at"
    }

    CONSULTATIONS {
        bigint id PK
        bigint triage_id FK "triages.id (CASCADE)"
        bigint doctor_id FK "users.id"
        text clinical_notes "Evolución clínica"
        text diagnosis "Diagnóstico presuntivo estandarizado"
        text prescription "Indicaciones y recetas"
        string status "in_progress, completed, referred_sipec"
        timestamp started_at "Apertura de la consulta"
        timestamp completed_at "Cierre de la atención"
        timestamp created_at
        timestamp updated_at
    }

    WEATHER_RECORDS {
        bigint id PK
        date recorded_date UK "Fecha de registro climático"
        decimal latitude "-26.1800 (Formosa Capital)"
        decimal longitude "-58.1700 (Formosa Capital)"
        decimal temperature_max "Temperatura máxima diaria"
        decimal temperature_min "Temperatura mínima diaria"
        decimal precipitation_sum "Precipitación diaria (mm)"
        decimal relative_humidity_mean "Humedad relativa media (%)"
        string source "open-meteo"
        jsonb raw_payload "Respuesta cruda API"
        timestamp created_at
        timestamp updated_at
    }

    EPIDEMIOLOGY_SETTINGS {
        bigint id PK
        decimal rain_threshold_mm "Umbral lluvia (default 40.00)"
        smallint time_lag_days "Rezago lluvia-casos (default 10)"
        smallint febrile_alert_threshold "Umbral febriles 7d (default 5)"
        decimal high_risk_probability "Probabilidad riesgo alto (default 0.70)"
        bigint updated_by FK "users.id (SET NULL)"
        timestamp created_at
        timestamp updated_at
    }

    OUTBOX_TELEMETRY_EVENTS {
        bigint id PK
        uuid event_uuid UK "Clave de idempotencia"
        bigint consultation_id FK "consultations.id (SET NULL)"
        jsonb payload "Telemetría anonimizada sin PII"
        string status "pending, sent, failed"
        smallint attempts "Reintentos de envío"
        text last_error "Último error de red/HTTP"
        timestamp sent_at "Marca de entrega al Hub"
        timestamp created_at
        timestamp updated_at
    }
```

---

## 2. Diccionario Detallado de Tablas

### 2.1. `neighborhoods`
Barrios de Formosa Capital con delimitación poligonal espacial e indicador de riesgo epidemiológico.

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador único del barrio. |
| `name` | `VARCHAR(255)` | No | - | - | Nombre oficial del barrio (105 barrios sembrados). |
| `geometry` | `GEOMETRY(GEOMETRY, 4326)` | No | - | **GIST** (`spatialIndex`) | Polígono o multipolígono georreferenciado en WGS 84. |
| `risk_level` | `VARCHAR(255)` | No | `'normal'` | - | Nivel de riesgo epidemiológico (`normal`, `low`, `moderate`, `high`). |
| `risk_score` | `DECIMAL(5,4)` | Sí | `NULL` | - | Probabilidad continua de riesgo alto emitida por el modelo ML (`0.0000`–`1.0000`). |
| `risk_updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de última sincronización de riesgo con el Hub Analítico. |
| `created_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de tiempo de inserción. |
| `updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de tiempo de última modificación. |

---

### 2.2. `patients`
Padrón local de pacientes atendidos en el Centro de Atención Primaria de la Salud (CAPS).

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador único del paciente. |
| `dni` | `VARCHAR(20)` | No | - | **UNIQUE** | Documento Nacional de Identidad del paciente. |
| `first_name` | `VARCHAR(100)` | No | - | - | Nombres del paciente. |
| `last_name` | `VARCHAR(100)` | No | - | - | Apellidos del paciente. |
| `birth_date` | `DATE` | No | - | - | Fecha de nacimiento para cálculo dinámico de edad. |
| `gender` | `VARCHAR(20)` | No | - | - | Identidad de género o sexo registral. |
| `phone` | `VARCHAR(50)` | Sí | `NULL` | - | Teléfono o celular de contacto. |
| `address` | `VARCHAR(255)` | No | - | - | Dirección particular o calle y número. |
| `neighborhood_id` | `BIGINT` | No | - | **FK** ➔ `neighborhoods.id` (RESTRICT) | Barrio de residencia dentro del área programática. |
| `created_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de tiempo de registro. |
| `updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de tiempo de última actualización. |
| `deleted_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de borrado lógico (Soft Deletes). |

---

### 2.3. `triages`
Evaluaciones clínicas de admisión y categorización bajo el Sistema Manchester de Triage (MTS).

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador único de la evaluación de triage. |
| `patient_id` | `BIGINT` | No | - | **FK** ➔ `patients.id` (CASCADE) | Paciente evaluado. |
| `user_id` | `BIGINT` | No | - | **FK** ➔ `users.id` (RESTRICT) | Profesional que efectuó la admisión/triage. |
| `symptoms` | `TEXT` | No | - | - | Motivo de consulta y sintomatología clínica referida. |
| `vital_signs` | `JSONB` | No | - | - | Signos vitales: temp, bp sistólica/diastólica, hr, rr, spo2. |
| `algorithmic_priority` | `VARCHAR(20)` | No | - | - | Prioridad determinada por el árbol de decisión MTS. |
| `final_priority` | `VARCHAR(20)` | No | - | **INDEX** | Prioridad definitiva tras confirmación o Clinical Override. |
| `is_override` | `BOOLEAN` | No | `false` | - | Indicador de reclasificación clínica manual. |
| `target_wait_minutes` | `INTEGER` | No | `120` | - | Tiempo máximo de espera en minutos (0, 10, 60, 120, 240). |
| `status` | `VARCHAR(30)` | No | `'pending_consultation'` | **INDEX**, **COMPOSITE** (`idx_triages_active_queue` sobre `status, final_priority, created_at`) | Estado del flujo: `pending_consultation`, `called`, `in_consultation`, `completed`, `cancelled`. |
| `created_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de tiempo de ingreso. |
| `updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de tiempo de actualización de estado. |

---

### 2.4. `triage_audit_logs`
Bitácora inmutable de auditoría para decisiones clínicas de *Clinical Override*.

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador del registro inmutable de auditoría. |
| `triage_id` | `BIGINT` | No | - | **FK** ➔ `triages.id` (CASCADE) | Triage intervenido con override. |
| `user_id` | `BIGINT` | No | - | **FK** ➔ `users.id` (RESTRICT) | Profesional médico que fundamentó la reclasificación. |
| `original_priority` | `VARCHAR(20)` | No | - | - | Nivel de prioridad calculado previamente por algoritmo. |
| `overridden_priority` | `VARCHAR(20)` | No | - | - | Nuevo nivel de prioridad asignado por criterio médico. |
| `override_reason` | `TEXT` | No | - | - | Fundamentación clínica obligatoria requerida por protocolo. |
| `created_at` | `TIMESTAMP` | No | `CURRENT_TIMESTAMP` | - | Momento exacto de la reclasificación (**sin updated_at**). |

---

### 2.5. `consultations`
Atención y evolución médica efectuada en consultorio de guardia de CAPS.

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador de la consulta médica. |
| `triage_id` | `BIGINT` | No | - | **FK** ➔ `triages.id` (CASCADE) | Triage clínico que originó el llamado a consulta. |
| `doctor_id` | `BIGINT` | No | - | **FK** ➔ `users.id` (RESTRICT) | Médico de guardia responsable de la atención. |
| `clinical_notes` | `TEXT` | Sí | `NULL` | - | Anamnesis, examen físico y notas de evolución. |
| `diagnosis` | `TEXT` | Sí | `NULL` | - | Diagnóstico clínico presuntivo o CIE-10/CIE-11. |
| `prescription` | `TEXT` | Sí | `NULL` | - | Indicaciones terapéuticas, fármacos y dosis. |
| `status` | `VARCHAR(30)` | No | `'in_progress'` | **INDEX** | Estado: `in_progress`, `completed`, `referred_sipec`. |
| `started_at` | `TIMESTAMP` | No | `CURRENT_TIMESTAMP` | - | Momento en que el médico inició el llamado del paciente. |
| `completed_at` | `TIMESTAMP` | Sí | `NULL` | - | Momento de cierre o derivación de la consulta. |
| `created_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de creación del registro. |
| `updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de última modificación. |

---

### 2.6. `weather_records`
Serie meteorológica diaria de Formosa Capital (`-26.1800, -58.1700`) ingerida desde Open-Meteo para correlación bioclimática con rezagos de 7 a 14 días.

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador del registro meteorológico diario. |
| `recorded_date` | `DATE` | No | - | **UNIQUE** | Fecha calendario del registro climático. |
| `latitude` | `DECIMAL(7,4)` | No | `-26.1800` | - | Latitud de referencia (Formosa Capital). |
| `longitude` | `DECIMAL(7,4)` | No | `-58.1700` | - | Longitud de referencia (Formosa Capital). |
| `temperature_max` | `DECIMAL(5,2)` | Sí | `NULL` | - | Temperatura máxima diaria (°C). |
| `temperature_min` | `DECIMAL(5,2)` | Sí | `NULL` | - | Temperatura mínima diaria (°C). |
| `precipitation_sum` | `DECIMAL(6,2)` | No | `0` | - | Precipitación acumulada diaria (mm). |
| `relative_humidity_mean` | `DECIMAL(5,2)` | Sí | `NULL` | - | Humedad relativa media diaria (%). |
| `source` | `VARCHAR(50)` | No | `'open-meteo'` | - | Proveedor de datos meteorológicos. |
| `raw_payload` | `JSONB` | Sí | `NULL` | - | Respuesta cruda de la API para auditoría técnica. |
| `created_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de creación del registro. |
| `updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de última modificación. |

---

### 2.7. `epidemiology_settings`
Parámetros operativos configurables por la Autoridad Sanitaria / Director para disparar alertas epidemiológicas locales.

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador de configuración. |
| `rain_threshold_mm` | `DECIMAL(6,2)` | No | `40.00` | - | Umbral de lluvia intensa (mm) para seguimiento vectorial. |
| `time_lag_days` | `SMALLINT` | No | `10` | - | Ventana de rezago temporal (días) entre lluvia e incidencia. |
| `febrile_alert_threshold` | `SMALLINT` | No | `5` | - | Umbral de casos febriles semanales por barrio. |
| `high_risk_probability` | `DECIMAL(4,2)` | No | `0.70` | - | Probabilidad mínima ML para clasificar riesgo alto. |
| `updated_by` | `BIGINT` | Sí | `NULL` | **FK** ➔ `users.id` (SET NULL) | Último usuario directivo que actualizó los umbrales. |
| `created_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de creación del registro. |
| `updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de última actualización. |

---

### 2.8. `outbox_telemetry_events`
Cola persistente del patrón *Outbox* para garantizar transmisión asíncrona, idempotente y *Offline-First* de telemetría estrictamente anonimizada hacia el Hub Central FastAPI.

| Columna | Tipo de Dato | Nulo | Default | Restricciones / Índices | Descripción |
| :--- | :--- | :---: | :---: | :--- | :--- |
| `id` | `BIGSERIAL` | No | Auto | **PK** | Identificador secuencial interno de cola. |
| `event_uuid` | `UUID` | No | - | **UNIQUE** | Clave universal de idempotencia ante reintentos de red. |
| `consultation_id` | `BIGINT` | Sí | `NULL` | **FK** ➔ `consultations.id` (SET NULL) | Referencia interna local (nunca se transmite al Hub). |
| `payload` | `JSONB` | No | - | - | Carga útil disociada sin PII (barrio, grupo etario, diagnóstico, temperatura, fecha). |
| `status` | `VARCHAR(20)` | No | `'pending'` | **COMPOSITE** (`idx_outbox_pending_queue` sobre `status, created_at`) | Estado de despacho: `pending`, `sent`, `failed`. |
| `attempts` | `SMALLINT` | No | `0` | - | Cantidad acumulada de intentos de envío HTTP. |
| `last_error` | `TEXT` | Sí | `NULL` | - | Detalle técnico del último error de red o respuesta HTTP. |
| `sent_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de tiempo de confirmación `201/202` del Hub. |
| `created_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de encolado inicial. |
| `updated_at` | `TIMESTAMP` | Sí | `NULL` | - | Marca de última actualización de intento/estado. |

---

## 3. Aislamiento Físico del Hub Analítico (`centinela_hub`)

En cumplimiento de la **Ley Nacional N° 25.326**, el script `docker/init-testing-db.sql` inicializa tres bases independientes en el clúster PostgreSQL 18 + PostGIS 3.7:
1. **`centinela` (esquema `centinela`):** Base clínica local del CAPS (propietario `centinela`). Se revoca `CONNECT` a `PUBLIC` y a `hub_user`.
2. **`centinela_test` (esquema `centinela`):** Base dedicada para ejecución aislada de la suite PHPUnit 12.
3. **`centinela_hub` (esquema `hub`):** Base exclusiva del microservicio analítico `backend_analytics/` (propietario `hub_user`), sin acceso ni conectividad hacia los datos filiatorios del CAPS.
