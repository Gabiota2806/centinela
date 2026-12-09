"""Pruebas del proveedor de features en vivo (DatabaseFeatureProvider + OpenMeteoHubService)."""

from __future__ import annotations

from datetime import datetime, timedelta, timezone
from uuid import uuid4

from backend_analytics.database import InMemoryTelemetryRepository
from backend_analytics.ml.train_random_forest import DEFAULT_MODEL_PATH
from backend_analytics.routers.predict import DatabaseFeatureProvider, RiskInferenceService
from backend_analytics.schemas.telemetry import TelemetryEventIn
from backend_analytics.services.open_meteo import OpenMeteoHubService


def _make_event(neighborhood_id: int, days_ago: int, diagnosis: str) -> TelemetryEventIn:
    recorded_at = datetime.now(timezone(timedelta(hours=-3))) - timedelta(days=days_ago)
    return TelemetryEventIn(
        event_uuid=uuid4(),
        caps_code="CAPS-TEST-01",
        neighborhood_id=neighborhood_id,
        neighborhood_name=f"Barrio {neighborhood_id}",
        age_group="adulto",
        triage_priority="orange" if diagnosis == "sospecha_dengue" else "yellow",
        presumptive_diagnosis=diagnosis,
        symptoms_summary="fiebre y mialgias",
        temperature_c=39.2,
        recorded_at=recorded_at,
    )


def test_database_feature_provider_evaluates_real_cases_and_zero_incidence_neighborhoods() -> None:
    repo = InMemoryTelemetryRepository()
    today = datetime.now(timezone(timedelta(hours=-3))).date()

    # Cargar 28 días de clima con lluvias intensas y temperatura cálida en hub.weather_records
    weather_records = [
        {
            "recorded_date": (today - timedelta(days=d)).isoformat(),
            "temperature_max": 34.0,
            "temperature_min": 23.0,
            "precipitation_sum": 18.0 if d in {7, 8, 9, 14, 15} else 1.0,
            "relative_humidity_mean": 82.0,
            "source": "test",
        }
        for d in range(28, -1, -1)
    ]
    repo.upsert_weather_records(weather_records)

    # Cargar casos reales en el barrio 14 durante las últimas 3 semanas (deja al barrio 1 con 0 casos)
    for d in (2, 3, 4, 8, 9, 10, 11, 15, 16, 17):
        repo.save_event(_make_event(14, d, "sospecha_dengue"))

    weather_service = OpenMeteoHubService(repo)
    provider = DatabaseFeatureProvider(
        repo,
        weather_service,
        total_neighborhoods=5,
        min_events=5,
    )
    service = RiskInferenceService(model_path=DEFAULT_MODEL_PATH, feature_provider=provider)

    batch = service.predict_all(neighborhood_ids=[1, 14])
    by_id = {item["neighborhood_id"]: item for item in batch["items"]}

    assert set(by_id.keys()) == {1, 14}
    # El barrio 1 no tuvo casos ni sospechas -> riesgo bajo real
    assert by_id[1]["risk_level"] == "low"
    # El barrio 14 tuvo brote sostenido en semanas previas + lluvia -> riesgo elevado
    assert by_id[14]["risk_level"] in {"moderate", "high"}
    assert by_id[14]["risk_score"] > by_id[1]["risk_score"]
