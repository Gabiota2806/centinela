# Playbook de Despliegue — Centinela (VM Ubuntu → VPS de Producción)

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
2. Cloná el repositorio temporalmente o descargá `deploy/scripts/bootstrap-ubuntu.sh` y ejecutalo:
   ```bash
   sudo bash deploy/scripts/bootstrap-ubuntu.sh
   ```
   El script crea el usuario `deploy`, activa 2 GB de swap, instala Docker + Compose, configura UFW (`22`, `80`, `443`), habilita Fail2ban y aplica hardening SSH (solo si detecta claves SSH cargadas).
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

| Variable | VM Local (`192.168.1.32`) | VPS con Dominio Propio (HTTPS automático) |
| :--- | :--- | :--- |
| `deploy/proxy/.env` → `CAPS_DOMAIN` | `http://caps.192.168.1.32.nip.io` | `caps.tudominio.com` *(sin `http://`)* |
| `deploy/proxy/.env` → `HUB_DOMAIN` | `http://hub.192.168.1.32.nip.io` | `hub.tudominio.com` *(sin `http://`)* |
| `deploy/caps/.env` → `APP_URL` | `http://caps.192.168.1.32.nip.io` | `https://caps.tudominio.com` |
| `deploy/caps/.env` → `CENTINELA_HUB_URL` | `http://hub.192.168.1.32.nip.io` | `https://hub.tudominio.com` |
| `deploy/caps/.env` → `SESSION_SECURE_COOKIE` | `false` | `true` |

---

## 5. Primer Despliegue y Actualizaciones

**Primer despliegue (incluye barrios de Formosa + 4 usuarios demo por rol):**
```bash
./deploy/scripts/deploy.sh --seed-demo
```

**Credenciales demo creadas por `DemoSeeder`** (contraseña configurada en `CENTINELA_DEMO_PASSWORD`):
- `admision@centinela.local` (Admisión / Mesa de Entrada)
- `triage@centinela.local` (Enfermería de Triage MTS)
- `medico@centinela.local` (Médico de Guardia)
- `director@centinela.local` (Dirección de CAPS)

**Actualizaciones futuras (cada vez que se mergea a `main`):**
```bash
cd /opt/centinela
./deploy/scripts/deploy.sh
```

---

## 6. Backups Automáticos y Restauración

Habilitá el cron diario a las 03:00 (`crontab -e` con el usuario `deploy`):

```cron
0 3 * * * /opt/centinela/deploy/scripts/backup-db.sh >> /var/backups/centinela/backup.log 2>&1
```

Prueba manual inmediata:
```bash
./deploy/scripts/backup-db.sh
ls -lh /var/backups/centinela/
```

Restauración de emergencia (Nodo CAPS):
```bash
gunzip -c /var/backups/centinela/caps_YYYYMMDD_HHMMSS.sql.gz \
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
