# Centinela — Triage Digital (MTS) y Alerta Temprana Epidemiológica para CAPS

**Trabajo Integrador Final (TIF)** — Tecnicatura Universitaria en Programación  
**Universidad Tecnológica Nacional (FRRe)** — Extensión Áulica Formosa Capital (IPP)  
**Autores:** Budiño, Valeria · González, Enrique Maximiliano · Pineda, Antonio Gabriel  
**Director / Tutor:** Mg. Federico Horacio Britez  

> **Aviso Institucional y Alcance Clínico:** **Centinela** es un desarrollo funcional de carácter **estrictamente académico** y **no está habilitado para operar como sistema clínico productivo** con datos reales sin completar previamente las medidas técnicas y organizativas pendientes en [docs/compliance/ley_25326_audit.md](docs/compliance/ley_25326_audit.md). El algoritmo Manchester integrado constituye una herramienta de soporte a la priorización y **no sustituye el criterio del profesional sanitario**.

---

## Arquitectura Edge-to-Hub (*Offline-First* · Ley N° 25.326)
- **Nodo CAPS (Edge On-Premise):** PHP `8.5.12`, Laravel `13.45.0`, Livewire `4.4`, Laravel Reverb `1.14` (WebSockets `wss://` sin PII para `/sala-de-espera` y cola en vivo), PostgreSQL `18` + PostGIS `3.7` (`centinela`, SRID `4326`, **113 barrios oficiales** y **17 CAPS reales**), 2FA TOTP RFC 6238 obligatorio en **5 roles** (`/personal`), Tailwind v3 y Leaflet (`1.9.4` + `leaflet.heat`) empaquetados localmente sin CDN.
- **Hub Analítico (`backend_analytics/`):** Python `3.12`, FastAPI + Pydantic (`extra="forbid"`), base PostgreSQL aislada `centinela_hub` (`hub_user` sin `CONNECT` sobre `centinela`) y modelo predictivo `RandomForestClassifier` (`rf-v1.0`) correlacionado con Open-Meteo (`-26.18, -58.17`).
- **Entorno Productivo de Demostración:** [https://caps.centinelafsa.site](https://caps.centinelafsa.site) · [https://hub.centinelafsa.site/health](https://hub.centinelafsa.site/health).

---

## 🚀 Guía de Inicio Rápido (Entorno Contenerizado con Docker)

El entorno de desarrollo de **Centinela** está completamente contenerizado para garantizar paridad exacta de versiones entre todos los integrantes del equipo sin requerir instalaciones nativas en el host:
- **PHP:** `8.5.12` (`pdo_pgsql`, `pgsql`, `mbstring`, `xml`, `curl`, `zip`, `intl`, `bcmath`, `opcache`)
- **Composer:** `2.11.2`
- **Node.js:** `v26.13.0` + `npm`
- **Base de Datos Espacial:** `postgis/postgis:18-3.7` (**PostgreSQL 18 + PostGIS 3.7**)
- **Usuario no-root:** Mapeado a `UID:GID` (`1000:1000`) del host.

### 1. Prerrequisitos
Asegúrate de contar únicamente con:
- **Docker** y **Docker Compose v2+**

### 2. Variables de Entorno
Copiar la plantilla de configuración antes de levantar los contenedores:
```bash
cp .env.example .env
```

Verifica que la sección de base de datos en `.env` coincida con:
```env
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=centinela
DB_USERNAME=centinela
DB_PASSWORD=centinela_secret
DB_SCHEMA=centinela,public
```

### 3. Construir y Levantar los Contenedores (`app` y `postgres`)
Construir la imagen de aplicación e iniciar los servicios en segundo plano:
```bash
docker compose up -d --build
```

### 4. Instalación de Dependencias y Clave de Aplicación
Ejecutar Composer, NPM y generar la `APP_KEY` dentro del contenedor `app`:
```bash
docker compose exec app composer install
docker compose exec app npm install
docker compose exec app php artisan key:generate
```

### 5. Ejecutar Migraciones
El esquema `centinela` y la extensión espacial `postgis` se configuran automáticamente:
```bash
docker compose exec app php artisan migrate
```

### 6. Servidores en Segundo Plano, Compilación y Pruebas
Al levantar el entorno con `docker compose up -d`, el contenedor `app` inicia **automáticamente en segundo plano**:
- **Backend Laravel:** `http://localhost:8000`
- **Frontend Vite (HMR):** `http://localhost:5173`

Si deseas generar el build estático de producción manualmente:
```bash
docker compose exec app npm run build
```

Para ejecutar la suite de pruebas (PHPUnit 12):
```bash
docker compose exec app php artisan test
```

### 7. Apagar el Entorno
Para detener y dar de baja todos los contenedores y procesos en segundo plano (`artisan serve`, `vite` y `postgres`), liberando los puertos `8000`, `5173` y `5432` para trabajar en otros proyectos:
```bash
docker compose down
```

### 8. Activar Hooks Locales de Git (Protección de Claves Jira)
Para evitar que un commit o push incluya accidentalmente claves `CEN-xxx` de otras tareas y dispare automatizaciones erróneas en Jira, activá los hooks versionados del repositorio una sola vez (compatibles con Linux y Git Bash en Windows):
```bash
git config core.hooksPath .githooks
```

---

### 9. Escenario Offline de Demostración (`DemoScenarioSeeder`) y Cuentas Demo
Para poblar el sistema con los **113 barrios oficiales**, **17 CAPS reales**, serie climática de 14 días, 50 pacientes sintéticos, 50 triages, 45 consultas cerradas y 1 auditoría *Clinical Override* (contraseña por defecto `CentinelaDemo2026!`, configurable en `CENTINELA_DEMO_PASSWORD`):

```bash
docker compose exec app php artisan db:seed --class=DemoScenarioSeeder
```

| Rol CAPS | Correo Demo | Módulo Inicial |
| :--- | :--- | :--- |
| Admisión / Mesa de Entrada | `admision@centinela.local` | `/pacientes` |
| Enfermería de Triage | `triage@centinela.local` | `/triage` |
| Médico de Guardia | `medico@centinela.local` | `/consultas` |
| Dirección del CAPS | `director@centinela.local` | `/inicio` |
| Administrador del Sistema | `admin@centinela.local` | `/personal` |

*(Además, `/sala-de-espera` opera como pantalla pública anónima en vivo sin inicio de sesión).*

### 10. Verificación Multientorno (`759` pruebas automatizadas · `v1.1.0`)
```bash
docker compose exec -T app php artisan test       # 670 tests (4.349 aserciones)
docker compose exec -T app ./vendor/bin/pint --test  # 199 archivos PASS
docker compose exec -T app npm run test:js        # 32 tests JS
docker compose exec -T hub_analytics pytest -q    # 57 tests Python/ML
```

### 11. Documentación Técnica, Versionado (`Centinela Docs`) y Auditorías
- **Portal Central y Versiones (`v1.0.0` / `v1.1.0`):** [docs/README.md](docs/README.md) · [docs/changelog.md](docs/changelog.md)
- Manual operativo CAPS: [docs/manuals/manual_operativo_caps.md](docs/manuals/manual_operativo_caps.md)
- Diccionario de base de datos y ERD: [docs/database_dictionary.md](docs/database_dictionary.md)
- Playbook de despliegue aislado (Docker / Caddy 2 / VPS): [docs/deploy/vps_playbook.md](docs/deploy/vps_playbook.md)
- Auditoría Ley N° 25.326 y *Privacy by Design*: [docs/compliance/ley_25326_audit.md](docs/compliance/ley_25326_audit.md)
- Auditoría OWASP Top 10: [docs/security/owasp_audit.md](docs/security/owasp_audit.md)
- Informe Green Software (SCI ISO/IEC 21031): [docs/sustainability/green_software_report.md](docs/sustainability/green_software_report.md)
- Guion de defensa offline en 5 actos: [docs/defense/demo_script.md](docs/defense/demo_script.md)
- Informe Técnico Final TIF: [docs/thesis/informe_final_tfi.md](docs/thesis/informe_final_tfi.md)
