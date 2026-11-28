# Auditoría de Seguridad OWASP Top 10 y Hardening de Aplicación

- **Proyecto:** Centinela — Sistema de Gestión de Triage Digital y Alerta Temprana Epidemiológica (Nodo Edge CAPS)
- **Estándar de Referencia:** OWASP Top 10 (2021) y Ley Nacional N° 25.326 de Protección de Datos Personales
- **Fecha de Auditoría:** 2026-11-28
- **Entorno Auditado:** Laravel `13.38.0`, Livewire `4.4.8`, PHP `8.5.12` (Docker usuario no-root `1000:1000`), PostgreSQL `18` + PostGIS `3.7`, Node.js `26.13.0`
- **Responsable:** Enrique Maximiliano González

---

## 1. Resumen Ejecutivo

Se realizó una auditoría de seguridad integral sobre el nodo periférico (Edge) de **Centinela** contrastando la arquitectura, el código fuente, las consultas SQL/PostGIS, las vistas Blade/Livewire, la configuración de sesiones/autenticación y las dependencias de terceros contra las 10 categorías de **OWASP Top 10 (2021)**.

Como resultado de la evaluación, se implementaron dos bloques de endurecimiento (*hardening*) en la aplicación:
1. **Cabeceras HTTP defensivas globales** mediante `App\Http\Middleware\SecurityHeadersMiddleware` y configuración externalizada en `config/security.php` (registrado en `bootstrap/app.php`), incorporando `Content-Security-Policy` (CSP), `Strict-Transport-Security` (HSTS condicional), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies` y supresión de `X-Powered-By`.
2. **Rate Limiting estricto a nivel de middleware HTTP** sobre todos los endpoints sensibles de autenticación (`POST /login`, `POST /register`, `POST /forgot-password`, `POST /reset-password`, `POST /confirm-password` y `PUT /password`) definido en `App\Providers\AppServiceProvider` y aplicado en `routes/auth.php`, con protección dual por cuenta+IP y por IP global anti *password spraying*.

Todas las defensas críticas fueron respaldadas mediante pruebas automatizadas PHPUnit 12 (`tests/Feature/Security/SecurityHeadersMiddlewareTest.php` y `tests/Feature/Security/OwaspHardeningTest.php`).

---

## 2. Matriz de Evaluación OWASP Top 10 (2021)

| Código | Categoría OWASP | Estado | Controles Verificados y Hardening Aplicado | Evidencia en Código / Pruebas |
| :--- | :--- | :--- | :--- | :--- |
| **A01** | Broken Access Control | **Cumple** | Matriz RBAC de 4 roles (`UserRole` Enum) mediante Gates en `AppServiceProvider`; middleware `auth`, `verified`, `can:*` en rutas; re-autorización explícita `$this->authorize(...)` tanto en `mount()` como en cada acción Livewire; protección contra *mass assignment* con `#[Fillable]` en todos los modelos y bloqueo de escalada de `role` en registro y perfil; CSRF activo en rutas `web`. | `app/Providers/AppServiceProvider.php`, `routes/web.php`, `app/Livewire/**/*.php`, `RoleAccessTest`, `OwaspHardeningTest` |
| **A02** | Cryptographic Failures | **Cumple** | Contraseñas hasheadas con Bcrypt (`BCRYPT_ROUNDS=12`, cast `password => hashed` en `User`); atributos sensibles ocultos en serialización (`#[Hidden(['password', 'remember_token'])]`); cifrado de aplicación `AES-256-CBC`; HSTS automático ante conexiones HTTPS/TLS (`max-age=31536000; includeSubDomains`); cookies de sesión con `HttpOnly=true`, `SameSite=lax` y serialización `json`. | `config/app.php`, `config/session.php`, `config/security.php`, `.env.example`, `SecurityHeadersMiddlewareTest`, `OwaspHardeningTest` |
| **A03** | Injection (SQLi / XSS) | **Cumple** | 100% de consultas Eloquent/Query Builder con *prepared statements* y parámetros enlazados (`?`) en todos los `whereRaw`, `orWhereRaw`, `orderByRaw` y `DB::selectOne` (incluyendo predicados espaciales PostGIS). Escape automático `{{ }}` en vistas Blade; el único `{!! $paths !!}` (`icon.blade.php`) opera sobre un diccionario interno cerrado de trazados SVG sin entrada de usuario. CSP activa como defensa en profundidad contra XSS. | `app/Models/Triage.php`, `app/Models/Neighborhood.php`, `app/Livewire/Patients/PatientDirectory.php`, `resources/views/components/icon.blade.php`, `OwaspHardeningTest` |
| **A04** | Insecure Design | **Cumple** | Separación física Edge↔Hub por **Ley N° 25.326** (PII nunca abandona el CAPS); máquina de estados clínica con transiciones atómicas (`transitionTo` con guard condicional y `lockForUpdate` en re-evaluaciones); inmutabilidad médico-legal de `triage_audit_logs` bloqueando `UPDATE`/`DELETE` por excepción de dominio (`ImmutableModelException`); limitación de abuso por tasa en flujos críticos de cuenta. | `docs/specs/00_contracts.md`, `app/Models/Triage.php`, `app/Models/TriageAuditLog.php`, `TriageAuditLogImmutableTest`, `MedicalQueueWorkflowTest` |
| **A05** | Security Misconfiguration | **Hardening aplicado** | Middleware global `SecurityHeadersMiddleware` aplicado a todas las respuestas (incluyendo `403` y `404`), eliminación de `X-Powered-By`, aislamiento de orígenes Vite HMR únicamente a `APP_ENV=local` con `public/hot` presente, ejecución del contenedor Docker bajo usuario no-root (`1000:1000`), y guía de endurecimiento de `.env` para producción (`APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`). | `config/security.php`, `app/Http/Middleware/SecurityHeadersMiddleware.php`, `bootstrap/app.php`, `Dockerfile`, `SecurityHeadersMiddlewareTest` |
| **A06** | Vulnerable and Outdated Components | **Observación planificada** | `npm audit` reportó **0 vulnerabilidades**. `composer audit` detectó **14 avisos en 6 paquetes** (`laravel/framework 13.38.0` y componentes `symfony/* 7.4.19–7.4.21`); el análisis de explotabilidad determinó riesgo residual bajo/no aplicable en la topología actual de Centinela y dejó planificada la actualización consolidada pre-release (ver §5). | Salida auditada de `composer audit` y `npm audit` (§5) |
| **A07** | Identification and Authentication Failures | **Hardening aplicado** | Rate limiting HTTP (`429 Too Many Requests` + `Retry-After`) en `login` (5/min por cuenta+IP y 20/min por IP), `register` (5/min), `forgot-password`/`reset-password` (5/min), `confirm-password` (5/min), `password.update` (6/min) y verificación de correo (`6/min` + URL firmada `signed`). Regeneración e invalidación de sesión en login/logout/eliminación de cuenta. | `app/Providers/AppServiceProvider.php`, `routes/auth.php`, `app/Http/Requests/Auth/LoginRequest.php`, `OwaspHardeningTest` |
| **A08** | Software and Data Integrity Failures | **Cumple** | Dependencias bloqueadas con `composer.lock` y `package-lock.json`; serialización de sesión configurada en `json` (elimina vectores de deserialización insegura de objetos PHP); fuentes tipográficas (`@fontsource/plus-jakarta-sans`) e íconos SVG servidos localmente sin scripts CDN de terceros; validación de integridad de payloads JSON de Open-Meteo antes de persistir en `weather_records`. | `config/session.php`, `package-lock.json`, `composer.lock`, `app/Services/Weather/OpenMeteoService.php` |
| **A09** | Security Logging and Monitoring Failures | **Cumple** | Bitácora clínica inmutable `triage_audit_logs` sin `updated_at` para toda reclasificación (*Clinical Override*) y recálculo por edición de signos vitales; eventos de bloqueo `Lockout` en intentos fallidos repetidos; logs centralizados en `storage/logs/laravel.log` sin exposición de contraseñas ni PII en trazas de errores de integración climática. | `app/Models/TriageAuditLog.php`, `app/Http/Requests/Auth/LoginRequest.php`, `config/logging.php` |
| **A10** | Server-Side Request Forgery (SSRF) | **Cumple** | El único cliente HTTP saliente en el núcleo actual (`OpenMeteoService`) consume exclusivamente la URL configurada por servidor (`config('services.open_meteo.base_url')`) con timeout acotado (`10 s`) y coordenadas fijas de servidor, sin aceptar URLs, hosts ni rutas controladas por el usuario. | `app/Services/Weather/OpenMeteoService.php`, `config/services.php` |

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

### 3.2. Rate Limiting Estricto de Autenticación

Definido en `App\Providers\AppServiceProvider::configureRateLimiters()` y aplicado en `routes/auth.php`:

| Limitador | Ruta(s) Protegida(s) | Umbral por Defecto | Clave de Partición | Respuesta ante Exceso |
| :--- | :--- | :--- | :--- | :--- |
| `auth-login` | `POST /login` | `5/min` por cuenta+IP y `20/min` por IP | `login-account\|{email}\|{ip}` y `login-ip\|{ip}` | `429 Too Many Requests` + `Retry-After` |
| `auth-register` | `POST /register` | `5/min` por IP | `register-ip\|{ip}` | `429 Too Many Requests` |
| `auth-password-reset` | `POST /forgot-password`, `POST /reset-password` | `5/min` por cuenta+IP y `15/min` por IP | `password-reset-account\|{email}\|{ip}` y `password-reset-ip\|{ip}` | `429 Too Many Requests` |
| `auth-password-confirm` | `POST /confirm-password` | `5/min` por usuario+IP | `password-confirm\|{user_id}\|{ip}` | `429 Too Many Requests` |
| `auth-password-update` | `PUT /password` | `6/min` por usuario+IP | `password-update\|{user_id}\|{ip}` | `429 Too Many Requests` |
| `throttle:6,1` *(previo)* | `GET /verify-email/{id}/{hash}`, `POST /email/verification-notification` | `6/min` | Por usuario/IP | `429 Too Many Requests` |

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
- Todos los campos clínicos y demográficos editables por el usuario (`first_name`, `last_name`, `address`, `symptoms`, `neighborhood->name`) se renderizan mediante `{{ }}` con escape HTML automático, verificado en pruebas sobre `/pacientes`, `/consultas` y `/triage`.

### 4.3. Protección contra Mass Assignment y Control de Acceso
- Los 8 modelos Eloquent (`User`, `Patient`, `Triage`, `Consultation`, `TriageAuditLog`, `Neighborhood`, `WeatherRecord`, `EpidemiologySetting`) declaran explícitamente `#[Fillable([...])]` sin ningún uso de `$guarded = []`.
- `RegisteredUserController::store()` asigna únicamente `name`, `email` y `password` (el rol queda fijado al default de base de datos `admission`).
- `ProfileUpdateRequest` valida únicamente `name` y `email`; `ProfileController::update()` utiliza `$request->validated()`, impidiendo la modificación de `role`.
- Todos los componentes Livewire (`MedicalQueue`, `CreatePatient`, `PatientDirectory`, `EpidemiologySettings`, `PrintTicket`, `EvaluatePatient`, `ClinicalOverrideModal`) verifican autorización en `mount()` y en cada acción expuesta.

---

## 5. Auditoría de Dependencias (OWASP A06)

### 5.1. Dependencias Frontend (`npm audit`)
- **Resultado:** `found 0 vulnerabilities` (Node.js `26.13.0`, Vite `8`, Tailwind CSS `3.1`, Alpine.js `3.4.2`, Leaflet `1.9.4`, `leaflet.heat 1.0.1`).

### 5.2. Dependencias Backend (`composer audit`)
Se detectaron **14 avisos en 6 paquetes** instalados en el `composer.lock` actual:

| Paquete | Versión Actual | CVEs Reportados | Severidad / Explotabilidad en Centinela | Acción Planificada |
| :--- | :--- | :--- | :--- | :--- |
| `laravel/framework` | `13.38.0` | `CVE-2026-128083` (Concurrency Process output injection) | **Baja / No aplicable:** Centinela no invoca `Concurrency::run()` ni procesos concurrentes con entrada externa. | Actualizar a `>=13.40.0` en ventana pre-release. |
| `symfony/http-foundation` | `7.4.21` | `CVE-2026-121619`, `CVE-2026-133748`, `CVE-2026-135802`, `CVE-2026-135801`, `CVE-2026-118514` | **Baja / Mitigada:** No se configura `TrustProxies` con `private_ranges`, no se usa Symfony Firewall y el nodo opera tras Nginx/LAN aislada con `APP_URL` fijo. | Actualizar a `>=7.4.23`. |
| `symfony/http-kernel` | `7.4.21` | `CVE-2026-133743`, `CVE-2026-123339` | **No aplicable:** Afectan a *Inline Fragments* de Symfony/Twig; Laravel no expone manejadores de fragmentos Symfony. | Actualizar a `>=7.4.24`. |
| `symfony/mailer` | `7.4.19` | `CVE-2026-133751`, `CVE-2026-133755` | **No aplicable en modo offline:** El nodo CAPS opera con `MAIL_MAILER=log` sin servidor SMTP externo. | Actualizar a `>=7.4.24`. |
| `symfony/mime` | `7.4.19` | `CVE-2026-45070` (Media) | **No aplicable en modo offline:** No se construyen adjuntos MIME con nombres de parámetros controlados por el usuario. | Actualizar a `>=7.4.22`. |
| `symfony/routing` | `7.4.21` | `CVE-2026-133746`, `CVE-2026-133754`, `CVE-2026-118516` | **Baja / No aplicable:** Las rutas de Centinela no emplean placeholders dinámicos de host (`Route::domain()`). | Actualizar a `>=7.4.24`. |

**Comando de remediación para ventana de mantenimiento pre-release (en rama dedicada de actualización de dependencias):**
```bash
docker compose exec app composer update laravel/framework symfony/http-foundation symfony/http-kernel symfony/mailer symfony/mime symfony/routing --with-all-dependencies
docker compose exec app composer audit
docker compose exec app php artisan test
```

---

## 6. Checklist de Configuración Segura para Despliegue en CAPS (Producción)

Antes de desplegar el nodo Edge en un servidor de producción del CAPS:
- [ ] Configurar `APP_ENV=production` y `APP_DEBUG=false` (evita exposición de *stack traces* y cierra excepciones de desarrollo en CSP).
- [ ] Generar una clave única por nodo CAPS (`php artisan key:generate`) y rotar `CENTINELA_CAPS_API_KEY`.
- [ ] Habilitar terminación TLS/HTTPS en el proxy reverso interno del CAPS y configurar `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_SAME_SITE=lax` y `SECURITY_HSTS_FORCE=true`.
- [ ] Mantener `BCRYPT_ROUNDS=12` (o superior según capacidad CPU del servidor del CAPS) y credenciales exclusivas para `centinela` en PostgreSQL sin privilegios de superusuario.
- [ ] Ejecutar `composer audit` y `npm audit` en el pipeline de integración continua antes del corte de release.

---

## 7. Evidencia de Verificación Automatizada

Suite PHPUnit 12 ejecutada en `centinela_app` (`docker compose exec app php artisan test tests/Feature/Security tests/Feature/Auth`):
- `Tests\Feature\Security\SecurityHeadersMiddlewareTest`: 8 tests (186 aserciones) verificando CSP, HSTS condicional, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Permitted-Cross-Domain-Policies`, eliminación de `X-Powered-By` y respuestas `403`/`404`.
- `Tests\Feature\Security\OwaspHardeningTest`: 8 tests verificando `429 Too Many Requests` en login (cuenta+IP y anti *password spraying*), registro, recuperación, confirmación y actualización de contraseña; inmunidad a payloads SQLi; escape HTML ante XSS almacenado; bloqueo de escalada de rol por *mass assignment*; y configuración segura de cookies/sesión.
- `Tests\Feature\Auth\*`: 39 tests de autenticación, redirección y matriz RBAC en verde.
