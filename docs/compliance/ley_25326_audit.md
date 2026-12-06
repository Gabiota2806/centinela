# Auditoría de Protección de Datos Personales — Ley N° 25.326 y Privacy by Design

| Campo | Valor |
| :--- | :--- |
| **Sistema** | Centinela — Triage Digital y Alerta Temprana Epidemiológica para CAPS |
| **Versión auditada** | Rama `develop` al 28/11/2026 (`c505918`) más la rama de esta auditoría. Incluye la telemetría anonimizada con Outbox, la API geoespacial e inferencia y el endurecimiento OWASP |
| **Tipo de auditoría** | Técnica (código, configuración y despliegue). **No constituye dictamen jurídico**: la interpretación legal debe validarla la asesoría letrada de la autoridad sanitaria |
| **Responsable** | Valeria Budiño |
| **Fecha** | 28/11/2026 |

---

## 1. Resumen ejecutivo

Centinela trata **datos personales y datos sensibles de salud** (Ley 25.326, art. 2) de pacientes de un CAPS. La arquitectura *Edge-to-Hub* cumple el principio central del diseño: **los datos identificatorios no salen del nodo local** y al Hub analítico solo viaja información **disociada** (art. 11 inc. 3 e).

La auditoría verificó 15 controles con evidencia en código y pruebas automatizadas, y registró **13 hallazgos**:

| Severidad | Cantidad | Resueltos | Pendientes |
| :--- | :---: | :---: | :---: |
| Alta | 2 | 1 | 1 |
| Media | 7 | 0 | 7 |
| Baja | 4 | 1 | 3 |

El hallazgo más grave (**H-01, registro público de cuentas con acceso al padrón de pacientes**) quedó **corregido y cubierto por pruebas**. El otro hallazgo alto (**H-02, contraseña por defecto de las cuentas demo publicada en el repositorio**) debe resolverse antes de cualquier despliegue con datos reales.

**Veredicto:** el sistema es **apto para demostración y piloto con datos ficticios**. Para operar con datos reales de pacientes deben cerrarse H-02, H-03, H-08 y H-09 (ver §7, plan de remediación).

---

## 2. Alcance y metodología

### 2.1. Alcance
- **Nodo CAPS (Laravel 13 + Livewire 4 + PostgreSQL 18/PostGIS):** modelos, rutas, autorización, vistas, logs, sesiones y configuración de producción (`deploy/caps/`).
- **Hub analítico (FastAPI):** esquema de ingesta, inferencia y aislamiento de base de datos (`backend_analytics/`).
- **Despliegue:** proxy Caddy, scripts de backup y semillas de datos (`deploy/`, `database/seeders/`).

Fuera de alcance: seguridad física del servidor del CAPS, red del Ministerio y pruebas de penetración activas. El endurecimiento OWASP (cabeceras CSP/HSTS y límites de intentos) tiene su propio informe en `docs/security/owasp_audit.md`; aquí solo se cita donde protege datos personales.

### 2.2. Metodología
1. **Inventario** de datos personales por tabla y columna, directamente desde el esquema de PostgreSQL (`information_schema.columns`).
2. **Mapeo de flujos**: dónde se recolecta, quién lo ve, dónde se almacena y qué sale del nodo.
3. **Matriz de controles** contrastada con los artículos aplicables de la Ley 25.326, la Ley 26.529 y los 7 principios de *Privacy by Design* (Cavoukian, 2009).
4. **Verificación con evidencia**: cada control cita archivo y línea, y siempre que fue posible una **prueba automatizada** que falla si el control se rompe (`tests/Feature/Compliance/PersonalDataProtectionTest.php`).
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
| `users` | `name`, `email`, `password` (hash), `role` | Datos del personal | Autenticación y autorización |
| `sessions` | `user_id`, `ip_address`, `user_agent`, `payload` | Datos técnicos del personal | Sesión web |

### 4.2. Hub analítico (base `centinela_hub`)
Solo recibe el payload disociado del contrato §4.1 (`docs/specs/00_contracts.md`): `neighborhood_id`, `neighborhood_name`, `age_group`, `triage_priority`, `presumptive_diagnosis`, `symptoms_summary`, `temperature_c`, `recorded_at`, `caps_code` y `event_uuid`. **No recibe** DNI, nombre, apellido, teléfono, domicilio ni fecha de nacimiento.

---

## 5. Flujo de datos

```text
 Paciente ──▶ Admisión (alta: DNI, nombre, domicilio, barrio)
                │
                ▼
          Enfermería (triage MTS: síntomas, signos vitales, prioridad)
                │
                ▼
          Médico (consultorio: notas, diagnóstico, receta, cierre)
                │  evento ConsultationCompleted
                ▼
   ┌──────────── NODO CAPS (red local) ─────────────┐
   │ AnonymizerService: lista blanca + grupo etario │
   │ outbox_telemetry_events (payload disociado)    │
   └──────────────────────┬─────────────────────────┘
                          │ HTTP + X-CAPS-Key (solo datos disociados)
                          ▼
   ┌──────────────── HUB ANALÍTICO ─────────────────┐
   │ FastAPI (Pydantic extra="forbid")              │
   │ base centinela_hub, sin acceso a la del CAPS   │
   │ Random Forest ─▶ riesgo por barrio             │
   └──────────────────────┬─────────────────────────┘
                          │ nivel de riesgo agregado
                          ▼
          Dirección / médico / enfermería: dashboard y mapa (solo agregados por barrio)
```

---

## 6. Matriz de controles verificados

| ID | Control | Norma / principio | Evidencia | Prueba automatizada | Estado |
| :--- | :--- | :--- | :--- | :--- | :---: |
| C-01 | Sin registro público: solo el CAPS crea cuentas | Art. 9 · PbD "privacidad por defecto" | `routes/auth.php` (rutas `register` eliminadas) | `PersonalDataProtectionTest::test_no_existe_registro_publico_de_cuentas`, `test_la_raiz_redirige_al_login_y_no_ofrece_registrarse` | Cumple |
| C-02 | Toda ruta con datos exige sesión | Art. 9 | `routes/web.php:11-47` (`auth`, `verified`) | `test_un_visitante_sin_sesion_no_accede_a_datos` (7 rutas), `test_el_consultorio_exige_sesion` | Cumple |
| C-03 | Control de acceso por rol (RBAC, 4 roles) | Arts. 9 y 10 · "necesidad de saber" | `app/Providers/AppServiceProvider.php:26-55` | `tests/Feature/Auth/RoleAccessTest.php` (matriz rol × ruta) | Cumple |
| C-04 | Contraseñas con hash bcrypt (12 rondas) y nunca serializadas | Art. 9 | `app/Models/User.php:16` y `:31`; `BCRYPT_ROUNDS=12` | `test_las_contrasenas_se_guardan_con_hash_y_no_se_serializan` | Cumple |
| C-05 | Bloqueo por fuerza bruta en el login (5 intentos por cuenta e IP, respuesta 429) | Art. 9 | `routes/auth.php` (`throttle:auth-login`) y `app/Providers/AppServiceProvider.php` | `test_el_login_se_bloquea_tras_cinco_intentos_fallidos` | Cumple |
| C-06 | Auditoría médico-legal inmutable de reclasificaciones (*Clinical Override*) | Art. 9 · Ley 26.529 art. 18 | `app/Models/TriageAuditLog.php:37-43` (bloquea `update`/`delete`) | `tests/Feature/TriageAuditLogImmutableTest.php` | Cumple |
| C-07 | Borrado lógico de pacientes (no se pierden historias clínicas) | Ley 26.529 art. 18 | Migración `create_patients_table` (`softDeletes`) | — | Cumple |
| C-08 | Dashboard epidemiológico con agregados por barrio, sin datos del paciente | Art. 4 (no excesivos) · PbD "minimización" | `app/Services/Epidemiology/NeighborhoodRiskSummary.php` | `test_el_dashboard_solo_muestra_agregados_sin_datos_del_paciente` (3 roles) | Cumple |
| C-09 | Logs de la aplicación sin datos identificatorios | Arts. 9 y 10 | `Log::warning` en `FetchDailyWeatherCommand` y `EpidemiologySettings` | `test_ningun_log_de_la_aplicacion_incluye_datos_identificatorios` (escaneo de `app/`) | Cumple |
| C-10 | Producción sin trazas de error en pantalla, sesión cifrada, logs en `warning` | Art. 9 | `deploy/caps/.env.prod.example` | `test_la_configuracion_de_produccion_no_expone_errores_y_cifra_la_sesion` | Cumple |
| C-11 | Base del Hub aislada de la base clínica | Art. 11 · PbD "seguridad de extremo a extremo" | `docker/init-testing-db.sql:24-25` (`REVOKE ALL … FROM hub_user`) | — | Cumple |
| C-12 | Disociación irreversible en la telemetría (lista blanca + grupo etario) | Art. 2 y art. 11 inc. 3 e | `app/Services/Telemetry/AnonymizerService.php` | `tests/Unit/Services/AnonymizerServiceTest.php` | Cumple (con observaciones H-06 y H-07) |
| C-13 | El Hub rechaza cualquier campo fuera del contrato (422) | Art. 11 inc. 3 e | `backend_analytics/schemas/telemetry.py:32` (`extra="forbid"`) | `backend_analytics/tests/test_telemetry_api.py` | Cumple |
| C-15 | La API geoespacial exige sesión y rol, y solo devuelve agregados por barrio | Arts. 4 y 9 | `routes/api.php` (`auth` + `can:view-epidemiology`) | `tests/Feature/Geo/GeoSpatialNeighborhoodsApiTest.php` | Cumple |
| C-14 | Backups con permisos restringidos y retención acotada | Art. 9 · Res. AAIP 47/2018 | `deploy/scripts/backup-db.sh:13` y `:41` (`chmod 600`, 14 días) | — | Cumple parcialmente (ver H-05) |

### 6.1. Contraste con los 7 principios de Privacy by Design

| Principio | Cómo lo aplica Centinela | Brecha |
| :--- | :--- | :--- |
| 1. Proactivo, no reactivo | Contratos congelados (`00_contracts.md`) que definen la disociación antes de escribir código; pruebas de cumplimiento en CI | Faltaba verificar el registro público (H-01, ya corregido) |
| 2. Privacidad por defecto | Rol mínimo por ruta; dashboard solo con agregados; sin registro abierto | Cuentas demo con contraseña conocida (H-02) |
| 3. Privacidad embebida en el diseño | Arquitectura *Edge-to-Hub*: los identificatorios nunca salen del nodo | — |
| 4. Funcionalidad total (suma positiva) | La vigilancia epidemiológica funciona con datos disociados, sin sacrificar la atención | — |
| 5. Seguridad de extremo a extremo | Hash de contraseñas, sesión cifrada, auditoría inmutable, base del Hub aislada | Sin HTTPS en red local (H-03); backups sin cifrar (H-05) |
| 6. Visibilidad y transparencia | Auditoría de reclasificaciones; este informe; pruebas públicas en el repositorio | Falta aviso informativo al paciente (H-09) |
| 7. Respeto por el titular | Datos de contacto solo visibles para admisión, enfermería y dirección | Falta procedimiento de acceso, rectificación y supresión (H-08) |

---

## 7. Hallazgos

### H-01 · Registro público de cuentas con acceso al padrón — **Alta — Resuelto**
- **Descripción:** la ruta `/register` del kit de autenticación seguía habilitada. Toda cuenta nueva tomaba el rol por defecto `admission` (`users.role`) y, como el modelo `User` no implementa `MustVerifyEmail`, el middleware `verified` no frenaba el acceso.
- **Impacto:** cualquier persona conectada a la red del CAPS podía crearse un usuario y consultar el padrón `/pacientes` (DNI, nombre, teléfono y domicilio) o dar de alta pacientes. Contradice los arts. 9 y 10.
- **Remediación aplicada:** se eliminaron las rutas `register`, el controlador `RegisteredUserController` y la vista de registro. Las cuentas del personal se crean por *seeders*. La ruta raíz (`/`) redirige directamente al login sin enlace de registro.
- **Verificación:** `test_no_existe_registro_publico_de_cuentas` comprueba que GET y POST devuelven 404 y que no se crea el usuario.
- **Pendiente asociado:** pantalla de gestión de usuarios para dirección, planificada para un próximo sprint.

### H-02 · Contraseña por defecto de las cuentas demo publicada en el repositorio — **Alta — Pendiente**
- **Descripción:** `database/seeders/DemoSeeder.php` crea las cuatro cuentas (admisión, enfermería, médico y dirección) con `CENTINELA_DEMO_PASSWORD` o, si falta, con un valor fijo. El mismo valor figura en `deploy/caps/.env.prod.example:54`. `deploy/scripts/deploy.sh --seed-demo` ejecuta el seeder en producción y no se fuerza el cambio de contraseña.
- **Impacto:** con H-01 resuelto, los seeders son la única vía de alta. Un despliegue que no cambie la variable deja las cuatro cuentas, incluida la de dirección, con una contraseña pública.
- **Remediación propuesta:** que `DemoSeeder` aborte en `APP_ENV=production` si la variable falta o coincide con el valor de ejemplo, quitar el valor real del `.env.prod.example` y exigir el cambio de contraseña en el primer ingreso.

### H-03 · Tráfico sin cifrar en la red local — **Media — Pendiente**
- **Descripción:** el proxy (`deploy/proxy/Caddyfile`) se configura con `http://` en la red local y `SESSION_SECURE_COOKIE=false` (`deploy/caps/.env.prod.example:33`).
- **Impacto:** credenciales y datos de pacientes viajan en claro por el wifi o la LAN del CAPS.
- **Remediación propuesta:** habilitar `tls internal` en Caddy (certificado de una CA local instalada en los equipos del CAPS) o un dominio con Let's Encrypt, y activar `SESSION_SECURE_COOKIE=true`.

### H-04 · Borrado de la propia cuenta del personal — **Media — Pendiente**
- **Descripción:** `DELETE /profile` (`routes/web.php:47`) permite que cualquier usuario borre su cuenta. Si el usuario ya registró triages, consultas o reclasificaciones, las claves foráneas `restrictOnDelete` impiden el borrado: la sesión ya se cerró y el usuario recibe un error 500.
- **Impacto:** error no controlado y, si se relajaran las claves, pérdida de trazabilidad médico-legal de quién atendió a cada paciente.
- **Remediación propuesta:** reemplazar el borrado por la **baja lógica** (desactivar la cuenta), gestionada por dirección dentro de la pantalla de usuarios del próximo sprint.

### H-05 · Copias de respaldo sin cifrar — **Media — Pendiente**
- **Descripción:** `deploy/scripts/backup-db.sh` genera `pg_dump | gzip` con permisos 600, pero sin cifrado.
- **Impacto:** quien obtenga el archivo, por ejemplo desde un disco externo o una copia fuera del servidor, accede a toda la base clínica.
- **Remediación propuesta:** cifrar el respaldo (`gpg --symmetric` o `age`) con la clave custodiada por dirección, y documentar la restauración.

### H-06 · Texto libre de síntomas en la telemetría — **Media — Pendiente**
- **Descripción:** si el triage no tiene discriminadores, `AnonymizerService::sanitizeSymptomsSummary()` usa el texto libre `triages.symptoms`. `stripPatientIdentifiers()` elimina los datos del **propio paciente** y las secuencias de 5 o más dígitos, pero no los nombres de **terceros** ("vive con su hija Carla") ni teléfonos escritos en grupos cortos ("3704 55 1199").
- **Impacto:** un dato identificatorio residual podría llegar al Hub y romper la disociación del art. 11 inc. 3 e.
- **Remediación propuesta:** enviar al Hub solo **códigos de un catálogo cerrado** de síntomas y discriminadores MTS, nunca derivados de texto libre.

### H-07 · Cuasi-identificadores en la telemetría — **Baja — Pendiente**
- **Descripción:** el payload combina barrio, grupo etario, diagnóstico, temperatura y `recorded_at` con precisión de segundos.
- **Impacto:** en barrios con pocos casos, esa combinación podría permitir reidentificar a una persona cruzándola con otra fuente.
- **Remediación propuesta:** truncar `recorded_at` a la fecha (o a la semana epidemiológica, que es la unidad del modelo) y redondear la temperatura a 0,5 °C.

### H-08 · Sin política de conservación ni procedimiento de derechos del titular — **Media — Pendiente (organizativo)**
- **Descripción:** no hay plazo de conservación definido, ni depuración de `outbox_telemetry_events` ya enviados, ni un procedimiento para atender pedidos de acceso, rectificación o supresión (arts. 4 inc. 7, 14 y 16).
- **Remediación propuesta:** definir con la autoridad sanitaria la conservación mínima de 10 años de la historia clínica (Ley 26.529 art. 18), depurar los eventos Outbox enviados después de un período acotado, y documentar quién recibe y responde los pedidos y en qué plazo.

### H-09 · Inscripción de la base y deber de información al paciente — **Media — Pendiente (organizativo)**
- **Descripción:** la base de pacientes debe inscribirse ante la AAIP (art. 21), y el paciente debe ser informado de la finalidad y de sus derechos (art. 6). Son obligaciones del responsable de la base (el CAPS o el Ministerio), no del software.
- **Remediación propuesta:** tramitar la inscripción y colocar un aviso informativo en admisión. El sistema puede mostrar el texto del aviso en la pantalla de alta de pacientes.

### H-10 · Ticket impreso con nombre completo y DNI — **Baja — Pendiente**
- **Descripción:** el ticket de triage (`resources/views/livewire/triage/ticket-modal.blade.php:57` y `:61`) imprime el nombre completo y el DNI.
- **Impacto:** un ticket olvidado en la sala de espera expone la identidad del paciente y su prioridad clínica.
- **Remediación propuesta:** imprimir número de turno, iniciales y los últimos 3 dígitos del DNI.

### H-11 · El borrado físico en cascada eludiría la inmutabilidad de la auditoría — **Baja — Pendiente**
- **Descripción:** `triage_audit_logs.triage_id` es `cascadeOnDelete` (migración `create_triage_audit_logs_table:19`). La inmutabilidad se aplica en Eloquent, pero un `DELETE` directo en la base sobre un triage borraría su auditoría.
- **Impacto:** hoy no existe un camino desde la interfaz, porque los pacientes usan borrado lógico. El riesgo se limita a operaciones manuales en la base.
- **Remediación propuesta:** cambiar a `restrictOnDelete` y agregar un *trigger* de PostgreSQL que rechace `UPDATE` y `DELETE` sobre `triage_audit_logs`.

### H-12 · Cabeceras de seguridad incompletas — **Baja — Resuelto (endurecimiento OWASP)**
- **Descripción:** el proxy Caddy agregaba `X-Content-Type-Options`, `X-Frame-Options` y `Referrer-Policy`, pero no `Content-Security-Policy` ni `Strict-Transport-Security`.
- **Remediación aplicada:** `app/Http/Middleware/SecurityHeadersMiddleware.php` agrega CSP, `X-Frame-Options`, `Permissions-Policy` y HSTS (este último solo sobre HTTPS, por lo que depende de H-03). Verificado por `tests/Feature/Security/SecurityHeadersMiddlewareTest.php`.

### H-13 · Sesión de 120 minutos en equipos compartidos — **Baja — Pendiente**
- **Descripción:** `SESSION_LIFETIME=120` y `SESSION_EXPIRE_ON_CLOSE=false`. En un CAPS los equipos de admisión y triage suelen ser compartidos.
- **Remediación propuesta:** reducir la inactividad a 30 minutos y expirar la sesión al cerrar el navegador.

---

## 8. Plan de remediación priorizado

| Prioridad | Hallazgo | Acción | Responsable sugerido | Momento |
| :---: | :--- | :--- | :--- | :--- |
| 1 | H-02 | Contraseña obligatoria y distinta del ejemplo para las cuentas demo en producción | Despliegue | Antes de cualquier uso con datos reales |
| 2 | H-03 | HTTPS en la red local y cookie de sesión segura | Despliegue | Antes de cualquier uso con datos reales |
| 3 | H-06, H-07 | Catálogo cerrado de síntomas y fechas truncadas en la telemetría | Telemetría | Antes del piloto |
| 4 | H-08, H-09 | Política de conservación, procedimiento de derechos, inscripción ante la AAIP y aviso al paciente | Dirección del CAPS / autoridad sanitaria | Antes del piloto |
| 5 | H-04 | Baja lógica de usuarios dentro de la gestión de usuarios | Frontend | Próximo sprint |
| 6 | H-05 | Cifrado de backups | Despliegue | Próximo sprint |
| 7 | H-10, H-11, H-13 | Defensa en profundidad | Equipo | Mejora continua |

---

## 9. Verificaciones periódicas de la telemetría y la API geoespacial

Repetir antes de cada entrega y después de cualquier cambio en la telemetría o el Hub:

1. `docker compose exec app php artisan test --filter="Compliance|Anonymizer|Telemetry"` en verde.
2. `docker compose exec hub_analytics pytest` en verde, incluido el rechazo 422 de cada clave identificatoria.
3. Inspeccionar en `outbox_telemetry_events.payload` de una consulta real de prueba que no aparezca ningún fragmento del DNI, nombre, teléfono o domicilio del paciente ficticio.
4. Confirmar que `GET /api/v1/geo/neighborhoods` devuelve solo agregados por barrio y responde 401 o redirige al login sin sesión.
5. Revisar que `laravel.log` y los logs del Hub no contengan payloads completos ni datos identificatorios.

---

## 10. Cómo reproducir la verificación

```bash
docker compose exec app php artisan test --filter=PersonalDataProtectionTest
docker compose exec app php artisan test --filter=RoleAccessTest
docker compose exec app php artisan test --filter=TriageAuditLogImmutableTest
```

Las pruebas de cumplimiento corren en cada Pull Request dentro del workflow de CI (`.github/workflows/ci.yml`), por lo que cualquier regresión en los controles C-01 a C-10 bloquea la integración.
