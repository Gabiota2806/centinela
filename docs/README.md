# 📚 Centinela Docs — Índice Central y Control de Versiones

**Sistema de Gestión de Triage Digital y Alerta Temprana Epidemiológica para CAPS**  
*Trabajo Integrador Final (TIF) — Tecnicatura Universitaria en Programación (UTN FRRe – Extensión Áulica Formosa Capital)*

| Campo | Detalle |
| :--- | :--- |
| **Propósito** | Punto único de acceso a toda la documentación técnica, operativa, legal, académica y de despliegue de Centinela, preservando historial navegable por versión |
| **Fuente de verdad técnica** | Repositorio [`Gabiota2806/centinela`](https://github.com/Gabiota2806/centinela) (tags SemVer anotados + *GitHub Releases*) |
| **Fuente de verdad de planificación** | Repositorio [`Gabiota2806/centinela-docs`](https://github.com/Gabiota2806/centinela-docs) (`Proyecto/`) |
| **Entregables académicos PDF** | Carpeta compartida de cátedra en Google Drive (`Grupo 3 / H3.5.` a `H8.`) |
| **Responsables de publicación** | Equipo Centinela (Budiño, Valeria · González, Enrique M. · Pineda, Antonio Gabriel) al cerrar cada release o hito académico en `main` |

---

## 1. Historial de Versiones Publicadas (`v1.0.0` → `v1.1.0`)

Cada entrega formal queda congelada con una **etiqueta Git anotada SemVer** sobre `main`, su correspondiente **GitHub Release** y copias PDF archivadas por hito, permitiendo consultar cualquier documento tal como fue presentado en cada instancia:

| Versión | Fecha | Tag / Commit en `main` | Alcance y Estado del Sistema | Cómo consultar la versión exacta |
| :---: | :---: | :--- | :--- | :--- |
| **`v1.1.0`** *(Vigente)* | 2026-12-08 | `v1.1.0` *(release final)* | **Estado final completo y despliegue productivo:** PRs `#36`–`#40` + fixes de deploy (`870d3e1`, `2c53325`, `a50b785`), **5 roles** con `/personal` (`Administrador del Sistema`), **2FA TOTP RFC 6238** obligatorio, WebSockets **Laravel Reverb** + pantalla pública `/sala-de-espera` sin PII, **17 CAPS** reales georreferenciados, cierre técnico integral **Ley N.º 25.326** (`H-01`–`H-13`), **0 avisos `composer audit`** (`Laravel 13.45.0`), **759 pruebas en verde** (`670` PHPUnit / `4.349` aserciones, `199` Pint, `57` `pytest`, `32` Node), plataforma operativa en `https://caps.centinelafsa.site` y `https://hub.centinelafsa.site`, y portal **Centinela Docs**. | [Rama `main`](https://github.com/Gabiota2806/centinela/tree/main/docs) · [Release `v1.1.0`](https://github.com/Gabiota2806/centinela/releases/tag/v1.1.0) |
| **`v1.0.0`** *(Histórica)* | 2026-12-02 | [`v1.0.0`](https://github.com/Gabiota2806/centinela/tree/v1.0.0/docs) (`3900545`) | **Corte inicial Sprints 1–8 (`266 / 266 SP` en Jira):** núcleo clínico Manchester, 4 roles RBAC, Outbox *Offline-First*, modelo `rf-v1.0`, mapa PostGIS/Leaflet de 113 barrios, **648 pruebas en verde** y primera entrega académica del Informe Final (`30/11`–`02/12`). | [Árbol `v1.0.0` en GitHub](https://github.com/Gabiota2806/centinela/tree/v1.0.0/docs) · [Release `v1.0.0`](https://github.com/Gabiota2806/centinela/releases/tag/v1.0.0) |

> **Política de conservación y publicación (punto `#10`):**
> 1. **Nunca se borra historia:** cada documento principal inicia con una tabla uniforme de **Control de versiones**.
> 2. **GitHub es la fuente viva:** al fusionar cambios a `main`, se actualiza `docs/changelog.md`, se crea la etiqueta anotada `vX.Y.Z` y se publica el *GitHub Release* con enlace directo al estado congelado.
> 3. **Google Drive (`Grupo 3`) recibe la versión PDF vigente por hito** (`H5.5.`, `H6.6.`, `H7.6.`, `H8.`) para evaluación docente; las copias PDF y `.docx` de versiones anteriores (`v1.0.0`) se conservan archivadas en respaldo personal fuera de la carpeta compartida activa.

---

## 2. Catálogo de Documentación Técnica y Académica (`v1.1.0`)

### 2.1. Documentos Principales y Entregables OpenProject

| Documento | Ruta en Repositorio | Entregable Asociado | Contenido Principal |
| :--- | :--- | :---: | :--- |
| **Informe Final del TFI** | [thesis/informe_final_tfi.md](thesis/informe_final_tfi.md) | `H7.6.` | Memoria completa del proyecto bajo estructura institucional, marco teórico APA (27 fuentes), DER, SQL crítico, trazabilidad, validación `rf-v1.0` y resultados (`759` pruebas). |
| **Manual Operativo del CAPS** | [manuals/manual_operativo_caps.md](manuals/manual_operativo_caps.md) | `H5.5.` | Guía ilustrada (19 capturas) para los **5 roles**, 2FA TOTP, admisión/triage MTS, consultorio, `/sala-de-espera`, `/personal`, mapa con 17 CAPS y contingencia *offline*. |
| **Diccionario de Base de Datos y ERD** | [database_dictionary.md](database_dictionary.md) | `H4.2.` / `H5.5.` | Diagrama ERD completo y diccionario de **18 tablas** y **41 índices** en PostgreSQL 18 + PostGIS 3.7 (`113` barrios, `17` CAPS, triggers inmutables y aislamiento `centinela_hub`). |
| **Playbook de Despliegue (Docker + VPS)** | [deploy/vps_playbook.md](deploy/vps_playbook.md) | `H5.5.` | Arquitectura aislada (`9` contenedores), bootstrap Ubuntu 24.04 (`SSH_PORT=5681`, `swap`, UFW, Fail2ban), Caddy HTTPS Let's Encrypt, Cloudflare híbrido, SMTP y backups AES-256. |
| **Auditoría Ley N.º 25.326 y PbD** | [compliance/ley_25326_audit.md](compliance/ley_25326_audit.md) | `H6.6.` | Inventario de PII, **18 controles verificados (`C-01`–`C-18`)**, 7 principios *Privacy by Design* y cierre técnico completo de hallazgos `H-01` a `H-13`. |
| **Auditoría de Seguridad OWASP Top 10** | [security/owasp_audit.md](security/owasp_audit.md) | `H6.6.` | Evaluación A01–A10 (2021), `SecurityHeadersMiddleware`, rate limiting + 2FA TOTP, auditoría SQLi/XSS y verificación con **0 avisos `composer audit`**. |
| **Informe Green Software (SCI)** | [sustainability/green_software_report.md](sustainability/green_software_report.md) | `H6.6.` | Consumo en desarrollo (`158,5 MiB`) y producción (`~487 MiB` para 9 contenedores), planes `EXPLAIN ANALYZE`, presupuesto SQL $O(1)$ y cálculo SCI (`~1,04 gCO₂eq/episodio`). |
| **Guion de Demostración y Defensa** | [defense/demo_script.md](defense/demo_script.md) | `H8.3.` | Checklist offline, 5 actos cronometrados (12–15 min) con 2FA, `/personal`, `/sala-de-espera` y 17 CAPS, plan de contingencia y banco de respuestas al tribunal. |
| **Registro de Cambios (Changelog)** | [changelog.md](changelog.md) | `H6.5.` | Bitácora técnica cronológica en formato *Keep a Changelog* desde el boilerplate inicial hasta `v1.0.0` y `v1.1.0`. |

### 2.2. Especificaciones Modulares (SDD) y Contratos

| Especificación | Ruta en Repositorio | Alcance |
| :--- | :--- | :--- |
| **Contratos Transversales S4–S7** | [specs/00_contracts.md](specs/00_contracts.md) | Contrato congelado de estados, evento `ConsultationCompleted`, payload Edge↔Hub sin PII y endpoints API. |
| **Especificación Global** | [specs/global_spec.md](specs/global_spec.md) | Arquitectura Edge-to-Hub, RBAC 5 roles, MTS, reglas Jira/CI y mapa de módulos. |
| **Autenticación, 2FA y Roles** | [specs/auth/spec.md](specs/auth/spec.md) | `UserRole` Enum (5 roles), 2FA TOTP obligatorio, `/personal`, rutas en español y bloqueo `/register` + `/perfil`. |
| **Pacientes y Admisión** | [specs/pacientes/spec.md](specs/pacientes/spec.md) | Admisión unificada, padrón `/pacientes` y prevención atómica de doble triage activo. |
| **Triage Clínico MTS** | [specs/triage/spec.md](specs/triage/spec.md) | Árbol MTS determinístico, *Clinical Override*, ticket anonimizado y auditoría inmutable. |
| **Consultas Médicas** | [specs/consultas/spec.md](specs/consultas/spec.md) | Cola médica en tiempo real (`/consultas`) y consultorio con diagnóstico presuntivo obligatorio. |
| **Geoespacial, Clima, ML y Telemetría** | [specs/geo/spec.md](specs/geo/spec.md) | Open-Meteo, Outbox anonimizado, Hub FastAPI `rf-v1.0`, `113` barrios + `17` CAPS y Leaflet. |
| **Design System y UI Offline** | [specs/ui/spec.md](specs/ui/spec.md) | Paleta MTS, tipografía local `@fontsource/plus-jakarta-sans`, layouts y SVG sin emojis. |
| **Backlog Espejo y Archivo Histórico** | [backlog.md](backlog.md) · [backlog_archive.md](backlog_archive.md) | Seguimiento de historias y subtareas de los 8 Sprints (`266 / 266 SP`). |
