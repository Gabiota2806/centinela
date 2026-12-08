/**
 * CEN-60 / CEN-61 / CEN-62: Visor interactivo Leaflet.js sobre OpenStreetMap centrado en Formosa Capital
 * con capas poligonales coropléticas GeoJSON y mapa de calor (leaflet.heat) conmutable.
 * Consume GET /api/v1/geo/neighborhoods según docs/specs/00_contracts.md §4.3 y §6.
 */

import {
    createChoroplethLayer,
    summarizeRiskDistribution,
} from './choropleth.js';
import {
    HEALTH_CENTERS_CACHE_KEY,
    createHealthCentersLayer,
} from './health-centers.js';
import {
    buildHeatmapPoints,
    createHeatmapController,
} from './heatmap.js';

export const DEFAULT_MAP_CONFIG = Object.freeze({
    center: [-26.18, -58.17],
    zoom: 13,
    minZoom: 11,
    maxZoom: 18,
    endpoint: '/api/v1/geo/neighborhoods',
    healthCentersEndpoint: '/api/v1/geo/health-centers',
    tileUrl: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    tileAttribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors',
    heatmapDefault: false,
    healthCentersDefault: true,
});

export const GEO_CACHE_KEY = 'centinela.geo.neighborhoods.v1';

const DEFAULT_HOVER_HINT = 'Pasá el cursor sobre un barrio o CAPS para inspeccionar su información o hacé clic para ver el detalle.';

const activeControllers = new Map();
const pendingControllers = new Map();

function parseBoundedNumber(raw, fallback, min, max) {
    if (raw === undefined || raw === null || String(raw).trim() === '') {
        return fallback;
    }

    const parsed = Number(raw);
    if (!Number.isFinite(parsed) || parsed < min || parsed > max) {
        return fallback;
    }

    return parsed;
}

export function parseMapConfig(container) {
    const dataset = container?.dataset ?? {};

    const lat = parseBoundedNumber(dataset.centerLat, DEFAULT_MAP_CONFIG.center[0], -90, 90);
    const lng = parseBoundedNumber(dataset.centerLng, DEFAULT_MAP_CONFIG.center[1], -180, 180);
    const zoom = Math.round(
        parseBoundedNumber(dataset.zoom, DEFAULT_MAP_CONFIG.zoom, DEFAULT_MAP_CONFIG.minZoom, DEFAULT_MAP_CONFIG.maxZoom),
    );

    const endpoint = typeof dataset.endpoint === 'string' && dataset.endpoint.trim() !== ''
        ? dataset.endpoint.trim()
        : DEFAULT_MAP_CONFIG.endpoint;

    const rawHealthCentersEndpoint = typeof dataset.healthCentersEndpoint === 'string'
        ? dataset.healthCentersEndpoint.trim()
        : '';
    const healthCentersEndpoint = rawHealthCentersEndpoint === 'none' || rawHealthCentersEndpoint === 'false'
        ? null
        : (rawHealthCentersEndpoint !== '' ? rawHealthCentersEndpoint : DEFAULT_MAP_CONFIG.healthCentersEndpoint);

    const tileUrl = typeof dataset.tileUrl === 'string' && dataset.tileUrl.trim() !== ''
        ? dataset.tileUrl.trim()
        : DEFAULT_MAP_CONFIG.tileUrl;

    const heatmapDefault = String(dataset.heatmapDefault ?? '').toLowerCase() === 'true';
    const healthCentersDefault = String(dataset.healthCentersDefault ?? 'true').toLowerCase() !== 'false';

    return {
        ...DEFAULT_MAP_CONFIG,
        center: [lat, lng],
        zoom,
        endpoint,
        healthCentersEndpoint,
        tileUrl,
        heatmapDefault,
        healthCentersDefault,
    };
}

export function isValidFeatureCollection(payload) {
    return (
        Boolean(payload)
        && typeof payload === 'object'
        && payload.type === 'FeatureCollection'
        && Array.isArray(payload.features)
    );
}

function resolveDefaultStorage() {
    try {
        return typeof globalThis.localStorage !== 'undefined' ? globalThis.localStorage : null;
    } catch {
        return null;
    }
}

function readCachedGeoJson(storage, cacheKey = GEO_CACHE_KEY) {
    if (!storage || typeof storage.getItem !== 'function') {
        return null;
    }

    try {
        const raw = storage.getItem(cacheKey);
        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw);
        if (parsed && isValidFeatureCollection(parsed.data)) {
            return parsed;
        }
    } catch {
        // Ignora caché corrupta o inaccesible.
    }

    return null;
}

function writeCachedGeoJson(storage, data, cacheKey = GEO_CACHE_KEY) {
    if (!storage || typeof storage.setItem !== 'function') {
        return;
    }

    try {
        storage.setItem(
            cacheKey,
            JSON.stringify({
                savedAt: new Date().toISOString(),
                data,
            }),
        );
    } catch {
        // Ignora cuota excedida en modo privado/offline.
    }
}

async function loadBrowserLeaflet() {
    const [{ default: L }] = await Promise.all([
        import('leaflet'),
        import('leaflet/dist/leaflet.css'),
        import('../css/leaflet-map.css'),
    ]);

    return L;
}

function setBadgeAppearance(badgeEl, status, label) {
    if (!badgeEl) {
        return;
    }

    badgeEl.textContent = label;
    badgeEl.setAttribute('data-status', status);
}

function updateBanner(bannerEl, messageEl, visible, message = '') {
    if (bannerEl) {
        bannerEl.hidden = !visible;
        bannerEl.classList?.toggle('hidden', !visible);
    }

    if (messageEl && message !== '') {
        messageEl.textContent = message;
    }
}

function syncToggleButton(buttonEl, active) {
    if (!buttonEl) {
        return;
    }

    buttonEl.setAttribute('aria-pressed', active ? 'true' : 'false');
    buttonEl.setAttribute('data-active', active ? 'true' : 'false');
    buttonEl.classList.toggle('bg-brand-petroleo', active);
    buttonEl.classList.toggle('text-white', active);
    buttonEl.classList.toggle('border-brand-petroleo', active);
    buttonEl.classList.toggle('bg-white', !active);
    buttonEl.classList.toggle('text-ink', !active);
    buttonEl.classList.toggle('border-line', !active);
}

export async function createCentinelaMap(container, options = {}) {
    if (!container) {
        throw new Error('Contenedor de mapa Leaflet no encontrado.');
    }

    const canvas = container.querySelector('[data-map-canvas]') ?? container;
    const config = parseMapConfig(container);
    const L = options.leaflet ?? (await loadBrowserLeaflet());
    const fetchImpl = options.fetchImpl ?? (typeof globalThis.fetch === 'function' ? globalThis.fetch.bind(globalThis) : null);
    const storage = options.storage !== undefined ? options.storage : resolveDefaultStorage();
    const targetWindow = options.targetWindow ?? (typeof globalThis.window !== 'undefined' ? globalThis.window : null);

    const statusBadge = container.querySelector('[data-map-status-badge]');
    const statusMessage = container.querySelector('[data-map-status-message]');
    const statusBanner = container.querySelector('[data-map-banner]');
    const recenterButton = container.querySelector('[data-map-recenter]');
    const refreshButton = container.querySelector('[data-map-refresh]');
    const retryButton = container.querySelector('[data-map-retry]');
    const choroplethToggle = container.querySelector('[data-layer-toggle="choropleth"]');
    const heatmapToggle = container.querySelector('[data-layer-toggle="heatmap"]');
    const healthCentersToggle = container.querySelector('[data-layer-toggle="health-centers"]');
    const hoverPanel = container.querySelector('[data-map-hover-panel]');
    const riskCountLow = container.querySelector('[data-risk-count="low"]');
    const riskCountModerate = container.querySelector('[data-risk-count="moderate"]');
    const riskCountHigh = container.querySelector('[data-risk-count="high"]');
    const healthCentersCount = container.querySelector('[data-health-centers-count]');
    const heatmapFebrileTotal = container.querySelector('[data-heatmap-febrile-total]');
    const heatmapLegend = container.querySelector('[data-heatmap-legend]');

    const state = {
        status: 'loading',
        featureCount: 0,
        healthCentersCount: 0,
        tileOffline: false,
        choroplethVisible: true,
        heatmapVisible: config.heatmapDefault,
        healthCentersVisible: config.healthCentersDefault,
        riskSummary: { total: 0, low: 0, moderate: 0, high: 0 },
        heatmapSummary: { hotspotCount: 0, totalFebrileCases7d: 0, maxFebrileCases7d: 0 },
        lastFeatureCollection: null,
        lastHealthCentersCollection: null,
        lastError: null,
        destroyed: false,
    };

    let choroplethLayer = null;
    let healthCentersLayer = null;
    let heatmapController = null;
    let heatmapLoadingPromise = null;

    const map = L.map(canvas, {
        center: config.center,
        zoom: config.zoom,
        minZoom: config.minZoom,
        maxZoom: config.maxZoom,
        zoomControl: true,
        scrollWheelZoom: true,
        preferCanvas: true,
    });

    const tileLayer = L.tileLayer(config.tileUrl, {
        attribution: config.tileAttribution,
        maxZoom: config.maxZoom,
        crossOrigin: true,
    });

    tileLayer.on('tileerror', () => {
        if (state.destroyed || state.tileOffline) {
            return;
        }
        state.tileOffline = true;
        if (state.status === 'online' || state.status === 'cached') {
            updateBanner(
                statusBanner,
                statusMessage,
                true,
                'Sin conexión a cartografía OpenStreetMap. Se mantienen visibles las capas barriales locales.',
            );
        }
    });

    tileLayer.on('load', () => {
        if (state.destroyed) {
            return;
        }
        state.tileOffline = false;
        if (state.status === 'online') {
            updateBanner(statusBanner, statusMessage, false);
        }
    });

    tileLayer.addTo(map);

    let resizeObserver = null;
    if (typeof globalThis.ResizeObserver === 'function' && canvas) {
        resizeObserver = new globalThis.ResizeObserver(() => {
            if (!state.destroyed) {
                map.invalidateSize({ animate: false });
                if (state.heatmapVisible && heatmapController && !heatmapController.isVisible()) {
                    heatmapController.setVisible(true);
                }
            }
        });
        resizeObserver.observe(canvas);
    }

    function updateHoverPanel(info) {
        if (!hoverPanel) {
            return;
        }

        if (!info) {
            hoverPanel.textContent = DEFAULT_HOVER_HINT;
            return;
        }

        if (info.code && info.lat !== undefined) {
            const localSuffix = info.isLocalNode ? ' · Nodo local activo' : '';
            const barrioSuffix = info.neighborhoodName ? ` · B° ${info.neighborhoodName}` : '';
            hoverPanel.textContent = `${info.name}${barrioSuffix}${localSuffix}`;
            return;
        }

        hoverPanel.textContent = `${info.name} · ${info.riskLabel} · ${info.febrileCases7d} febriles (7 días) · ${info.totalConsultations7d} consultas`;
    }

    function updateRiskCounters(summary) {
        if (riskCountLow) {
            riskCountLow.textContent = String(summary.low);
        }
        if (riskCountModerate) {
            riskCountModerate.textContent = String(summary.moderate);
        }
        if (riskCountHigh) {
            riskCountHigh.textContent = String(summary.high);
        }
    }

    function updateHeatmapSummaryUi(summary) {
        if (heatmapFebrileTotal) {
            heatmapFebrileTotal.textContent = `${summary.totalFebrileCases7d} febriles (${summary.hotspotCount} ${summary.hotspotCount === 1 ? 'foco' : 'focos'})`;
        }
        if (heatmapLegend) {
            heatmapLegend.hidden = !state.heatmapVisible;
            heatmapLegend.classList?.toggle('hidden', !state.heatmapVisible);
        }
    }

    function removeChoroplethLayer() {
        if (choroplethLayer && typeof choroplethLayer.remove === 'function') {
            choroplethLayer.remove();
        }
        choroplethLayer = null;
    }

    function removeHealthCentersLayer() {
        if (healthCentersLayer && typeof healthCentersLayer.remove === 'function') {
            healthCentersLayer.remove();
        }
        healthCentersLayer = null;
    }

    function updateHealthCentersCounter(count) {
        if (healthCentersCount) {
            healthCentersCount.textContent = String(count);
        }
    }

    function renderHealthCenters(featureCollection) {
        removeHealthCentersLayer();
        state.lastHealthCentersCollection = featureCollection;

        const created = createHealthCentersLayer(L, featureCollection, {
            onHover: (info) => updateHoverPanel(info),
        });

        if (!created) {
            const count = Array.isArray(featureCollection?.features) ? featureCollection.features.length : 0;
            state.healthCentersCount = count;
            updateHealthCentersCounter(count);
            return;
        }

        healthCentersLayer = created;
        state.healthCentersCount = created.count;
        updateHealthCentersCounter(created.count);

        if (state.healthCentersVisible) {
            healthCentersLayer.addTo(map);
        }
    }

    function renderChoropleth(featureCollection) {
        removeChoroplethLayer();

        if (typeof L.geoJSON !== 'function') {
            return;
        }

        choroplethLayer = createChoroplethLayer(L, featureCollection, {
            targetWindow,
            onHover: (info) => updateHoverPanel(info),
        });

        if (state.choroplethVisible && typeof choroplethLayer.addTo === 'function') {
            choroplethLayer.addTo(map);
        }
    }

    async function ensureHeatmapController(featureCollection) {
        if (state.destroyed) {
            return null;
        }

        if (heatmapController) {
            state.heatmapSummary = heatmapController.update(featureCollection);
            updateHeatmapSummaryUi(state.heatmapSummary);
            return heatmapController;
        }

        if (!heatmapLoadingPromise) {
            heatmapLoadingPromise = createHeatmapController(map, featureCollection, {
                HeatLayerClass: options.HeatLayerClass,
                visible: state.heatmapVisible,
            })
                .then((created) => {
                    if (state.destroyed) {
                        created.destroy();
                        return null;
                    }
                    heatmapController = created;
                    if (state.lastFeatureCollection) {
                        state.heatmapSummary = heatmapController.update(state.lastFeatureCollection);
                    } else {
                        state.heatmapSummary = heatmapController.getSummary();
                    }
                    heatmapController.setVisible(state.heatmapVisible);
                    updateHeatmapSummaryUi(state.heatmapSummary);
                    return heatmapController;
                })
                .finally(() => {
                    heatmapLoadingPromise = null;
                });
        }

        return heatmapLoadingPromise;
    }

    async function applyFeatureCollection(featureCollection) {
        state.lastFeatureCollection = featureCollection;
        state.riskSummary = summarizeRiskDistribution(featureCollection);
        state.featureCount = state.riskSummary.total;
        state.heatmapSummary = buildHeatmapPoints(featureCollection).summary;

        updateRiskCounters(state.riskSummary);
        updateHeatmapSummaryUi(state.heatmapSummary);
        renderChoropleth(featureCollection);

        if (heatmapController) {
            state.heatmapSummary = heatmapController.update(featureCollection);
            updateHeatmapSummaryUi(state.heatmapSummary);
        } else if (state.heatmapVisible) {
            await ensureHeatmapController(featureCollection);
        }
    }

    function setChoroplethVisible(visible) {
        state.choroplethVisible = Boolean(visible);
        syncToggleButton(choroplethToggle, state.choroplethVisible);

        if (!choroplethLayer) {
            return;
        }

        if (state.choroplethVisible) {
            if (typeof choroplethLayer.addTo === 'function') {
                choroplethLayer.addTo(map);
            }
        } else if (typeof choroplethLayer.remove === 'function') {
            choroplethLayer.remove();
        }
    }

    async function setHeatmapVisible(visible) {
        state.heatmapVisible = Boolean(visible);
        syncToggleButton(heatmapToggle, state.heatmapVisible);
        updateHeatmapSummaryUi(state.heatmapSummary);

        if (state.heatmapVisible && !heatmapController && state.lastFeatureCollection) {
            await ensureHeatmapController(state.lastFeatureCollection);
            return;
        }

        if (heatmapController) {
            heatmapController.setVisible(state.heatmapVisible);
        }
    }

    function setHealthCentersVisible(visible) {
        state.healthCentersVisible = Boolean(visible);
        syncToggleButton(healthCentersToggle, state.healthCentersVisible);

        if (!healthCentersLayer) {
            return;
        }

        if (state.healthCentersVisible) {
            healthCentersLayer.addTo(map);
        } else {
            healthCentersLayer.remove();
        }
    }

    syncToggleButton(choroplethToggle, state.choroplethVisible);
    syncToggleButton(heatmapToggle, state.heatmapVisible);
    syncToggleButton(healthCentersToggle, state.healthCentersVisible);
    updateHealthCentersCounter(0);
    updateHeatmapSummaryUi(state.heatmapSummary);
    updateHoverPanel(null);

    async function loadHealthCenters() {
        if (state.destroyed || !config.healthCentersEndpoint || !fetchImpl) {
            return state.lastHealthCentersCollection;
        }

        try {
            const response = await fetchImpl(config.healthCentersEndpoint, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const payload = await response.json();
            if (!isValidFeatureCollection(payload)) {
                throw new Error('Respuesta GeoJSON de CAPS inválida');
            }

            if (state.destroyed) {
                return null;
            }

            renderHealthCenters(payload);
            writeCachedGeoJson(storage, payload, HEALTH_CENTERS_CACHE_KEY);
            return payload;
        } catch {
            if (state.destroyed) {
                return null;
            }

            const cached = readCachedGeoJson(storage, HEALTH_CENTERS_CACHE_KEY);
            if (cached) {
                renderHealthCenters(cached.data);
                return cached.data;
            }

            return null;
        }
    }

    async function loadNeighborhoods() {
        if (state.destroyed) {
            return state.lastFeatureCollection;
        }

        state.status = 'loading';
        state.lastError = null;
        setBadgeAppearance(statusBadge, 'loading', 'Actualizando mapa...');

        if (!fetchImpl) {
            state.status = 'unavailable';
            setBadgeAppearance(statusBadge, 'unavailable', 'Sin datos geoespaciales');
            updateBanner(
                statusBanner,
                statusMessage,
                true,
                'Cliente HTTP no disponible en este entorno.',
            );
            return null;
        }

        try {
            const response = await fetchImpl(config.endpoint, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const payload = await response.json();
            if (!isValidFeatureCollection(payload)) {
                throw new Error('Respuesta GeoJSON inválida');
            }

            if (state.destroyed) {
                return null;
            }

            await applyFeatureCollection(payload);
            writeCachedGeoJson(storage, payload);

            state.status = 'online';
            setBadgeAppearance(
                statusBadge,
                'online',
                `${state.featureCount} ${state.featureCount === 1 ? 'barrio cargado' : 'barrios cargados'}`,
            );
            updateBanner(statusBanner, statusMessage, false);

            return payload;
        } catch (error) {
            if (state.destroyed) {
                return null;
            }

            state.lastError = error instanceof Error ? error.message : String(error);

            const cached = readCachedGeoJson(storage);
            if (cached) {
                await applyFeatureCollection(cached.data);
                state.status = 'cached';
                setBadgeAppearance(statusBadge, 'cached', 'Caché local (offline)');
                updateBanner(
                    statusBanner,
                    statusMessage,
                    true,
                    'No se pudo sincronizar con la API espacial. Mostrando última captura barrial guardada localmente.',
                );

                return cached.data;
            }

            state.status = 'unavailable';
            state.featureCount = 0;
            state.riskSummary = { total: 0, low: 0, moderate: 0, high: 0 };
            state.heatmapSummary = { hotspotCount: 0, totalFebrileCases7d: 0, maxFebrileCases7d: 0 };
            updateRiskCounters(state.riskSummary);
            updateHeatmapSummaryUi(state.heatmapSummary);
            setBadgeAppearance(statusBadge, 'unavailable', 'API espacial pendiente');
            updateBanner(
                statusBanner,
                statusMessage,
                true,
                'Aún no hay capas barriales disponibles desde /api/v1/geo/neighborhoods. El mapa base de Formosa sigue operativo.',
            );

            return null;
        }
    }

    const onRecenter = () => {
        if (!state.destroyed) {
            map.setView(config.center, config.zoom, { animate: true });
        }
    };

    const onRefresh = () => {
        void Promise.all([loadNeighborhoods(), loadHealthCenters()]);
    };

    const onRealtimeEpidemiology = () => {
        if (!state.destroyed) {
            void loadNeighborhoods();
        }
    };

    const onToggleChoropleth = () => {
        if (!state.destroyed) {
            setChoroplethVisible(!state.choroplethVisible);
        }
    };

    const onToggleHeatmap = () => {
        if (!state.destroyed) {
            void setHeatmapVisible(!state.heatmapVisible);
        }
    };

    const onToggleHealthCenters = () => {
        if (!state.destroyed) {
            setHealthCentersVisible(!state.healthCentersVisible);
        }
    };

    recenterButton?.addEventListener('click', onRecenter);
    refreshButton?.addEventListener('click', onRefresh);
    retryButton?.addEventListener('click', onRefresh);
    choroplethToggle?.addEventListener('click', onToggleChoropleth);
    heatmapToggle?.addEventListener('click', onToggleHeatmap);
    healthCentersToggle?.addEventListener('click', onToggleHealthCenters);
    globalThis.window?.addEventListener?.('centinela:epidemiology-updated', onRealtimeEpidemiology);

    const controller = {
        map,
        config,
        getState: () => ({
            ...state,
            riskSummary: { ...state.riskSummary },
            heatmapSummary: { ...state.heatmapSummary },
        }),
        reload: async () => {
            const [neighborhoods] = await Promise.all([loadNeighborhoods(), loadHealthCenters()]);
            return neighborhoods;
        },
        reloadHealthCenters: loadHealthCenters,
        renderFeatureCollection: async (featureCollection) => {
            if (!isValidFeatureCollection(featureCollection) || state.destroyed) {
                return false;
            }
            await applyFeatureCollection(featureCollection);
            state.status = 'online';
            setBadgeAppearance(
                statusBadge,
                'online',
                `${state.featureCount} ${state.featureCount === 1 ? 'barrio cargado' : 'barrios cargados'}`,
            );
            updateBanner(statusBanner, statusMessage, false);
            return true;
        },
        renderHealthCenters: (featureCollection) => {
            if (!isValidFeatureCollection(featureCollection) || state.destroyed) {
                return false;
            }
            renderHealthCenters(featureCollection);
            return true;
        },
        setChoroplethVisible,
        setHeatmapVisible,
        setHealthCentersVisible,
        recenter: onRecenter,
        destroy() {
            if (state.destroyed) {
                return;
            }
            state.destroyed = true;
            recenterButton?.removeEventListener('click', onRecenter);
            refreshButton?.removeEventListener('click', onRefresh);
            retryButton?.removeEventListener('click', onRefresh);
            choroplethToggle?.removeEventListener('click', onToggleChoropleth);
            heatmapToggle?.removeEventListener('click', onToggleHeatmap);
            healthCentersToggle?.removeEventListener('click', onToggleHealthCenters);
            globalThis.window?.removeEventListener?.('centinela:epidemiology-updated', onRealtimeEpidemiology);
            resizeObserver?.disconnect();
            removeChoroplethLayer();
            removeHealthCentersLayer();
            heatmapController?.destroy();
            heatmapController = null;
            map.remove();
            activeControllers.delete(container);
        },
    };

    activeControllers.set(container, controller);

    await Promise.all([loadNeighborhoods(), loadHealthCenters()]);

    return controller;
}

export async function initAllLeafletMaps(root = typeof document !== 'undefined' ? document : null, options = {}) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return [];
    }

    const containers = Array.from(root.querySelectorAll('[data-centinela-map]'));
    const initialized = [];

    for (const container of containers) {
        if (activeControllers.has(container)) {
            initialized.push(activeControllers.get(container));
            continue;
        }

        if (pendingControllers.has(container)) {
            initialized.push(await pendingControllers.get(container));
            continue;
        }

        const creationPromise = createCentinelaMap(container, options).finally(() => {
            pendingControllers.delete(container);
        });
        pendingControllers.set(container, creationPromise);

        const controller = await creationPromise;
        initialized.push(controller);
    }

    if (typeof globalThis.window !== 'undefined') {
        globalThis.window.CentinelaMaps = initialized;
    }

    return initialized;
}

export function destroyAllLeafletMaps() {
    for (const controller of Array.from(activeControllers.values())) {
        controller.destroy();
    }
    activeControllers.clear();
    pendingControllers.clear();
}
