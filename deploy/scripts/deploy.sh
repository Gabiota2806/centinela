#!/usr/bin/env bash
set -euo pipefail

# Despliegue / actualizacion reproducible de Centinela.
# Ejemplos:
#   ./deploy/scripts/deploy.sh --seed-demo          # Primer deploy completo (proxy + hub + caps + datos demo)
#   ./deploy/scripts/deploy.sh                      # Actualizacion normal (git pull + build + migrate + cache)
#   ./deploy/scripts/deploy.sh --mode caps          # Solo Nodo CAPS (servidor local de un CAPS)
#   ./deploy/scripts/deploy.sh --mode hub           # Solo Hub Analitico (servidor central online)
#   ./deploy/scripts/deploy.sh --skip-pull          # Sin git pull (ideal para pruebas en VM)

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"

MODE="all"
SKIP_PULL="0"
SEED_DEMO="0"

while [ "$#" -gt 0 ]; do
    case "$1" in
        --mode)
            MODE="${2:-}"
            shift 2
            ;;
        --skip-pull)
            SKIP_PULL="1"
            shift
            ;;
        --seed-demo)
            SEED_DEMO="1"
            shift
            ;;
        -h|--help)
            sed -n '4,10p' "$0"
            exit 0
            ;;
        *)
            echo "ERROR: Argumento desconocido: $1" >&2
            exit 1
            ;;
    esac
done

if [[ "${MODE}" != "all" && "${MODE}" != "caps" && "${MODE}" != "hub" ]]; then
    echo "ERROR: --mode debe ser all, caps o hub (recibido: ${MODE})." >&2
    exit 1
fi

check_env_file() {
    local env_file="$1"
    local example_file="$2"
    if [ ! -f "${env_file}" ]; then
        echo "ERROR: Falta ${env_file}." >&2
        echo "       Crealo copiando ${example_file} y completando los secretos." >&2
        exit 1
    fi
    if grep -q "REEMPLAZAR_POR_" "${env_file}"; then
        echo "ERROR: ${env_file} todavia contiene valores placeholder 'REEMPLAZAR_POR_'." >&2
        exit 1
    fi
}

wait_healthy() {
    local container="$1"
    local timeout="${2:-90}"
    local elapsed=0
    echo "    Esperando estado healthy de ${container}..."
    while [ "${elapsed}" -lt "${timeout}" ]; do
        local status
        status="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "${container}" 2>/dev/null || echo "missing")"
        if [ "${status}" = "healthy" ]; then
            echo "    OK: ${container} esta healthy."
            return 0
        fi
        if [ "${status}" = "unhealthy" ] || [ "${status}" = "exited" ]; then
            echo "ERROR: ${container} termino en estado '${status}'. Ultimos logs:" >&2
            docker logs --tail 40 "${container}" >&2 || true
            return 1
        fi
        sleep 3
        elapsed=$((elapsed + 3))
    done
    echo "ERROR: Timeout esperando a ${container} (${timeout}s)." >&2
    docker logs --tail 40 "${container}" >&2 || true
    return 1
}

cd "${REPO_ROOT}"

check_env_file "${REPO_ROOT}/deploy/proxy/.env" "${REPO_ROOT}/deploy/proxy/.env.example"
if [[ "${MODE}" == "all" || "${MODE}" == "hub" ]]; then
    check_env_file "${REPO_ROOT}/deploy/hub/.env" "${REPO_ROOT}/deploy/hub/.env.prod.example"
fi
if [[ "${MODE}" == "all" || "${MODE}" == "caps" ]]; then
    check_env_file "${REPO_ROOT}/deploy/caps/.env" "${REPO_ROOT}/deploy/caps/.env.prod.example"
    if grep -Eq '^APP_KEY=[[:space:]]*$' "${REPO_ROOT}/deploy/caps/.env"; then
        echo "ERROR: APP_KEY esta vacio en deploy/caps/.env." >&2
        echo "       Genera uno con: echo \"base64:\$(openssl rand -base64 32)\"" >&2
        exit 1
    fi
fi

if [ "${SKIP_PULL}" = "0" ]; then
    echo "==> Actualizando repositorio (git pull --ff-only)..."
    git pull --ff-only
fi

echo "==> Levantando Reverse Proxy (Caddy) y red centinela_proxy..."
docker compose -f "${REPO_ROOT}/deploy/proxy/docker-compose.yml" up -d

if [[ "${MODE}" == "all" || "${MODE}" == "hub" ]]; then
    echo "==> Construyendo y levantando Hub Analitico (aislado)..."
    docker compose -f "${REPO_ROOT}/deploy/hub/docker-compose.prod.yml" up -d --build --remove-orphans
    wait_healthy "centinela_hub_api" 90
fi

if [[ "${MODE}" == "all" || "${MODE}" == "caps" ]]; then
    echo "==> Construyendo y levantando Nodo CAPS (Laravel + PostGIS)..."
    docker compose -f "${REPO_ROOT}/deploy/caps/docker-compose.prod.yml" build caps_app caps_web
    docker compose -f "${REPO_ROOT}/deploy/caps/docker-compose.prod.yml" up -d --remove-orphans caps_db caps_app
    wait_healthy "centinela_caps_db" 180

    echo "==> Ejecutando migraciones de produccion..."
    docker exec centinela_caps_db sh -c 'psql -v ON_ERROR_STOP=1 -U "${POSTGRES_USER:-centinela}" -d "${POSTGRES_DB:-centinela}" -c "CREATE SCHEMA IF NOT EXISTS centinela;"'
    docker exec centinela_caps_app runuser -u www-data -- php artisan migrate --force

    if [ "${SEED_DEMO}" = "1" ]; then
        echo "==> Cargando datos iniciales de demo (DemoSeeder)..."
        docker exec centinela_caps_app runuser -u www-data -- php artisan db:seed --class=DemoSeeder --force
    fi

    echo "==> Optimizando caches de Laravel y levantando web/workers..."
    docker exec centinela_caps_app runuser -u www-data -- php artisan optimize:clear
    docker exec centinela_caps_app runuser -u www-data -- php artisan config:cache
    docker exec centinela_caps_app runuser -u www-data -- php artisan route:cache
    docker exec centinela_caps_app runuser -u www-data -- php artisan view:cache
    docker exec centinela_caps_app runuser -u www-data -- php artisan event:cache
    docker compose -f "${REPO_ROOT}/deploy/caps/docker-compose.prod.yml" up -d --remove-orphans caps_web caps_worker caps_scheduler caps_reverb
    docker exec centinela_caps_app runuser -u www-data -- php artisan queue:restart

    wait_healthy "centinela_caps_web" 90
fi

echo ""
echo "==> Despliegue completado. Estado de contenedores Centinela:"
docker ps --filter "name=centinela_" --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
