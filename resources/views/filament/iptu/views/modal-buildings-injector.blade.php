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
                            const refreshSizeAndLots = () => {
                                map.invalidateSize();
                                setTimeout(loadNeighbors, 150);
                            };
                            setTimeout(refreshSizeAndLots, 250);
                            new ResizeObserver(refreshSizeAndLots).observe(map.getContainer());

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
                                style: (feature) => {
                                    const p = feature?.properties || {};
                                    if (p.layer === 'block') {
                                        return { color: '#f59e0b', weight: 2, dashArray: '5,4', fillColor: '#f59e0b', fillOpacity: 0.08 };
                                    }
                                    if (p.layer === 'property') {
                                        return { color: '#ec4899', weight: 2.5, fillColor: '#ec4899', fillOpacity: 0.28 };
                                    }
                                    return {
                                        color: p.has_3d_model ? '#10b981' : '#38bdf8',
                                        weight: 2,
                                        fillOpacity: 0.4,
                                    };
                                },
                                onEachFeature: (feature, layer) => {
                                    const p = feature.properties || {};
                                    if (p.layer === 'block') {
                                        layer.bindTooltip(`Quadra/Terreno ${p.internal_code || ''}`, { sticky: true });
                                        return;
                                    }
                                    if (p.layer === 'property') {
                                        layer.bindTooltip(`Lote Cadastrado ${p.cadastral_code || ''} (${p.parcel_area_m2 || '-'} m²)`, { sticky: true });
                                        return;
                                    }
                                    const lote = p.cadastral_code ? `Lote ${p.cadastral_code} · ` : '';
                                    layer.bindTooltip(`${lote}${p.internal_code || 'Edificação'} · ${p.estimated_height_m || 6}m (${p.typology || 'residencial'})`, { sticky: true });
                                },
                            }).addTo(map);

                            const legend = L.control({ position: 'bottomleft' });
                            legend.onAdd = () => {
                                const div = L.DomUtil.create('div');
                                div.style.cssText = 'background:rgba(15,23,42,0.88);color:#f8fafc;padding:6px 9px;border-radius:6px;font-size:11px;line-height:1.45;border:1px solid rgba(148,163,184,0.35);';
                                div.innerHTML = '<div><span style=&quot;color:#f59e0b;&quot;>■</span> Quadras / Terrenos</div><div><span style=&quot;color:#ec4899;&quot;>■</span> Lotes Cadastrados</div><div><span style=&quot;color:#38bdf8;&quot;>■</span> Edificações Existentes</div>';
                                return div;
                            };
                            legend.addTo(map);

                            let fetchTimer = null;
                            function loadNeighbors() {
                                if (map.getZoom() < 12) {
                                    buildingsLayer.clearLayers();
                                    return;
                                }
                                const b = map.getBounds();
                                const c = map.getCenter();
                                let west = b.getWest();
                                let south = b.getSouth();
                                let east = b.getEast();
                                let north = b.getNorth();
                                if (!Number.isFinite(west) || Math.abs(east - west) < 0.001 || Math.abs(north - south) < 0.001) {
                                    west = c.lng - 0.006;
                                    east = c.lng + 0.006;
                                    south = c.lat - 0.006;
                                    north = c.lat + 0.006;
                                }
                                const bbox = [west, south, east, north].map(n => n.toFixed(6)).join(',');
                                fetch(`/api/iptu/buildings/geojson?bbox=${bbox}&include_lots=1`, {
                                    headers: { Accept: 'application/json' },
                                    credentials: 'same-origin',
                                })
                                    .then(r => r.ok ? r.json() : null)
                                    .then(fc => {
                                        if (fc && fc.features) {
                                            buildingsLayer.clearLayers();
                                            buildingsLayer.addData(fc);
                                        }
                                    })
                                    .catch(() => {});
                            }

                            map.on('moveend zoomend', () => {
                                clearTimeout(fetchTimer);
                                fetchTimer = setTimeout(loadNeighbors, 200);
                            });
                            setTimeout(loadNeighbors, 450);
                            setTimeout(loadNeighbors, 1000);
                        }
                    }
                }
                if (++attempts > 60) clearInterval(interval);
            }, 150);
        }
    }"></div>
</div>
