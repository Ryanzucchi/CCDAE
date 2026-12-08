import { maplibregl, martinTilejsonUrl, rasterFallbackStyle } from './maplibre/base-map';

function formatNumber(value, decimals = 0) {
    const num = Number(value ?? 0);
    if (!Number.isFinite(num)) return '0';
    return num.toLocaleString('pt-BR', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    });
}

function buildBlockPopupContent(props) {
    const root = document.createElement('div');
    root.style.fontSize = '12px';
    root.style.lineHeight = '1.45';
    root.style.minWidth = '200px';

    const title = document.createElement('div');
    title.style.fontWeight = '700';
    title.style.marginBottom = '4px';
    title.textContent = props.block_code ? `Quadra ${props.block_code}` : 'Quadra Urbana';
    root.appendChild(title);

    const rows = [
        ['Bairro/Distrito', props.neighborhood || 'Não identificado'],
        ['Edificações', formatNumber(props.buildings_count, 0)],
        ['Área da quadra', `${formatNumber(props.area_m2, 1)} m²`],
        ['Área construída', `${formatNumber(props.built_area_m2, 1)} m²`],
    ];

    rows.forEach(([label, val]) => {
        const line = document.createElement('div');
        const strong = document.createElement('strong');
        strong.textContent = `${label}: `;
        line.appendChild(strong);
        line.appendChild(document.createTextNode(val));
        root.appendChild(line);
    });

    return root;
}

function initQuadrasMap(container) {
    if (!container || container.dataset.initialized === 'true') return;
    container.dataset.initialized = 'true';

    const martinBase = (container.dataset.martinUrl || '/tiles').replace(/\/$/, '');
    const districtCoords = JSON.parse(container.dataset.districts || '{}');
    const center = [
        parseFloat(container.dataset.centerLng || '-57.6789'),
        parseFloat(container.dataset.centerLat || '-16.0714'),
    ];
    const zoom = parseFloat(container.dataset.zoom || '13');

    const map = new maplibregl.Map({
        container,
        style: rasterFallbackStyle(
            container.dataset.rasterTileUrl,
            container.dataset.rasterAttribution,
            document.documentElement.classList.contains('dark'),
            container.dataset.rasterDarkTileUrl
        ),
        center,
        zoom,
        minZoom: 10,
        maxZoom: 21,
        antialias: true,
    });

    map.addControl(new maplibregl.NavigationControl(), 'top-right');

    const hudEl = container.dataset.hudId ? document.getElementById(container.dataset.hudId) : null;
    const updateHud = () => {
        if (!hudEl) return;
        const baseEl = document.getElementById('quadras-base-layer');
        const baseLabel = baseEl?.value === 'satellite' ? 'Satélite Esri' : 'Mapa Base OSM';
        hudEl.textContent = `Zoom: ${map.getZoom().toFixed(1)}x · ${baseLabel} · Camada: tiles.iptu_blocks`;
    };
    map.on('move', updateHud);

    const applyBaseLayer = (mode) => {
        if (map.getLayer('quadras-satellite-base')) map.removeLayer('quadras-satellite-base');
        if (map.getSource('quadras-satellite-base')) map.removeSource('quadras-satellite-base');

        if (mode === 'satellite') {
            map.addSource('quadras-satellite-base', {
                type: 'raster',
                tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}'],
                tileSize: 256,
                maxzoom: 17,
                attribution: 'Esri World Imagery',
            });
            const beforeLayer = map.getLayer('quadras-blocks-fill') ? 'quadras-blocks-fill' : undefined;
            map.addLayer({
                id: 'quadras-satellite-base',
                type: 'raster',
                source: 'quadras-satellite-base',
            }, beforeLayer);
        }
        updateHud();
    };

    const applyBlockFilters = () => {
        const distritoVal = document.getElementById('quadras-filter-distrito')?.value;
        const codeSearch = (document.getElementById('quadras-search-code')?.value || '').trim().toUpperCase();

        const clauses = ['all'];
        if (distritoVal) {
            clauses.push(['==', ['get', 'distrito_id'], Number(distritoVal)]);
        }
        if (codeSearch) {
            clauses.push(['in', codeSearch, ['upcase', ['coalesce', ['get', 'block_code'], '']]]);
        }

        const filter = clauses.length > 1 ? clauses : null;
        ['quadras-blocks-fill', 'quadras-blocks-outline', 'quadras-blocks-label'].forEach((layerId) => {
            if (map.getLayer(layerId)) map.setFilter(layerId, filter);
        });
    };

    map.on('load', () => {
        updateHud();

        map.addSource('quadras-blocks', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_blocks'),
            minzoom: 12,
            maxzoom: 22,
        });

        map.addSource('quadras-distritos', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'distritos'),
        });

        map.addSource('quadras-buildings', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_buildings'),
            minzoom: 14,
            maxzoom: 22,
        });

        map.addLayer({
            id: 'quadras-blocks-fill',
            type: 'fill',
            source: 'quadras-blocks',
            'source-layer': 'iptu_blocks',
            minzoom: 12,
            paint: {
                'fill-color': [
                    'step',
                    ['coalesce', ['get', 'buildings_count'], 0],
                    '#94a3b8',
                    1, '#14b8a6',
                    10, '#f59e0b',
                    25, '#ef4444',
                ],
                'fill-opacity': 0.42,
            },
        });

        map.addLayer({
            id: 'quadras-blocks-outline',
            type: 'line',
            source: 'quadras-blocks',
            'source-layer': 'iptu_blocks',
            minzoom: 12,
            paint: {
                'line-color': '#0f766e',
                'line-width': ['interpolate', ['linear'], ['zoom'], 12, 0.8, 16, 1.8],
                'line-opacity': 0.9,
            },
        });

        map.addLayer({
            id: 'quadras-buildings-fill',
            type: 'fill',
            source: 'quadras-buildings',
            'source-layer': 'iptu_buildings',
            minzoom: 14,
            layout: {
                visibility: container.dataset.showBuildings === 'true' ? 'visible' : 'none',
            },
            paint: {
                'fill-color': '#1d4ed8',
                'fill-opacity': 0.55,
                'fill-outline-color': '#1e3a8a',
            },
        });

        map.addLayer({
            id: 'quadras-distritos-outline',
            type: 'line',
            source: 'quadras-distritos',
            'source-layer': 'distritos',
            paint: {
                'line-color': '#0284c7',
                'line-width': 2,
                'line-dasharray': [3, 2],
            },
        });

        map.addLayer({
            id: 'quadras-blocks-label',
            type: 'symbol',
            source: 'quadras-blocks',
            'source-layer': 'iptu_blocks',
            minzoom: 15.5,
            layout: {
                'text-field': ['get', 'block_code'],
                'text-size': 11,
                'text-allow-overlap': false,
            },
            paint: {
                'text-color': '#0f172a',
                'text-halo-color': '#ffffff',
                'text-halo-width': 1.5,
            },
        });

        map.on('mouseenter', 'quadras-blocks-fill', () => {
            map.getCanvas().style.cursor = 'pointer';
        });
        map.on('mouseleave', 'quadras-blocks-fill', () => {
            map.getCanvas().style.cursor = '';
        });

        map.on('click', 'quadras-blocks-fill', (e) => {
            const feature = e.features?.[0];
            if (!feature) return;
            const props = feature.properties || {};

            new maplibregl.Popup({ maxWidth: '300px' })
                .setLngLat(e.lngLat)
                .setDOMContent(buildBlockPopupContent(props))
                .addTo(map);

            const selectedBox = document.getElementById('quadras-selected-details');
            if (selectedBox) {
                selectedBox.style.display = 'block';
                const setText = (id, text) => {
                    const el = document.getElementById(id);
                    if (el) el.textContent = text;
                };
                setText('quadra-detail-code', props.block_code || '—');
                setText('quadra-detail-neighborhood', props.neighborhood || 'Não identificado');
                setText('quadra-detail-buildings', formatNumber(props.buildings_count, 0));
                setText('quadra-detail-area', `${formatNumber(props.area_m2, 1)} m²`);
                setText('quadra-detail-built', `${formatNumber(props.built_area_m2, 1)} m²`);
            }
        });

        document.getElementById('quadras-base-layer')?.addEventListener('change', (e) => {
            applyBaseLayer(e.target.value);
        });

        document.getElementById('quadras-filter-distrito')?.addEventListener('change', (e) => {
            applyBlockFilters();
            const coords = districtCoords[e.target.value];
            if (coords?.lng && coords?.lat) {
                map.flyTo({ center: [coords.lng, coords.lat], zoom: 14.5, duration: 700 });
            }
        });

        document.getElementById('quadras-search-code')?.addEventListener('input', applyBlockFilters);

        document.getElementById('quadras-toggle-distritos')?.addEventListener('change', (e) => {
            if (map.getLayer('quadras-distritos-outline')) {
                map.setLayoutProperty('quadras-distritos-outline', 'visibility', e.target.checked ? 'visible' : 'none');
            }
        });

        document.getElementById('quadras-toggle-buildings')?.addEventListener('change', (e) => {
            if (map.getLayer('quadras-buildings-fill')) {
                map.setLayoutProperty('quadras-buildings-fill', 'visibility', e.target.checked ? 'visible' : 'none');
            }
        });
    });

    const resizeObserver = new ResizeObserver(() => map.resize());
    resizeObserver.observe(container);
}

function bootAllQuadrasMaps() {
    document.querySelectorAll('[data-quadras-map="true"]').forEach(initQuadrasMap);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootAllQuadrasMaps);
} else {
    bootAllQuadrasMaps();
}
document.addEventListener('livewire:navigated', bootAllQuadrasMaps);
new MutationObserver(() => {
    if (document.querySelector('[data-quadras-map="true"]:not([data-initialized="true"])')) {
        bootAllQuadrasMaps();
    }
}).observe(document.body, { childList: true, subtree: true });
