#!/usr/bin/env bash
set -euo pipefail

# Backup diario comprimido y cifrado AES-256-CBC (PBKDF2) de PostgreSQL/PostGIS
# (Nodo CAPS y Hub Analitico — Ley N.º 25.326 · Hallazgo H-05).
#
# Requiere definir BACKUP_PASSPHRASE_FILE (recomendado, chmod 600) o BACKUP_PASSPHRASE.
# Ejemplo de cron (todos los dias a las 03:00):
#   0 3 * * * BACKUP_PASSPHRASE_FILE=/etc/centinela/backup.key /opt/centinela/deploy/scripts/backup-db.sh >> /var/backups/centinela/backup.log 2>&1
#
# Restauracion manual (ejemplo Nodo CAPS):
#   openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 \
#     -pass file:/etc/centinela/backup.key \
#     -in /var/backups/centinela/caps_YYYYMMDD_HHMMSS.sql.gz.enc \
#     | gunzip -c \
#     | docker exec -i centinela_caps_db psql -U centinela -d centinela

BACKUP_DIR="${BACKUP_DIR:-/var/backups/centinela}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
BACKUP_PASSPHRASE_FILE="${BACKUP_PASSPHRASE_FILE:-}"
BACKUP_PASSPHRASE="${BACKUP_PASSPHRASE:-}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"

if ! command -v openssl >/dev/null 2>&1; then
    echo "ERROR: openssl es obligatorio para cifrar los respaldos clinicos (Ley N.º 25.326 · H-05)." >&2
    exit 1
fi

if [ -n "${BACKUP_PASSPHRASE_FILE}" ]; then
    if [ ! -r "${BACKUP_PASSPHRASE_FILE}" ] || [ ! -s "${BACKUP_PASSPHRASE_FILE}" ]; then
        echo "ERROR: BACKUP_PASSPHRASE_FILE (${BACKUP_PASSPHRASE_FILE}) no existe, esta vacio o no es legible." >&2
        exit 1
    fi
    OPENSSL_PASS_ARG="file:${BACKUP_PASSPHRASE_FILE}"
elif [ -n "${BACKUP_PASSPHRASE}" ]; then
    export BACKUP_PASSPHRASE
    OPENSSL_PASS_ARG="env:BACKUP_PASSPHRASE"
else
    echo "ERROR: Debe definir BACKUP_PASSPHRASE_FILE o BACKUP_PASSPHRASE para cifrar los respaldos (Ley N.º 25.326 · H-05)." >&2
    exit 1
fi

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
    out_file="${BACKUP_DIR}/${prefix}_${TIMESTAMP}.sql.gz.enc"

    echo "[${TIMESTAMP}] Generando backup cifrado de ${container} (${db_name}) -> ${out_file}"
    docker exec "${container}" pg_dump -U "${db_user}" -d "${db_name}" --no-owner --no-acl \
        | gzip -9 \
        | openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -pass "${OPENSSL_PASS_ARG}" -out "${out_file}"

    chmod 600 "${out_file}"
    ls -lh "${out_file}"
}

backup_container "centinela_caps_db" "caps" "centinela" "centinela"
backup_container "centinela_hub_db" "hub" "hub_user" "centinela_hub"

echo "[${TIMESTAMP}] Eliminando backups con mas de ${RETENTION_DAYS} dias..."
find "${BACKUP_DIR}" -type f \( -name "*.sql.gz.enc" -o -name "*.sql.gz" \) -mtime +"${RETENTION_DAYS}" -delete
echo "[${TIMESTAMP}] Backup finalizado correctamente."
