"""Cliente Open-Meteo para el Hub Analítico Central con persistencia en PostgreSQL.

Consulta la serie meteorológica diaria de Formosa Capital directamente desde
Open-Meteo (`past_days=28`) y la persiste en `hub.weather_records` para operar
tanto en línea como en modo contingencia offline.
"""

from __future__ import annotations

import logging
from datetime import date, datetime, timedelta
from typing import Any

import httpx
import pandas as pd

from backend_analytics.database import TelemetryRepository
from backend_analytics.pipeline.dataset_builder import ARGENTINA_TZ

logger = logging.getLogger(__name__)


class OpenMeteoHubService:
    """Recolector climático autónomo del Hub FastAPI."""

    BASE_URL = "https://api.open-meteo.com/v1/forecast"
    LATITUDE = -26.18
    LONGITUDE = -58.17
    TIMEZONE = "America/Argentina/Cordoba"

    def __init__(
        self,
        repository: TelemetryRepository,
        *,
        timeout: float = 10.0,
    ) -> None:
        self._repository = repository
        self._timeout = timeout

    def sync_weather(self, past_days: int = 28) -> int:
        """Descarga la serie diaria desde Open-Meteo y la persiste en `hub.weather_records`."""
        params = {
            "latitude": self.LATITUDE,
            "longitude": self.LONGITUDE,
            "daily": "temperature_2m_max,temperature_2m_min,precipitation_sum,relative_humidity_2m_mean",
            "timezone": self.TIMEZONE,
            "past_days": max(1, int(past_days)),
            "forecast_days": 1,
        }
        response = httpx.get(self.BASE_URL, params=params, timeout=self._timeout)
        response.raise_for_status()
        payload = response.json()

        daily = payload.get("daily")
        if not isinstance(daily, dict) or not isinstance(daily.get("time"), list):
            raise ValueError("Respuesta de Open-Meteo sin serie diaria válida.")

        dates: list[str] = daily["time"]
        tmax_list = daily.get("temperature_2m_max") or []
        tmin_list = daily.get("temperature_2m_min") or []
        precip_list = daily.get("precipitation_sum") or []
        hum_list = daily.get("relative_humidity_2m_mean") or []

        records: list[dict[str, Any]] = []
        for idx, raw_date in enumerate(dates):
            if not isinstance(raw_date, str) or not raw_date.strip():
                continue
            tmax = _float_at(tmax_list, idx, default=31.0)
            tmin = _float_at(tmin_list, idx, default=21.0)
            precip = _float_at(precip_list, idx, default=0.0)
            hum = _float_at(hum_list, idx, default=75.0)
            records.append(
                {
                    "recorded_date": raw_date.strip(),
                    "temperature_max": tmax,
                    "temperature_min": tmin,
                    "precipitation_sum": precip,
                    "relative_humidity_mean": hum,
                    "source": "open-meteo",
                }
            )

        if not records:
            return 0
        return self._repository.upsert_weather_records(records)

    def get_weather_df(self, days: int = 35, *, allow_remote_sync: bool = True) -> pd.DataFrame:
        """Retorna la serie climática diaria de los últimos `days` días.

        Si no hay suficientes registros locales, intenta sincronizar desde Open-Meteo
        y, en caso de operar offline sin histórico previo, completa los días faltantes
        con una serie subtropical determinística de contingencia para Formosa Capital.
        """
        df = self._repository.fetch_weather_df(days=days)
        if len(df) < 21 and allow_remote_sync:
            try:
                self.sync_weather(past_days=max(28, days))
                df = self._repository.fetch_weather_df(days=days)
            except Exception as exc:
                logger.warning("No se pudo sincronizar Open-Meteo en el Hub: %s", exc)

        return _ensure_minimum_weather_window(df, min_days=max(21, min(days, 28)))


def _float_at(values: list[Any], idx: int, *, default: float) -> float:
    if idx >= len(values) or values[idx] is None:
        return default
    try:
        return float(values[idx])
    except (TypeError, ValueError):
        return default


def _ensure_minimum_weather_window(df: pd.DataFrame, *, min_days: int = 28) -> pd.DataFrame:
    """Asegura al menos `min_days` días consecutivos para habilitar retardos de 14 días."""
    today = datetime.now(ARGENTINA_TZ).date()
    existing_dates: set[date] = set()
    rows: list[dict[str, Any]] = []

    if not df.empty:
        for rec in df.to_dict(orient="records"):
            dt = pd.to_datetime(rec["recorded_date"]).date()
            existing_dates.add(dt)
            rows.append(
                {
                    "recorded_date": dt.isoformat(),
                    "temperature_max": float(rec["temperature_max"]),
                    "temperature_min": float(rec["temperature_min"]),
                    "precipitation_sum": float(rec["precipitation_sum"]),
                    "relative_humidity_mean": float(rec["relative_humidity_mean"]),
                }
            )

    if len(existing_dates) < min_days:
        # Patrón subtropical determinístico de contingencia (Formosa Capital)
        pattern_rain = [0.0, 4.5, 18.2, 26.4, 14.0, 0.0, 7.5]
        for offset in range(min_days - 1, -1, -1):
            day = today - timedelta(days=offset)
            if day in existing_dates:
                continue
            idx = offset % len(pattern_rain)
            rows.append(
                {
                    "recorded_date": day.isoformat(),
                    "temperature_max": 32.5 + (idx % 3),
                    "temperature_min": 22.0 + (idx % 2),
                    "precipitation_sum": pattern_rain[idx],
                    "relative_humidity_mean": 76.0 + (idx % 5) * 2.0,
                }
            )

    out = pd.DataFrame(rows)
    out["recorded_date"] = pd.to_datetime(out["recorded_date"])
    return out.sort_values("recorded_date").reset_index(drop=True)
