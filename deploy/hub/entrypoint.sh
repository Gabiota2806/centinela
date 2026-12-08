#!/bin/sh
set -eu

WORKERS="${UVICORN_WORKERS:-2}"

if [ -f "/app/backend_analytics/main.py" ]; then
    exec uvicorn backend_analytics.main:app \
        --host 0.0.0.0 \
        --port 8001 \
        --workers "${WORKERS}" \
        --proxy-headers \
        --forwarded-allow-ips="*"
fi

exec uvicorn standby_app:app \
    --host 0.0.0.0 \
    --port 8001 \
    --workers 1 \
    --proxy-headers \
    --forwarded-allow-ips="*"
