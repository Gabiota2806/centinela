# Guion de Demostración en Vivo — Defensa Final TIF Centinela

| Campo | Detalle |
| :--- | :--- |
| **Proyecto** | **Centinela** — Sistema de Gestión de Triage Digital y Alerta Temprana Epidemiológica para CAPS |
| **Institución** | UTN FRRe — Extensión Áulica Formosa Capital (IPP) · Tecnicatura Universitaria en Programación |
| **Equipo** | Budiño, Valeria · González, Enrique Maximiliano · Pineda, Antonio Gabriel |
| **Duración estimada** | **12 a 15 minutos** de demostración guiada + preguntas técnicas del tribunal |
| **Modo de operación** | **100 % Offline-First** (no requiere conexión a Internet durante la defensa) |
| **Aviso de datos** | Todos los pacientes, DNI (`90000001`–`90100100`), teléfonos y domicilios son **estrictamente ficticios** |

---

## 1. Checklist Pre-Defensa (5 minutos antes de exponer)

Ejecutar desde la raíz del proyecto con Docker activo:

```bash
# 1. Levantar los 3 contenedores del stack Edge-to-Hub (sin reconstruir)
docker compose up -d

# 2. Verificar que los 3 servicios estén activos
docker compose ps

# 3. Resetear la base clínica e inyectar el escenario epidemiológico offline
docker compose exec app php artisan migrate:fresh
docker compose exec app php artisan db:seed --class=DemoScenarioSeeder

# 4. Verificar que Laravel y el Hub FastAPI respondan localmente
curl -fsS http://localhost:8000/login >/dev/null && echo "CAPS Edge OK"
curl -fsS http://localhost:8001/health && echo ""
```

**Comprobaciones rápidas antes de compartir pantalla:**
- [ ] Abrir `http://localhost:8000` en el navegador en modo escritorio (y tener DevTools listo solo si se solicita mostrar tablet a `768 px` o cabeceras HTTP).
- [ ] Si hay acceso previo a Internet antes de la defensa, abrir una vez `/dashboard` para precargar en caché del navegador los *tiles* base de OpenStreetMap (aunque sin *tiles* externos los 113 polígonos vectoriales PostGIS siguen funcionando completos).
- [ ] Limpiar `storage/logs/laravel.log` o confirmar ausencia de errores recientes.
- [ ] Tener una terminal secundaria lista para el **Acto 4** (inspección de `outbox_telemetry_events` y llamadas `curl` al Hub).

---

## 2. Credenciales y Datos Ficticios Preparados

Contraseña de todas las cuentas demo: `CentinelaDemo2026!` *(configurable vía `CENTINELA_DEMO_PASSWORD`)*.

| Rol en el CAPS | Correo | Pantalla inicial | Uso en la demo |
| :--- | :--- | :--- | :--- |
| **Admisión / Mesa de Entrada** | `admision@centinela.local` | `/pacientes` | Acto 1: alta recurrente por DNI, MTS en vivo, ticket y bloqueo duplicado |
| **Enfermería de Triage** | `triage@centinela.local` | `/triage` | Acto 2: seguimiento de espera, edición auditada y *Clinical Override* |
| **Médico de Guardia** | `medico@centinela.local` | `/consultas` | Acto 3: orden MTS > FIFO, llamado, consultorio y cierre `sospecha_dengue` |
| **Dirección CAPS** | `director@centinela.local` | `/dashboard` | Acto 5: alertas, mapa coroplético/calor, modal de barrio y umbrales climáticos |

### Pacientes ficticios sembrados para el guion

| DNI | Paciente | Barrio | Estado inicial | Rol en el guion |
| :--- | :--- | :--- | :--- | :--- |
| **`90100100`** | Romina Cabrera | San Miguel | Sin triage activo (recurrente) | **Ingreso en vivo** (Acto 1): precarga automática por DNI |
| `90000101` | Néstor Paredes | Centro | **Naranja** · En espera (8 min) | Encabeza la cola `#1` delante de pacientes llegados antes (MTS > FIFO) |
| `90000102` | Camila Alcaraz | San Miguel | **Amarillo** · En espera (22 min) | Llamado y **cierre en consultorio** como `sospecha_dengue` (Acto 3) |
| `90000103` | Diego Giménez | Circuito Cinco | **Amarillo** · Llamado (34 min) | Demuestra acciones selectivas: *Ingresar*, *Volver a espera*, *Ausente* |
| `90000104` | Mónica Villalba | Guadalupe | **Verde** · En espera (48 min) | **Clinical Override** en vivo en `/triage` (Acto 2) |
| `90000105` | Héctor Ojeda | Centro | **Azul** · En espera (62 min) | Contraste de prioridad más baja pese a mayor tiempo de espera |

---

## 3. Secuencia Cronometrada en 5 Actos (12–15 minutos)

### Acto 1 — Admisión y Triage MTS Unificado (`admision@centinela.local` · 2,5 min)
**Mensaje clave:** *Un único formulario ordena la guardia por gravedad clínica sin depender de Internet y sin permitir ingresos duplicados.*

1. Iniciar sesión con `admision@centinela.local` (observar el menú lateral acotado por RBAC: solo *Inicio*, *Admisión*, *Nuevo paciente* y *Mi perfil*).
2. Ir a **Nuevo paciente** (`/pacientes/nuevo`) e ingresar el DNI **`90100100`**.
   - Señalar la **precarga automática de paciente recurrente** (*Romina Cabrera*, barrio *San Miguel*).
3. Cargar signos vitales: Temperatura `39.3`, PAS `116`, PAD `74`, FC `102`, FR `18`, SpO2 `97`; motivo: *"Fiebre alta, cefalea retroocular y dolores musculares"*; tildar el discriminador **Sospecha febril de dengue**.
   - Mostrar cómo el panel derecho recalcula en vivo **Amarillo (Urgente · 60 min)** y explica el criterio determinante.
4. Presionar **Registrar paciente**: mostrar el **Ticket digital (`TR-XXXXX`)** con color MTS y posición estimada en cola.
5. Cerrar el ticket y volver a escribir el DNI **`90100100`**: mostrar el **bloqueo de admisión duplicada** mientras exista un episodio activo.
6. Mostrar brevemente el padrón en **Admisión** (`/pacientes`) buscando `90100100` con la insignia **En atención**. Cerrar sesión.

---

### Acto 2 — Enfermería y *Clinical Override* Inmutable (`triage@centinela.local` · 2 min)
**Mensaje clave:** *El algoritmo asiste al profesional, pero el criterio clínico siempre prevalece bajo trazabilidad médico-legal inmutable.*

1. Iniciar sesión con `triage@centinela.local` y abrir **Triage MTS** (`/triage`).
2. Mostrar las pestañas **En espera** e **Historial** (destacando que *Néstor Paredes* en **Naranja** figura antes que *Mónica Villalba* en **Verde** pese a haber llegado después).
3. Sobre la tarjeta de **Mónica Villalba** (`90000104`, Verde), presionar **Reclasificar** para abrir el modal de *Clinical Override*:
   - Seleccionar **Amarillo (Urgente)** y redactar justificación clínica: *"Aparición de fiebre elevada persistente y cefalea intensa durante la espera"*.
   - Confirmar y observar el reordenamiento inmediato en la lista y el contador de auditoría.
4. Explicar que `triage_audit_logs` carece de `updated_at` y bloquea `UPDATE`/`DELETE` por excepción de dominio (`ImmutableModelException`). Cerrar sesión.

---

### Acto 3 — Cola Médica en Tiempo Real y Consultorio (`medico@centinela.local` · 2,5 min)
**Mensaje clave:** *La sala de espera se sincroniza en tiempo real y el cierre estandarizado transforma la atención cotidiana en vigilancia epidemiológica.*

1. Iniciar sesión con `medico@centinela.local` (aterriza directo en `/consultas`).
2. Señalar los 3 bloques de estado de la cola (*Llamados a consultorio* con *Diego Giménez* y sus 3 botones selectivos, *En espera* ordenado por color MTS Rojo → Azul + cronómetro de espera objetivo).
3. Sobre **Camila Alcaraz** (`90000102`, barrio *San Miguel*, Amarillo):
   - Presionar **Llamar** (`pending_consultation` → `called`).
   - Presionar **Ingresar a consulta** (`called` → `in_consultation`, redirige a `/consultas/{triage}`).
4. En el consultorio:
   - Mostrar la ficha clínica completa (6 signos vitales, discriminadores y barrio).
   - Presionar **Cerrar consulta** sin diagnóstico para evidenciar la **validación obligatoria**.
   - Seleccionar **Sospecha de Dengue / Arbovirosis** (`sospecha_dengue`), elegir **Alta / Completada**, cargar indicaciones breves y guardar.
   - Destacar que el cierre dispara en una sola transacción `ConsultationCompleted`, desacoplando el consultorio de la red externa. Cerrar sesión.

---

### Acto 4 — Privacidad Ley N° 25.326, Outbox Offline-First e Inferencia ML (Terminal · 2,5 min)
**Mensaje clave:** *Ningún dato identificatorio abandona el CAPS; el Hub recibe únicamente eventos disociados y predice riesgo barrial con Random Forest en milisegundos.*

Ejecutar los siguientes comandos demostrativos en la terminal preparada:

```bash
# 1. Mostrar el último evento generado en el Outbox local (cero DNI, nombre, teléfono ni domicilio)
docker compose exec app php artisan tinker --execute='
$e = \App\Models\OutboxTelemetryEvent::latest("id")->first();
dump(["status" => $e->status->value, "event_uuid" => $e->event_uuid, "payload" => $e->payload]);
'

# 2. Demostrar bloqueo 401 sin clave y rechazo 422 del Hub FastAPI si se intenta enviar PII ("dni")
curl -s -o /dev/null -w "Sin X-CAPS-Key -> HTTP %{http_code}\n" \
  -X POST http://localhost:8001/api/v1/telemetry -H "Content-Type: application/json" -d '{}'

curl -s -o /dev/null -w "Payload con DNI (Ley 25.326) -> HTTP %{http_code}\n" \
  -X POST http://localhost:8001/api/v1/telemetry \
  -H "Content-Type: application/json" -H "X-CAPS-Key: centinela-dev-caps-key" \
  -d '{"event_uuid":"770e8400-e29b-41d4-a716-446655440077","caps_code":"CAPS-CODDA-01","neighborhood_id":95,"neighborhood_name":"San Miguel","age_group":"adulto","triage_priority":"yellow","presumptive_diagnosis":"sospecha_dengue","symptoms_summary":"dengue_suspicion","temperature_c":39.4,"recorded_at":"2026-11-28T15:30:00-03:00","dni":"90000102"}'

# 3. Sincronizar eventos Outbox pendientes hacia el Hub (resiliencia Offline-First)
docker compose exec app php artisan telemetry:dispatch-pending --sync

# 4. Consultar inferencia predictiva Random Forest (rf-v1.0) sobre los 113 barrios en < 200 ms
curl -s -w "\nTiempo total: %{time_total}s\n" \
  -H "X-CAPS-Key: centinela-dev-caps-key" \
  "http://localhost:8001/api/v1/neighborhoods/risks?neighborhood_ids=14,25,95"
```

---

### Acto 5 — Dirección, Alertas Preventivas y Mapa Geoespacial (`director@centinela.local` · 3 min)
**Mensaje clave:** *La autoridad sanitaria ve el mapa completo de Formosa Capital con alertas tempranas basadas en casos febriles + rezago pluvial, sin exponer identidades.*

1. Iniciar sesión con `director@centinela.local` (aterriza en `/dashboard`).
2. Señalar los **3 banners de alerta preventiva activos**:
   - **8 barrios en riesgo alto de brote** (San Miguel, Circuito Cinco, Namqom, La Nueva Formosa...).
   - **Casos febriles sobre el umbral (5 en 7 días)**.
   - **Lluvias por encima del umbral** (`121,2 mm` acumulados en 10 días frente al umbral de `40 mm`).
3. Mostrar el **Ranking de barrios por riesgo**, las métricas de 7 días y la **Tendencia febril de 14 días** en ascenso tras las lluvias.
4. Desplazarse al **Mapa Epidemiológico de Formosa Capital (Leaflet.js + PostGIS)**:
   - Mostrar los **113 polígonos coropléticos** coloreados por riesgo y su leyenda con contadores.
   - Activar el botón **Mapa de calor** (`leaflet.heat`) para visualizar la concentración térmica febril.
   - Hacer clic sobre **San Miguel** (en el mapa o en el ranking) para abrir la **ventana modal informativa** con consultas acumuladas, tendencia local, clima reciente y **recomendaciones operativas** (*Activar bloqueo de foco*).
5. Abrir **Epidemiología** (`/epidemiologia/configuracion`):
   - Mostrar los umbrales configurables (`rain_threshold_mm`, `time_lag_days` 7–14 días, `febrile_alert_threshold`, `high_risk_probability`) y la serie climática local de contingencia funcionando sin acceso a Internet.

---

## 4. Plan de Contingencia (Plan B ante imprevistos)

| Situación imprevista | Acción inmediata |
| :--- | :--- |
| **No hay Wi-Fi / Internet en el aula** | No afecta la demo: `DemoScenarioSeeder` precarga los 113 polígonos PostGIS, la serie climática de 14 días en BD + caché de contingencia y las predicciones locales. Los polígonos vectoriales Leaflet y el heatmap se renderizan sobre fondo neutro aun sin *tiles* OSM. |
| **El contenedor `hub_analytics` se detuvo** | Toda la demo clínica (Actos 1, 2, 3 y 5) sigue funcionando al 100 % (*Offline-First*). Para reactivar el Acto 4 ejecutar: `docker compose up -d hub_analytics`. |
| **Necesidad de reiniciar la demo desde cero entre pruebas** | Ejecutar en ~5 segundos:<br>`docker compose exec app php artisan migrate:fresh && docker compose exec app php artisan db:seed --class=DemoScenarioSeeder` |
| **Bloqueo temporal 429 en `/login` por error de tipeo** | Limpiar caché de rate-limiting en 1 segundo:<br>`docker compose exec app php artisan cache:clear && docker compose exec app php artisan db:seed --class=DemoScenarioSeeder` |

---

## 5. Banco de Respuestas Técnicas Rápidas (Preguntas del Tribunal)

- **¿Cómo garantizan el cumplimiento de la Ley N° 25.326 de Protección de Datos Personales?**
  Por diseño (*Privacy by Design*) mediante la arquitectura *Edge-to-Hub*: los datos identificatorios nunca salen de la base local `centinela` del CAPS. `AnonymizerService` construye una lista blanca disociada (reemplazando fecha de nacimiento por grupo etario), el Hub corre sobre una base separada `centinela_hub` con usuario `hub_user` sin permisos sobre `centinela`, y Pydantic con `extra="forbid"` rechaza con HTTP `422` cualquier clave identificatoria. Además se cerró el registro público (`/register` → `404`), el dashboard y `/api/v1/geo/neighborhoods` exponen únicamente agregados y la auditoría técnica completa reside en [ley_25326_audit.md](../compliance/ley_25326_audit.md).
- **¿Cómo se entrenó y evaluó el modelo predictivo sin datos clínicos reales de un efector?**
  Se construyó un generador epidemiológico-climático reproducible de Formosa Capital respetando el rezago biológico lluvia-casos (7 a 14 días) y se entrenó un `RandomForestClassifier` de 3 clases (`rf-v1.0`) seleccionado mediante validación cruzada temporal (`TimeSeriesSplit`). Evaluado sobre un año completo no visto alcanzó **89,72 % de recall en la clase de riesgo alto** con **0 semanas de brote clasificadas como riesgo bajo** (priorizando sensibilidad epidemiológica). Como limitación explícita en el informe final, antes de uso clínico real deberá recalibrarse con series oficiales del Ministerio.
- **¿Qué medidas de seguridad OWASP Top 10 implementaron?**
  RBAC estricto de 4 roles verificado en rutas y acciones Livewire, `SecurityHeadersMiddleware` global (`CSP`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `HSTS` en HTTPS y supresión de `X-Powered-By`), *rate limiting* dual por cuenta+IP y por IP global en autenticación (`429`), consultas parametrizadas SQL/PostGIS sin concatenación y protección contra *mass assignment*. Detalle completo en [owasp_audit.md](../security/owasp_audit.md).
- **¿Por qué afirman que el sistema cumple principios de Green Software?**
  El nodo Edge completo (`app` + `postgres`) consume **158,5 MiB de RAM** y **0,08 % de CPU** en reposo, lo que permite reutilizar PCs de oficina existentes en los CAPS sin comprar servidores dedicados. Todas las consultas críticas operan con complejidad $O(1)$ sin N+1 verificadas en CI, el índice GIST aceleró consultas espaciales en **94,5 %** (`1,33 ms` vs `24,34 ms`), la cola médica sobre 5.030 episodios corre en **0,25 ms**, el frontend pesa **696 KB** sin CDNs externos y la intensidad estimada de carbono (**SCI**, ISO/IEC 21031) es de **~1,04 gCO₂eq por episodio**, más de **85 %** inferior al circuito en papel. Ver [green_software_report.md](../sustainability/green_software_report.md).
- **¿Qué cobertura de pruebas automatizadas respalda el congelamiento del código?**
  Más de **640 pruebas automatizadas** en 3 suites integradas en CI: PHPUnit 12 sobre PostgreSQL 18 + PostGIS 3.7 (incluyendo pruebas E2E integrales de punta a punta), `pytest` en el Hub FastAPI/ML y `node --test` en el visor Leaflet.js (incluyendo pruebas de rendimiento a 60 fps y ausencia de fugas de memoria).
