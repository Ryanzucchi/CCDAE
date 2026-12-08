<div>
    <style>
        .leaflet-pane svg, .leaflet-overlay-pane svg {
            max-width: none !important;
            max-height: none !important;
        }
    </style>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <div x-data="{
        init() {
            let attempts = 0;
            const interval = setInterval(() => {
                const mapEl = document.querySelector('[x-data^=\'mapPicker\']');
                if (mapEl) {
                    const mapData = window.Alpine ? Alpine.$data(mapEl) : null;
                    if (mapData && mapData.map && window.L) {
                        clearInterval(interval);
                        const map = mapData.map;
                        map.setMaxZoom(22);

                        if (!map._iptuModalInit) {
                            map._iptuModalInit = true;
                            setTimeout(() => map.invalidateSize(), 300);
                            new ResizeObserver(() => map.invalidateSize()).observe(map.getContainer());

                            const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                                maxNativeZoom: 17,
                                maxZoom: 22,
                                attribution: 'Esri World Imagery',
                            });
                            const osmLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                maxNativeZoom: 19,
                                maxZoom: 22,
                                attribution: '&copy; OpenStreetMap',
                            });
                            satelliteLayer.addTo(map);
                            L.control.layers({ 'Satélite Alta Res.': satelliteLayer, 'Mapa OSM': osmLayer }).addTo(map);

                            if (map.pm) {
                                map.pm.setPathOptions({ color: '#facc15', fillColor: '#10b981', fillOpacity: 0.45, weight: 3 });
                            }

                            const buildingsLayer = L.geoJSON(null, {
                                style: (feature) => ({
                                    color: feature?.properties?.has_3d_model ? '#10b981' : '#38bdf8',
                                    weight: 1.5,
                                    fillOpacity: 0.35,
                                }),
                                onEachFeature: (feature, layer) => {
                                    const p = feature.properties || {};
                                    const lote = p.cadastral_code ? `Lote ${p.cadastral_code} · ` : '';
                                    layer.bindTooltip(`${lote}${p.internal_code || 'Edificação'} · ${p.estimated_height_m || 6}m (${p.typology || 'residencial'})`, { sticky: true });
                                },
                            }).addTo(map);

                            let fetchTimer = null;
                            const loadNeighbors = () => {
                                if (map.getZoom() < 13) {
                                    buildingsLayer.clearLayers();
                                    return;
                                }
                                const b = map.getBounds();
                                const bbox = [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].map(n => n.toFixed(6)).join(',');
                                fetch(`/api/iptu/buildings/geojson?bbox=${bbox}`, { headers: { Accept: 'application/json' } })
                                    .then(r => r.ok ? r.json() : null)
                                    .then(fc => {
                                        if (fc && fc.features) {
                                            buildingsLayer.clearLayers();
                                            buildingsLayer.addData(fc);
                                        }
                                    })
                                    .catch(() => {});
                            };

                            map.on('moveend', () => {
                                clearTimeout(fetchTimer);
                                fetchTimer = setTimeout(loadNeighbors, 250);
                            });
                            setTimeout(loadNeighbors, 450);
                        }
                    }
                }
                if (++attempts > 60) clearInterval(interval);
            }, 150);
        }
    }"></div>
</div>
