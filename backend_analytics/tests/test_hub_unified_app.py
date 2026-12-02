"""Pruebas integrales E2E de la aplicación FastAPI unificada del Hub (CEN-66).

Valida que `backend_analytics.main:create_app()` exponga conjuntamente:
- GET /health
- POST /api/v1/telemetry (validación estricta sin PII, idempotencia y X-CAPS-Key)
- GET /api/v1/neighborhoods/risks y GET /api/v1/neighborhoods/{id}/risk (< 200 ms)
"""

from __future__ import annotations

import time

import pytest
from fastapi.testclient import TestClient

from backend_analytics.config import HubSettings, get_settings
from backend_analytics.database import InMemoryTelemetryRepository, get_telemetry_repository
from backend_analytics.main import create_app

UNIFIED_CAPS_KEY = "unified-hub-e2e-secret-2026"
VALID_HEADERS = {"X-CAPS-Key": UNIFIED_CAPS_KEY}


@pytest.fixture()
def unified_client() -> tuple[TestClient, InMemoryTelemetryRepository]:
    repo = InMemoryTelemetryRepository()
    settings = HubSettings(
        caps_api_key=UNIFIED_CAPS_KEY,
        database_url="postgresql://hub_user:hub_secret@postgres:5432/centinela_hub",
        db_schema="hub",
        auto_init_db=False,
    )
    app = create_app(settings=settings, repository=repo)
    app.dependency_overrides[get_settings] = lambda: settings
    app.dependency_overrides[get_telemetry_repository] = lambda: repo

    with TestClient(app) as client:
        yield client, repo


def test_unified_hub_exposes_health_telemetry_and_prediction_routes(
    unified_client: tuple[TestClient, InMemoryTelemetryRepository],
) -> None:
    client, _ = unified_client

    health = client.get("/health")
    assert health.status_code == 200
    assert health.json()["status"] == "ok"

    schema = client.get("/openapi.json").json()
    paths = set(schema["paths"].keys())
    assert "/health" in paths
    assert "/api/v1/telemetry" in paths
    assert "/api/v1/neighborhoods/risks" in paths
    assert "/api/v1/neighborhoods/{neighborhood_id}/risk" in paths


def test_unified_hub_enforces_shared_caps_key_across_telemetry_and_inference(
    unified_client: tuple[TestClient, InMemoryTelemetryRepository],
) -> None:
    client, repo = unified_client

    telemetry_unauth = client.post("/api/v1/telemetry", json={})
    assert telemetry_unauth.status_code == 401

    batch_unauth = client.get("/api/v1/neighborhoods/risks")
    assert batch_unauth.status_code == 401

    single_unauth = client.get(
        "/api/v1/neighborhoods/14/risk",
        headers={"X-CAPS-Key": "clave-invalida"},
    )
    assert single_unauth.status_code == 401
    assert repo.count_events() == 0


def test_unified_hub_e2e_telemetry_ingestion_and_fast_batch_inference(
    unified_client: tuple[TestClient, InMemoryTelemetryRepository],
) -> None:
    client, repo = unified_client

    valid_payload = {
        "event_uuid": "660e8400-e29b-41d4-a716-446655440066",
        "caps_code": "CAPS-CODDA-01",
        "neighborhood_id": 14,
        "neighborhood_name": "San Miguel",
        "age_group": "adulto",
        "triage_priority": "orange",
        "presumptive_diagnosis": "sospecha_dengue",
        "symptoms_summary": "dengue_suspicion",
        "temperature_c": 39.4,
        "recorded_at": "2026-11-28T15:30:00-03:00",
    }

    # 1) Rechaza 422 si se intenta inyectar cualquier identificador personal (Ley N° 25.326)
    pii_payload = {**valid_payload, "dni": "42888111"}
    rejected = client.post("/api/v1/telemetry", json=pii_payload, headers=VALID_HEADERS)
    assert rejected.status_code == 422
    assert repo.count_events() == 0

    # 2) Acepta 202 con payload disociado y mantiene idempotencia
    accepted = client.post("/api/v1/telemetry", json=valid_payload, headers=VALID_HEADERS)
    assert accepted.status_code == 202
    assert accepted.json() == {
        "status": "accepted",
        "event_uuid": valid_payload["event_uuid"],
    }
    assert repo.count_events() == 1

    # 3) Inferencia batch de los 113 barrios de Formosa Capital bajo el umbral < 200 ms
    start = time.perf_counter()
    batch = client.get("/api/v1/neighborhoods/risks", headers=VALID_HEADERS)
    elapsed_ms = (time.perf_counter() - start) * 1000.0

    assert batch.status_code == 200
    body = batch.json()
    assert body["model_version"] == "rf-v1.0"
    assert len(body["items"]) == 113
    assert {item["risk_level"] for item in body["items"]} == {"low", "moderate", "high"}
    assert elapsed_ms < 200.0, f"Latencia batch unificada excesiva: {elapsed_ms:.2f} ms"

    # 4) Inferencia individual por barrio
    single = client.get("/api/v1/neighborhoods/14/risk", headers=VALID_HEADERS)
    assert single.status_code == 200
    single_body = single.json()
    assert single_body["neighborhood_id"] == 14
    assert single_body["model_version"] == "rf-v1.0"
    assert single_body["risk_level"] in {"low", "moderate", "high"}
