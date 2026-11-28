#!/usr/bin/env bash
set -euo pipefail

# Backup diario comprimido de PostgreSQL/PostGIS (Nodo CAPS y Hub Analitico).
# Ejemplo de cron (todos los dias a las 03:00):
#   0 3 * * * /opt/centinela/deploy/scripts/backup-db.sh >> /var/backups/centinela/backup.log 2>&1
#
# Restauracion manual (ejemplo Nodo CAPS):
#   gunzip -c /var/backups/centinela/caps_YYYYMMDD_HHMMSS.sql.gz \
#     | docker exec -i centinela_caps_db psql -U centinela -d centinela

BACKUP_DIR="${BACKUP_DIR:-/var/backups/centinela}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"

if ! mkdir -p "${BACKUP_DIR}" 2>/dev/null || [ ! -w "${BACKUP_DIR}" ]; then
    BACKUP_DIR="${HOME}/backups/centinela"
    mkdir -p "${BACKUP_DIR}"
fi

backup_container() {
    local container="$1"
    local prefix="$2"
    local default_user="$3"
    local default_db="$4"

    if ! docker ps --format '{{.Names}}' | grep -qx "${container}"; then
        echo "[${TIMESTAMP}] Contenedor ${container} no esta corriendo; se omite."
        return 0
    fi

    local db_user db_name out_file
    db_user="$(docker exec "${container}" sh -c 'printf "%s" "${POSTGRES_USER:-'"${default_user}"'}"')"
    db_name="$(docker exec "${container}" sh -c 'printf "%s" "${POSTGRES_DB:-'"${default_db}"'}"')"
    out_file="${BACKUP_DIR}/${prefix}_${TIMESTAMP}.sql.gz"

    echo "[${TIMESTAMP}] Generando backup de ${container} (${db_name}) -> ${out_file}"
    docker exec "${container}" pg_dump -U "${db_user}" -d "${db_name}" --no-owner --no-acl \
        | gzip -9 > "${out_file}"

    chmod 600 "${out_file}"
    ls -lh "${out_file}"
}

backup_container "centinela_caps_db" "caps" "centinela" "centinela"
backup_container "centinela_hub_db" "hub" "hub_user" "centinela_hub"

echo "[${TIMESTAMP}] Eliminando backups con mas de ${RETENTION_DAYS} dias..."
find "${BACKUP_DIR}" -type f -name "*.sql.gz" -mtime +"${RETENTION_DAYS}" -delete
echo "[${TIMESTAMP}] Backup finalizado correctamente."
