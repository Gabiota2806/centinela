# Auditoría de Seguridad OWASP Top 10 y Hardening de Aplicación

| Versión Doc | Fecha | Autor / Rol | Resumen de cambios |
| :---: | :---: | :--- | :--- |
| **`v1.1.0`** | 2026-12-08 | Equipo Centinela | Actualización final: **5 roles** (`/personal`), **2FA TOTP obligatorio**, eliminación de `/register` (`H-01`) y `/perfil` (`H-04`), CSP con `wss://` Reverb, **`0` avisos en `composer audit`** (`Laravel 13.45.0` / `Symfony 8.2.0`), trigger PostgreSQL inmutable y **86 tests (673 aserciones)** |
| **`v1.0.0`** | 2026-11-28 | Enrique Maximiliano González | Auditoría inicial OWASP Top 10 (2021), `SecurityHeadersMiddleware` y rate limiting dual |

- **Proyecto:** Centinela — Sistema de Gestión de Triage Digital y Alerta Temprana Epidemiológica (Nodo Edge CAPS)
- **Estándar de Referencia:** OWASP Top 10 (2021) y Ley Nacional N° 25.326 de Protección de Datos Personales
- **Fecha de Auditoría:** 2026-12-08 *(auditoría base: 2026-11-28)*
- **Entorno Auditado:** Laravel `13.45.0`, Livewire `4.4.8`, Laravel Reverb `1.14.0`, Symfony `8.2.0`, PHP `8.5.12` (Docker usuario no-root `1000:1000`), PostgreSQL `18` + PostGIS `3.7`, Node.js `26.13.0`
- **Responsable:** Enrique Maximiliano González *(revisión base)* · Equipo Centinela *(actualización pre-defensa y producción)*

---

## 1. Resumen Ejecutivo

Se realizó una auditoría de seguridad integral sobre el nodo periférico (Edge) de **Centinela** contrastando la arquitectura, el código fuente, las consultas SQL/PostGIS, las vistas Blade/Livewire, la configuración de sesiones/autenticación, el proxy Caddy HTTPS y las dependencias de terceros contra las 10 categorías de **OWASP Top 10 (2021)**.

Como resultado de la evaluación inicial y del endurecimiento posterior (`PR #36`–`#40` y release `v1.1.0`), la aplicación incorpora cuatro pilares defensivos verificados por pruebas automatizadas:
1. **Cabeceras HTTP defensivas globales** mediante `App\Http\Middleware\SecurityHeadersMiddleware` y `config/security.php` (registrado en `bootstrap/app.php`), con `Content-Security-Policy` (incluyendo origen `wss://` de Reverb únicamente cuando `BROADCAST_CONNECTION=reverb`), `Strict-Transport-Security` (HSTS condicional), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies` y supresión de `X-Powered-By`.
2. **Rate Limiting estricto y reactivo** sobre endpoints sensibles (`POST /ingresar`, `POST /autenticacion/configurar`, `POST /autenticacion/verificar`, `POST /recuperar-contrasena`, `POST /restablecer-contrasena`, `POST /confirmar-contrasena` y `PUT /cambiar-contrasena`) definido en `App\Providers\AppServiceProvider` y aplicado en `routes/auth.php`, con protección dual por cuenta+IP y por IP global anti *password spraying*.
3. **Autenticación reforzada y eliminación de vectores de auto-registro / autoborrado:** cierre definitivo de `/register` (`H-01` → `404`) y `/perfil` (`H-04` → `404`), alta exclusiva por `Administrador del Sistema` en `/personal` (`UserRole::ADMIN`), baja lógica (`deactivated_at` + `EnsureUserIsActive`), cambio obligatorio de contraseña temporal (`EnsurePasswordChanged`) y **2FA TOTP RFC 6238 obligatorio en los 5 roles** (`TotpService` offline).
4. **Actualización completa de dependencias (`A06`):** `composer audit` en **`0` avisos** (`Laravel 13.45.0` y `Symfony 8.2.0`).

Todas las defensas críticas fueron respaldadas mediante pruebas automatizadas PHPUnit 12 (`tests/Feature/Security/` y `tests/Feature/Auth/`).

---

## 2. Matriz de Evaluación OWASP Top 10 (2021)

| Código | Categoría OWASP | Estado | Controles Verificados y Hardening Aplicado | Evidencia en Código / Pruebas |
| :--- | :--- | :--- | :--- | :--- |
| **A01** | Broken Access Control | **Cumple** | Matriz RBAC de **5 roles** (`UserRole` Enum: `admission`, `triage_nurse`, `doctor`, `director`, `admin`) mediante Gates en `AppServiceProvider`; middleware `auth`, `verified`, `ensure-2fa`, `ensure-password-changed`, `ensure-user-active`, `can:*`; re-autorización explícita `$this->authorize(...)` en componentes Livewire; cierre definitivo `/register` (`H-01` → `404`) y `/perfil` (`H-04` → `404`); pantalla pública `/sala-de-espera` aislada con **0 PII**; `#[Fillable]` en todos los modelos y CSRF activo. | `AppServiceProvider.php`, `routes/web.php`, `UserManagement.php`, `RoleAccessTest`, `OwaspHardeningTest`, `PersonalDataProtectionTest` |
| **A02** | Cryptographic Failures | **Cumple** | Contraseñas hasheadas con Bcrypt (`BCRYPT_ROUNDS=12`, cast `password => hashed`); secretos y códigos 2FA TOTP cifrados (`casts => encrypted`) y ocultos (`#[Hidden]`); cifrado de aplicación `AES-256-CBC`; TLS automático en producción vía Caddy 2 (Let's Encrypt / `tls internal` en LAN) + HSTS; cookies `HttpOnly=true`, `SameSite=lax`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` y serialización `json`; respaldos cifrados AES-256-CBC PBKDF2 (`600.000` iter.). | `config/{app,session,security}.php`, `deploy/proxy/Caddyfile`, `deploy/scripts/backup-db.sh`, `SecurityHeadersMiddlewareTest`, `OwaspHardeningTest` |
| **A03** | Injection (SQLi / XSS) | **Cumple** | 100% de consultas Eloquent/Query Builder con *prepared statements* y parámetros enlazados (`?`) en todos los `whereRaw`, `orWhereRaw`, `orderByRaw` y `DB::selectOne` (incluyendo predicados espaciales PostGIS). Escape automático `{{ }}` en vistas Blade y escape HTML explícito en tooltips/popups Leaflet (`escapeHtml`); `{!! $paths !!}` (`icon.blade.php`) opera sobre un diccionario cerrado sin entrada de usuario. CSP activa contra XSS. | `Triage.php`, `Neighborhood.php`, `PatientDirectory.php`, `resources/js/{choropleth,health-centers}.js`, `OwaspHardeningTest` |
| **A04** | Insecure Design | **Cumple** | Separación física Edge↔Hub por **Ley N° 25.326** (PII nunca abandona el CAPS; catálogo cerrado sin texto libre `H-06`); máquina de estados clínica con transiciones atómicas (`transitionTo`, `lockForUpdate` e índice único parcial `uq_triages_one_active_per_patient`); inmutabilidad médico-legal de `triage_audit_logs` reforzada por excepción `ImmutableModelException`, `restrictOnDelete` y trigger PostgreSQL `trg_triage_audit_logs_immutable` (`H-11`). | `00_contracts.md`, `Triage.php`, `TriageAuditLog.php`, migración `harden_triage_audit_logs_immutability`, `ActiveTriageUniquenessTest`, `TriageAuditLogImmutableTest` |
| **A05** | Security Misconfiguration | **Cumple** | Middleware global `SecurityHeadersMiddleware` aplicado a todas las respuestas (incluyendo `403` y `404`), eliminación de `X-Powered-By`, aislamiento de orígenes Vite HMR exclusivamente a `APP_ENV=local` con `public/hot` presente, orígenes `wss://` de Reverb inyectados dinámicamente solo con `BROADCAST_CONNECTION=reverb`, usuario no-root (`1000:1000`), y validación de `.env` productivo en `deploy.sh` y `DemoSeeder` (`H-02`). | `config/security.php`, `SecurityHeadersMiddleware.php`, `RateLimitWebSocketTest`, `SecurityHeadersMiddlewareTest`, `DeployProductionReadinessTest` |
| **A06** | Vulnerable and Outdated Components | **Cumple** | Actualización consolidada a `laravel/framework v13.45.0` y `symfony/* v8.2.0`: **`composer audit` reporta 0 avisos**. En desarrollo Node.js, `npm audit` informa `1` aviso `high` exclusivamente transitivo de herramienta CLI dev-only (`@laravel/multiplex` → `ink` → `ws`), sin presencia en el bundle productivo `public/build/`. | Salida verificada de `composer audit` (`0 avisos`) y `npm audit` (§5) |
| **A07** | Identification and Authentication Failures | **Cumple** | **2FA TOTP RFC 6238 obligatorio en los 5 roles** (`TotpService` offline, protección anti-replay y códigos de recuperación de un solo uso), cambio forzado de contraseña inicial (`must_change_password`), rate limiting HTTP (`429` + desbloqueo reactivo en vivo) en `auth-login` (`5/min` cuenta+IP, `20/min` IP), `auth-two-factor` (`5/min`), `auth-password-reset` (`5/min`), `auth-password-confirm` (`5/min`) y `auth-password-update` (`6/min`); recuperación SMTP preservando 2FA obligatorio; sesión de guardia de 8 h (`480 min`) compensada por 2FA (`H-13`). | `AppServiceProvider.php`, `routes/auth.php`, `TotpService.php`, `TwoFactorAuthenticationTest`, `PasswordResetTest`, `PasswordUpdateTest`, `OwaspHardeningTest` |
| **A08** | Software and Data Integrity Failures | **Cumple** | Dependencias bloqueadas con `composer.lock` y `package-lock.json`; serialización de sesión configurada en `json` (elimina vectores de deserialización insegura de objetos PHP); fuentes tipográficas (`@fontsource/plus-jakarta-sans`) e íconos SVG servidos localmente sin scripts CDN de terceros; validación de integridad de payloads JSON de Open-Meteo antes de persistir en `weather_records`. | `config/session.php`, `package-lock.json`, `composer.lock`, `OpenMeteoService.php` |
| **A09** | Security Logging and Monitoring Failures | **Cumple** | Bitácora clínica inmutable `triage_audit_logs` (Eloquent + trigger PostgreSQL) para toda reclasificación (*Clinical Override*) y recálculo por edición de signos vitales; eventos de bloqueo `Lockout` en intentos fallidos repetidos; auditoría estática en CI verificando ausencia de PII en `laravel.log`; logs sanitizados. | `TriageAuditLog.php`, `LoginRequest.php`, `PersonalDataProtectionTest` |
| **A10** | Server-Side Request Forgery (SSRF) | **Cumple** | Los clientes HTTP salientes del nodo (`OpenMeteoService` y `PredictiveRiskClient`) consumen exclusivamente URLs configuradas por servidor (`config/services.php` y `config/centinela.php`) con timeouts acotados, sin aceptar URLs, hosts ni rutas controladas por el usuario. | `OpenMeteoService.php`, `PredictiveRiskClient.php`, `config/services.php` |

---

## 3. Detalle Técnico del Hardening Implementado

### 3.1. Cabeceras HTTP Seguras (`SecurityHeadersMiddleware`)

Registrado globalmente mediante `$middleware->append(SecurityHeadersMiddleware::class)` en `bootstrap/app.php` y parametrizado en `config/security.php`:

| Cabecera HTTP | Valor Emitido | Propósito Defensivo |
| :--- | :--- | :--- |
| `Content-Security-Policy` | `default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https://*.tile.openstreetmap.org; font-src 'self' data:; connect-src 'self' https://*.tile.openstreetmap.org; worker-src 'self' blob:` | Restringe el origen de scripts, estilos, fuentes, imágenes, *workers* y conexiones XHR/fetch; habilita únicamente tiles de OpenStreetMap requeridos por Leaflet.js y bloquea embebido en iframes y plugins (`object-src 'none'`). |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains` *(solo en HTTPS o con `SECURITY_HSTS_FORCE=true`)* | Previene ataques de degradación de protocolo (*SSL stripping*) en despliegues TLS sin afectar la operación HTTP en desarrollo local. |
| `X-Frame-Options` | `DENY` | Bloquea *clickjacking* en navegadores heredados en complemento con `frame-ancestors 'none'`. |
| `X-Content-Type-Options` | `nosniff` | Impide la interpretación arbitraria de tipos MIME (*MIME sniffing*). |
| `Referrer-Policy` | `strict-origin-when-cross-origin` | Evita filtrar rutas internas clínicas o parámetros en la cabecera `Referer` hacia orígenes externos (p. ej. servidores de tiles). |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(self), payment=(), usb=()` | Deshabilita APIs sensibles del navegador innecesarias en el CAPS y restringe geolocalización al mismo origen. |
| `Cross-Origin-Opener-Policy` | `same-origin` | Aísla el contexto de navegación contra ataques *cross-origin* de ventana compartida. |
| `X-Permitted-Cross-Domain-Policies` | `none` | Bloquea políticas de carga cruzada de clientes heredados (Flash/PDF). |
| `X-Powered-By` | *(eliminada)* | Reduce la superficie de reconocimiento (*fingerprinting*) de versión PHP. |

**Consideraciones de compatibilidad de CSP:**
- Livewire 4 y Alpine.js 3 requieren `'unsafe-inline'` y `'unsafe-eval'` para evaluar expresiones reactivas `x-data`/`x-bind` y estilos dinámicos.
- En entorno `local`, si existe el archivo `public/hot`, el middleware agrega exclusivamente el origen HTTP y WebSocket (`ws://`) del servidor Vite HMR; en `testing` y `production` dichos orígenes nunca se incluyen.
- Cuando `BROADCAST_CONNECTION=reverb`, `SecurityHeadersMiddleware::resolveReverbOrigins()` añade únicamente el esquema y puerto configurado (`wss://` en producción sobre puerto `443` detrás de Caddy).

### 3.2. Rate Limiting Estricto de Autenticación

Definido en `App\Providers\AppServiceProvider::configureRateLimiters()` y aplicado en `routes/auth.php`:

| Limitador | Ruta(s) Protegida(s) | Umbral por Defecto | Clave de Partición | Respuesta ante Exceso |
| :--- | :--- | :--- | :--- | :--- |
| `auth-login` | `POST /ingresar` | `5/min` por cuenta+IP y `20/min` por IP | `login-account\|{email}\|{ip}` y `login-ip\|{ip}` | `429 Too Many Requests` + desbloqueo en vivo Reverb |
| `auth-two-factor` | `POST /autenticacion/configurar`, `POST /autenticacion/verificar` | `5/min` por sesión pendiente+IP | `two-factor\|{subject}\|{ip}` | `429 Too Many Requests` |
| `auth-password-reset` | `POST /recuperar-contrasena`, `POST /restablecer-contrasena` | `5/min` por cuenta+IP y `15/min` por IP | `password-reset-account\|{email}\|{ip}` y `password-reset-ip\|{ip}` | `429 Too Many Requests` |
| `auth-password-confirm` | `POST /confirmar-contrasena` | `5/min` por usuario+IP | `password-confirm\|{user_id}\|{ip}` | `429 Too Many Requests` |
| `auth-password-update` | `PUT /cambiar-contrasena` | `6/min` por usuario+IP | `password-update\|{user_id}\|{ip}` | `429 Too Many Requests` |
| `throttle:6,1` | `GET /verificar-correo/{id}/{hash}`, `POST /correo/notificacion-verificacion` | `6/min` | Por usuario/IP | `429 Too Many Requests` |

La partición dual en `auth-login` evita que un único usuario que falla 5 veces bloquee a otros profesionales conectados detrás de la misma NAT del CAPS, al tiempo que contiene ataques de *password spraying* multi-cuenta con el tope de 20 solicitudes/min por IP.

---

## 4. Revisión Estática de Vectores Críticos

### 4.1. Consultas SQL y Espaciales (Inyección SQL)
Se auditaron todos los llamados a SQL crudo en `app/` y `database/`:
- `app/Models/Triage.php`: `priorityRankSql('final_priority')` utiliza únicamente nombres de columna estáticos definidos internamente; `estimatedQueuePosition()` usa `DB::selectOne` con parámetros enlazados `[$pending, $this->id, $pending]`.
- `app/Models/Neighborhood.php`: `scopeContainingPoint(float $latitude, float $longitude)` enlaza las coordenadas con placeholders `?` tanto en `whereRaw` como en `orderByRaw`; `scopeSearch()` usa el constructor Eloquent (`where('name', 'ILIKE', ...)`).
- `app/Livewire/Patients/PatientDirectory.php`: las búsquedas `orWhereRaw('LOWER(...) LIKE ?', [$like])` utilizan bindings posicionales `?`, sin concatenación de entrada de usuario en la sentencia SQL.
- `app/Livewire/Triage/EvaluatePatient.php`: `orderByRaw("CASE WHEN status = 'called' THEN 0 ELSE 1 END ASC")` es una expresión constante sin variables externas.

### 4.2. Renderizado de Plantillas (XSS)
- Se inspeccionó el directorio completo `resources/views/` buscando directivas sin escape (`{!! !!}`, `x-html`, `innerHTML`, `eval(`).
- El único uso de `{!! !!}` corresponde a `resources/views/components/icon.blade.php` (`{!! $paths !!}`), cuyo valor proviene exclusivamente de un mapa asociativo estático interno de trazados SVG (Heroicons/Lucide) con fallback seguro a `'home'`.
- Todos los campos clínicos y demográficos editables por el usuario (`first_name`, `last_name`, `address`, `symptoms`, `neighborhood->name`) se renderizan mediante `{{ }}` con escape HTML automático, y los módulos Leaflet (`choropleth.js` y `health-centers.js`) sanitizan todas las cadenas con `escapeHtml()`.

### 4.3. Protección contra Mass Assignment y Control de Acceso
- Todos los modelos Eloquent (`User`, `Patient`, `Triage`, `Consultation`, `TriageAuditLog`, `Neighborhood`, `HealthCenter`, `WeatherRecord`, `EpidemiologySetting`, `OutboxTelemetryEvent`) declaran explícitamente atributos asignables (`$fillable` / `#[Fillable([...])]`) sin uso de `$guarded = []`.
- Se eliminaron por completo `RegisteredUserController` (`/register` → `404`, `H-01`) y `ProfileController` / `ProfileUpdateRequest` (`/perfil` → `404`, `H-04`), eliminando los vectores de auto-registro y auto-eliminación.
- La gestión de personal reside exclusivamente en `App\Livewire\Admin\UserManagement` (`/personal`, protegida por `can:manage-users` para `UserRole::ADMIN`).
- La vista pública `/sala-de-espera` (`WaitingRoomDisplay`) opera sin acceso a `patients` ni PII (únicamente ticket `TR-XXXXX`, nivel MTS, estado y espera).
- Todos los componentes Livewire autenticado (`MedicalQueue`, `CreatePatient`, `PatientDirectory`, `EpidemiologySettings`, `UserManagement`, `PrintTicket`, `EvaluatePatient`, `ClinicalOverrideModal`) verifican autorización en `mount()` y en cada acción expuesta.

---

## 5. Auditoría de Dependencias (OWASP A06)

### 5.1. Dependencias Frontend (`npm audit`)
- **Bundle de producción (`public/build/`):** `0` vulnerabilidades en las dependencias empaquetadas (`Vite 8.0.0`, `Tailwind CSS 3.1.0`, `Alpine.js 3.4.2`, `Leaflet 1.9.4`, `leaflet.heat 1.0.1`, `laravel-echo 2.6.3`, `pusher-js 8.6.0`).
- **Dependencias de desarrollo CLI:** `npm audit` reporta `1` aviso `high` transitivo (`@laravel/multiplex` → `ink` → `ws`), sin alcance ni inclusión en los artefactos servidos por Nginx/Caddy.

### 5.2. Dependencias Backend (`composer audit`) — **Remediado (`0` avisos)**
Las **14 advertencias previas** (`laravel/framework 13.38.0` y `symfony/* 7.4.x`) quedaron **100 % resueltas** tras la actualización de `composer.lock`:

| Paquete | Versión Inicial (`v1.0`) | Versión Remediada (`v1.1.0`) | Estado Actual (`composer audit`) |
| :--- | :---: | :---: | :--- |
| `laravel/framework` | `13.38.0` | **`13.45.0`** | Sin avisos (`No security vulnerability advisories found`) |
| `symfony/*` (`http-foundation`, `http-kernel`, `mailer`, `mime`, `routing`) | `7.4.19`–`7.4.21` | **`8.2.0`** | Sin avisos |
| `laravel/reverb` | — *(incorporado en PR #37)* | **`1.14.0`** | Sin avisos |

---

## 6. Checklist de Configuración Segura para Despliegue en CAPS / VPS (Verificado)

- [x] `APP_ENV=production` y `APP_DEBUG=false` en `deploy/caps/.env.prod.example` y VPS DonWeb.
- [x] `APP_KEY`, `CENTINELA_CAPS_API_KEY` y `CENTINELA_DEMO_PASSWORD` propios bloqueados por `deploy.sh` y `DemoSeeder` (`H-02`).
- [x] Terminación TLS/HTTPS en Caddy 2 (`tls internal` en LAN o Let's Encrypt en VPS), `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_SAME_SITE=lax` y HSTS activo (`H-03`).
- [x] `BCRYPT_ROUNDS=12`, **2FA TOTP obligatorio en los 5 roles**, recuperación por SMTP `smtps:465` manteniendo 2FA, y backups AES-256-CBC PBKDF2 (`H-05`).
- [x] `composer audit` = `0 avisos` y suite de seguridad/autenticación en CI.

---

## 7. Evidencia de Verificación Automatizada

Suite PHPUnit 12 ejecutada el **08/12/2026** sobre `centinela_app` (`docker compose exec -T app php artisan test tests/Feature/Security tests/Feature/Auth tests/Feature/AuthRoleAccessTest.php`):
- **`86` tests pasados (`673` aserciones · `0` fallos)** distribuidos en:
  - `Tests\Feature\Security\SecurityHeadersMiddlewareTest` (`8` tests): CSP (incluyendo aislamiento `public/hot`), HSTS condicional, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, COOP, eliminación de `X-Powered-By` y respuestas `403`/`404`.
  - `Tests\Feature\Security\RateLimitWebSocketTest` (`3` tests): notificación opaca en vivo de desbloqueo `429` vía Reverb y activación condicional de orígenes `wss://` en CSP.
  - `Tests\Feature\Security\OwaspHardeningTest` (`8` tests): `429` dual en login (`cuenta+IP` e `IP`), recuperación/confirmación/cambio de clave, SQLi, XSS almacenado, cierre de escalada sin `/perfil` y cookies/sesión seguras.
  - `Tests\Feature\Auth\*` + `AuthRoleAccessTest` (`67` tests): matriz completa de **5 roles** (`admission`, `triage_nurse`, `doctor`, `director`, `admin`), **2FA TOTP obligatorio**, cambio forzado de clave, bloqueo de cuentas desactivadas (`deactivated_at`), recuperación de contraseña en los 5 roles y localización 100 % en español con redirecciones `301`.
