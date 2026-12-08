import test from 'node:test';
import assert from 'node:assert/strict';

import {
    buildHealthCenterIconHtml,
    buildHealthCenterPopupHtml,
    buildHealthCenterTooltipHtml,
    createHealthCentersLayer,
    extractHealthCenterInfo,
} from '../../resources/js/health-centers.js';

const LOCAL_CAPS = {
    type: 'Feature',
    id: 1,
    geometry: {
        type: 'Point',
        coordinates: [-58.219674, -26.194632],
    },
    properties: {
        id: 1,
        code: 'CAPS-CODDA-01',
        name: 'Centro de Salud Dr. Luis María Codda',
        address: 'Corrientes y Calle 5.ª',
        neighborhood_id: 67,
        neighborhood_name: 'Liborsi',
        latitude: -26.194632,
        longitude: -58.219674,
        is_local_node: true,
    },
};

const REMOTE_CAPS = {
    type: 'Feature',
    id: 2,
    geometry: {
        type: 'Point',
        coordinates: [-58.193825, -26.184573],
    },
    properties: {
        id: 2,
        code: 'CAPS-GUADALUPE-01',
        name: 'Centro de Salud B° Guadalupe',
        address: 'Fuerza Aérea Argentina y Corrientes',
        neighborhood_id: 46,
        neighborhood_name: 'Guadalupe',
        latitude: -26.184573,
        longitude: -58.193825,
        is_local_node: false,
    },
};

test('extractHealthCenterInfo normaliza coordenadas GeoJSON [lng, lat] y descarta coordenadas inválidas', () => {
    const info = extractHealthCenterInfo(LOCAL_CAPS);
    assert.equal(info.code, 'CAPS-CODDA-01');
    assert.equal(info.lat, -26.194632);
    assert.equal(info.lng, -58.219674);
    assert.equal(info.isLocalNode, true);
    assert.equal(info.neighborhoodName, 'Liborsi');

    assert.equal(
        extractHealthCenterInfo({
            type: 'Feature',
            geometry: { type: 'Point', coordinates: ['nan', 999] },
            properties: {},
        }),
        null,
    );
});

test('buildHealthCenterIconHtml genera marcadores SVG destacados y diferencia el nodo local', () => {
    const localHtml = buildHealthCenterIconHtml({ isLocalNode: true });
    const remoteHtml = buildHealthCenterIconHtml({ isLocalNode: false });

    assert.match(localHtml, /centinela-caps-pin--local/);
    assert.match(localHtml, /centinela-caps-pin__pulse/);
    assert.match(localHtml, /width="44" height="52"/);
    assert.match(remoteHtml, /width="36" height="42"/);
    assert.doesNotMatch(remoteHtml, /centinela-caps-pin--local/);
});

test('tooltip y popup escapan HTML malicioso y muestran insignia del nodo local', () => {
    const malicious = {
        code: 'CAPS-<XSS>',
        name: '<script>alert(1)</script>CAPS Test',
        address: 'Calle "1" & 2',
        neighborhoodName: '<b>Centro</b>',
        isLocalNode: true,
    };

    const tooltip = buildHealthCenterTooltipHtml(malicious);
    const popup = buildHealthCenterPopupHtml(malicious);

    assert.doesNotMatch(tooltip, /<script>/);
    assert.doesNotMatch(popup, /<script>/);
    assert.match(tooltip, /Nodo local activo/);
    assert.match(popup, /Sede actual de este nodo Centinela/);
});

test('createHealthCentersLayer construye marcadores con zIndexOffset elevado para el nodo local y soporta hover', () => {
    const markers = [];
    const hovered = [];
    let addedToMap = 0;
    let removedFromMap = 0;

    const fakeL = {
        layerGroup() {
            return {
                addLayer(marker) {
                    markers.push(marker);
                },
                addTo() {
                    addedToMap += 1;
                    return this;
                },
                remove() {
                    removedFromMap += 1;
                },
            };
        },
        divIcon(options) {
            return { options };
        },
        marker(latlng, options) {
            const handlers = {};
            return {
                latlng,
                options,
                tooltip: null,
                popup: null,
                bindTooltip(html) {
                    this.tooltip = html;
                    return this;
                },
                bindPopup(html) {
                    this.popup = html;
                    return this;
                },
                on(map) {
                    Object.assign(handlers, map);
                    return this;
                },
                trigger(name) {
                    handlers[name]?.();
                },
            };
        },
    };

    const layer = createHealthCentersLayer(
        fakeL,
        { type: 'FeatureCollection', features: [LOCAL_CAPS, REMOTE_CAPS] },
        { onHover: (info) => hovered.push(info) },
    );

    assert.equal(layer.count, 2);
    assert.equal(layer.localNodeCount, 1);
    assert.equal(markers.length, 2);
    assert.equal(markers[0].options.zIndexOffset, 1000);
    assert.equal(markers[1].options.zIndexOffset, 500);
    assert.deepEqual(markers[0].options.icon.options.iconSize, [44, 52]);
    assert.deepEqual(markers[1].options.icon.options.iconSize, [36, 42]);

    markers[0].trigger('mouseover');
    markers[0].trigger('mouseout');
    assert.equal(hovered[0].code, 'CAPS-CODDA-01');
    assert.equal(hovered[1], null);

    layer.addTo({});
    layer.remove();
    assert.equal(addedToMap, 1);
    assert.equal(removedFromMap, 1);
});
