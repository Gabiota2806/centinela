/**
 * CEN-65: pruebas de rendimiento y ausencia de fugas del visor Leaflet
 * (docs/specs/geo/spec.md RF-GEO-12): 105 barrios de Formosa Capital,
 * ciclos repetidos de creación/destrucción (navegación SPA de Livewire) y
 * refrescos sin acumular capas ni listeners.
 *
 * Se ejecuta con `npm run test:js` (node --test). Los presupuestos de tiempo
 * son holgados para no depender del hardware del CI; un frame a 60 fps son
 * ~16 ms, y el armado de capas para 105 barrios debe quedar muy por debajo.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { performance } from 'node:perf_hooks';

import { createChoroplethLayer, summarizeRiskDistribution } from '../../resources/js/choropleth.js';
import { buildHeatmapPoints, createHeatmapController } from '../../resources/js/heatmap.js';
import { createCentinelaMap, destroyAllLeafletMaps, initAllLeafletMaps } from '../../resources/js/map.js';

const BARRIOS = 105;
const LEVELS = ['low', 'moderate', 'high', 'normal'];

/** FeatureCollection sintética de 105 barrios (MultiPolygon de 48 vértices). */
function buildCollection(count = BARRIOS, seed = 1) {
    const features = [];
    for (let i = 0; i < count; i += 1) {
        const lat0 = -26.24 + (i % 15) * 0.008;
        const lng0 = -58.24 + Math.floor(i / 15) * 0.012;
        const ring = [];
        for (let v = 0; v < 48; v += 1) {
            const angle = (v / 48) * Math.PI * 2;
            ring.push([lng0 + Math.cos(angle) * 0.004, lat0 + Math.sin(angle) * 0.003]);
        }
        ring.push(ring[0]);

        features.push({
            type: 'Feature',
            id: i + 1,
            geometry: { type: 'MultiPolygon', coordinates: [[ring]] },
            properties: {
                id: i + 1,
                name: `Barrio ${i + 1}`,
                risk_level: LEVELS[(i + seed) % LEVELS.length],
                risk_score: ((i * 37 + seed) % 100) / 100,
                febrile_cases_7d: (i * 7 + seed) % 13,
                total_consultations_7d: (i * 11 + seed) % 40,
                centroid_lat: lat0,
                centroid_lng: lng0,
            },
        });
    }

    return { type: 'FeatureCollection', features };
}

function elapsed(fn) {
    const start = performance.now();
    const result = fn();
    return { result, ms: performance.now() - start };
}

/** Elemento DOM mínimo que cuenta sus listeners activos. */
function fakeElement() {
    const listeners = new Map();
    return {
        dataset: {},
        textContent: '',
        hidden: false,
        classList: { add() {}, remove() {}, toggle() {}, contains: () => false },
        setAttribute() {},
        getAttribute: () => null,
        addEventListener(type, fn) {
            listeners.set(type, [...(listeners.get(type) ?? []), fn]);
        },
        removeEventListener(type, fn) {
            listeners.set(type, (listeners.get(type) ?? []).filter((h) => h !== fn));
        },
        listenerCount: () => [...listeners.values()].reduce((n, list) => n + list.length, 0),
    };
}

function fakeContainer() {
    const refs = {};
    for (const selector of [
        '[data-map-canvas]', '[data-map-status-badge]', '[data-map-status-message]', '[data-map-banner]',
        '[data-map-recenter]', '[data-map-refresh]', '[data-map-retry]', '[data-layer-toggle="choropleth"]',
        '[data-layer-toggle="heatmap"]', '[data-layer-toggle="health-centers"]', '[data-map-hover-panel]',
        '[data-risk-count="low"]', '[data-risk-count="moderate"]', '[data-risk-count="high"]',
        '[data-health-centers-count]', '[data-heatmap-febrile-total]', '[data-heatmap-legend]',
    ]) {
        refs[selector] = fakeElement();
    }
    const root = fakeElement();
    root.querySelector = (selector) => refs[selector] ?? null;
    root.listenersAlive = () => Object.values(refs).reduce((n, el) => n + el.listenerCount(), 0);

    return root;
}

/** Doble de Leaflet que lleva la cuenta de mapas y capas vivas. */
function fakeLeaflet() {
    const stats = { mapsCreated: 0, mapsRemoved: 0, layersAdded: 0, layersRemoved: 0, featuresBound: 0 };

    const leaflet = {
        map() {
            stats.mapsCreated += 1;
            return {
                setView() { return this; },
                invalidateSize() { return this; },
                getSize: () => ({ x: 800, y: 500 }),
                remove() { stats.mapsRemoved += 1; },
            };
        },
        tileLayer() {
            return { on() { return this; }, addTo() { return this; } };
        },
        geoJSON(collection, config) {
            for (const feature of collection.features) {
                const layer = { bindTooltip() {}, on() {} };
                config.onEachFeature?.(feature, layer);
                config.style?.(feature);
                stats.featuresBound += 1;
            }
            return {
                addTo() { stats.layersAdded += 1; return this; },
                remove() { stats.layersRemoved += 1; },
                resetStyle() {},
            };
        },
        layerGroup() {
            return {
                addLayer() { return this; },
                addTo() { stats.layersAdded += 1; return this; },
                remove() { stats.layersRemoved += 1; },
            };
        },
        divIcon(options) {
            return { options };
        },
        marker() {
            return {
                bindTooltip() { return this; },
                bindPopup() { return this; },
                on() { return this; },
            };
        },
    };

    return { leaflet, stats };
}

class FakeHeatLayer {
    static instances = 0;

    constructor(points) {
        FakeHeatLayer.instances += 1;
        this.points = points;
    }

    setLatLngs(points) { this.points = points; }

    addTo() { return this; }

    remove() {}
}

function okFetch(collection) {
    return async (url = '') => ({
        ok: true,
        status: 200,
        json: async () => (String(url).includes('health-centers')
            ? {
                type: 'FeatureCollection',
                features: [
                    {
                        type: 'Feature',
                        id: 1,
                        geometry: { type: 'Point', coordinates: [-58.219674, -26.194632] },
                        properties: { id: 1, code: 'CAPS-CODDA-01', name: 'CAPS Codda', is_local_node: true },
                    },
                ],
            }
            : collection),
    });
}

test('arma las coropletas de 105 barrios dentro de un frame', () => {
    const collection = buildCollection();
    const { leaflet, stats } = fakeLeaflet();

    createChoroplethLayer(leaflet, collection); // calentamiento del JIT
    const { ms } = elapsed(() => createChoroplethLayer(leaflet, collection));

    assert.equal(stats.featuresBound, BARRIOS * 2);
    assert.ok(ms < 50, `coropletas en ${ms.toFixed(2)} ms`);
    assert.equal(summarizeRiskDistribution(collection).total, BARRIOS);
});

test('calcula los puntos de calor de 105 barrios en pocos milisegundos', () => {
    const collection = buildCollection();
    buildHeatmapPoints(collection);

    const { result, ms } = elapsed(() => buildHeatmapPoints(collection));

    assert.ok(result.points.length > 0 && result.points.length <= BARRIOS);
    assert.ok(ms < 20, `heatmap en ${ms.toFixed(2)} ms`);
});

test('100 actualizaciones del heatmap reutilizan la misma capa', async () => {
    FakeHeatLayer.instances = 0;
    const map = { getSize: () => ({ x: 800, y: 500 }) };
    const controller = await createHeatmapController(map, buildCollection(), { HeatLayerClass: FakeHeatLayer, visible: true });

    const { ms } = elapsed(() => {
        for (let i = 0; i < 100; i += 1) {
            controller.update(buildCollection(BARRIOS, i));
        }
    });

    assert.equal(FakeHeatLayer.instances, 1);
    assert.ok(ms < 1000, `100 actualizaciones en ${ms.toFixed(2)} ms`);
    controller.destroy();
});

test('50 ciclos de crear y destruir el mapa no dejan mapas, capas ni listeners vivos', async () => {
    const collection = buildCollection();
    const { leaflet, stats } = fakeLeaflet();
    const observers = { created: 0, disconnected: 0 };
    const previousObserver = globalThis.ResizeObserver;
    globalThis.ResizeObserver = class {
        constructor() { observers.created += 1; }

        observe() {}

        disconnect() { observers.disconnected += 1; }
    };

    try {
        for (let i = 0; i < 50; i += 1) {
            const container = fakeContainer();
            const controller = await createCentinelaMap(container, {
                leaflet, fetchImpl: okFetch(collection), storage: null, HeatLayerClass: FakeHeatLayer, targetWindow: null,
            });
            assert.ok(container.listenersAlive() > 0);
            controller.destroy();
            assert.equal(container.listenersAlive(), 0, `listeners vivos tras el ciclo ${i + 1}`);
        }
    } finally {
        globalThis.ResizeObserver = previousObserver;
    }

    assert.equal(stats.mapsCreated, 50);
    assert.equal(stats.mapsRemoved, 50);
    assert.equal(stats.layersAdded, stats.layersRemoved);
    assert.equal(observers.created, observers.disconnected);
});

test('refrescar 30 veces mantiene una sola capa coroplética activa', async () => {
    const { leaflet, stats } = fakeLeaflet();
    const controller = await createCentinelaMap(fakeContainer(), {
        leaflet, fetchImpl: okFetch(buildCollection()), storage: null, HeatLayerClass: FakeHeatLayer, targetWindow: null,
    });

    for (let i = 0; i < 30; i += 1) {
        await controller.renderFeatureCollection(buildCollection(BARRIOS, i));
        // 1 capa coroplética + 1 capa de marcadores CAPS activas simultáneamente
        assert.equal(stats.layersAdded - stats.layersRemoved, 2);
    }

    assert.equal(controller.getState().featureCount, BARRIOS);
    controller.destroy();
    assert.equal(stats.layersAdded - stats.layersRemoved, 0);
});

test('la navegación SPA repetida no duplica controladores', async () => {
    const { leaflet, stats } = fakeLeaflet();
    const container = fakeContainer();
    const root = { querySelectorAll: () => [container] };
    const options = { leaflet, fetchImpl: okFetch(buildCollection()), storage: null, HeatLayerClass: FakeHeatLayer, targetWindow: null };

    for (let i = 0; i < 20; i += 1) {
        // livewire:navigated puede disparar la inicialización dos veces seguidas.
        await Promise.all([initAllLeafletMaps(root, options), initAllLeafletMaps(root, options)]);
        destroyAllLeafletMaps();
    }

    assert.equal(stats.mapsCreated, 20);
    assert.equal(stats.mapsRemoved, 20);
    assert.equal(container.listenersAlive(), 0);
});
