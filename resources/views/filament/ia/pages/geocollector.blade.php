<x-filament-panels::page>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <div
        x-data="geoCollectorApp()"
        x-init="init()"
        class="space-y-6"
    >
        <!-- Header & Health Badges -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap gap-2">
                <template x-for="[svc, st] in Object.entries(health)" :key="svc">
                    <span
                        class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold"
                        :class="st === 'ok' ? 'bg-emerald-500/15 text-emerald-400 ring-1 ring-emerald-500/30' : 'bg-rose-500/15 text-rose-400 ring-1 ring-rose-500/30'"
                        x-text="svc + ': ' + st"
                    ></span>
                </template>
            </div>
            <div class="flex gap-2">
                <a href="/ia/geocollector-api/docs" target="_blank" class="rounded-lg border border-gray-700 px-3 py-1.5 text-xs font-medium text-gray-300 hover:bg-gray-800">
                    OpenAPI Docs
                </a>
            </div>
        </div>

        <!-- Feedback Banner -->
        <template x-if="feedback">
            <div class="flex items-center justify-between rounded-lg border border-sky-500/30 bg-sky-500/10 px-4 py-2.5 text-sm text-sky-200">
                <span x-text="feedback"></span>
                <button @click="feedback = ''" class="text-sky-300 hover:text-white">✕</button>
            </div>
        </template>

        <!-- Navigation Tabs -->
        <div class="flex flex-wrap gap-2 border-b border-gray-800 pb-3">
            <template x-for="t in [
                { id: 'dashboard', label: 'Dashboard' },
                { id: 'routes', label: 'Rotas & Mapa (Cáceres)' },
                { id: 'collections', label: 'Coleções' },
                { id: 'monitoring', label: 'Monitoramento ao Vivo' },
                { id: 'gallery', label: 'Galeria (8 Perspectivas)' }
            ]" :key="t.id">
                <button
                    @click="switchTab(t.id)"
                    class="rounded-lg px-4 py-2 text-sm font-semibold transition"
                    :class="tab === t.id ? 'bg-violet-600 text-white' : 'bg-gray-800/80 text-gray-300 hover:bg-gray-700'"
                    x-text="t.label"
                ></button>
            </template>
        </div>

        <!-- TAB: DASHBOARD -->
        <div x-show="tab === 'dashboard'" class="space-y-4">
            <div class="grid grid-cols-2 gap-4 md:grid-cols-5">
                <x-filament::section><div class="text-xs text-gray-400">Rotas</div><div class="mt-1 text-2xl font-bold" x-text="routes.length"></div></x-filament::section>
                <x-filament::section><div class="text-xs text-gray-400">Coleções</div><div class="mt-1 text-2xl font-bold" x-text="collections.length"></div></x-filament::section>
                <x-filament::section><div class="text-xs text-gray-400">Capturas</div><div class="mt-1 text-2xl font-bold" x-text="collections.reduce((a, b) => a + b.completed_captures, 0)"></div></x-filament::section>
                <x-filament::section><div class="text-xs text-gray-400">Falhas</div><div class="mt-1 text-2xl font-bold" x-text="collections.reduce((a, b) => a + b.failed_captures, 0)"></div></x-filament::section>
                <x-filament::section><div class="text-xs text-gray-400">Workers Ativos</div><div class="mt-1 text-2xl font-bold" x-text="workers.length"></div></x-filament::section>
            </div>
            <x-filament::section heading="Workers Registrados">
                <template x-if="workers.length === 0">
                    <p class="text-sm text-gray-400">Nenhum worker registrado ainda.</p>
                </template>
                <div class="divide-y divide-gray-800">
                    <template x-for="w in workers" :key="w.id">
                        <div class="py-2 text-sm">
                            <strong x-text="w.hostname"></strong> • fila: <span x-text="w.queue"></span> • status: <span class="text-emerald-400" x-text="w.status"></span>
                        </div>
                    </template>
                </div>
            </x-filament::section>
        </div>

        <!-- TAB: ROUTES -->
        <div x-show="tab === 'routes'" class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <div class="lg:col-span-7">
                <x-filament::section heading="Mapa Satélite Interativo — Cáceres (clique para marcar coordenadas)">
                    <div id="geocollector-leaflet-map" style="height: 460px; width: 100%; border-radius: 0.5rem; z-index: 1;"></div>
                </x-filament::section>
            </div>
            <div class="space-y-4 lg:col-span-5">
                <x-filament::section heading="Explorar Cáceres (MT) — Grade Automática">
                    <p class="mb-3 text-xs text-gray-400">Gera malha cobrindo toda a área urbana de Cáceres (-16.095, -57.705 até -16.045, -57.650).</p>
                    <div class="flex gap-2">
                        <button @click="createCaceresGridRoute(1000)" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500">Grade 1km (~36 pts)</button>
                        <button @click="createCaceresGridRoute(500)" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-semibold text-white hover:bg-violet-500">Grade 500m (~132 pts)</button>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Cadastro Manual / Pontos Marcados">
                    <input type="text" x-model="routeName" placeholder="Nome da rota" class="mb-2 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" />
                    <textarea rows="4" x-model="coordsText" class="mb-2 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 font-mono text-xs text-white"></textarea>
                    <div class="flex gap-2">
                        <button @click="createManualRoute()" class="rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-500">Salvar Rota</button>
                        <button @click="coordsText = ''" class="rounded-lg border border-gray-700 px-3 py-2 text-xs text-gray-300">Limpar Pontos</button>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Importar GeoJSON / KML / KMZ / CSV">
                    <input type="text" x-model="importName" placeholder="Nome da rota importada" class="mb-2 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" />
                    <input type="file" @change="importFile = $event.target.files[0]" accept=".geojson,.json,.kml,.kmz,.csv" class="mb-2 block w-full text-xs text-gray-300" />
                    <button @click="uploadRouteFile()" class="rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-500">Importar Arquivo</button>
                </x-filament::section>
            </div>
        </div>

        <!-- TAB: COLLECTIONS -->
        <div x-show="tab === 'collections'">
            <x-filament::section heading="Criar Coleção de Capturas">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs text-gray-400">Nome da Coleção</label>
                            <input type="text" x-model="colName" placeholder="Ex: Cáceres Centro 360" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" />
                        </div>
                        <div>
                            <label class="block text-xs text-gray-400">Rota</label>
                            <select x-model="colRouteId" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white">
                                <template x-for="r in routes" :key="r.id">
                                    <option :value="r.id" x-text="r.name + ' (' + r.points_count + ' pts)'"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-400">Provedor 3D / Satélite</label>
                            <select x-model="colProvider" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white">
                                <option value="cesium_osm">CesiumJS + Esri World Imagery (Satélite Autorizado)</option>
                                <option value="google_3d_tiles">Google Photorealistic 3D Tiles (Opcional / Chave)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-400">Modo de Câmera</label>
                            <select x-model="colMode" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white">
                                <option value="fixed">Fixed Position (8 perspectivas)</option>
                                <option value="orbit">Orbit (ao redor do alvo)</option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <div class="grid grid-cols-2 gap-2">
                            <div><label class="block text-xs text-gray-400">Altitude (m)</label><input type="number" x-model.number="altitude" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" /></div>
                            <div><label class="block text-xs text-gray-400">Distância Orbit (m)</label><input type="number" x-model.number="distance" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" /></div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div><label class="block text-xs text-gray-400">Largura (px)</label><input type="number" x-model.number="width" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" /></div>
                            <div><label class="block text-xs text-gray-400">Altura (px)</label><input type="number" x-model.number="height" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" /></div>
                        </div>
                        <div><label class="block text-xs text-gray-400">Estabilização (ms)</label><input type="number" x-model.number="stabilizeMs" class="mt-1 w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-white" /></div>
                        <div class="rounded-lg bg-gray-900 p-3 text-xs text-gray-300">
                            Estimativa: <strong x-text="estimatedImages() + ' imagens'"></strong> (~<span x-text="estimatedMb()"></span> MB)
                        </div>
                    </div>
                </div>
                <button @click="createCollection()" class="mt-4 rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-500">Criar Coleção</button>
            </x-filament::section>
        </div>

        <!-- TAB: MONITORING -->
        <div x-show="tab === 'monitoring'" class="space-y-4">
            <x-filament::section heading="Execuções (atualização ao vivo)">
                <div class="divide-y divide-gray-800">
                    <template x-for="c in collections" :key="c.id">
                        <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                            <div @click="selectCollection(c.id)" class="cursor-pointer text-sm">
                                <strong x-text="c.name" :class="selectedCollection === c.id ? 'text-violet-400' : ''"></strong>
                                — <span class="text-sky-400" x-text="c.status"></span>
                                (<span x-text="c.completed_captures + '/' + c.total_expected_captures"></span> • <span x-text="c.progress_pct + '%'"></span>)
                            </div>
                            <div class="flex gap-2">
                                <button @click="actionCollection(c.id, 'start')" class="rounded bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white">Iniciar</button>
                                <button @click="actionCollection(c.id, 'pause')" class="rounded bg-amber-600 px-2.5 py-1 text-xs font-semibold text-white">Pausar</button>
                                <button @click="actionCollection(c.id, 'resume')" class="rounded bg-sky-600 px-2.5 py-1 text-xs font-semibold text-white">Retomar</button>
                                <button @click="actionCollection(c.id, 'cancel')" class="rounded bg-rose-600 px-2.5 py-1 text-xs font-semibold text-white">Cancelar</button>
                            </div>
                        </div>
                    </template>
                </div>
            </x-filament::section>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <x-filament::section heading="Visão ao Vivo do Bot (Última Foto)">
                    <template x-if="latestCapture">
                        <div>
                            <img :src="'/ia/geocollector-api/captures/' + latestCapture.id + '/image'" :alt="latestCapture.angle_name" class="w-full rounded-lg border border-sky-500/40" />
                            <div class="mt-2 text-xs">
                                <strong x-text="latestCapture.angle_name"></strong> (<span x-text="latestCapture.heading + '° / ' + latestCapture.pitch + '°'"></span>)
                                <div class="text-gray-400" x-text="'Coord: ' + latestCapture.latitude.toFixed(6) + ', ' + latestCapture.longitude.toFixed(6)"></div>
                            </div>
                        </div>
                    </template>
                    <template x-if="!latestCapture">
                        <p class="text-xs text-gray-400">Aguardando a primeira foto ser capturada...</p>
                    </template>
                </x-filament::section>

                <x-filament::section heading="Pontos da Coleção">
                    <div class="max-h-80 overflow-y-auto divide-y divide-gray-800 text-xs">
                        <template x-for="pt in progressPoints" :key="pt.id">
                            <div class="py-1.5">
                                #<span x-text="pt.order"></span> (<span x-text="pt.latitude.toFixed(5) + ', ' + pt.longitude.toFixed(5)"></span>) — <strong x-text="pt.status"></strong>
                            </div>
                        </template>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Logs de Execução">
                    <div class="max-h-80 overflow-y-auto divide-y divide-gray-800 text-xs">
                        <template x-for="ev in progressEvents" :key="ev.id">
                            <div class="py-1.5">
                                <span class="text-sky-400" x-text="'[' + ev.event_type + ']'"></span> <span x-text="ev.message"></span>
                            </div>
                        </template>
                    </div>
                </x-filament::section>
            </div>
        </div>

        <!-- TAB: GALLERY -->
        <div x-show="tab === 'gallery'" class="space-y-4">
            <x-filament::section>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-base font-semibold" x-text="'Galeria de Perspectivas (' + captures.length + ' imagens)'"></h3>
                    <select x-model="selectedCollection" @change="fetchDetails()" class="rounded-lg border border-gray-700 bg-gray-900 px-3 py-1.5 text-sm text-white">
                        <template x-for="c in collections" :key="c.id">
                            <option :value="c.id" x-text="c.name + ' (' + c.completed_captures + ')'"></option>
                        </template>
                    </select>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-4">
                    <template x-for="cap in captures" :key="cap.id">
                        <div class="rounded-lg border border-gray-800 bg-gray-900 p-2">
                            <img :src="'/ia/geocollector-api/captures/' + cap.id + '/image'" :alt="cap.angle_name" class="w-full rounded" />
                            <div class="mt-2 text-xs">
                                <strong x-text="cap.angle_name"></strong> (<span x-text="cap.heading + '° / ' + cap.pitch + '°'"></span>)
                                <div class="text-gray-400" x-text="cap.latitude.toFixed(5) + ', ' + cap.longitude.toFixed(5)"></div>
                                <div class="text-gray-500" x-text="(cap.size_bytes / 1024).toFixed(1) + ' KB'"></div>
                                <a :href="'/ia/geocollector-api/captures/' + cap.id + '/image'" target="_blank" class="mt-1 inline-block text-sky-400 hover:underline">Download JPEG</a>
                            </div>
                        </div>
                    </template>
                </div>
            </x-filament::section>
        </div>
    </div>

    <script>
        function geoCollectorApp() {
            const API = '/ia/geocollector-api';
            const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            let map = null;
            let markersLayer = null;

            return {
                tab: 'monitoring',
                health: {},
                routes: [],
                collections: [],
                workers: [],
                selectedCollection: '',
                captures: [],
                progressPoints: [],
                progressEvents: [],
                latestCapture: null,
                feedback: '',
                routeName: '',
                coordsText: '-16.0715,-57.6789\n-16.0735,-57.6810\n-16.0700,-57.6760',
                importName: '',
                importFile: null,
                colName: '',
                colRouteId: '',
                colProvider: 'cesium_osm',
                colMode: 'fixed',
                altitude: 250,
                distance: 80,
                width: 1280,
                height: 720,
                stabilizeMs: 1500,

                async init() {
                    await this.loadAll();
                    setInterval(() => this.loadAll(), 4000);
                    setInterval(() => { if (this.selectedCollection) this.fetchDetails(); }, 2000);
                },

                switchTab(id) {
                    this.tab = id;
                    if (id === 'routes') {
                        setTimeout(() => this.initMap(), 100);
                    }
                },

                initMap() {
                    if (map || !window.L) return;
                    map = L.map('geocollector-leaflet-map').setView([-16.0715, -57.6789], 14);
                    L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                        maxZoom: 19,
                        attribution: 'Esri World Imagery',
                    }).addTo(map);
                    markersLayer = L.layerGroup().addTo(map);
                    this.renderMapPoints();

                    map.on('click', (e) => {
                        const lat = e.latlng.lat.toFixed(6);
                        const lng = e.latlng.lng.toFixed(6);
                        this.coordsText = this.coordsText.trim() ? `${this.coordsText.trim()}\n${lat},${lng}` : `${lat},${lng}`;
                        this.renderMapPoints();
                    });
                },

                renderMapPoints() {
                    if (!markersLayer || !window.L) return;
                    markersLayer.clearLayers();
                    const pts = this.coordsText.split('\n').map(l => l.trim().split(',').map(Number)).filter(p => p.length === 2 && !isNaN(p[0]) && !isNaN(p[1]));
                    pts.forEach(([lat, lon], idx) => {
                        L.circleMarker([lat, lon], { radius: 6, color: '#38bdf8', fillOpacity: 0.9 }).bindTooltip(`#${idx + 1}`).addTo(markersLayer);
                    });
                    if (pts.length >= 2) {
                        L.polyline(pts, { color: '#38bdf8', weight: 2 }).addTo(markersLayer);
                    }
                },

                async loadAll() {
                    try {
                        const [h, r, c, w] = await Promise.all([
                            fetch(`${API}/health`).then(x => x.json()),
                            fetch(`${API}/routes`).then(x => x.json()),
                            fetch(`${API}/collections`).then(x => x.json()),
                            fetch(`${API}/workers`).then(x => x.json()),
                        ]);
                        this.health = h.services || {};
                        this.routes = r.items || [];
                        this.collections = c.items || [];
                        this.workers = w.items || [];
                        if (!this.colRouteId && this.routes[0]) this.colRouteId = this.routes[0].id;
                        if (!this.selectedCollection && this.collections.length) {
                            const withCaps = this.collections.find(x => x.completed_captures > 0);
                            this.selectedCollection = (withCaps || this.collections[0]).id;
                            this.fetchDetails();
                        }
                    } catch (e) {}
                },

                selectCollection(id) {
                    this.selectedCollection = id;
                    this.fetchDetails();
                },

                async fetchDetails() {
                    if (!this.selectedCollection) return;
                    try {
                        const [p, caps] = await Promise.all([
                            fetch(`${API}/collections/${this.selectedCollection}/progress`).then(x => x.json()),
                            fetch(`${API}/collections/${this.selectedCollection}/captures?per_page=100`).then(x => x.json()),
                        ]);
                        this.progressPoints = p.points || [];
                        this.progressEvents = p.events || [];
                        this.latestCapture = p.latest_capture || null;
                        this.captures = caps.items || [];
                    } catch (e) {}
                },

                async apiPost(path, body = null) {
                    const res = await fetch(`${API}${path}`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: body ? JSON.stringify(body) : null,
                    });
                    return res.json();
                },

                async createManualRoute() {
                    const points = this.coordsText.split('\n').map(l => l.trim()).filter(Boolean).map(l => {
                        const [lat, lon] = l.split(',').map(Number);
                        return { latitude: lat, longitude: lon };
                    });
                    const d = await this.apiPost('/routes', { name: this.routeName || 'Rota Cáceres', points });
                    this.feedback = `Rota salva: ${d.name} (${d.points_count} pontos)`;
                    this.routeName = '';
                    this.loadAll();
                },

                async createCaceresGridRoute(stepMeters) {
                    const r = await this.apiPost('/routes', { name: `Cáceres MT - Grade ${stepMeters}m`, points: [] });
                    const g = await this.apiPost(`/routes/${r.id}/generate-points`, {
                        mode: 'grid',
                        bbox: [-16.095, -57.705, -16.045, -57.650],
                        step_meters: stepMeters,
                    });
                    this.feedback = `Rota Cáceres criada com ${g.added_points} pontos!`;
                    this.loadAll();
                },

                async uploadRouteFile() {
                    if (!this.importFile) return;
                    const fd = new FormData();
                    fd.append('name', this.importName || this.importFile.name);
                    fd.append('file', this.importFile);
                    const res = await fetch(`${API}/routes/import`, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': CSRF },
                        body: fd,
                    });
                    const d = await res.json();
                    this.feedback = res.ok ? `Importado ${d.name}: ${d.points_count} pontos` : `Erro: ${d.detail}`;
                    this.loadAll();
                },

                async createCollection() {
                    if (!this.colRouteId) return;
                    const d = await this.apiPost('/collections', {
                        name: this.colName || 'Coleta Cáceres',
                        route_id: this.colRouteId,
                        provider: this.colProvider,
                        camera_mode: this.colMode,
                        camera_config: { altitude: this.altitude, distance: this.distance, width: this.width, height: this.height, load_timeout_ms: 20000, stabilize_ms: this.stabilizeMs, max_retries: 3 },
                    });
                    this.feedback = `Coleção criada: ${d.name}`;
                    if (d.id) { this.selectedCollection = d.id; this.tab = 'monitoring'; }
                    this.colName = '';
                    this.loadAll();
                },

                async actionCollection(id, action) {
                    await this.apiPost(`/collections/${id}/${action}`);
                    this.feedback = `Ação '${action}' enviada!`;
                    this.loadAll();
                    this.fetchDetails();
                },

                estimatedImages() {
                    const r = this.routes.find(x => x.id === this.colRouteId);
                    return (r ? r.points_count : 0) * 8;
                },
                estimatedMb() {
                    return ((this.estimatedImages() * 280) / 1024).toFixed(2);
                },
            };
        }
    </script>
</x-filament-panels::page>
