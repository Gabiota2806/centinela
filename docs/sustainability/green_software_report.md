# Evaluación de Eficiencia Energética y Green Software

| Versión Doc | Fecha | Autor / Rol | Resumen de cambios |
| :---: | :---: | :--- | :--- |
| **`v1.1.0`** | 2026-12-08 | Equipo Centinela | Actualización final: `Laravel 13.45.0`, **18 tablas / 41 índices**, bundle `812 KB`, medición real en VPS productiva (`9` contenedores en `~487 MiB`) e incorporación de Reverb *push* (`PR #39`) |
| **`v1.0.0`** | 2026-11-28 | Enrique Maximiliano González | Medición basal Docker, planes `EXPLAIN ANALYZE`, presupuesto SQL $O(1)$ y cálculo SCI (`~1,04 gCO₂eq/episodio`) |

- **Proyecto:** Centinela — Sistema de Gestión de Triage Digital y Alerta Temprana Epidemiológica (Nodo Edge CAPS)
- **Marcos de Referencia:** Green Software Foundation (GSF — Principios de Ingeniería de Software Verde) e **ISO/IEC 21031** (*Software Carbon Intensity — SCI*)
- **Fecha de Medición:** 2026-12-08 *(medición basal de desarrollo: 2026-11-28)*
- **Entorno Medido:** Desarrollo en Docker (`centinela_app` con PHP `8.5.12` + OPcache, Laravel `13.45.0`, Livewire `4.4.8`, Reverb `1.14.0`, Node.js `26.13.0`, PostgreSQL `18` + PostGIS `3.7`) + **validación en producción sobre VPS DonWeb (`2 vCPU / 2 GB RAM`, 9 contenedores completos = `~487 MiB` RAM combinada)**.
- **Responsable:** Enrique Maximiliano González *(línea base)* · Equipo Centinela *(actualización productiva `v1.1.0`)*

---

## 1. Resumen Ejecutivo

La arquitectura distribuida **Edge-to-Hub** de **Centinela** fue diseñada para operar de forma continua (*offline-first*) en Centros de Atención Primaria de la Salud (CAPS) de Formosa Capital sobre infraestructura de cómputo modesta ya disponible en los efectores públicos.

Las mediciones empíricas efectuadas sobre el entorno Dockerizado del nodo Edge evidencian una huella computacional y energética sumamente acotada:
- **Consumo en ejecución del stack completo (`app` + `postgres`):** **158,5 MiB de RAM combinada** y **0,08% de CPU** en estado operativo basal.
- **Memoria pico por petición PHP:** **28,0 a 32,0 MiB** en todas las pantallas clínicas y epidemiológicas.
- **Escalabilidad SQL libre de N+1 ($O(1)$):** verificada automáticamente en CI (`QueryEfficiencyBudgetTest`) para `MedicalQueue`, `PatientDirectory`, `EvaluatePatient` y caché climática de contingencia (**0 queries SQL** en acierto de caché).
- **Aceleración por indexación PostgreSQL / PostGIS:** reducción del **94,5%** del tiempo de ejecución espacial (`1,327 ms` con índice GIST vs `24,338 ms` con `Seq Scan`) y del **90,8%** en cola médica sobre 5.030 episodios (`0,248 ms` con índice vs `2,700 ms` sin índice, con **11,2× menos lectura de buffers**).
- **Intensidad de Carbono de Software estimada (SCI):** **~1,04 gCO₂eq por episodio clínico atendido** (`1.042,6 gCO₂eq` por cada 1.000 episodios), representando una reducción neta estimada superior al **85%** respecto de un circuito tradicional basado en formularios de papel A4.

---

## 2. Metodología de Medición

Todas las métricas presentadas en este informe se obtuvieron directamente del entorno de ejecución de Centinela mediante instrumentos reproducibles:
1. **Huella de contenedores y memoria:** `docker stats --no-stream` sobre `centinela_app` y `centinela_postgis`, y `docker images` para tamaño de artefactos.
2. **Planes de ejecución SQL/PostGIS:** `EXPLAIN (ANALYZE, BUFFERS)` en PostgreSQL 18 + PostGIS 3.7 sobre los 113 barrios reales de Formosa Capital (`centinela.neighborhoods`), serie meteorológica (`centinela.weather_records`) y un banco controlado de 5.030 triages (5.000 históricos cerrados + 30 activos) ejecutado dentro de transacción con `ROLLBACK` en `centinela_test`.
3. **Perfilado de capa HTTP/PHP:** instrumentación directa del kernel HTTP de Laravel midiendo latencia (`microtime`), cantidad de consultas SQL (`DB::listen`), tamaño de respuesta HTML en bytes y memoria pico asignada (`memory_get_peak_usage(true)`).
4. **Regresión automatizada de eficiencia SQL:** suite PHPUnit `tests/Feature/Sustainability/QueryEfficiencyBudgetTest.php` integrada a pruebas continuas.
5. **Huella de activos frontend:** inspección del bundle de producción Vite (`public/build/assets/`).
6. **Cálculo de carbono digital:** especificación **SCI (ISO/IEC 21031)** con factor de emisión de la red eléctrica argentina (SADI / CAMMESA).

---

## 3. Mediciones Empíricas del Servidor y Base de Datos

### 3.1. Consumo de Recursos en Contenedores Docker

Medición obtenida mediante `docker stats --no-stream`:

| Contenedor | Servicio | CPU (%) | Memoria en Uso | % RAM Host (3,73 GiB) | Tamaño de Imagen |
| :--- | :--- | :---: | :---: | :---: | :---: |
| `centinela_app` | PHP 8.5.12 + Laravel 13 + Node 26 | `0.04%` | `114.8 MiB` | `3.00%` | `1.26 GB` *(entorno dev con Node+Composer)* |
| `centinela_postgis` | PostgreSQL 18 + PostGIS 3.7 | `0.04%` | `43.71 MiB` | `1.14%` | `981 MB` |
| **Total Nodo Edge** | **Stack Operativo Completo** | **`0.08%`** | **`158.51 MiB`** | **`4.14%`** | **`2.24 GB`** |

**Interpretación de eficiencia de hardware (*Hardware Efficiency*):** El consumo basal de ~159 MiB de RAM en desarrollo —y **`~487 MiB` combinados para los 9 contenedores completos de producción** (Caddy 2 + PostgreSQL/PostGIS Node/Hub + PHP-FPM + Nginx + Worker + Scheduler + Reverb + FastAPI ML) dentro de una VPS de apenas `2 GB` RAM— demuestra que es posible reutilizar equipamiento de oficina o infraestructura modesta sin requerir servidores sobredimensionados, reduciendo emisiones incorporadas (*embodied carbon*).

### 3.2. Perfilado de Pantallas Clínicas (Latencia, SQL, Payload y Memoria PHP)

Medición efectuada en `centinela_app` con usuario autenticado (`director`):

| Ruta | Módulo | HTTP | Tiempo (ms) | Queries SQL | Tamaño HTML | Memoria Pico PHP | Escalabilidad SQL |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| `/ingresar` *(antes `/login`)* | Autenticación | `200` | `80.12 ms` | `3` | `8.15 KB` | `28.00 MiB` | $O(1)$ |
| `/inicio` *(antes `/dashboard`)* | Panel Epidemiológico + Visor Mapa | `200` | `57.72 ms` | `4` | `31.62 KB` | `28.00 MiB` | $O(1)$ |
| `/pacientes` | Padrón de Pacientes (`PatientDirectory`) | `200` | `207.67 ms` | `7` | `34.70 KB` | `30.00 MiB` | $O(1)$ *(verificado)* |
| `/triage` | Triage MTS (`EvaluatePatient` + modales) | `200` | `128.35 ms` | `13` | `52.62 KB` | `30.00 MiB` | $O(1)$ *(verificado)* |
| `/consultas` | Cola Médica (`MedicalQueue`) | `200` | `119.31 ms` | `9` | `46.82 KB` | `32.00 MiB` | $O(1)$ *(verificado)* |
| `/epidemiologia/configuracion` | Parámetros + Clima (`EpidemiologySettings`) | `200` | `98.74 ms` | `7` | `48.43 KB` | `32.00 MiB` | $O(1)$ *(verificado)* |

*Nota:* Las mediciones incluyen la sobrecarga de hidratación inicial de Laravel/Livewire; las actualizaciones posteriores ocurren por evento *push* WebSocket vía Laravel Reverb o mediante diferencias JSON mínimas de Livewire.

### 3.3. Optimización de Consultas e Índices PostgreSQL 18 / PostGIS 3.7

El esquema `centinela` mantiene **41 índices** activos sobre **18 tablas** (incluyendo índices B-Tree compuestos, el índice único parcial `uq_triages_one_active_per_patient` sobre triages activos, y dos índices espaciales **GIST** en `neighborhoods` y `health_centers`). Comparativa de planes reales con `EXPLAIN (ANALYZE, BUFFERS)`:

| Consulta Crítica | Escenario Evaluado | Con Índice (Plan Real) | Sin Índice (`Seq Scan` Forzado) | Mejora Medida |
| :--- | :--- | :--- | :--- | :--- |
| **Georreferenciación barrial (`ST_Contains`)** | 113 polígonos reales de Formosa Capital (`neighborhoods`) | `Index Scan` (`neighborhoods_geometry_spatialindex` GIST) — **`1.327 ms`**, 1 búsqueda, 0 filas descartadas | `Seq Scan` — **`24.338 ms`**, 112 filas descartadas por filtro | **18,3× más rápido (-94,5% tiempo CPU)** |
| **Cola médica activa (`Triage::activeQueue`)** | 5.030 episodios (5.000 cerrados + 30 activos) | `Index Scan` (`triages_status_index`) — **`0.248 ms`**, `9` buffers (`72 KB`), 0 filas descartadas | `Seq Scan` — **`2.700 ms`**, `101` buffers (`808 KB`), 5.000 filas descartadas | **10,9× más rápido (-90,8% tiempo) y 11,2× menos I/O** |
| **Serie climática reciente (7 días)** | `weather_records` ordenado por `recorded_date DESC` | `Index Scan Backward` (`weather_records_recorded_date_unique`) — **`1.235 ms`**, `2` buffers (`16 KB`) | Escaneo completo de tabla | **Acceso indexado directo + 0 SQL en caché caliente** |

**Hallazgo técnico de optimización detectado en `EXPLAIN ANALYZE`:**
En la consulta de cola médica sobre 5.030 filas, el planificador eligió `triages_status_index` y realizó un `Sort` en memoria (`29 KB`) sobre las 30 filas activas debido a la expresión `CASE final_priority ...` en el `ORDER BY`. Aunque `0,248 ms` se ubica **80× por debajo del umbral contractual de `< 20 ms`** (`docs/specs/00_contracts.md`), para proyecciones multianuales (>50.000 episodios por CAPS) se recomienda evaluar un **índice parcial** sobre estados activos (`CREATE INDEX idx_triages_only_active ON triages (final_priority, created_at) WHERE status IN ('pending_consultation', 'called', 'in_consultation')`), lo que evita indexar filas históricas cerradas y reduce tanto almacenamiento en disco como escrituras en cada cierre de consulta.

---

## 4. Eficiencia en Frontend, Red y Patrón Offline-First

### 4.1. Inventario del Bundle Compilado (`public/build/`)

| Categoría de Activo | Archivos | Tamaño en Disco | Estrategia de Eficiencia |
| :--- | :--- | :---: | :--- |
| Núcleo JS de aplicación | `app-*.js` | `2.0 KB` | Carga mínima en pantallas clínicas; cero frameworks SPA pesados. |
| Hoja de estilos Tailwind CSS | `app-*.css` | `61.0 KB` | Purga estática de utilidades no utilizadas en compilación. |
| Motor geoespacial Leaflet + Heatmap + CAPS | `leaflet-src-*.js` (`146 KB`), `map-*.js` (`23 KB`), `HeatLayer-*.js` (`5.1 KB`), CSS (`14.4 KB`) | `~188.5 KB` | **Lazy-loading dinámico** (`import('leaflet')`) exclusivamente en `/inicio`; renderizado en `<canvas>` (`preferCanvas: true`) en lugar de DOM SVG masivo; capa de 17 CAPS y caché `localStorage` (`centinela.geo.neighborhoods.v1`). |
| Cliente WebSocket Tiempo Real (Reverb / Echo) | `pusher-*.js` (`90 KB`), `centinela-ws-*.js` (`5.3 KB`), `rate-limit-ws-*.js` (`1.9 KB`) | `~97.2 KB` | **Lazy-loading bajo demanda**: sustituye *polling* redundante por eventos *push* sin PII en `/sala-de-espera`, `/consultas`, `/triage` y `/inicio`. |
| Tipografía local Plus Jakarta Sans | Subconjuntos `.woff2`/`.woff` (`@fontsource/plus-jakarta-sans`) | `~428 KB` en disco (`~48–60 KB` transferidos por navegador para `latin` `.woff2`) | Cero peticiones DNS/TLS a Google Fonts CDN; caché inmutable local y operación 100% offline. |
| Iconografía vectorial | `resources/views/components/icon.blade.php` | `8.5 KB` fuente | SVGs inline mínimos (Heroicons/Lucide) sin descargar fuentes de íconos ni paquetes externos. |
| **Total `public/build/`** | Manifiesto + activos completos | **`812 KB`** | Sin dependencias CDN de terceros en tiempo de ejecución. |

### 4.2. Eficiencia de Red en Arquitectura Edge-to-Hub

1. **Procesamiento local 100% en LAN:** Toda la admisión, evaluación MTS, reclasificación y consulta médica ocurre en el servidor del CAPS sin tráfico WAN por pantalla.
2. **Ingesta meteorológica acotada:** `weather:fetch-daily` ejecuta **1 sola solicitud HTTP diaria** a Open-Meteo (programada a las `06:00`) y alimenta una caché de contingencia de 7 días (`OpenMeteoService::CONTINGENCY_CACHE_KEY`), evitando cientos de consultas redundantes a APIs externas.
3. **Telemetría disociada minimalista:** El patrón Outbox asíncrono transmite un único documento JSON anonimizado (~350–450 bytes, sin PII ni adjuntos) por consulta cerrada, reduciendo volumen de red y desacoplando reintentos ante cortes de conectividad.

---

## 5. Estimación de Huella de Carbono Digital — SCI (ISO/IEC 21031)

La especificación **Software Carbon Intensity (SCI)** de la Green Software Foundation define la intensidad de carbono por unidad funcional $R$:

$$\text{SCI} = \frac{(E \times I) + M}{R}$$

Donde:
- **$E$**: Energía eléctrica consumida por el sistema para atender la unidad funcional (kWh).
- **$I$**: Intensidad de carbono marginal/media de la red eléctrica donde opera el nodo ($\text{gCO}_2\text{eq/kWh}$).
- **$M$**: Emisiones incorporadas (*embodied carbon*) prorrateadas del hardware sobre el que corre el software ($\text{gCO}_2\text{eq}$).
- **$R$**: Unidad funcional elegida: **1.000 episodios clínicos completos** (admisión + triage + consulta).

### 5.1. Parámetros y Supuestos Transparentes (CAPS Formosa Capital)

| Variable | Valor Adoptado | Fundamento / Fuente |
| :--- | :--- | :--- |
| Demanda operativa del CAPS | `100` episodios/día hábil (`26.400` episodios/año, 264 días hábiles) | Referencia operativa CAPS nivel primario urbano. |
| Hardware Edge del CAPS | Mini-PC / PC institucional existente (potencia media en carga baja `<1% CPU`: `15 W`, jornada `12 h/día`) | Validado por huella medida de `158.5 MiB RAM` y `0.08% CPU`. |
| Energía por 1.000 episodios ($E$) | `1.80 kWh` (`0.18 kWh/día ÷ 100 episodios × 1.000`) | Consumo proporcional del nodo local durante la jornada de atención. |
| Intensidad de red Argentina ($I$) | `360 gCO₂eq/kWh` | Promedio referencial del Sistema Argentino de Interconexión (SADI / CAMMESA, rango histórico `340–380 gCO₂eq/kWh`). |
| Emisiones incorporadas de PC ($M_{\text{total}}$) | `250 kgCO₂eq` amortizados en `6 años` con asignación del `25%` a Centinela | Extensión de vida útil de hardware existente; prorrateo proporcional de uso compartido del equipo (`10.417 gCO₂eq/año` → `394.6 gCO₂eq` por 1.000 episodios). |

### 5.2. Cálculo Resultante y Análisis Comparativo

- **Componente operacional ($E \times I$):**
  $$1.80\text{ kWh} \times 360\text{ gCO}_2\text{eq/kWh} = 648.0\text{ gCO}_2\text{eq por 1.000 episodios}$$
- **Componente incorporado ($M$):**
  $$394.6\text{ gCO}_2\text{eq por 1.000 episodios}$$
- **SCI Total de Centinela (Nodo Edge):**
  $$\text{SCI}_{\text{Centinela}} = 648.0 + 394.6 = \mathbf{1.042,6\text{ gCO}_2\text{eq por 1.000 episodios}} \approx \mathbf{1,04\text{ gCO}_2\text{eq/episodio}}$$

| Escenario Operativo | Huella Estimada por 1.000 Episodios | Huella por Episodio | Observación |
| :--- | :---: | :---: | :--- |
| **Flujo tradicional en papel (2 hojas A4/episodio)** | `~9.000 – 10.000 gCO₂eq` | `~9,5 gCO₂eq` | Factor promedio de producción/distribución de papel virgen A4 (`~4,5–5 gCO₂eq/hoja`), sin contar traslados físicos de planillas epidemiológicas. |
| **Centinela Edge-to-Hub (actual)** | **`~1.043 gCO₂eq`** | **`~1,04 gCO₂eq`** | **Reducción neta estimada de ~89%** frente al proceso en papel, eliminando además traslados físicos de planillas semanales hacia la autoridad sanitaria. |

---

## 6. Alineación con Principios de Green Software y Plan de Mejoras

### 6.1. Prácticas Sustentables Ya Implementadas
1. **Eficiencia de energía y cómputo:** OPcache habilitado en PHP 8.5, consultas $O(1)$ verificadas contra N+1, indexación GIST y B-Tree compuesta, caché de 7 días para Open-Meteo.
2. **Eficiencia de hardware:** Stack liviano (`<160 MiB RAM`) que extiende la vida útil del equipamiento ya presente en los CAPS.
3. **Conciencia de red:** Operación offline-first en LAN, fuentes e íconos locales sin CDNs, *lazy-loading* de Leaflet y payloads JSON anonimizados mínimos.
4. **Calidad preventiva en CI:** `tests/Feature/Sustainability/QueryEfficiencyBudgetTest.php` bloquea regresiones N+1 o la eliminación accidental de índices críticos antes de cada merge.

### 6.2. Oportunidades de Optimización Futuras (Post-Code Freeze)
1. **Imagen Docker multi-etapa de producción *(implementado en `deploy/caps/Dockerfile.prod`)*:** separa compilación Composer/Vite de los contenedores finales de producción.
2. **Poda de subconjuntos tipográficos:** importar explícitamente únicamente los pesos `latin`/`latin-ext` en formato `.woff2` de `@fontsource/plus-jakarta-sans` reduciría `public/build/assets/` en disco.
3. **Índice parcial en `triages` activos *(parcialmente aplicado con `uq_triages_one_active_per_patient`)*:** extender con índice parcial ordenado `(final_priority, created_at) WHERE status IN ('pending_consultation', 'called', 'in_consultation')` cuando un CAPS supere los 50.000 episodios acumulados.
4. **Notificaciones *push* WebSockets *(implementado en PR #39)*:** Laravel Reverb (`caps_reverb`) reemplazó la dependencia de *polling* frecuente en `/consultas`, `/triage`, `/inicio` y `/sala-de-espera`, conservando un respaldo degradado limpio (`wire:poll`) ante desconexión.

---

## 7. Evidencia de Verificación Automatizada

Suite PHPUnit 12 `tests/Feature/Sustainability/QueryEfficiencyBudgetTest.php`:
- Verifica escalabilidad constante $O(1)$ sin consultas N+1 en `MedicalQueue` (3 vs 15 triages), `PatientDirectory` (3 vs 12 pacientes) y `EvaluatePatient` (3 vs 12 triages pendientes con mapa de posiciones en una única consulta SQL).
- Verifica **0 consultas SQL** en lecturas con caché de contingencia climática caliente (`OpenMeteoService::getContingencyWeather()`) y presupuesto acotado en `EpidemiologySettings`.
- Verifica la presencia en PostgreSQL de los 5 índices críticos de rendimiento (`idx_triages_active_queue`, `neighborhoods_geometry_spatialindex` con método `GIST`, `idx_outbox_pending_queue`, `patients_dni_unique`, `weather_records_recorded_date_unique`).
