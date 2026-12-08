import { maplibregl, martinTilejsonUrl, rasterFallbackStyle } from './maplibre/base-map';
import { IptuBuildingViewer, compileHouseToRawBuffers, buildBatchedFromCompiledBuffers } from './three/iptu-building-viewer';

function openHouseIdbCache() {
    if (typeof indexedDB === 'undefined') return Promise.resolve(null);
    return new Promise((resolve) => {
        try {
            const req = indexedDB.open('ccdae_3d_houses_v1', 1);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains('houses')) db.createObjectStore('houses');
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => resolve(null);
        } catch {
            resolve(null);
        }
    });
}

async function idbGetHouse(db, key) {
    if (!db) return null;
    return new Promise((resolve) => {
        try {
            const tx = db.transaction('houses', 'readonly');
            const req = tx.objectStore('houses').get(key);
            req.onsuccess = () => resolve(req.result || null);
            req.onerror = () => resolve(null);
        } catch {
            resolve(null);
        }
    });
}

function idbPutHouse(db, key, val) {
    if (!db) return;
    try {
        const tx = db.transaction('houses', 'readwrite');
        tx.objectStore('houses').put(val, key);
    } catch {}
}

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
        maxZoom: 19.5,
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
        const cacheNote = hudEl.dataset.cacheNote ? ` · ${hudEl.dataset.cacheNote}` : '';
        hudEl.textContent = `Zoom: ${map.getZoom().toFixed(1)}x · Inclinação: ${Math.round(map.getPitch())}° · ${baseMode}${imgText}${cacheNote}`;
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
            maxzoom: 18,
        });
        map.addSource('iptu-blocks', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_blocks'),
            maxzoom: 18,
        });
        map.addSource('iptu-properties', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_properties'),
            maxzoom: 18,
        });
        map.addSource('iptu-buildings', {
            type: 'vector',
            url: martinTilejsonUrl(martinBase, 'iptu_buildings'),
            maxzoom: 18,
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
                    'match',
                    ['get', 'typology'],
                    'comercial', '#e2e8f0',
                    'industrial', '#cbd5e1',
                    '#fef3c7',
                ],
                'fill-extrusion-height': ['max', 2.8, ['to-number', ['get', 'estimated_height_m'], 5.2]],
                'fill-extrusion-base': 0,
                'fill-extrusion-opacity': 0.92,
            },
        });

        map.addLayer({
            id: 'iptu-buildings-3d-roof',
            type: 'fill-extrusion',
            source: 'iptu-buildings',
            'source-layer': 'iptu_buildings',
            minzoom: 13.5,
            paint: {
                'fill-extrusion-color': [
                    'match',
                    ['get', 'typology'],
                    'comercial', '#334155',
                    'industrial', '#475569',
                    [
                        'match',
                        ['%', ['coalesce', ['to-number', ['get', 'id']], 0], 4],
                        0, '#c2410c',
                        1, '#9a3412',
                        2, '#b45309',
                        '#7c2d12',
                    ],
                ],
                'fill-extrusion-base': ['max', 2.8, ['to-number', ['get', 'estimated_height_m'], 5.2]],
                'fill-extrusion-height': [
                    '+',
                    ['max', 2.8, ['to-number', ['get', 'estimated_height_m'], 5.2]],
                    [
                        'match',
                        ['get', 'typology'],
                        'comercial', 0.45,
                        'industrial', 0.65,
                        1.15,
                    ],
                ],
                'fill-extrusion-opacity': 0.96,
            },
        });

        // Camada WebGL2 Three.js renderizando o MESMO modelo arquitetônico do preview no formato exato de cada casa (zoom >= 15.5)
        if (typeof window.THREE !== 'undefined') {
            const THREE = window.THREE;
            const builtHouseCache = new Map();
            const fullGeoCache = new Map();
            const idbPromise = openHouseIdbCache();
            let lastFetchedBboxKey = '';
            let activeJobId = 0;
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
                    this.camera.matrixAutoUpdate = false;
                    this.camera.matrixWorldInverse.identity();
                    this.scene.add(new THREE.AmbientLight(0xffffff, 0.95));
                    const sun = new THREE.DirectionalLight(0xffffff, 1.0);
                    sun.position.set(120, -160, 260);
                    this.scene.add(sun);
                    const fillLight = new THREE.DirectionalLight(0xbae6fd, 0.45);
                    fillLight.position.set(-140, 120, 140);
                    this.scene.add(fillLight);
                    this.scene.add(this.instanceGroup);

                    const disposeGroup = (grp) => {
                        grp?.traverse((obj) => {
                            if (obj.isMesh && obj.geometry) obj.geometry.dispose();
                        });
                    };

                    const syncInstances = async () => {
                        try {
                            const toggle = document.getElementById('iptu-toggle-library-3d');
                            this.enabled = toggle ? toggle.checked : true;
                            const active = this.enabled && m.getZoom() >= 15.0;

                            if (m.getLayer('iptu-buildings-3d')) {
                                m.setPaintProperty('iptu-buildings-3d', 'fill-extrusion-opacity', active ? 0.08 : 0.92);
                            }
                            if (m.getLayer('iptu-buildings-3d-roof')) {
                                m.setPaintProperty('iptu-buildings-3d-roof', 'fill-extrusion-opacity', active ? 0 : 0.96);
                            }
                            if (active && m.getTerrain()) {
                                m.setTerrain(null);
                            }

                            if (!active) {
                                activeJobId++;
                                disposeGroup(this.instanceGroup);
                                this.instanceGroup.clear();
                                this.lastSyncKey = '';
                                return;
                            }

                            const b = m.getBounds();
                            const c = m.getCenter();
                            const bboxKey = `${b.getWest().toFixed(3)},${b.getSouth().toFixed(3)},${b.getEast().toFixed(3)},${b.getNorth().toFixed(3)}`;
                            if (bboxKey !== lastFetchedBboxKey) {
                                lastFetchedBboxKey = bboxKey;
                                const res = await fetch(`/api/iptu/buildings/geojson?bbox=${b.getWest().toFixed(6)},${b.getSouth().toFixed(6)},${b.getEast().toFixed(6)},${b.getNorth().toFixed(6)}`, {
                                    headers: { Accept: 'application/json' },
                                    credentials: 'same-origin',
                                });
                                if (res.ok) {
                                    const fc = await res.json();
                                    (fc.features || []).forEach((feat) => {
                                        const fid = String(feat.properties?.id || feat.id || '');
                                        if (fid) fullGeoCache.set(fid, feat);
                                    });
                                }
                            }

                            const candidates = [];
                            for (const [bid, f] of fullGeoCache.entries()) {
                                const p = f.properties || {};
                                const geom = f.geometry;
                                if (!geom || (geom.type !== 'Polygon' && geom.type !== 'MultiPolygon')) continue;
                                const rings = geom.type === 'MultiPolygon' ? geom.coordinates?.[0] : geom.coordinates;
                                const rawOuter = rings?.[0];
                                if (!Array.isArray(rawOuter)) continue;
                                const outer = rawOuter.filter((pt) => Array.isArray(pt) && Number.isFinite(Number(pt[0])) && Number.isFinite(Number(pt[1])));
                                if (outer.length < 3) continue;

                                const cx = outer.reduce((s, pt) => s + Number(pt[0]), 0) / outer.length;
                                const cy = outer.reduce((s, pt) => s + Number(pt[1]), 0) / outer.length;
                                if (!Number.isFinite(cx) || !Number.isFinite(cy)) continue;
                                if (cx < b.getWest() || cx > b.getEast() || cy < b.getSouth() || cy > b.getNorth()) continue;
                                const dist2 = (cx - c.lng) ** 2 + (cy - c.lat) ** 2;
                                candidates.push({ bid, p, rings, cx, cy, dist2 });
                            }
                            if (!candidates.length) return;

                            candidates.sort((a, b) => a.dist2 - b.dist2);
                            const nearest = candidates.slice(0, 4500);

                            const syncKey = `${m.getZoom().toFixed(1)}:${c.lng.toFixed(4)}:${c.lat.toFixed(4)}:${nearest.length}:${nearest[0]?.bid || ''}`;
                            if (syncKey === this.lastSyncKey) return;
                            this.lastSyncKey = syncKey;

                            const jobId = ++activeJobId;
                            const idb = await idbPromise;
                            if (jobId !== activeJobId) return;

                            const originMerc = maplibregl.MercatorCoordinate.fromLngLat([c.lng, c.lat], 0);
                            const mScale = originMerc.meterInMercatorCoordinateUnits();
                            const positioned = [];
                            let cursor = 0;
                            let nextFlushAt = 120;

                            const flushBatch = () => {
                                const batchGroup = buildBatchedFromCompiledBuffers(THREE, positioned);
                                this.originMerc = originMerc;
                                this.originScale = mScale;
                                this.scene.remove(this.instanceGroup);
                                disposeGroup(this.instanceGroup);
                                this.instanceGroup = batchGroup;
                                this.scene.add(this.instanceGroup);
                                m.triggerRepaint();
                            };

                            // Time-slicing por orçamento de tempo (<= 8ms por frame) + flush progressivo para cobrir 100% do viewport
                            const processChunk = async () => {
                                if (jobId !== activeJobId) return;
                                const frameStart = performance.now();

                                while (cursor < nearest.length && (performance.now() - frameStart) < 8) {
                                    const { bid, p, rings } = nearest[cursor++];
                                    const cacheKey = `${bid}:${p.estimated_height_m || 5.5}:${p.typology || 'residencial'}`;
                                    let compiled = builtHouseCache.get(cacheKey);
                                    if (!compiled && idb) {
                                        compiled = await idbGetHouse(idb, cacheKey);
                                        if (jobId !== activeJobId) return;
                                        if (compiled) builtHouseCache.set(cacheKey, compiled);
                                    }
                                    if (!compiled) {
                                        compiled = compileHouseToRawBuffers(
                                            THREE,
                                            rings,
                                            p.estimated_height_m || 5.5,
                                            p.typology || 'residencial',
                                            {
                                                floors_count: p.floors_count,
                                                roof_shape: p.roof_shape,
                                                toMetric: (pt, rcx, rcz, sx, sz) => ({
                                                    x: (pt[0] - rcx) * sx,
                                                    y: (pt[1] - rcz) * sz,
                                                }),
                                            }
                                        );
                                        if (!compiled) continue;
                                        if (builtHouseCache.size > 6000) builtHouseCache.clear();
                                        builtHouseCache.set(cacheKey, compiled);
                                        idbPutHouse(idb, cacheKey, compiled);
                                    }
                                    if (!Number.isFinite(compiled.cx) || !Number.isFinite(compiled.cy)) continue;
                                    const houseMerc = maplibregl.MercatorCoordinate.fromLngLat([compiled.cx, compiled.cy], 0);
                                    positioned.push({
                                        compiled,
                                        px: (houseMerc.x - originMerc.x) / mScale,
                                        py: -(houseMerc.y - originMerc.y) / mScale,
                                    });
                                }

                                if (cursor < nearest.length) {
                                    if (positioned.length >= nextFlushAt) {
                                        flushBatch();
                                        nextFlushAt += 240;
                                    }
                                    requestAnimationFrame(processChunk);
                                    return;
                                }

                                flushBatch();
                            };

                            requestAnimationFrame(processChunk);
                        } catch (err) {
                            console.warn('Erro ao sincronizar casas 3D:', err);
                        }
                    };

                    m.on('moveend', syncInstances);
                    m.on('sourcedata', (ev) => {
                        if (ev.sourceId === 'iptu-buildings' && ev.isSourceLoaded) {
                            syncInstances();
                        }
                    });
                    window.__iptuSyncLibrary3d = () => {
                        this.lastSyncKey = '';
                        syncInstances();
                        m.triggerRepaint();
                    };
                    syncInstances();
                },
                render(gl, options) {
                    if (!this.enabled || !this.renderer || !this.originMerc || map.getZoom() < 15.0) return;
                    const rawMatrix = options?.defaultProjectionData?.mainMatrix
                        ?? options?.modelViewProjectionMatrix
                        ?? options;
                    if (!rawMatrix) return;

                    if (gl.bindVertexArray) gl.bindVertexArray(null);
                    const s = this.originScale;
                    const worldTransform = new THREE.Matrix4()
                        .makeTranslation(this.originMerc.x, this.originMerc.y, this.originMerc.z)
                        .scale(new THREE.Vector3(s, -s, s));
                    this.camera.projectionMatrix.fromArray(rawMatrix).multiply(worldTransform);
                    this.camera.matrixWorldInverse.identity();
                    const canvas = map.getCanvas();
                    this.renderer.setViewport(0, 0, canvas.width, canvas.height);
                    this.renderer.resetState();
                    gl.disable(gl.STENCIL_TEST);
                    gl.disable(gl.SCISSOR_TEST);
                    gl.disable(gl.CULL_FACE);
                    gl.enable(gl.DEPTH_TEST);
                    gl.depthMask(true);
                    gl.depthFunc(gl.LEQUAL);
                    gl.clear(gl.DEPTH_BUFFER_BIT);
                    this.renderer.render(this.scene, this.camera);
                },
            };
            map.addLayer(library3dLayer);
        }

        const syncAllLayerToggles = () => {
            const show3d = document.getElementById('iptu-toggle-3d')?.checked ?? true;
            const showLibrary3d = document.getElementById('iptu-toggle-library-3d')?.checked ?? true;
            const showProperties = document.getElementById('iptu-toggle-properties')?.checked ?? true;
            const showBlocks = document.getElementById('iptu-toggle-blocks')?.checked ?? true;

            if (map.getLayer('iptu-buildings-fill')) {
                map.setPaintProperty('iptu-buildings-fill', 'fill-opacity', showProperties ? 0.5 : 0);
            }
            ['iptu-properties-outline', 'iptu-properties-fill'].forEach((id) => {
                if (map.getLayer(id)) map.setLayoutProperty(id, 'visibility', showProperties ? 'visible' : 'none');
            });
            ['iptu-blocks-fill', 'iptu-blocks-outline'].forEach((id) => {
                if (map.getLayer(id)) map.setLayoutProperty(id, 'visibility', showBlocks ? 'visible' : 'none');
            });
            if (map.getLayer('iptu-buildings-3d')) {
                map.setLayoutProperty('iptu-buildings-3d', 'visibility', (show3d || showLibrary3d) ? 'visible' : 'none');
            }
            if (map.getLayer('iptu-buildings-3d-roof')) {
                map.setLayoutProperty('iptu-buildings-3d-roof', 'visibility', showLibrary3d ? 'visible' : 'none');
            }
            map.triggerRepaint();
        };

        window.__iptuSyncToggles = syncAllLayerToggles;
        syncAllLayerToggles();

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

                    const parsedGeom = typeof b.geometry_geojson === 'string'
                        ? (() => { try { return JSON.parse(b.geometry_geojson); } catch { return null; } })()
                        : b.geometry_geojson;

                    if (parsedGeom) {
                        map.getSource('iptu-selected-building')?.setData({
                            type: 'FeatureCollection',
                            features: [{ type: 'Feature', geometry: parsedGeom, properties: {} }],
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
                    } else if (parsedGeom) {
                        viewer.renderFootprintPreview(parsedGeom, b.estimated_height_m, b.typology, {
                            floors_count: b.floors_count,
                            roof_shape: b.roof_shape,
                        });
                    } else if (b.library_model_id) {
                        viewer.loadLibraryModel(b.library_model_id);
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

    document.addEventListener('change', (e) => {
        const id = e.target?.id;
        if (id === 'iptu-toggle-3d' || id === 'iptu-toggle-properties' || id === 'iptu-toggle-blocks' || id === 'iptu-toggle-library-3d') {
            if (id === 'iptu-toggle-library-3d' && e.target.checked && map.getZoom() < 15.0) {
                map.easeTo({ zoom: 16.2, pitch: 52, duration: 550 });
            }
            window.__iptuSyncToggles?.();
            window.__iptuSyncLibrary3d?.();
        }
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
