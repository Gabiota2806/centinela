# Auditoría de Protección de Datos Personales — Ley N° 25.326 y Privacy by Design

| Versión Doc | Fecha | Autor / Rol | Resumen de cambios |
| :---: | :---: | :--- | :--- |
| **`v1.1.0`** | 2026-12-08 | Equipo Centinela | Cierre técnico verificado sobre release `v1.1.0` (`main` desplegado en VPS con HTTPS Let's Encrypt, SMTP `smtps:465` y backups AES-256 activos) |
| **`v1.0.0`** | 2026-11-28 | Valeria Budiño | Auditoría inicial Ley N.º 25.326 y *Privacy by Design* (`C-01`–`C-15`, hallazgos `H-01`–`H-13`) |

| Campo | Valor |
| :--- | :--- |
| **Sistema** | Centinela — Triage Digital y Alerta Temprana Epidemiológica para CAPS |
| **Versión auditada** | Release `v1.1.0` en `main` (`08/12/2026`, incluye PRs `#36`–`#40` y despliegue productivo en VPS DonWeb bajo `https://caps.centinelafsa.site` y `https://hub.centinelafsa.site`: 5 roles con `/personal`, 2FA TOTP RFC 6238 obligatorio, WebSockets Reverb y `/sala-de-espera` con 0 PII, telemetría de catálogo cerrado y cierre técnico completo de hallazgos) |
| **Tipo de auditoría** | Técnica (código, configuración y despliegue). **No constituye dictamen jurídico**: la interpretación legal debe validarla la asesoría letrada de la autoridad sanitaria |
| **Responsable** | Valeria Budiño (auditoría base `v1.0.0`, 28/11/2026) · Cierre técnico y verificación productiva por el equipo de desarrollo (`v1.1.0`, 07–08/12/2026) |
| **Fecha** | 08/12/2026 (revisión original: 28/11/2026) |

---

## 1. Resumen ejecutivo

Centinela trata **datos personales y datos sensibles de salud** (Ley 25.326, art. 2) de pacientes de un CAPS. La arquitectura *Edge-to-Hub* cumple el principio central del diseño: **los datos identificatorios no salen del nodo local** y al Hub analítico solo viaja información **disociada** (art. 11 inc. 3 e).

La auditoría verificó **18 controles** con evidencia en código y pruebas automatizadas, y dio seguimiento a los **13 hallazgos** registrados:

| Severidad | Cantidad | Resueltos técnicos | Riesgo aceptado (compensado) | Pendientes organizativos |
| :--- | :---: | :---: | :---: | :---: |
| Alta | 2 | 2 (`H-01`, `H-02`) | 0 | 0 |
| Media | 7 | 5 (`H-03`, `H-04`, `H-05`, `H-06`, + avance técnico en `H-08`/`H-09`) | 0 | 2 (`H-08`, `H-09`) |
| Baja | 4 | 3 (`H-10`, `H-11`, `H-12`) | 1 (`H-13`) | 0 |

Todos los **hallazgos técnicos de severidad Alta, Media y Baja** quedaron **resueltos y cubiertos por pruebas automatizadas**:
- `H-01` (registro público) y `H-04` (autoeliminación de cuentas) cerrados con módulo exclusivo `/personal` (5.º rol `Administrador del Sistema`), baja lógica y eliminación completa de `/perfil`.
- `H-02` (claves demo en producción), `H-03` (HTTPS/TLS en LAN y `SESSION_SECURE_COOKIE=true`), `H-05` (respaldos cifrados AES-256-CBC PBKDF2), `H-06` (catálogo cerrado sin texto libre en telemetría), `H-07` (truncado diario y temperatura a `0,5 °C`), `H-10` (ticket con iniciales y últimos 3 dígitos del DNI) y `H-11` (`restrictOnDelete` + trigger PostgreSQL inmutable en `triage_audit_logs`) implementados y verificados por CI.
- En `H-08` y `H-09` se cerraron los componentes técnicos (comando programado `telemetry:prune-sent` de depuración Outbox y aviso informativo art. 6 en `/pacientes/nuevo`); restan exclusivamente las gestiones administrativas a cargo de la autoridad sanitaria (política institucional de 10 años, circuito formal ARCO e inscripción de la base ante la AAIP).
- En `H-13` se documenta la decisión operativa consensuada del equipo: sesión extendida de **8 horas (`480 min`)** para no demorar la atención de emergencias en turnos de CAPS, compensada por **2FA TOTP RFC 6238 obligatorio en los 5 roles**.

**Veredicto:** desde el punto de vista técnico, el software cumple con todos los controles de privacidad por diseño exigibles para piloto y despliegue productivo. Para operar con datos reales de pacientes, la autoridad sanitaria solo debe completar los trámites organizativos pendientes de `H-08` y `H-09` (inscripción ante la AAIP, cartelera física en admisión y designación del responsable ARCO).

---

## 2. Alcance y metodología

### 2.1. Alcance
- **Nodo CAPS (Laravel 13 + Livewire 4 + Laravel Reverb + PostgreSQL 18/PostGIS):** modelos, rutas, autorización (5 roles), 2FA TOTP, pantalla pública `/sala-de-espera`, vistas, logs, sesiones y configuración de producción (`deploy/caps/`).
- **Hub analítico (FastAPI):** esquema de ingesta, inferencia y aislamiento de base de datos (`backend_analytics/`).
- **Despliegue:** proxy Caddy con TLS interno/ACME, scripts de backup cifrado y semillas de datos (`deploy/`, `database/seeders/`).

Fuera de alcance: seguridad física del servidor del CAPS, red del Ministerio y pruebas de penetración activas. El endurecimiento OWASP (cabeceras CSP/HSTS y límites de intentos) tiene su propio informe en `docs/security/owasp_audit.md`; aquí solo se cita donde protege datos personales.

### 2.2. Metodología
1. **Inventario** de datos personales por tabla y columna, directamente desde el esquema de PostgreSQL (`information_schema.columns`).
2. **Mapeo de flujos**: dónde se recolecta, quién lo ve, dónde se almacena y qué sale del nodo (incluidos eventos WebSocket Reverb y pantalla pública `/sala-de-espera`).
3. **Matriz de controles** contrastada con los artículos aplicables de la Ley 25.326, la Ley 26.529 y los 7 principios de *Privacy by Design* (Cavoukian, 2009).
4. **Verificación con evidencia**: cada control cita archivo y línea, y siempre que fue posible una **prueba automatizada** que falla si el control se rompe (`tests/Feature/Compliance/PersonalDataProtectionTest.php` y suites asociadas).
5. **Clasificación de hallazgos** por severidad:
   - **Alta:** exposición de datos personales explotable sin conocimientos técnicos o con credenciales públicas.
   - **Media:** debilita una salvaguarda exigida por la ley o requiere una condición adicional para explotarse.
   - **Baja:** mejora de defensa en profundidad o de proceso.

---

## 3. Marco normativo aplicado

| Norma | Artículo | Exigencia relevante para Centinela |
| :--- | :--- | :--- |
| Ley 25.326 | Art. 2 | Los datos de salud son **datos sensibles**. Define **disociación**: tratamiento que impide asociar la información a una persona determinada o determinable. |
| Ley 25.326 | Art. 4 | Calidad: datos ciertos, adecuados, pertinentes y **no excesivos** para la finalidad; destrucción cuando dejan de ser necesarios (inc. 7). |
| Ley 25.326 | Art. 6 | Deber de **informar** al titular la finalidad, destinatarios, responsable y derechos. |
| Ley 25.326 | Arts. 7 y 8 | Los establecimientos sanitarios y profesionales de la salud pueden tratar datos de salud de sus pacientes respetando el **secreto profesional**. |
| Ley 25.326 | Art. 9 | El responsable debe adoptar **medidas técnicas y organizativas de seguridad** que eviten adulteración, pérdida, consulta o tratamiento no autorizado. |
| Ley 25.326 | Art. 10 | **Deber de confidencialidad** de quienes intervienen en el tratamiento. |
| Ley 25.326 | Art. 11 inc. 3 e | No se requiere consentimiento para la cesión si se aplica un **procedimiento de disociación** que vuelva inidentificables a los titulares. |
| Ley 25.326 | Arts. 14 a 16 | Derechos de **acceso, rectificación, actualización y supresión**. |
| Ley 25.326 | Art. 21 | **Inscripción** de las bases de datos en el registro de la autoridad de aplicación (AAIP). |
| Ley 26.529 | Arts. 2 y 18 | Confidencialidad e intimidad del paciente; la historia clínica es inviolable y debe conservarse un mínimo de **10 años**. |
| Resolución AAIP 47/2018 | Anexo | Medidas de seguridad recomendadas (control de acceso, registro de actividad, copias de respaldo, cifrado). *Verificar vigencia al momento de la presentación.* |

---

## 4. Inventario de datos personales

### 4.1. Nodo CAPS (base `centinela`)

| Tabla | Columnas con datos personales | Categoría | Finalidad |
| :--- | :--- | :--- | :--- |
| `patients` | `dni`, `first_name`, `last_name`, `birth_date`, `gender`, `phone`, `address`, `neighborhood_id` | Identificatorios + domicilio | Identificar al paciente, evitar duplicados, contactarlo y georreferenciar el caso por barrio |
| `triages` | `symptoms` (texto libre), `vital_signs` (jsonb), prioridades MTS | **Sensible (salud)** | Clasificación de urgencia Manchester |
| `consultations` | `clinical_notes`, `diagnosis`, `prescription` | **Sensible (salud)** | Atención médica y cierre por diagnóstico presuntivo |
| `triage_audit_logs` | `override_reason`, prioridades, `user_id` | Sensible + trazabilidad del profesional | Auditoría médico-legal inmutable de reclasificaciones |
| `users` | `name`, `email`, `password` (hash), `role`, `two_factor_secret` (cifrado), `two_factor_recovery_codes` (cifrado), `deactivated_at` | Datos del personal | Autenticación 2FA, autorización RBAC y baja lógica |
| `sessions` | `user_id`, `ip_address`, `user_agent`, `payload` (cifrado) | Datos técnicos del personal | Sesión web |

### 4.2. Hub analítico (base `centinela_hub`) y capa pública/tiempo real
- **Hub analítico:** solo recibe el payload disociado del contrato §4.1 (`docs/specs/00_contracts.md`): `neighborhood_id`, `neighborhood_name`, `age_group`, `triage_priority`, `presumptive_diagnosis`, `symptoms_summary` (estrictamente catálogo cerrado), `temperature_c` (redondeada a `0,5 °C`), `recorded_at` (truncada a fecha), `caps_code` y `event_uuid`. **No recibe** DNI, nombre, apellido, teléfono, domicilio, fecha de nacimiento ni texto libre de síntomas.
- **Pantalla pública `/sala-de-espera` y eventos Reverb:** nunca consultan la tabla `patients` ni transmiten PII; solo exponen número de ticket (`TR-XXXXX`), posición en fila, nivel MTS, estado y espera estimada.

---

## 5. Flujo de datos

```text
 Paciente ──▶ Admisión (aviso art. 6 + alta: DNI, nombre, domicilio, barrio)
                │  ticket impreso: TR-XXXXX + iniciales + ***DNI (sin nombre ni DNI completo)
                ▼
          Enfermería (triage MTS: síntomas, signos vitales, prioridad)
                │  WebSocket Reverb (caps.clinical-queue / caps.waiting-room — 0 PII)
                ▼
          Médico (consultorio: notas, diagnóstico, receta, cierre)
                │  evento ConsultationCompleted
                ▼
   ┌──────────── NODO CAPS (red local HTTPS / Caddy TLS) ─────────┐
   │ AnonymizerService: lista blanca + catálogo cerrado síntomas  │
   │                    + fecha truncada + temperatura 0,5 °C     │
   │ outbox_telemetry_events (depurado > 30 d por telemetry:prune)│
   └──────────────────────┬───────────────────────────────────────┘
                          │ HTTPS + X-CAPS-Key (solo datos disociados)
                          ▼
   ┌──────────────── HUB ANALÍTICO ───────────────────────────────┐
   │ FastAPI (Pydantic extra="forbid")                            │
   │ base centinela_hub, sin acceso a la del CAPS                 │
   │ Random Forest ─▶ riesgo por barrio                           │
   └──────────────────────┬───────────────────────────────────────┘
                          │ nivel de riesgo agregado
                          ▼
          Dirección / médico / enfermería: dashboard y mapa con CAPS (solo agregados, 0 PII)
```

---

## 6. Matriz de controles verificados

| ID | Control | Norma / principio | Evidencia | Prueba automatizada | Estado |
| :--- | :--- | :--- | :--- | :--- | :---: |
| C-01 | Sin registro público: solo el Administrador crea cuentas desde `/personal` | Art. 9 · PbD "privacidad por defecto" | `routes/auth.php` (sin `register`), `app/Livewire/Admin/UserManagement.php` | `PersonalDataProtectionTest::test_no_existe_registro_publico_de_cuentas`, `tests/Feature/Admin/UserManagementTest.php` | Cumple |
| C-02 | Toda ruta con datos personales exige sesión verificada y 2FA activo | Art. 9 | `routes/web.php` (`auth`, `verified`, `ensure-2fa`, `ensure-password-changed`) | `test_un_visitante_sin_sesion_no_accede_a_datos`, `test_el_consultorio_exige_sesion` | Cumple |
| C-03 | Control de acceso por rol (RBAC, 5 roles incluido `Administrador del Sistema`) y baja lógica sin borrado físico | Arts. 9 y 10 · "necesidad de saber" | `app/Providers/AppServiceProvider.php`, `app/Enums/UserRole.php`, `users.deactivated_at` | `tests/Feature/Auth/RoleAccessTest.php`, `tests/Feature/Admin/UserManagementTest.php` | Cumple |
| C-04 | Contraseñas con hash bcrypt (12 rondas) y secretos 2FA cifrados nunca serializados | Art. 9 | `app/Models/User.php` (`$hidden`, casts `encrypted`), `BCRYPT_ROUNDS=12` | `test_las_contrasenas_se_guardan_con_hash_y_no_se_serializan` | Cumple |
| C-05 | Bloqueo por fuerza bruta en login y desafío 2FA (5 intentos, respuesta 429) | Art. 9 | `routes/auth.php` (`throttle:auth-login`, `throttle:two-factor`) | `test_el_login_se_bloquea_tras_cinco_intentos_fallidos`, `tests/Feature/Auth/TwoFactorAuthenticationTest.php` | Cumple |
| C-06 | Auditoría médico-legal inmutable de reclasificaciones (*Clinical Override*) en Eloquent y PostgreSQL | Art. 9 · Ley 26.529 art. 18 | `app/Models/TriageAuditLog.php`, migración `harden_triage_audit_logs_immutability` (`restrictOnDelete` + trigger `trg_triage_audit_logs_immutable`) | `tests/Feature/TriageAuditLogImmutableTest.php`, `tests/Feature/ClinicalOverrideAuditTest.php` | Cumple |
| C-07 | Borrado lógico de pacientes (no se pierden historias clínicas) | Ley 26.529 art. 18 | Migración `create_patients_table` (`softDeletes`) | `tests/Feature/Database/DatabaseMigrationsTest.php` | Cumple |
| C-08 | Dashboard epidemiológico con agregados por barrio, sin datos del paciente | Art. 4 (no excesivos) · PbD "minimización" | `app/Services/Epidemiology/NeighborhoodRiskSummary.php` | `test_el_dashboard_solo_muestra_agregados_sin_datos_del_paciente` (3 roles) | Cumple |
| C-09 | Logs de la aplicación sin datos identificatorios | Arts. 9 y 10 | Escaneo estático sobre `app/` | `test_ningun_log_de_la_aplicacion_incluye_datos_identificatorios` | Cumple |
| C-10 | Producción sin trazas de error, sesión cifrada, cookie segura HTTPS, logs en `warning` y sin clave demo en claro | Art. 9 | `deploy/caps/.env.prod.example`, `deploy/proxy/Caddyfile`, `database/seeders/DemoSeeder.php` | `test_la_configuracion_de_produccion_no_expone_errores_y_cifra_la_sesion`, `test_demo_seeder_aborta_en_produccion_sin_password_segura_propia` | Cumple |
| C-11 | Base del Hub aislada de la base clínica | Art. 11 · PbD "seguridad de extremo a extremo" | `docker/init-testing-db.sql` (`REVOKE ALL … FROM hub_user`), redes Docker aisladas | `tests/Feature/DeployProductionReadinessTest.php` | Cumple |
| C-12 | Disociación irreversible en telemetría (lista blanca, catálogo cerrado sin texto libre, fecha truncada y temp. `0,5 °C`) | Art. 2 y art. 11 inc. 3 e | `app/Services/Telemetry/AnonymizerService.php` (`ALLOWED_SYMPTOM_CODES`) | `tests/Unit/Services/AnonymizerServiceTest.php` | Cumple |
| C-13 | El Hub rechaza cualquier campo fuera del contrato (422) | Art. 11 inc. 3 e | `backend_analytics/schemas/telemetry.py` (`extra="forbid"`) | `backend_analytics/tests/test_telemetry_api.py` | Cumple |
| C-14 | Backups cifrados AES-256-CBC (PBKDF2 600.000 iter.), `chmod 600` y retención de 14 días | Art. 9 · Res. AAIP 47/2018 | `deploy/scripts/backup-db.sh` (`openssl enc -aes-256-cbc -pbkdf2 -iter 600000`) | `PersonalDataProtectionTest::test_el_script_de_backup_exige_cifrado_aes256_y_permisos_restringidos` | Cumple |
| C-15 | API geoespacial (`/api/v1/geo/neighborhoods` y `/api/v1/geo/health-centers`) exige sesión y rol, con cero PII | Arts. 4 y 9 | `routes/api.php` (`auth` + `can:view-epidemiology`) | `tests/Feature/Geo/GeoSpatialNeighborhoodsApiTest.php`, `tests/Feature/Geo/HealthCentersApiTest.php` | Cumple |
| C-16 | Autenticación de doble factor (2FA TOTP RFC 6238) obligatoria en los 5 roles con QR SVG local offline y anti-replay | Art. 9 · Res. AAIP 47/2018 | `app/Services/Auth/TotpService.php`, `app/Http/Middleware/EnsureTwoFactorIsVerified.php` | `tests/Feature/Auth/TwoFactorAuthenticationTest.php`, `tests/Unit/Services/TotpServiceTest.php` | Cumple |
| C-17 | Pantalla pública `/sala-de-espera` y eventos WebSocket Reverb estrictamente sin PII | Arts. 4, 9 y 10 | `app/Livewire/WaitingRoom/WaitingRoomDisplay.php`, `app/Events/ClinicalQueueUpdated.php` | `tests/Feature/WaitingRoom/WaitingRoomDisplayTest.php`, `tests/Feature/Realtime/WebSocketBroadcastTest.php` | Cumple |
| C-18 | Ticket de triage anonimizado (iniciales + últimos 3 dígitos DNI), aviso art. 6 en admisión y depuración programada de Outbox enviado | Arts. 4 inc. 7, 6 y 9 | `app/Livewire/Triage/PrintTicket.php`, `resources/views/livewire/patients/create-patient.blade.php`, `app/Console/Commands/PruneSentTelemetryCommand.php` | `tests/Feature/Triage/PrintTicketTest.php`, `tests/Feature/Telemetry/PruneSentTelemetryCommandTest.php`, `PersonalDataProtectionTest` | Cumple |

### 6.1. Contraste con los 7 principios de Privacy by Design

| Principio | Cómo lo aplica Centinela | Brecha remanente |
| :--- | :--- | :--- |
| 1. Proactivo, no reactivo | Contratos congelados (`00_contracts.md`), cierre de registro público (`H-01`), validaciones estrictas en producción (`H-02`) y pruebas de cumplimiento en CI | — |
| 2. Privacidad por defecto | Rol mínimo por ruta (5 roles), 2FA obligatorio, dashboard/mapa/sala de espera sin PII y ticket impreso anonimizado (`H-10`) | — |
| 3. Privacidad embebida en el diseño | Arquitectura *Edge-to-Hub*, catálogo cerrado sin texto libre (`H-06`) y generalización de cuasi-identificadores (`H-07`) | — |
| 4. Funcionalidad total (suma positiva) | Vigilancia epidemiológica, sala de espera en vivo y WebSockets operativos sin exponer datos identificatorios | — |
| 5. Seguridad de extremo a extremo | Hash bcrypt, 2FA TOTP, HTTPS/TLS interno en Caddy (`H-03`), backups cifrados AES-256 (`H-05`), auditoría inmutable en PostgreSQL (`H-11`) y base del Hub aislada | — |
| 6. Visibilidad y transparencia | Auditoría inmutable de reclasificaciones, aviso informativo art. 6 en admisión (`H-09`), este informe y pruebas públicas en CI | Inscripción formal ante AAIP y cartelera física en el CAPS (organizativo, `H-09`) |
| 7. Respeto por el titular | Datos de contacto restringidos por rol, depuración automática de telemetría ya enviada (`H-08`) | Formalización institucional de retención de 10 años y circuito de atención ARCO (organizativo, `H-08`) |

---

## 7. Hallazgos

### H-01 · Registro público de cuentas con acceso al padrón — **Alta — Resuelto**
- **Descripción:** la ruta `/register` del kit de autenticación seguía habilitada y creaba cuentas con rol `admission`.
- **Remediación aplicada:** se eliminaron las rutas `register`, `RegisteredUserController` y la vista de registro; la raíz `/` redirige directamente al login (`/ingresar`) y la gestión de cuentas se centralizó en `/personal` exclusivamente para `Administrador del Sistema` (PR #38).
- **Verificación:** `PersonalDataProtectionTest::test_no_existe_registro_publico_de_cuentas` y `UserManagementTest`.

### H-02 · Contraseña por defecto de las cuentas demo publicada en el repositorio — **Alta — Resuelto**
- **Descripción:** `DemoSeeder` aceptaba una contraseña fija por defecto presente también en `deploy/caps/.env.prod.example`, sin forzar cambio inicial.
- **Remediación aplicada:**
  1. `database/seeders/DemoSeeder.php` aborta con `RuntimeException` cuando `APP_ENV=production` y `CENTINELA_DEMO_PASSWORD` está vacía, coincide con el valor de ejemplo (`CentinelaDemo2026!`), comienza con `REEMPLAZAR_POR_` o tiene menos de 12 caracteres.
  2. Al ejecutarse en producción, marca `must_change_password = true` en todas las cuentas creadas para exigir renovación inmediata al primer ingreso (`/cambiar-contrasena`).
  3. Se reemplazó la contraseña literal en `deploy/caps/.env.prod.example` por el placeholder `REEMPLAZAR_POR_PASSWORD_INICIAL_SEGURA` (bloqueado automáticamente por `deploy/scripts/deploy.sh`).
- **Verificación:** `PersonalDataProtectionTest::test_demo_seeder_aborta_en_produccion_sin_password_segura_propia` y `test_la_configuracion_de_produccion_no_expone_errores_y_cifra_la_sesion`.

### H-03 · Tráfico sin cifrar en la red local — **Media — Resuelto**
- **Descripción:** el proxy Caddy y `.env.prod.example` usaban `http://` y `SESSION_SECURE_COOKIE=false` por defecto.
- **Remediación aplicada:**
  1. `deploy/proxy/Caddyfile` y `deploy/proxy/.env.example` configuran HTTPS por defecto mediante `tls {$CADDY_TLS:internal}` (CA interna de Caddy para red local del CAPS o correo ACME Let's Encrypt en VPS) y cabecera `Strict-Transport-Security`.
  2. `deploy/caps/.env.prod.example` activa `SESSION_SECURE_COOKIE=true`, `APP_URL=https://...`, `CENTINELA_HUB_URL=https://...` y WebSockets seguros (`VITE_REVERB_SCHEME=https`, `VITE_REVERB_PORT=443`).
- **Verificación:** `PersonalDataProtectionTest::test_la_configuracion_de_produccion_exige_https_y_cookie_segura`.

### H-04 · Borrado de la propia cuenta del personal — **Media — Resuelto**
- **Descripción:** `DELETE /profile` permitía que el personal intentara eliminar su propia cuenta con riesgo de error 500 por integridad referencial o pérdida de trazabilidad médico-legal.
- **Remediación aplicada:** se eliminó completamente el módulo «Mi perfil» (`/perfil` y `/profile` devuelven `404`), reemplazándolo por la **baja lógica** (`users.deactivated_at`) y revocación inmediata de sesiones gestionada exclusivamente por `Administrador del Sistema` en `/personal` (PR #38).
- **Verificación:** `PersonalDataProtectionTest::test_no_existe_autoedicion_ni_autoeliminacion_de_perfil_hallazgo_h04` y `UserManagementTest`.

### H-05 · Copias de respaldo sin cifrar — **Media — Resuelto**
- **Descripción:** `deploy/scripts/backup-db.sh` comprimía los volcados de PostgreSQL sin cifrado criptográfico.
- **Remediación aplicada:** `deploy/scripts/backup-db.sh` exige `BACKUP_PASSPHRASE_FILE` (recomendado con permisos `600`) o `BACKUP_PASSPHRASE`, cifra el flujo `pg_dump | gzip` con `openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt` generando archivos `.sql.gz.enc` con `chmod 600`, aborta en modo fail-closed si falta la clave, depura respaldos antiguos y documenta el procedimiento de descifrado y restauración.
- **Verificación:** `PersonalDataProtectionTest::test_el_script_de_backup_exige_cifrado_aes256_y_permisos_restringidos`.

### H-06 · Texto libre de síntomas en la telemetría — **Media — Resuelto**
- **Descripción:** cuando un triage no tenía discriminadores, `AnonymizerService` derivaba `symptoms_summary` del texto libre `triages.symptoms`, con riesgo de filtrar nombres de terceros o teléfonos cortos.
- **Remediación aplicada:** `AnonymizerService::sanitizeSymptomsSummary()` dejó de leer `triages.symptoms` por completo (se eliminó `stripPatientIdentifiers()`). Ahora solo emite códigos del catálogo cerrado `ALLOWED_SYMPTOM_CODES` (discriminadores oficiales MTS e indicadores fisiológicos derivados exclusivamente de signos vitales numéricos) o `'sin_discriminadores_registrados'`.
- **Verificación:** `AnonymizerServiceTest::test_catalogo_cerrado_nunca_filtra_texto_libre_ni_nombres_de_terceros_h06`.

### H-07 · Cuasi-identificadores en la telemetría — **Baja — Resuelto**
- **Descripción:** `recorded_at` incluía hora exacta al segundo y `temperature_c` se enviaba con décima exacta.
- **Remediación aplicada:** `AnonymizerService::buildPayload()` trunca `recorded_at` a granularidad diaria (`startOfDay()->toIso8601String()`, ej. `2026-11-24T00:00:00-03:00`, compatible con FastAPI Pydantic) y `normalizeTemperature()` redondea la temperatura a intervalos de `0,5 °C`.
- **Verificación:** `AnonymizerServiceTest::test_generaliza_cuasi_identificadores_fecha_diaria_y_temperatura_media_decima_h07`.

### H-08 · Política de conservación y procedimiento de derechos del titular — **Media — Resuelto técnico / Pendiente organizativo**
- **Resuelto en software:** se incorporó el comando Artisan `telemetry:prune-sent --days=30` (`app/Console/Commands/PruneSentTelemetryCommand.php`), programado diariamente a las `03:30` en `routes/console.php`, que elimina únicamente eventos Outbox en estado `sent` mayores a 30 días sin afectar los eventos `pending` o `failed` (resiliencia Offline-First). Verificado por `PruneSentTelemetryCommandTest`.
- **Pendiente organizativo (autoridad sanitaria):** formalizar la política institucional de conservación de 10 años de la historia clínica local (Ley 26.529 art. 18) y designar al responsable y circuito administrativo para tramitar pedidos ARCO (arts. 14 a 16).

### H-09 · Inscripción de la base y deber de información al paciente — **Media — Resuelto técnico / Pendiente organizativo**
- **Resuelto en software:** la pantalla de admisión `/pacientes/nuevo` (`resources/views/livewire/patients/create-patient.blade.php`) incorpora un aviso visible del art. 6 de la Ley N.º 25.326 informando finalidad clínica, resguardo local bajo secreto profesional (Ley N.º 26.529), disociación epidemiológica y ejercicio de derechos ante la Dirección del CAPS. Verificado por `PersonalDataProtectionTest`.
- **Pendiente organizativo (autoridad sanitaria):** tramitar la inscripción de la base ante la AAIP (art. 21) y exhibir la cartelera informativa física en la mesa de entrada del CAPS.

### H-10 · Ticket impreso con nombre completo y DNI — **Baja — Resuelto**
- **Descripción:** el ticket de triage imprimía el nombre completo y el DNI íntegro del paciente.
- **Remediación aplicada:** `PrintTicket` y `resources/views/livewire/triage/ticket-modal.blade.php` imprimen ahora el número de turno (`TR-XXXXX`), las **iniciales** del paciente (ej. `M. R.`) y únicamente los **últimos 3 dígitos del DNI** (ej. `***789`).
- **Verificación:** `PrintTicketTest::test_el_ticket_anonimiza_nombre_en_iniciales_y_dni_en_ultimos_tres_digitos_h10`.

### H-11 · Borrado físico en cascada en `triage_audit_logs` — **Baja — Resuelto**
- **Descripción:** la clave foránea `triage_audit_logs.triage_id` usaba `cascadeOnDelete`, por lo que un `DELETE` directo en base de datos sobre `triages` habría eliminado la auditoría.
- **Remediación aplicada:** la migración `2026_12_07_000002_harden_triage_audit_logs_immutability` reemplaza la clave foránea por `restrictOnDelete` y crea el trigger PostgreSQL `trg_triage_audit_logs_immutable` (`BEFORE UPDATE OR DELETE ON triage_audit_logs`) que rechaza cualquier mutación directa en SQL.
- **Verificación:** `TriageAuditLogImmutableTest` y `ClinicalOverrideAuditTest`.

### H-12 · Cabeceras de seguridad incompletas — **Baja — Resuelto (endurecimiento OWASP)**
- **Remediación aplicada:** `app/Http/Middleware/SecurityHeadersMiddleware.php` agrega CSP, `X-Frame-Options`, `Permissions-Policy` y HSTS sobre HTTPS (complementado ahora con `H-03` en Caddy). Verificado por `tests/Feature/Security/SecurityHeadersMiddlewareTest.php`.

### H-13 · Duración de sesión en equipos compartidos de CAPS — **Baja — Riesgo aceptado con control compensatorio**
- **Decisión operativa documentada:** en un CAPS con turnos de guardia, exigir reautenticación cada 30 minutos con código 2FA demora el registro de pacientes urgentes. Por acuerdo del equipo (PR #38), se estableció `SESSION_LIFETIME=480` (turno de 8 horas) compensado por **2FA TOTP RFC 6238 obligatorio en todos los roles** y cierre manual de sesión en la barra lateral y superior al cambiar de operador. El cambio de política queda configurable por variable de entorno sin modificar código si la autoridad sanitaria requiere un umbral más breve.

---

## 8. Plan de remediación y estado actual

| Prioridad | Hallazgo | Acción | Responsable | Estado |
| :---: | :--- | :--- | :--- | :---: |
| 1 | H-01 | Eliminación de registro público y gestión de cuentas en `/personal` | Equipo | **Resuelto** |
| 2 | H-02 | Guard en `DemoSeeder`, `must_change_password` en producción y retiro de clave de `.env.prod.example` | Equipo | **Resuelto** |
| 3 | H-03 | HTTPS local (`tls internal` / Let's Encrypt) en Caddy y `SESSION_SECURE_COOKIE=true` | Equipo | **Resuelto** |
| 4 | H-04 | Eliminación de `/perfil` y baja lógica de personal en `/personal` | Equipo | **Resuelto** |
| 5 | H-05 | Cifrado AES-256-CBC (PBKDF2) obligatorio en `backup-db.sh` | Equipo | **Resuelto** |
| 6 | H-06, H-07 | Catálogo cerrado de síntomas, fecha truncada a día y temperatura `0,5 °C` | Equipo | **Resuelto** |
| 7 | H-10, H-11, H-12 | Ticket con iniciales/`***DNI`, `restrictOnDelete` + trigger PostgreSQL y cabeceras OWASP | Equipo | **Resuelto** |
| 8 | H-13 | Sesión de guardia 8 h compensada por 2FA TOTP obligatorio en los 5 roles | Equipo | **Aceptado (compensado)** |
| 9 | H-08, H-09 | Depuración Outbox (`telemetry:prune-sent`) y aviso art. 6 en UI listos; resta formalización de retención 10 años, procedimiento ARCO e inscripción AAIP | Dirección del CAPS / autoridad sanitaria | **Técnico resuelto · Organizativo pendiente** |

---

## 9. Verificaciones periódicas de la telemetría y la API geoespacial

Repetir antes de cada entrega y después de cualquier cambio en la telemetría o el Hub:

1. `docker compose exec app php artisan test --filter="Compliance|Anonymizer|Telemetry|PruneSentTelemetry"` en verde.
2. `docker compose exec hub_analytics pytest` en verde, incluido el rechazo 422 de cada clave identificatoria.
3. Inspeccionar en `outbox_telemetry_events.payload` de una consulta real de prueba que `symptoms_summary` contenga solo códigos del catálogo cerrado, `recorded_at` termine en `T00:00:00-03:00` y no aparezca ningún fragmento identificatorio.
4. Confirmar que `GET /api/v1/geo/neighborhoods` y `GET /api/v1/geo/health-centers` responden 401 sin sesión y no exponen PII.
5. Revisar que `laravel.log` y los logs del Hub no contengan payloads completos ni datos identificatorios.

---

## 10. Cómo reproducir la verificación

```bash
docker compose exec app php artisan test --filter=PersonalDataProtectionTest
docker compose exec app php artisan test --filter=AnonymizerServiceTest
docker compose exec app php artisan test --filter=TriageAuditLogImmutableTest
docker compose exec app php artisan test --filter=PruneSentTelemetryCommandTest
docker compose exec app php artisan test --filter=PrintTicketTest
docker compose exec app php artisan test --filter=RoleAccessTest
```

Las pruebas de cumplimiento corren en cada Pull Request dentro del workflow de CI (`.github/workflows/ci.yml`), por lo que cualquier regresión en los controles C-01 a C-18 bloquea la integración.
