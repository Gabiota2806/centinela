"""Servicio FastAPI de verificacion (modo standby) para el Hub Analitico.

Se ejecuta automaticamente solo mientras backend_analytics/main.py no exista en
la rama desplegada. Permite validar en VM/VPS el reverse proxy, el aislamiento
de red/BD (Ley N° 25.326), el modelo serializado y la autenticacion X-CAPS-Key.
"""

from __future__ import annotations

import hmac
import os
from pathlib import Path

from fastapi import FastAPI, Header, HTTPException
import psycopg

app = FastAPI(title="Centinela Hub Analitico (Standby)", version="0.1.0")

MODEL_PATH = Path("/app/models/risk_classifier.pkl")


def _check_database() -> str:
    database_url = os.getenv("DATABASE_URL", "")
    if not database_url:
        return "unconfigured"
    try:
        with psycopg.connect(database_url, connect_timeout=3) as conn:
            with conn.cursor() as cur:
                cur.execute("SELECT 1")
                cur.fetchone()
        return "connected"
    except Exception:
        return "error"


@app.get("/health")
def health() -> dict[str, object]:
    db_status = _check_database()
    return {
        "status": "ok" if db_status == "connected" else "degraded",
        "mode": "standby",
        "database": db_status,
        "model_artifact_present": MODEL_PATH.is_file(),
    }


@app.get("/api/v1/status")
def authenticated_status(x_caps_key: str | None = Header(default=None)) -> dict[str, object]:
    expected_key = os.getenv("CENTINELA_CAPS_API_KEY", "")
    if not expected_key or not x_caps_key or not hmac.compare_digest(x_caps_key, expected_key):
        raise HTTPException(status_code=401, detail="Invalid or missing X-CAPS-Key")

    return {
        "status": "authorized",
        "mode": "standby",
        "database": _check_database(),
        "model_artifact_present": MODEL_PATH.is_file(),
    }
