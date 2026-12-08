/**
 * Capa georreferenciada de Centros de Atención Primaria de la Salud (CAPS) de Formosa Capital.
 *
 * Renderiza marcadores SVG vectoriales de alto contraste con la identidad cromática de Centinela
 * (`brand-petroleo` para CAPS de la red y `brand-turquesa` / `brand-noche` con halo destacado
 * para el CAPS del nodo local), tooltip al pasar el cursor y popup informativo sin PII.
 */

import { escapeHtml } from './choropleth.js';

export const HEALTH_CENTERS_CACHE_KEY = 'centinela.geo.health-centers.v1';

export function extractHealthCenterInfo(feature) {
    const props = feature?.properties ?? {};
    const coords = feature?.geometry?.type === 'Point' && Array.isArray(feature?.geometry?.coordinates)
        ? feature.geometry.coordinates
        : null;

    const rawLng = coords ? Number(coords[0]) : Number(props.longitude);
    const rawLat = coords ? Number(coords[1]) : Number(props.latitude);

    if (!Number.isFinite(rawLat) || !Number.isFinite(rawLng) || rawLat < -90 || rawLat > 90 || rawLng < -180 || rawLng > 180) {
        return null;
    }

    const rawId = props.id ?? feature?.id ?? null;
    const id = Number(rawId);

    return {
        id: Number.isInteger(id) && id > 0 ? id : null,
        code: typeof props.code === 'string' && props.code.trim() !== '' ? props.code.trim() : 'CAPS',
        name: typeof props.name === 'string' && props.name.trim() !== '' ? props.name.trim() : 'Centro de Salud',
        address: typeof props.address === 'string' && props.address.trim() !== '' ? props.address.trim() : null,
        neighborhoodId: Number.isInteger(Number(props.neighborhood_id)) && Number(props.neighborhood_id) > 0
            ? Number(props.neighborhood_id)
            : null,
        neighborhoodName: typeof props.neighborhood_name === 'string' && props.neighborhood_name.trim() !== ''
            ? props.neighborhood_name.trim()
            : null,
        lat: rawLat,
        lng: rawLng,
        isLocalNode: Boolean(props.is_local_node),
    };
}

export function buildHealthCenterIconHtml(info) {
    const isLocal = Boolean(info?.isLocalNode);

    if (isLocal) {
        return [
            '<div class="centinela-caps-pin centinela-caps-pin--local">',
            '<span class="centinela-caps-pin__pulse" aria-hidden="true"></span>',
            '<svg class="centinela-caps-pin__svg" viewBox="0 0 44 52" width="44" height="52" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">',
            '<path d="M22 2C11.507 2 3 10.507 3 21c0 12.75 15.8 27.6 18.02 29.62a1.45 1.45 0 0 0 1.96 0C25.2 48.6 41 33.75 41 21 41 10.507 32.493 2 22 2Z" fill="#0A2E33" stroke="#169297" stroke-width="3"/>',
            '<circle cx="22" cy="21" r="12.5" fill="#169297" stroke="#FFFFFF" stroke-width="2"/>',
            '<path d="M22 14.5v13M15.5 21h13" stroke="#FFFFFF" stroke-width="3.2" stroke-linecap="round"/>',
            '</svg>',
            '</div>',
        ].join('');
    }

    return [
        '<div class="centinela-caps-pin">',
        '<svg class="centinela-caps-pin__svg" viewBox="0 0 36 42" width="36" height="42" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">',
        '<path d="M18 2C9.716 2 3 8.716 3 17c0 10.1 12.45 21.85 14.12 23.4a1.3 1.3 0 0 0 1.76 0C20.55 38.85 33 27.1 33 17 33 8.716 26.284 2 18 2Z" fill="#0B4F55" stroke="#FFFFFF" stroke-width="2.5"/>',
        '<circle cx="18" cy="17" r="9.5" fill="#169297" opacity="0.28"/>',
        '<path d="M18 11.5v11M12.5 17h11" stroke="#FFFFFF" stroke-width="2.8" stroke-linecap="round"/>',
        '</svg>',
        '</div>',
    ].join('');
}

export function buildHealthCenterTooltipHtml(info) {
    const safeName = escapeHtml(info?.name || 'Centro de Salud');
    const safeNeighborhood = info?.neighborhoodName ? escapeHtml(info.neighborhoodName) : null;
    const safeAddress = info?.address ? escapeHtml(info.address) : null;

    const badge = info?.isLocalNode
        ? '<div class="centinela-map-tooltip__badge" style="background:#E3F1F2;color:#0B4F55;border:1px solid #169297;">Nodo local activo</div>'
        : '<div class="centinela-map-tooltip__badge" style="background:#F5F8F8;color:#0B4F55;border:1px solid #DCE6E6;">CAPS · Red Formosa</div>';

    const metaParts = [];
    if (safeNeighborhood) {
        metaParts.push(`<div>Barrio: <strong>${safeNeighborhood}</strong></div>`);
    }
    if (safeAddress) {
        metaParts.push(`<div>Dirección: ${safeAddress}</div>`);
    }

    return [
        `<div class="centinela-map-tooltip__title">${safeName}</div>`,
        badge,
        metaParts.length > 0 ? `<div class="centinela-map-tooltip__meta">${metaParts.join('')}</div>` : '',
        '<div class="centinela-map-tooltip__hint">Clic para fijar ficha del CAPS</div>',
    ].join('');
}

export function buildHealthCenterPopupHtml(info) {
    const safeName = escapeHtml(info?.name || 'Centro de Salud');
    const safeCode = escapeHtml(info?.code || 'CAPS');
    const safeNeighborhood = info?.neighborhoodName ? escapeHtml(info.neighborhoodName) : 'Formosa Capital';
    const safeAddress = info?.address ? escapeHtml(info.address) : 'Sin dirección registrada';

    const localNote = info?.isLocalNode
        ? '<div class="centinela-caps-popup__local">Sede actual de este nodo Centinela</div>'
        : '';

    return [
        '<div class="centinela-caps-popup">',
        `<div class="centinela-caps-popup__code">${safeCode}</div>`,
        `<div class="centinela-caps-popup__title">${safeName}</div>`,
        localNote,
        `<div class="centinela-caps-popup__row"><strong>Barrio:</strong> ${safeNeighborhood}</div>`,
        `<div class="centinela-caps-popup__row"><strong>Dirección:</strong> ${safeAddress}</div>`,
        '</div>',
    ].join('');
}

export function createHealthCentersLayer(L, featureCollection, options = {}) {
    if (!L || typeof L.layerGroup !== 'function' || typeof L.marker !== 'function' || typeof L.divIcon !== 'function') {
        return null;
    }

    const rawFeatures = Array.isArray(featureCollection?.features) ? featureCollection.features : [];
    const layerGroup = L.layerGroup();
    let count = 0;
    let localNodeCount = 0;

    for (const feature of rawFeatures) {
        const info = extractHealthCenterInfo(feature);
        if (!info) {
            continue;
        }

        const isLocal = info.isLocalNode;
        const icon = L.divIcon({
            className: isLocal ? 'centinela-caps-icon centinela-caps-icon--local' : 'centinela-caps-icon',
            html: buildHealthCenterIconHtml(info),
            iconSize: isLocal ? [44, 52] : [36, 42],
            iconAnchor: isLocal ? [22, 50] : [18, 40],
            tooltipAnchor: isLocal ? [0, -48] : [0, -38],
            popupAnchor: isLocal ? [0, -44] : [0, -34],
        });

        const marker = L.marker([info.lat, info.lng], {
            icon,
            zIndexOffset: isLocal ? 1000 : 500,
            title: info.name,
            alt: info.isLocalNode ? `${info.name} (Nodo local)` : info.name,
        });

        if (typeof marker.bindTooltip === 'function') {
            marker.bindTooltip(buildHealthCenterTooltipHtml(info), {
                direction: 'top',
                className: 'centinela-map-tooltip',
                opacity: 0.98,
            });
        }

        if (typeof marker.bindPopup === 'function') {
            marker.bindPopup(buildHealthCenterPopupHtml(info), {
                className: 'centinela-caps-leaflet-popup',
                maxWidth: 280,
            });
        }

        if (typeof marker.on === 'function') {
            marker.on({
                mouseover: () => options.onHover?.(info),
                mouseout: () => options.onHover?.(null),
            });
        }

        if (typeof layerGroup.addLayer === 'function') {
            layerGroup.addLayer(marker);
        }

        count += 1;
        if (isLocal) {
            localNodeCount += 1;
        }
    }

    return {
        layerGroup,
        count,
        localNodeCount,
        addTo(map) {
            if (typeof layerGroup.addTo === 'function') {
                layerGroup.addTo(map);
            }
            return this;
        },
        remove() {
            if (typeof layerGroup.remove === 'function') {
                layerGroup.remove();
            }
        },
    };
}
