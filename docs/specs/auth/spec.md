# 📦 Especificación Modular: Autenticación, 2FA y Gestión de Personal (5 Roles)

- **Módulo:** `auth`
- **Estado:** `Implementado (v1.1.0)`
- **Última Actualización:** 2026-12-08
- **Subtareas asociadas:**
  - [x] `CEN-15` (autenticación y autorización base por roles)
  - [x] `CEN-16` (pruebas unitarias y de integración enum/gates)
  - [x] `CEN-73` / `T4.B1` (`triage_nurse` en `access-admission`)
  - [x] Pre-Defensa `PR #37` / `PR #38` (localización 100 % ES con `301`, desbloqueo `429` Reverb, **5.º rol `admin`** en `/personal`, **2FA TOTP RFC 6238 obligatorio en los 5 roles**, cambio forzado de contraseña, baja lógica `deactivated_at` y cierre definitivo `/register` `H-01` + `/perfil` `H-04` → `404`)

---

## 1. Alcance y Propósito del Módulo
Autenticación endurecida del personal en el nodo local del CAPS, control de acceso basado en **5 roles** (`App\Enums\UserRole`) mediante Gates, doble factor **2FA TOTP RFC 6238 obligatorio offline** (`TotpService`), administración interna de cuentas en `/personal` exclusivamente por `Administrador del Sistema`, recuperación de contraseña por correo SMTP preservando 2FA, y localización integral de rutas en español.

---

## 2. Requerimientos Funcionales (EARS)
- [x] **RF-AUTH-01:** El sistema representa **5 roles** en `App\Enums\UserRole`: `admission`, `triage_nurse`, `doctor`, `director` y `admin` con sus etiquetas en español (`label()`) y ruta inicial (`homeRoute()`).
- [x] **RF-AUTH-02:** La columna `users.role` tiene valor por defecto `admission`; `User` expone `isAdmission()`, `isTriageNurse()`, `isDoctor()`, `isDirector()`, `isAdmin()`, `isActive()`, `hasTwoFactorEnabled()` y `requiresPasswordChange()`.
- [x] **RF-AUTH-03:** El sistema aplica los Gates de acceso y middlewares `auth`, `verified`, `ensure-user-active`, `ensure-password-changed` y `ensure-2fa`.
- [x] **RF-AUTH-04:** Al completar contraseña y desafío 2FA TOTP, el sistema redirige al operador a la pantalla de su rol (`/pacientes`, `/triage`, `/consultas`, `/inicio` o `/personal`).
- [x] **RF-AUTH-05:** Si un usuario autenticado accede a una ruta cuyo Gate no posee, responde `403 Forbidden`; si fue desactivado (`deactivated_at`), cierra sesión y bloquea login/recuperación.
- [x] **RF-AUTH-06:** No existen registro público (`/register` → `404`, `H-01`) ni autoedición/autoeliminación de perfil (`/perfil` → `404`, `H-04`).
- [x] **RF-AUTH-07:** Los 5 roles requieren **2FA TOTP RFC 6238** obligatorio (`/autenticacion/configurar` con QR SVG local offline + códigos de recuperación cifrados y `/autenticacion/verificar` anti-replay con rate limit `auth-two-factor`).
- [x] **RF-AUTH-08:** El rol `admin` administra cuentas desde `/personal` (alta con `must_change_password = true` → `/cambiar-contrasena`, cambio de rol, reseteo de clave/2FA y baja lógica).
- [x] **RF-AUTH-09:** Cualquier rol activo puede recuperar su contraseña en `/recuperar-contrasena` vía correo SMTP manteniendo obligatorio su 2FA vigente; ante bloqueo `429` en `/ingresar`, Laravel Reverb emite el desbloqueo automático en vivo.

---

## 3. Criterios de Aceptación (Gherkin)

```gherkin
Escenario: Inicio de sesión exitoso con 2FA obligatorio y redirección por rol
  Dado un usuario activo registrado con rol "triage_nurse" y 2FA configurado
  Cuando ingresa credenciales válidas en "/ingresar" y su código TOTP en "/autenticacion/verificar"
  Entonces es autenticado en el sistema por un turno de guardia (480 min)
  Y es redirigido a "/triage" mostrando su nombre y rol "Enfermero de Triage"

Escenario: Gestión de personal y baja lógica sin pérdida de trazabilidad
  Dado un usuario autenticado con rol "admin" en "/personal"
  Cuando da de alta un operador con contraseña temporal o aplica baja lógica ("deactivated_at") a otro
  Entonces el nuevo operador debe actualizar su clave y configurar 2FA antes de operar
  Y el usuario dado de baja pierde acceso inmediato conservando intactos sus triages y consultas históricos

Escenario: Denegación de acceso cruzado y cierre H-01/H-04
  Dado un usuario autenticado con rol "admission"
  Cuando intenta navegar a "/consultas" o "/personal"
  Entonces el sistema responde HTTP 403 Forbidden
  Y las rutas "/register" y "/perfil" devuelven HTTP 404
```

---

## 4. Matriz de Roles, Gates y Redirección

| Rol (`value`) | Etiqueta | Pantalla post-login | `access-admission` | `access-triage` | `access-doctor` | `view-epidemiology` | `access-epidemiology` | `manage-users` |
| :--- | :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| `admission` | Admisión / Mesa de Entrada | `/pacientes` | ✔ | | | | | |
| `triage_nurse` | Enfermero de Triage | `/triage` | ✔ | ✔ | | ✔ | | |
| `doctor` | Médico de Guardia | `/consultas` | | ✔ | ✔ | ✔ | | |
| `director` | Dirección de CAPS | `/inicio` | ✔ | ✔ | ✔ | ✔ | ✔ | |
| `admin` | Administrador del Sistema | `/personal` | | | | | | ✔ |

| Ruta principal | Nombre | Redirección `301` heredada | Middleware |
| :--- | :--- | :--- | :--- |
| `/ingresar` | `login` | `/login` | `guest` (+ `throttle:auth-login` en `POST`) |
| `/autenticacion/configurar` · `/autenticacion/verificar` | `two-factor.setup` · `two-factor.challenge` | — | `guest` (+ `throttle:auth-two-factor` en `POST`) |
| `/cambiar-contrasena` | `password.force.edit` | — | `auth` |
| `/inicio` | `dashboard` | `/dashboard` | `auth`, `verified`, `ensure-2fa`, `ensure-password-changed` |
| `/pacientes` · `/pacientes/nuevo` | `patients.index` · `patients.create` | — | `auth`, `verified`, `can:access-admission` |
| `/triage` | `triage.index` | — | `auth`, `verified`, `can:access-triage` |
| `/consultas` · `/consultas/{triage}` | `consultations.index` · `consultations.show` | — | `auth`, `verified`, `can:access-doctor` |
| `/epidemiologia/configuracion` | `epidemiology.settings` | — | `auth`, `verified`, `can:access-epidemiology` |
| `/personal` | `users.index` | — | `auth`, `verified`, `can:manage-users` |

---

## 5. Modelo de Datos y Entidades
- **Tablas afectadas:** `users`, `password_reset_tokens` y `sessions` (`SESSION_LIFETIME=480`).
- **Columnas clave en `users`:** `role` (`'admission'`..`'admin'`), `deactivated_at` (indexado), `must_change_password` (`boolean`), `two_factor_secret` (`encrypted`), `two_factor_recovery_codes` (`encrypted`) y `two_factor_confirmed_at`.
