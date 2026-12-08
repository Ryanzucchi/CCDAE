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
        maxZoom: 22,
        pitch: 45,
        bearing: -12,
        antialias: true,
    });

    map.addControl(new maplibregl.NavigationControl(), 'top-right');

    const hudEl = document.getElementById('iptu-map-hud');
    const updateHud = () => {
        if (!hudEl) return;
        const baseMode = document.getElementById('iptu-base-layer')?.value === 'satellite'
            ? 'Satélite: Esri World Imagery (~1,2 m/px)'
            : 'Base: OpenStreetMap';
        const imgOpt = document.getElementById('iptu-imagery-layer')?.selectedOptions?.[0];
        const imgText = imgOpt && imgOpt.value ? ` | + ${imgOpt.dataset.meta || imgOpt.textContent}` : '';
        hudEl.textContent = `Zoom: ${map.getZoom().toFixed(1)}x · Inclinação: ${Math.round(map.getPitch())}° · ${baseMode}${imgText}`;
    };
    map.on('move', updateHud);
    map.on('load', updateHud);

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

    const applyBaseLayer = (mode) => {
        if (map.getLayer('iptu-satellite-base')) map.removeLayer('iptu-satellite-base');
        if (map.getSource('iptu-satellite-base')) map.removeSource('iptu-satellite-base');

        const baseSelect = document.getElementById('iptu-base-layer');
        if (baseSelect && baseSelect.value !== mode) baseSelect.value = mode;
        document.querySelectorAll('[data-base-mode]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.baseMode === mode);
        });

        if (mode !== 'satellite') {
            updateHud();
            return;
        }

        map.addSource('iptu-satellite-base', {
            type: 'raster',
            tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}'],
            tileSize: 256,
            maxzoom: 17,
            attribution: 'Esri World Imagery',
        });
        const beforeLayer = map.getLayer('iptu-cog-raster')
            ? 'iptu-cog-raster'
            : (map.getLayer('iptu-distritos-outline') ? 'iptu-distritos-outline' : undefined);
        map.addLayer({
            id: 'iptu-satellite-base',
            type: 'raster',
            source: 'iptu-satellite-base',
        }, beforeLayer);
        updateHud();
    };

    map.on('load', () => {
        const baseSelect = document.getElementById('iptu-base-layer');
        if (baseSelect) {
            baseSelect.addEventListener('change', (e) => applyBaseLayer(e.target.value));
        }
        document.querySelectorAll('[data-base-mode]').forEach((btn) => {
            btn.addEventListener('click', () => applyBaseLayer(btn.dataset.baseMode));
        });
        document.querySelectorAll('[data-pitch-mode]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const pitch = Number(btn.dataset.pitchMode || 0);
                map.easeTo({ pitch, bearing: pitch === 0 ? 0 : -12, duration: 400 });
                document.querySelectorAll('[data-pitch-mode]').forEach((b) => {
                    b.classList.toggle('is-active', b.dataset.pitchMode === btn.dataset.pitchMode);
                });
            });
        });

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
        map.addSource('iptu-blocks', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_blocks'),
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
            id: 'iptu-blocks-fill',
            type: 'fill',
            source: 'iptu-blocks',
            'source-layer': 'iptu_blocks',
            paint: {
                'fill-color': '#f59e0b',
                'fill-opacity': 0.08,
            },
        });

        map.addLayer({
            id: 'iptu-blocks-outline',
            type: 'line',
            source: 'iptu-blocks',
            'source-layer': 'iptu_blocks',
            paint: {
                'line-color': '#f59e0b',
                'line-width': 1.6,
                'line-opacity': 0.75,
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

        // Camada WebGL Three.js para renderizar casas 3D respeitando o formato exato da edificação (zoom >= 14.5)
        if (typeof window.THREE !== 'undefined') {
            const THREE = window.THREE;
            const wallMaterials = {
                residencial: new THREE.MeshStandardMaterial({ color: 0xfef3c7, roughness: 0.78, metalness: 0.05, side: THREE.DoubleSide }),
                comercial: new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.68, metalness: 0.12, side: THREE.DoubleSide }),
                industrial: new THREE.MeshStandardMaterial({ color: 0xcbd5e1, roughness: 0.72, metalness: 0.2, side: THREE.DoubleSide }),
            };
            const roofMaterials = {
                residencial: new THREE.MeshStandardMaterial({ color: 0xc2410c, roughness: 0.6, metalness: 0.08, side: THREE.DoubleSide }),
                comercial: new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.55, metalness: 0.15, side: THREE.DoubleSide }),
                industrial: new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.55, metalness: 0.2, side: THREE.DoubleSide }),
            };
            const edgeMat = new THREE.LineBasicMaterial({ color: 0x1e293b, transparent: true, opacity: 0.45 });

            const library3dLayer = {
                id: 'iptu-library-3d-layer',
                type: 'custom',
                renderingMode: '3d',
                enabled: true,
                scene: new THREE.Scene(),
                camera: new THREE.Camera(),
                renderer: null,
                instanceGroup: new THREE.Group(),
                originMerc: null,
                originScale: 1,
                lastSyncKey: '',
                onAdd(m, gl) {
                    this.renderer = new THREE.WebGLRenderer({ canvas: m.getCanvas(), context: gl, antialias: true });
                    this.renderer.autoClear = false;
                    this.scene.add(new THREE.AmbientLight(0xffffff, 0.85));
                    const sun = new THREE.DirectionalLight(0xffffff, 0.95);
                    sun.position.set(120, -160, 260);
                    this.scene.add(sun);
                    const fillLight = new THREE.DirectionalLight(0xbae6fd, 0.35);
                    fillLight.position.set(-140, 120, 140);
                    this.scene.add(fillLight);
                    this.scene.add(this.instanceGroup);

                    const syncInstances = () => {
                        const toggle = document.getElementById('iptu-toggle-library-3d');
                        this.enabled = toggle ? toggle.checked : true;
                        const extrusionToggle = document.getElementById('iptu-toggle-3d');
                        const showExtrusion = !extrusionToggle || extrusionToggle.checked;

                        if (!this.enabled || m.getZoom() < 14.5) {
                            this.instanceGroup.clear();
                            this.lastSyncKey = '';
                            if (m.getLayer('iptu-buildings-3d')) {
                                m.setPaintProperty('iptu-buildings-3d', 'fill-extrusion-opacity', showExtrusion ? 0.85 : 0);
                            }
                            m.triggerRepaint();
                            return;
                        }
                        if (m.getLayer('iptu-buildings-3d')) {
                            m.setPaintProperty('iptu-buildings-3d', 'fill-extrusion-opacity', 0);
                        }

                        const feats = m.queryRenderedFeatures({ layers: ['iptu-buildings-fill'] }).slice(0, 300);
                        const c = m.getCenter();
                        const syncKey = `${m.getZoom().toFixed(1)}:${c.lng.toFixed(4)}:${c.lat.toFixed(4)}:${feats.length}`;
                        if (syncKey === this.lastSyncKey) return;
                        this.lastSyncKey = syncKey;

                        const originMerc = maplibregl.MercatorCoordinate.fromLngLat([c.lng, c.lat], 0);
                        const mScale = originMerc.meterInMercatorCoordinateUnits();
                        this.originMerc = originMerc;
                        this.originScale = mScale;

                        const nextGroup = new THREE.Group();
                        const seenIds = new Set();

                        for (const f of feats) {
                            const p = f.properties || {};
                            const bid = p.id || `${f.id || ''}`;
                            if (bid && seenIds.has(bid)) continue;
                            if (bid) seenIds.add(bid);

                            const geom = f.geometry;
                            if (!geom || (geom.type !== 'Polygon' && geom.type !== 'MultiPolygon')) continue;

                            const rings = geom.type === 'MultiPolygon' ? geom.coordinates?.[0] : geom.coordinates;
                            const outer = rings?.[0];
                            if (!Array.isArray(outer) || outer.length < 3) continue;

                            const anchorMerc = maplibregl.MercatorCoordinate.fromLngLat(outer[0], 0);
                            const ax = (anchorMerc.x - originMerc.x) / mScale;
                            const ay = -(anchorMerc.y - originMerc.y) / mScale;

                            const shape = new THREE.Shape();
                            outer.forEach((pt, idx) => {
                                const ptMerc = maplibregl.MercatorCoordinate.fromLngLat(pt, 0);
                                const x = (ptMerc.x - anchorMerc.x) / mScale;
                                const y = -(ptMerc.y - anchorMerc.y) / mScale;
                                if (idx === 0) shape.moveTo(x, y);
                                else shape.lineTo(x, y);
                            });

                            const heightM = Math.max(2.8, Number(p.estimated_height_m) || 5.2);
                            const wallGeo = new THREE.ExtrudeGeometry(shape, { depth: heightM, bevelEnabled: false });
                            const roofGeo = new THREE.ExtrudeGeometry(shape, {
                                depth: 0.45,
                                bevelEnabled: true,
                                bevelThickness: Math.min(1.2, Math.max(0.5, heightM * 0.22)),
                                bevelSize: 0.35,
                                bevelSegments: 1,
                            });

                            const typ = p.typology === 'comercial' ? 'comercial' : (p.typology === 'industrial' ? 'industrial' : 'residencial');
                            const houseGroup = new THREE.Group();
                            houseGroup.position.set(ax, ay, 0);

                            const wallMesh = new THREE.Mesh(wallGeo, wallMaterials[typ]);
                            wallMesh.frustumCulled = false;

                            const roofMesh = new THREE.Mesh(roofGeo, roofMaterials[typ]);
                            roofMesh.position.z = heightM;
                            roofMesh.frustumCulled = false;

                            const edges = new THREE.LineSegments(new THREE.EdgesGeometry(wallGeo), edgeMat);
                            edges.frustumCulled = false;

                            houseGroup.add(wallMesh, roofMesh, edges);
                            nextGroup.add(houseGroup);
                        }

                        this.scene.remove(this.instanceGroup);
                        this.instanceGroup = nextGroup;
                        this.scene.add(this.instanceGroup);
                        m.triggerRepaint();
                    };

                    m.on('moveend', syncInstances);
                    m.on('idle', syncInstances);
                    document.getElementById('iptu-toggle-library-3d')?.addEventListener('change', (ev) => {
                        this.lastSyncKey = '';
                        if (ev.target.checked && m.getZoom() < 15.0) {
                            m.easeTo({ zoom: 16.2, pitch: 52, duration: 550 });
                        }
                        syncInstances();
                    });
                    syncInstances();
                },
                render(gl, options) {
                    if (!this.enabled || !this.renderer || !this.originMerc || map.getZoom() < 14.5) return;
                    const rawMatrix = options?.defaultProjectionData?.mainMatrix
                        ?? options?.modelViewProjectionMatrix
                        ?? options;
                    if (!rawMatrix) return;
                    const s = this.originScale;
                    const worldTransform = new THREE.Matrix4()
                        .makeTranslation(this.originMerc.x, this.originMerc.y, this.originMerc.z)
                        .scale(new THREE.Vector3(s, -s, s));
                    this.camera.projectionMatrix = new THREE.Matrix4().fromArray(rawMatrix).multiply(worldTransform);
                    this.renderer.resetState();
                    this.renderer.render(this.scene, this.camera);
                },
            };
            map.addLayer(library3dLayer);
        }

        map.addSource('iptu-selected-building', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
        });
        map.addLayer({
            id: 'iptu-selected-building-line',
            type: 'line',
            source: 'iptu-selected-building',
            paint: { 'line-color': '#facc15', 'line-width': 3.5 },
        });

        let activePopup = null;
        let calibrateMode = false;
        let calibrateStart = null;
        let calibrateEnd = null;
        let calibrateMarkers = [];

        map.addSource('iptu-calibrate-vector', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
        });
        map.addLayer({
            id: 'iptu-calibrate-line',
            type: 'line',
            source: 'iptu-calibrate-vector',
            paint: { 'line-color': '#facc15', 'line-width': 3, 'line-dasharray': [2, 2] },
        });

        const calBar = document.getElementById('iptu-calibrate-bar');
        const calStatus = document.getElementById('iptu-calibrate-status');
        const btnCalBbox = document.getElementById('iptu-calibrate-apply-bbox');
        const btnCalAll = document.getElementById('iptu-calibrate-apply-all');

        const resetCalibration = (closeBar = false) => {
            calibrateStart = null;
            calibrateEnd = null;
            calibrateMarkers.forEach((m) => m.remove());
            calibrateMarkers = [];
            map.getSource('iptu-calibrate-vector')?.setData({ type: 'FeatureCollection', features: [] });
            if (btnCalBbox) {
                btnCalBbox.disabled = true;
                btnCalBbox.style.opacity = '0.5';
                btnCalBbox.style.pointerEvents = 'none';
            }
            if (btnCalAll) {
                btnCalAll.disabled = true;
                btnCalAll.style.opacity = '0.5';
                btnCalAll.style.pointerEvents = 'none';
            }
            if (calStatus) calStatus.textContent = 'Passo 1: Clique no canto de um polígono desenhado.';
            if (closeBar) {
                calibrateMode = false;
                calBar?.classList.remove('is-open');
                map.getCanvas().style.cursor = '';
            }
        };

        document.getElementById('iptu-open-calibrate')?.addEventListener('click', () => {
            calibrateMode = true;
            resetCalibration(false);
            calBar?.classList.add('is-open');
            map.getCanvas().style.cursor = 'crosshair';
        });

        document.getElementById('iptu-calibrate-cancel')?.addEventListener('click', () => resetCalibration(true));

        const submitCalibration = async (scope) => {
            if (!calibrateStart || !calibrateEnd) return;
            const deltaLng = calibrateEnd.lng - calibrateStart.lng;
            const deltaLat = calibrateEnd.lat - calibrateStart.lat;
            const provider = document.getElementById('iptu-calibrate-provider')?.value || 'all';
            const b = map.getBounds();
            const bbox = [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].map((n) => n.toFixed(6)).join(',');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

            if (calStatus) calStatus.textContent = 'Aplicando correção espacial no PostGIS...';
            try {
                const res = await fetch('/api/iptu/buildings/calibrate-offset', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ delta_lng: deltaLng, delta_lat: deltaLat, scope, provider, bbox }),
                });
                const json = await res.json();
                if (!res.ok) {
                    if (calStatus) calStatus.textContent = json.message || 'Erro ao calibrar offset.';
                    return;
                }
                const src = map.getSource('iptu-buildings');
                if (src && src.setTiles) {
                    const cleanBase = martinBase.replace(/\/$/, '');
                    src.setTiles([`${window.location.origin}${cleanBase}/iptu_buildings/{z}/{x}/{y}?t=${Date.now()}`]);
                }
                resetCalibration(true);
                alert(`Offset aplicado em ${json.affected} edificações (${json.distance_m} m).`);
            } catch (err) {
                console.error(err);
                if (calStatus) calStatus.textContent = 'Falha ao enviar calibração.';
            }
        };

        btnCalBbox?.addEventListener('click', () => submitCalibration('bbox'));
        btnCalAll?.addEventListener('click', () => submitCalibration('all'));

        map.on('click', (event) => {
            if (!calibrateMode) return;
            if (!calibrateStart) {
                calibrateStart = event.lngLat;
                calibrateMarkers.push(new maplibregl.Marker({ color: '#ef4444' }).setLngLat(calibrateStart).addTo(map));
                if (calStatus) calStatus.textContent = 'Passo 2: Agora clique onde esse mesmo canto aparece na imagem de satélite.';
            } else if (!calibrateEnd) {
                calibrateEnd = event.lngLat;
                calibrateMarkers.push(new maplibregl.Marker({ color: '#10b981' }).setLngLat(calibrateEnd).addTo(map));
                map.getSource('iptu-calibrate-vector')?.setData({
                    type: 'FeatureCollection',
                    features: [{
                        type: 'Feature',
                        geometry: {
                            type: 'LineString',
                            coordinates: [[calibrateStart.lng, calibrateStart.lat], [calibrateEnd.lng, calibrateEnd.lat]],
                        },
                    }],
                });
                const dLng = calibrateEnd.lng - calibrateStart.lng;
                const dLat = calibrateEnd.lat - calibrateStart.lat;
                const distM = Math.hypot(dLng * 111320 * Math.cos((calibrateStart.lat * Math.PI) / 180), dLat * 110540).toFixed(2);
                if (calStatus) calStatus.textContent = `Erro medido: ${distM} m (Δlng ${dLng.toFixed(6)}, Δlat ${dLat.toFixed(6)}). Escolha onde aplicar:`;
                if (btnCalBbox) {
                    btnCalBbox.disabled = false;
                    btnCalBbox.classList.remove('fi-disabled', 'pointer-events-none');
                    btnCalBbox.style.opacity = '1';
                    btnCalBbox.style.pointerEvents = 'auto';
                }
                if (btnCalAll) {
                    btnCalAll.disabled = false;
                    btnCalAll.classList.remove('fi-disabled', 'pointer-events-none');
                    btnCalAll.style.opacity = '1';
                    btnCalAll.style.pointerEvents = 'auto';
                }
            }
        });

        ['iptu-buildings-fill', 'iptu-buildings-3d'].forEach((layerId) => {
            map.on('click', layerId, async (event) => {
                if (calibrateMode) return;
                const feature = event.features?.[0];
                const id = feature?.id ?? feature?.properties?.id;
                if (!id) return;

                const detailEl = document.getElementById('iptu-building-detail');
                if (detailEl) detailEl.textContent = 'Carregando detalhes da edificação...';

                try {
                    const res = await fetch(`/api/iptu/buildings/${id}`, { headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    const b = data.building;
                    const loc = data.location || {};
                    if (!b || !detailEl) return;

                    if (b.geometry_geojson) {
                        map.getSource('iptu-selected-building')?.setData({
                            type: 'FeatureCollection',
                            features: [{ type: 'Feature', geometry: b.geometry_geojson, properties: {} }],
                        });
                    }

                    const latText = loc.lat ? Number(loc.lat).toFixed(6) : event.lngLat.lat.toFixed(6);
                    const lngText = loc.lng ? Number(loc.lng).toFixed(6) : event.lngLat.lng.toFixed(6);
                    const localText = [b.address, b.neighborhood, loc.distrito ? `Distrito ${loc.distrito}` : null, loc.cidade].filter(Boolean).join(' · ') || 'Sem endereço cadastrado';

                    if (activePopup) activePopup.remove();
                    activePopup = new maplibregl.Popup({ maxWidth: '300px' })
                        .setLngLat(event.lngLat)
                        .setHTML(`
                            <div style="font-size:12px; line-height:1.45; color:#0f172a;">
                                <div style="font-weight:700; margin-bottom:4px;">${b.internal_code}</div>
                                <div><strong>Local:</strong> ${localText}</div>
                                <div><strong>Coordenadas:</strong> ${latText}, ${lngText}</div>
                                <div><strong>Área / Altura:</strong> ${b.footprint_area_m2 ?? '-'} m² · ${b.estimated_height_m ?? '-'} m</div>
                                <div><strong>Origem:</strong> ${b.data_origin}</div>
                            </div>
                        `)
                        .addTo(map);

                    const renderDetailPanel = (building, model3d) => {
                        detailEl.innerHTML = `
                            <div class="space-y-1 text-xs">
                                <div><strong>Código:</strong> ${building.internal_code}</div>
                                <div><strong>Localização:</strong> ${localText}</div>
                                <div><strong>Coordenadas:</strong> ${latText}, ${lngText}</div>
                                <div><strong>Tipologia:</strong> ${building.typology ?? 'N/I'} (${building.architectural_family ?? '-'})</div>
                                <div><strong>Área / Altura:</strong> ${building.footprint_area_m2 ?? '-'} m² · ${building.estimated_height_m ?? '-'} m (${building.floors_count ?? '-'} pav.)</div>
                                <div><strong>Origem / Confiança:</strong> ${building.data_origin} (${building.confidence ?? '-'})</div>
                                <div><strong>Validação:</strong> ${building.validation_status}</div>
                                <div style="display:flex; gap:10px; align-items:center; padding-top:8px;">
                                    <a href="/iptu/edificacoes/${building.id}/edit" style="color:#10b981; font-weight:600; text-decoration:underline;">Editar / Corrigir Casa →</a>
                                    ${!model3d?.id ? `<button type="button" id="iptu-generate-glb-btn" style="padding:4px 10px; border-radius:6px; background:#0ea5e9; color:#fff; font-weight:600; cursor:pointer;">Gerar GLB 3D</button>` : ''}
                                </div>
                            </div>
                        `;

                        document.getElementById('iptu-generate-glb-btn')?.addEventListener('click', async (btnEv) => {
                            btnEv.target.disabled = true;
                            btnEv.target.textContent = 'Gerando...';
                            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                            const genRes = await fetch(`/api/iptu/buildings/${building.id}/reconstruct`, {
                                method: 'POST',
                                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            });
                            const genData = await genRes.json();
                            if (genData.model3d?.id) {
                                renderDetailPanel(genData.building, genData.model3d);
                                viewer.loadGlb(`/api/iptu/models/${genData.model3d.id}/lod/${activeLodForZoom(map.getZoom())}`);
                            }
                        });
                    };

                    renderDetailPanel(b, b.model3d);

                    if (b.model3d?.id) {
                        const lod = activeLodForZoom(map.getZoom());
                        viewer.loadGlb(`/api/iptu/models/${b.model3d.id}/lod/${lod}`);
                    } else if (b.geometry_geojson) {
                        viewer.renderFootprintPreview(b.geometry_geojson, b.estimated_height_m, b.typology);
                    }
                } catch (err) {
                    console.error(err);
                }
            });

            map.on('mouseenter', layerId, () => { map.getCanvas().style.cursor = 'pointer'; });
            map.on('mouseleave', layerId, () => { map.getCanvas().style.cursor = ''; });
        });
    });

    window.addEventListener('iptu-building-created', (event) => {
        const detail = event.detail?.[0] || event.detail || {};
        const src = map.getSource('iptu-buildings');
        if (src && src.setTiles) {
            const cleanBase = martinBase.replace(/\/$/, '');
            src.setTiles([`${window.location.origin}${cleanBase}/iptu_buildings/{z}/{x}/{y}?t=${Date.now()}`]);
        }
        if (detail.lng && detail.lat) {
            map.flyTo({ center: [Number(detail.lng), Number(detail.lat)], zoom: 18, essential: true });
        }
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

    const syncPropertyVisibility = (visible) => {
        const vis = visible ? 'visible' : 'none';
        ['iptu-properties-outline', 'iptu-properties-fill'].forEach((id) => {
            if (map.getLayer(id)) map.setLayoutProperty(id, 'visibility', vis);
        });
        if (map.getLayer('iptu-buildings-fill')) {
            map.setPaintProperty('iptu-buildings-fill', 'fill-opacity', visible ? 0.5 : 0);
        }
    };

    document.getElementById('iptu-toggle-3d')?.addEventListener('change', (e) => {
        if (map.getLayer('iptu-buildings-3d')) {
            map.setLayoutProperty('iptu-buildings-3d', 'visibility', e.target.checked ? 'visible' : 'none');
        }
    });

    document.getElementById('iptu-toggle-properties')?.addEventListener('change', (e) => {
        syncPropertyVisibility(e.target.checked);
    });

    document.getElementById('iptu-toggle-blocks')?.addEventListener('change', (e) => {
        const vis = e.target.checked ? 'visible' : 'none';
        ['iptu-blocks-fill', 'iptu-blocks-outline'].forEach((id) => {
            if (map.getLayer(id)) map.setLayoutProperty(id, 'visibility', vis);
        });
    });

    const applyImageryLayer = (selectEl) => {
        const url = selectEl?.value;
        if (map.getLayer('iptu-cog-raster')) map.removeLayer('iptu-cog-raster');
        if (map.getSource('iptu-cog-raster')) map.removeSource('iptu-cog-raster');
        if (!url) {
            updateHud();
            return;
        }

        const selectedOption = selectEl.selectedOptions?.[0];
        let bbox = null;
        if (selectedOption?.dataset?.bbox) {
            try {
                const parsed = JSON.parse(selectedOption.dataset.bbox);
                if (Array.isArray(parsed) && parsed.length === 4) bbox = parsed.map(Number);
            } catch {}
        }

        const sourceDef = {
            type: 'raster',
            tiles: [url],
            tileSize: 256,
            minzoom: 12,
            maxzoom: 19,
        };
        if (bbox) sourceDef.bounds = bbox;

        map.addSource('iptu-cog-raster', sourceDef);
        map.addLayer({
            id: 'iptu-cog-raster',
            type: 'raster',
            source: 'iptu-cog-raster',
            paint: { 'raster-opacity': 0.9 },
        }, 'iptu-distritos-outline');

        if (bbox) {
            map.fitBounds([[bbox[0], bbox[1]], [bbox[2], bbox[3]]], { padding: 40, duration: 900 });
        }
        updateHud();
    };

    const imagerySelect = document.getElementById('iptu-imagery-layer');
    imagerySelect?.addEventListener('change', (e) => applyImageryLayer(e.target));

    const librarySelect = document.getElementById('iptu-library-preset-select');
    if (librarySelect && viewer.library) {
        viewer.library.fetchCatalog().then((catalog) => {
            const labels = {
                'predios-brasil': '2. Prédios Brasil — Arquitetura Brasileira',
                'kit-cidade': '3. Kit Cidade — Contexto Urbano',
                kenney: '1. Kenney Modular Buildings',
            };
            const groups = {};
            (catalog.models || []).forEach((model) => {
                const col = model.collection || 'outros';
                if (!groups[col]) {
                    const og = document.createElement('optgroup');
                    og.label = labels[col] || col;
                    groups[col] = og;
                }
                const opt = document.createElement('option');
                opt.value = model.id;
                opt.textContent = model.name;
                groups[col].appendChild(opt);
            });
            ['predios-brasil', 'kit-cidade', 'kenney'].forEach((key) => {
                if (groups[key]) librarySelect.appendChild(groups[key]);
            });
        }).catch(() => {});

        librarySelect.addEventListener('change', (e) => {
            if (e.target.value) {
                viewer.loadLibraryModel(e.target.value);
            }
        });
    }

    map.on('load', () => {
        if (imagerySelect && imagerySelect.value) {
            applyImageryLayer(imagerySelect);
        }
        const baseSelect = document.getElementById('iptu-base-layer');
        if (baseSelect) {
            applyBaseLayer(baseSelect.value);
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initIptuBuildingsMap);
} else {
    initIptuBuildingsMap();
}
document.addEventListener('livewire:navigated', initIptuBuildingsMap);
