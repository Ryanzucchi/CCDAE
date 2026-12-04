import { maplibregl, martinTilejsonUrl, rasterFallbackStyle } from './maplibre/base-map';
import { IptuBuildingViewer } from './three/iptu-building-viewer';

function initIptuBuildingsMap() {
    const container = document.getElementById('iptu-buildings-map');
    if (!container || container.dataset.initialized === 'true') return;
    container.dataset.initialized = 'true';

    const martinBase = container.dataset.martinUrl || '/tiles';
    const districtCoords = JSON.parse(container.dataset.districts || '{}');
    const center = [
        parseFloat(container.dataset.centerLng || '-57.6789'),
        parseFloat(container.dataset.centerLat || '-16.0714'),
    ];
    const zoom = parseFloat(container.dataset.zoom || '13');
    const viewer = new IptuBuildingViewer('iptu-three-viewer');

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
        pitch: 45,
        bearing: -12,
        antialias: true,
    });

    map.addControl(new maplibregl.NavigationControl(), 'top-right');

    const activeLodForZoom = (z) => (z >= 17 ? 'lod3' : z >= 15 ? 'lod2' : 'lod1');

    const applyFilters = () => {
        const distrito = document.getElementById('iptu-filter-distrito')?.value;
        const typology = document.getElementById('iptu-filter-typology')?.value;
        const origin = document.getElementById('iptu-filter-origin')?.value;
        const clauses = ['all'];

        if (distrito) clauses.push(['==', ['get', 'distrito_id'], Number(distrito)]);
        if (typology) clauses.push(['==', ['get', 'typology'], typology]);
        if (origin) clauses.push(['==', ['get', 'data_origin'], origin]);

        const filter = clauses.length > 1 ? clauses : null;
        ['iptu-buildings-fill', 'iptu-buildings-3d'].forEach((layerId) => {
            if (map.getLayer(layerId)) map.setFilter(layerId, filter);
        });
    };

    map.on('load', () => {
        if (container.dataset.terrainEnabled === 'true' && container.dataset.terrainTileUrl) {
            map.addSource('iptu-terrain-dem', {
                type: 'raster-dem',
                tiles: [container.dataset.terrainTileUrl],
                encoding: 'terrarium',
                tileSize: 256,
                maxzoom: 12,
            });
            map.setTerrain({
                source: 'iptu-terrain-dem',
                exaggeration: parseFloat(container.dataset.terrainExaggeration || '1.35'),
            });
        }

        map.addSource('iptu-distritos', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'distritos'),
        });
        map.addSource('iptu-properties', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_properties'),
        });
        map.addSource('iptu-buildings', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_buildings'),
        });

        map.addLayer({
            id: 'iptu-distritos-outline',
            type: 'line',
            source: 'iptu-distritos',
            'source-layer': 'distritos',
            paint: {
                'line-color': '#10b981',
                'line-width': 1.5,
                'line-opacity': 0.55,
            },
        });

        map.addLayer({
            id: 'iptu-properties-outline',
            type: 'line',
            source: 'iptu-properties',
            'source-layer': 'iptu_properties',
            paint: {
                'line-color': '#38bdf8',
                'line-width': 1,
                'line-opacity': 0.55,
            },
        });

        map.addLayer({
            id: 'iptu-buildings-fill',
            type: 'fill',
            source: 'iptu-buildings',
            'source-layer': 'iptu_buildings',
            paint: {
                'fill-color': [
                    'match',
                    ['get', 'data_origin'],
                    'manual', '#10b981',
                    'osm', '#0ea5e9',
                    'overture', '#8b5cf6',
                    'microsoft', '#f59e0b',
                    '#64748b',
                ],
                'fill-opacity': 0.5,
            },
        });

        map.addLayer({
            id: 'iptu-buildings-3d',
            type: 'fill-extrusion',
            source: 'iptu-buildings',
            'source-layer': 'iptu_buildings',
            minzoom: 12,
            paint: {
                'fill-extrusion-color': [
                    'case',
                    ['boolean', ['get', 'has_3d_model'], false], '#10b981',
                    '#94a3b8',
                ],
                'fill-extrusion-height': ['to-number', ['get', 'estimated_height_m'], 6],
                'fill-extrusion-base': 0,
                'fill-extrusion-opacity': 0.85,
            },
        });

        ['iptu-buildings-fill', 'iptu-buildings-3d'].forEach((layerId) => {
            map.on('click', layerId, async (event) => {
                const feature = event.features?.[0];
                const id = feature?.properties?.id;
                if (!id) return;

                const detailEl = document.getElementById('iptu-building-detail');
                if (detailEl) detailEl.textContent = 'Carregando detalhes da edificação...';

                try {
                    const res = await fetch(`/api/iptu/buildings/${id}`, { headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    const b = data.building;
                    if (!b || !detailEl) return;

                    detailEl.innerHTML = `
                        <div class="space-y-1 text-xs">
                            <div><strong>Código:</strong> ${b.internal_code}</div>
                            <div><strong>Bairro:</strong> ${b.neighborhood ?? 'N/I'}</div>
                            <div><strong>Tipologia:</strong> ${b.typology ?? 'N/I'} (${b.architectural_family ?? '-'})</div>
                            <div><strong>Área / Altura:</strong> ${b.footprint_area_m2 ?? '-'} m² · ${b.estimated_height_m ?? '-'} m (${b.floors_count ?? '-'} pav.)</div>
                            <div><strong>Origem / Confiança:</strong> ${b.data_origin} (${b.confidence ?? '-'})</div>
                            <div><strong>Validação:</strong> ${b.validation_status}</div>
                        </div>
                    `;

                    if (b.model3d?.id) {
                        const lod = activeLodForZoom(map.getZoom());
                        viewer.loadGlb(`/api/iptu/models/${b.model3d.id}/lod/${lod}`);
                    }
                } catch (err) {
                    console.error(err);
                }
            });

            map.on('mouseenter', layerId, () => { map.getCanvas().style.cursor = 'pointer'; });
            map.on('mouseleave', layerId, () => { map.getCanvas().style.cursor = ''; });
        });
    });

    document.getElementById('iptu-filter-distrito')?.addEventListener('change', (e) => {
        applyFilters();
        const coords = districtCoords[e.target.value];
        if (coords) {
            map.flyTo({ center: coords, zoom: 15, essential: true });
        }
    });
    ['iptu-filter-typology', 'iptu-filter-origin'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', applyFilters);
    });

    document.getElementById('iptu-toggle-3d')?.addEventListener('change', (e) => {
        if (map.getLayer('iptu-buildings-3d')) {
            map.setLayoutProperty('iptu-buildings-3d', 'visibility', e.target.checked ? 'visible' : 'none');
        }
    });

    document.getElementById('iptu-toggle-properties')?.addEventListener('change', (e) => {
        if (map.getLayer('iptu-properties-outline')) {
            map.setLayoutProperty('iptu-properties-outline', 'visibility', e.target.checked ? 'visible' : 'none');
        }
    });

    document.getElementById('iptu-imagery-layer')?.addEventListener('change', (e) => {
        const url = e.target.value;
        if (map.getLayer('iptu-cog-raster')) map.removeLayer('iptu-cog-raster');
        if (map.getSource('iptu-cog-raster')) map.removeSource('iptu-cog-raster');
        if (!url) return;

        map.addSource('iptu-cog-raster', {
            type: 'raster',
            tiles: [url],
            tileSize: 256,
        });
        map.addLayer({
            id: 'iptu-cog-raster',
            type: 'raster',
            source: 'iptu-cog-raster',
            paint: { 'raster-opacity': 0.85 },
        }, 'iptu-properties-outline');
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initIptuBuildingsMap);
} else {
    initIptuBuildingsMap();
}
document.addEventListener('livewire:navigated', initIptuBuildingsMap);
