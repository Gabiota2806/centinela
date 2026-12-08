# Playbook de Despliegue — Centinela (VM Ubuntu → VPS de Producción)

| Versión Doc | Fecha | Autor / Rol | Resumen de cambios |
| :---: | :---: | :--- | :--- |
| **`v1.1.0`** | 2026-12-08 | Antonio Gabriel Pineda | Autodetección de puerto SSH (`5681`), DNS híbrido Cloudflare (`Solo DNS` vs Redirect 301), SMTP `smtps:465`, `UVICORN_WORKERS=1` y validación real de los 9 contenedores en DonWeb (`centinelafsa.site`) |
| **`v1.0.0`** | 2026-12-02 | Antonio Gabriel Pineda | Topología aislada inicial `deploy/{caps,hub,proxy,scripts}` con Caddy 2 y backups |

Esta guía documenta cómo levantar la arquitectura completa de **Centinela** usando Docker Compose con **aislamiento físico y lógico** entre el **Nodo CAPS** (Laravel + PostGIS) y el **Hub Analítico** (FastAPI + PostGIS) según **Ley N° 25.326**.

---

## 1. Arquitectura de Producción

```text
Internet / LAN (80 / 443)
          │
     ┌────▼─────────────┐
     │  centinela_proxy │  (Caddy 2 · HTTPS automático en VPS)
     └────┬────────┬────┘
          │        │         Red externa: centinela_proxy
   ┌──────▼───┐  ┌─▼────────┐
   │ caps_web │  │ hub_api  │  (Única comunicación entre ambos: HTTP REST + X-CAPS-Key)
   └────┬─────┘  └────┬─────┘
        │             │
  caps_internal   hub_internal   (Redes Docker 100% aisladas, sin puertos DB al host)
   ┌────▼─────┐  ┌────▼─────┐
   │ caps_app │  │  hub_db  │  (PostgreSQL 18 + PostGIS · BD centinela_hub)
   │ caps_wrk │  └──────────┘
   │ caps_sch │
   │ caps_db  │  (PostgreSQL 18 + PostGIS · BD centinela)
   └──────────┘
```

---

## 2. Requisitos Recomendados para la VPS

- **Sistema operativo:** Ubuntu 24.04 LTS o 26.04 LTS (*Plain OS*, sin cPanel/Plesk).
- **Recursos mínimos (1 VPS con ambos stacks):** 2 vCPU, 4 GB RAM (+ 2 GB swap), 40 GB SSD.
- **Dominio:** Propio (ej. `caps.centinela.org` y `hub.centinela.org`) o subdominio gratuito (DuckDNS) apuntando con registros `A` a la IP pública de la VPS.

---

## 3. Preparación Inicial de una VPS Nueva (5 minutos)

1. Conectate como `root` por primera vez:
   ```bash
   ssh root@<IP_VPS>
   ```
2. Cloná el repositorio temporalmente o descargá `deploy/scripts/bootstrap-ubuntu.sh` y ejecutalo (autodetecta el puerto SSH activo —por ejemplo `5681` en DonWeb— o acepta `SSH_PORT=<puerto>` y `SWAP_SIZE_GB=3` para planes de 2 GB RAM):
   ```bash
   sudo SWAP_SIZE_GB=3 bash deploy/scripts/bootstrap-ubuntu.sh
   ```
   El script crea el usuario `deploy`, activa el archivo de swap, instala Docker + Compose, configura UFW (`<SSH_PORT>`, `80`, `443`), habilita Fail2ban en `<SSH_PORT>`, crea `/etc/centinela` y aplica hardening SSH (solo si detecta claves SSH cargadas).
3. **Verificá el acceso en otra terminal antes de cerrar `root`:**
   ```bash
   ssh deploy@<IP_VPS>
   ```

---

## 4. Configuración de Entornos (`.env`)

Cloná el repo en `/opt/centinela` como usuario `deploy`:

```bash
git clone <URL_DEL_REPO> /opt/centinela
cd /opt/centinela
```

Creá los tres `.env` a partir de las plantillas:

```bash
cp deploy/proxy/.env.example deploy/proxy/.env
cp deploy/caps/.env.prod.example deploy/caps/.env
cp deploy/hub/.env.prod.example deploy/hub/.env
```

Generá secretos criptográficos seguros:

```bash
# APP_KEY para deploy/caps/.env
echo "base64:$(openssl rand -base64 32)"

# Clave compartida X-CAPS-Key (misma en deploy/caps/.env y deploy/hub/.env)
openssl rand -hex 32

# Contraseñas independientes para caps_db y hub_db
openssl rand -hex 24
openssl rand -hex 24
```

### Diferencia entre VM Local y VPS Real

| Variable | Red local CAPS (TLS interno) | VPS con Dominio Público (Let's Encrypt) |
| :--- | :--- | :--- |
| `deploy/proxy/.env` → `CADDY_TLS` | `internal` | `correo@tudominio.com` |
| `deploy/proxy/.env` → `CAPS_DOMAIN` | `caps.192.168.1.32.nip.io` | `caps.tudominio.com` *(sin `http://`)* |
| `deploy/proxy/.env` → `HUB_DOMAIN` | `hub.192.168.1.32.nip.io` | `hub.tudominio.com` *(sin `http://`)* |
| `deploy/caps/.env` → `APP_URL` | `https://caps.192.168.1.32.nip.io` | `https://caps.tudominio.com` |
| `deploy/caps/.env` → `CENTINELA_HUB_URL` | `https://hub.192.168.1.32.nip.io` | `https://hub.tudominio.com` |
| `deploy/caps/.env` → `SESSION_SECURE_COOKIE` | `true` | `true` |
| `deploy/caps/.env` → `CENTINELA_DEMO_PASSWORD` | Clave propia `>= 12` chars (H-02) | Clave propia `>= 12` chars (H-02) |

---

## 5. Primer Despliegue y Actualizaciones

**Primer despliegue (incluye 113 barrios + 17 CAPS + 5 usuarios iniciales con cambio de contraseña obligatorio en producción):**
```bash
./deploy/scripts/deploy.sh --seed-demo
```

**Credenciales iniciales creadas por `DemoSeeder`** (contraseña obligatoria `>= 12` caracteres definida en `CENTINELA_DEMO_PASSWORD`; en producción exige cambio al primer ingreso + 2FA TOTP):
- `admision@centinela.local` (Admisión / Mesa de Entrada)
- `triage@centinela.local` (Enfermería de Triage MTS)
- `medico@centinela.local` (Médico de Guardia)
- `director@centinela.local` (Dirección de CAPS)
- `admin@centinela.local` (Administrador del Sistema — módulo `/personal`)

**Actualizaciones futuras (cada vez que se mergea a `main`):**
```bash
cd /opt/centinela
./deploy/scripts/deploy.sh
```

---

## 6. Backups Automáticos Cifrados (H-05) y Restauración

Generá la clave de cifrado una sola vez como `deploy`:
```bash
openssl rand -base64 32 > /etc/centinela/backup.key
chmod 600 /etc/centinela/backup.key
```

Habilitá el cron diario a las 03:00 (`crontab -e` con el usuario `deploy`):

```cron
0 3 * * * BACKUP_PASSPHRASE_FILE=/etc/centinela/backup.key /opt/centinela/deploy/scripts/backup-db.sh >> /var/backups/centinela/backup.log 2>&1
```

Prueba manual inmediata:
```bash
BACKUP_PASSPHRASE_FILE=/etc/centinela/backup.key ./deploy/scripts/backup-db.sh
ls -lh /var/backups/centinela/
```

Restauración de emergencia (Nodo CAPS):
```bash
openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 \
  -pass file:/etc/centinela/backup.key \
  -in /var/backups/centinela/caps_YYYYMMDD_HHMMSS.sql.gz.enc \
  | gunzip -c \
  | docker exec -i centinela_caps_db psql -U centinela -d centinela
```

---

## 7. Separación en Dos Servidores Físicos (CAPS Local + Hub Online)

Cuando el Nodo CAPS pase a un servidor local en el centro de salud y el Hub quede en una VPS online, **no cambia ninguna línea de código**:

1. **En la VPS del Hub:** configurar `deploy/proxy/.env` y `deploy/hub/.env`, luego ejecutar:
   ```bash
   ./deploy/scripts/deploy.sh --mode hub
   ```
2. **En el servidor del CAPS:** configurar `deploy/proxy/.env` y `deploy/caps/.env` apuntando `CENTINELA_HUB_URL=https://hub.tudominio.com` con la misma `CENTINELA_CAPS_API_KEY`, luego ejecutar:
   ```bash
   ./deploy/scripts/deploy.sh --mode caps
   ```

---

## 8. Caso de Producción Verificado (DonWeb + Cloudflare + Hostinger Mail)

La configuración productiva de referencia de Centinela (`v1.1.0`) corre en una VPS **DonWeb Cloud Server** (`Ubuntu 24.04.5 LTS Mínima`, `2 vCPU / 2 GB RAM / 24 GB SSD` + **`SWAP_SIZE_GB=3`**) con acceso SSH endurecido por clave **Ed25519** en puerto **`5681`**:

- **DNS híbrido en Cloudflare:** `caps.<dominio>` y `hub.<dominio>` en **Solo DNS (nube gris)** para emisión TLS directa con Let's Encrypt en Caddy 2 y soporte nativo de WebSockets `wss://`; dominio raíz `@` y `www` en **Proxied** con SSL **Full** y *Redirect Rule 301* dinámica hacia `https://caps.<dominio>`.
- **Capacidad del Hub en 2 GB RAM:** fijar `UVICORN_WORKERS=1` en `deploy/hub/.env` (los 9 contenedores de proxy + CAPS + Hub operan simultáneamente en **`~487 MiB` de RAM combinada**).
- **Correo SMTP (recuperación de contraseña):** configurar `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtps`, `MAIL_PORT=465` (SSL implícito, p. ej. `smtp.hostinger.com`) y `MAIL_FROM_ADDRESS`.
- **Mantenimiento automático (`H-08`):** `caps_scheduler` ejecuta diariamente `telemetry:prune-sent --days=30` a las `03:30` hora local sin alterar eventos `pending` o `failed`.
