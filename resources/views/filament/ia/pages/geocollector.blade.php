<x-filament-panels::page>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <style>
        :root {
            --ia-bg: #09090b;
            --ia-surface: #18181b;
            --ia-surface-2: #27272a;
            --ia-border: rgba(255, 255, 255, 0.08);
            --ia-border-strong: rgba(255, 255, 255, 0.14);
            --ia-text: #f4f4f5;
            --ia-muted: #a1a1aa;
            --ia-accent: #8b5cf6;
            --ia-accent-hover: #7c3aed;
        }
        .ia-wrap { display: flex; flex-direction: column; gap: 20px; color: var(--ia-text); font-family: inherit; }
        .ia-header-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; background: var(--ia-surface); border: 1px solid var(--ia-border); border-radius: 14px; }
        .ia-pills { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .ia-pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; letter-spacing: 0.01em; }
        .ia-dot { width: 7px; height: 7px; border-radius: 999px; display: inline-block; }
        .ia-pill-ok { background: rgba(16, 185, 129, 0.12); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.25); }
        .ia-pill-ok .ia-dot { background: #10b981; }
        .ia-pill-warn { background: rgba(245, 158, 11, 0.12); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.25); }
        .ia-pill-warn .ia-dot { background: #f59e0b; }
        .ia-pill-err { background: rgba(244, 63, 94, 0.12); color: #fb7185; border: 1px solid rgba(244, 63, 94, 0.25); }
        .ia-pill-err .ia-dot { background: #f43f5e; }

        .ia-nav { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; background: var(--ia-surface); border: 1px solid var(--ia-border); border-radius: 12px; align-self: flex-start; }
        .ia-nav-btn { padding: 8px 16px; border-radius: 9px; font-size: 13px; font-weight: 600; border: none; background: transparent; color: var(--ia-muted); cursor: pointer; transition: all .15s ease; }
        .ia-nav-btn:hover { color: var(--ia-text); background: rgba(255, 255, 255, 0.04); }
        .ia-nav-btn-active { background: var(--ia-accent) !important; color: #fff !important; box-shadow: 0 2px 10px rgba(139, 92, 246, 0.35); }

        .ia-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
        .ia-kpi { background: var(--ia-surface); border: 1px solid var(--ia-border); border-radius: 14px; padding: 16px 18px; }
        .ia-kpi-label { font-size: 12px; color: var(--ia-muted); font-weight: 500; }
        .ia-kpi-val { font-size: 26px; font-weight: 700; color: var(--ia-text); margin-top: 6px; letter-spacing: -0.02em; }

        .ia-card { background: var(--ia-surface); border: 1px solid var(--ia-border); border-radius: 14px; padding: 18px; }
        .ia-card-title { font-size: 14px; font-weight: 600; color: var(--ia-text); margin: 0 0 12px 0; display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .ia-card-sub { font-size: 12px; color: var(--ia-muted); font-weight: 400; }

        .ia-hero-2col { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 16px; }
        .ia-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        @media (max-width: 1024px) { .ia-hero-2col, .ia-grid-2 { grid-template-columns: 1fr; } }

        .ia-gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; margin-top: 16px; }
        .ia-photo-card { background: var(--ia-bg); border: 1px solid var(--ia-border); border-radius: 12px; overflow: hidden; transition: border-color .15s; }
        .ia-photo-card:hover { border-color: var(--ia-border-strong); }
        .ia-photo-card img { width: 100%; height: 155px; object-fit: cover; display: block; background: #000; }
        .ia-photo-body { padding: 10px 12px; font-size: 12px; }

        .ia-input { width: 100%; padding: 9px 12px; border-radius: 9px; border: 1px solid var(--ia-border-strong); background: var(--ia-bg); color: var(--ia-text); font-size: 13px; box-sizing: border-box; outline: none; }
        .ia-input:focus { border-color: var(--ia-accent); box-shadow: 0 0 0 2px rgba(139, 92, 246, 0.2); }
        .ia-label { display: block; font-size: 12px; color: var(--ia-muted); margin-bottom: 5px; font-weight: 500; }

        .ia-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 14px; border-radius: 9px; border: 1px solid transparent; font-size: 12px; font-weight: 600; cursor: pointer; text-decoration: none; transition: all .15s; }
        .ia-btn-sm { padding: 5px 10px; font-size: 11px; border-radius: 7px; }
        .ia-btn-primary { background: var(--ia-accent); color: #fff; }
        .ia-btn-primary:hover { background: var(--ia-accent-hover); }
        .ia-btn-green { background: #10b981; color: #052e16; }
        .ia-btn-amber { background: #f59e0b; color: #451a03; }
        .ia-btn-sky { background: #0ea5e9; color: #082f49; }
        .ia-btn-red { background: rgba(244, 63, 94, 0.15); color: #fda4af; border-color: rgba(244, 63, 94, 0.35); }
        .ia-btn-ghost { background: var(--ia-surface-2); color: var(--ia-text); border-color: var(--ia-border-strong); }
        .ia-btn-ghost:hover { background: #3f3f46; }

        .ia-exec-row { padding: 12px 14px; border-radius: 10px; background: var(--ia-bg); border: 1px solid var(--ia-border); transition: border-color .15s; }
        .ia-exec-row-active { border-color: var(--ia-accent); }
        .ia-bar { height: 6px; border-radius: 999px; background: var(--ia-surface-2); overflow: hidden; margin-top: 8px; }
        .ia-bar-fill { height: 100%; background: linear-gradient(90deg, #8b5cf6, #38bdf8); transition: width .35s ease; }

        .ia-scroll { max-height: 280px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; }
        .ia-log-item { padding: 8px 10px; border-radius: 8px; background: var(--ia-bg); border: 1px solid var(--ia-border); font-size: 12px; display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .ia-legend { display: flex; flex-wrap: wrap; gap: 12px; font-size: 11px; color: var(--ia-muted); margin-top: 8px; }
        .ia-toast { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; border-radius: 10px; background: rgba(139, 92, 246, 0.14); border: 1px solid rgba(139, 92, 246, 0.35); color: #ddd6fe; font-size: 13px; }
        @keyframes iaPulse { 0% { transform: scale(0.9); opacity: 1; } 70% { transform: scale(2.2); opacity: 0; } 100% { transform: scale(2.2); opacity: 0; } }
        .ia-bot-pulse { width: 16px; height: 16px; border-radius: 999px; background: #f59e0b; border: 2px solid #fff; position: relative; box-shadow: 0 0 12px #f59e0b; }
        .ia-bot-pulse::after { content: ''; position: absolute; inset: -4px; border-radius: 999px; border: 2px solid #fbbf24; animation: iaPulse 1.6s infinite; }
        #geocollector-live-map .leaflet-tile-pane { z-index: 200 !important; }
        #geocollector-live-map .leaflet-overlay-pane { z-index: 520 !important; }
        #geocollector-live-map .leaflet-route-pane { z-index: 560 !important; pointer-events: none; }
        #geocollector-live-map .leaflet-marker-pane { z-index: 650 !important; }
    </style>

    <div x-data="geoCollectorApp()" x-init="init()" class="ia-wrap">
        <!-- Top Status Bar -->
        <div class="ia-header-bar">
            <div class="ia-pills">
                <template x-for="[svc, st] in Object.entries(health)" :key="svc">
                    <span class="ia-pill" :class="st === 'ok' ? 'ia-pill-ok' : 'ia-pill-err'">
                        <span class="ia-dot"></span>
                        <span x-text="svc.toUpperCase()"></span>
                    </span>
                </template>
                <span class="ia-pill" :class="providers.google_street_view === 'ok' ? 'ia-pill-ok' : 'ia-pill-warn'">
                    <span class="ia-dot"></span>
                    <span x-text="providers.google_street_view === 'ok' ? 'Google Street View: Ativo' : 'Street View: definir GOOGLE_MAPS_API_KEY'"></span>
                </span>
                <span class="ia-pill ia-pill-ok" x-show="quota">
                    <span class="ia-dot"></span>
                    <span x-text="quota ? ('Cota Grátis (' + quota.year_month + '): ' + quota.used_requests + ' / ' + quota.limit_requests + ' • TRAVADA R$ 0') : ''"></span>
                </span>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a href="/ia/anotacao-areas" class="ia-btn ia-btn-primary">Anotação de Áreas & Alturas</a>
                <a href="http://localhost:8300/api/v1/docs" target="_blank" class="ia-btn ia-btn-ghost">API OpenAPI</a>
            </div>
        </div>

        <!-- Compact KPI Strip -->
        <div class="ia-kpis">
            <div class="ia-kpi"><div class="ia-kpi-label">Rotas Cadastradas</div><div class="ia-kpi-val" x-text="routes.length"></div></div>
            <div class="ia-kpi"><div class="ia-kpi-label">Coleções</div><div class="ia-kpi-val" x-text="collections.length"></div></div>
            <div class="ia-kpi"><div class="ia-kpi-label">Fotos Capturadas</div><div class="ia-kpi-val" x-text="collections.reduce((a, b) => a + b.completed_captures, 0)"></div></div>
            <div class="ia-kpi"><div class="ia-kpi-label">Workers Online</div><div class="ia-kpi-val" x-text="workers.length"></div></div>
        </div>

        <!-- Feedback Toast -->
        <template x-if="feedback">
            <div class="ia-toast">
                <span x-text="feedback"></span>
                <button @click="feedback = ''" style="background:none;border:none;color:#ddd6fe;cursor:pointer;">✕</button>
            </div>
        </template>

        <!-- Segmented Tab Navigation -->
        <div class="ia-nav">
            <template x-for="t in [
                { id: 'monitoring', label: 'Monitoramento & Rota ao Vivo' },
                { id: 'gallery', label: 'Galeria (8 Perspectivas)' },
                { id: 'routes', label: 'Rotas & Mapa (Cáceres)' },
                { id: 'collections', label: 'Nova Coleção' }
            ]" :key="t.id">
                <button @click="switchTab(t.id)" class="ia-nav-btn" :class="tab === t.id ? 'ia-nav-btn-active' : ''" x-text="t.label"></button>
            </template>
        </div>

        <!-- TAB: MONITORING & LIVE ROUTE -->
        <div x-show="tab === 'monitoring'" class="ia-wrap">
            <!-- Live Progress Counter Banner (Persisted across PC reboots) -->
            <template x-if="activeCollectionObj()">
                <div class="ia-card" style="border-color:rgba(139,92,246,0.45);padding:14px 18px;">
                    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;">
                        <div>
                            <div style="font-size:11px;color:var(--ia-muted);text-transform:uppercase;letter-spacing:0.05em;">Contador de Progresso (Salvo no PostGIS — Retoma após reiniciar o PC)</div>
                            <div style="font-size:16px;font-weight:700;margin-top:2px;">
                                <span x-text="activeCollectionObj().name"></span>
                                <span style="margin-left:8px;color:#38bdf8;" x-text="activeCollectionObj().progress_pct + '%'"></span>
                            </div>
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:16px;font-size:13px;">
                            <div>
                                <span style="color:var(--ia-muted);">Pontos: </span>
                                <strong x-text="completedPointsCount + ' / ' + activeCollectionObj().total_points"></strong>
                            </div>
                            <div>
                                <span style="color:var(--ia-muted);">Fotos: </span>
                                <strong x-text="activeCollectionObj().completed_captures + ' / ' + activeCollectionObj().total_expected_captures"></strong>
                            </div>
                            <div x-show="quota">
                                <span style="color:var(--ia-muted);">Cota Grátis Restante: </span>
                                <strong style="color:#34d399;" x-text="quota ? (quota.remaining_requests + ' / ' + quota.limit_requests) : ''"></strong>
                            </div>
                        </div>
                    </div>
                    <div class="ia-bar" style="height:10px;margin-top:10px;">
                        <div class="ia-bar-fill" :style="'width:' + activeCollectionObj().progress_pct + '%'"></div>
                    </div>
                </div>
            </template>

            <!-- Hero: Live Route Map + Live Bot Camera -->
            <div class="ia-hero-2col">
                <div class="ia-card">
                    <div class="ia-card-title">
                        <span>Demarcação da Rota ao Vivo — Cidade Inteira (Espaçamento Fixo 35m)</span>
                        <div style="display:flex;gap:6px;align-items:center;">
                            <span class="ia-card-sub" x-text="routeMapTotal ? (routeMapTotal + ' pontos traçados') : 'Carregando rota...'"></span>
                            <button @click="focusOnBot()" class="ia-btn ia-btn-ghost ia-btn-sm">Focar no Bot</button>
                            <button @click="fitFullRoute()" class="ia-btn ia-btn-ghost ia-btn-sm">Ver Cidade Inteira</button>
                        </div>
                    </div>
                    <div id="geocollector-live-map" style="height: 410px; width: 100%; border-radius: 10px; z-index: 1; background: #09090b;"></div>
                    <div class="ia-legend">
                        <span><span class="ia-dot" style="background:#a78bfa;margin-right:4px;"></span>Rota Fixa (35m)</span>
                        <span><span class="ia-dot" style="background:#10b981;margin-right:4px;"></span>Já Percorrido</span>
                        <span><span class="ia-dot" style="background:#f59e0b;margin-right:4px;"></span>Posição Atual do Bot</span>
                        <span><span class="ia-dot" style="background:#38bdf8;margin-right:4px;"></span>Câmera (Heading)</span>
                        <span x-show="activeBotPoint" style="color:#f4f4f5;font-weight:600;" x-text="activeBotPoint ? ('Rua atual: ' + (activeBotPoint.via_nome || 'Via') + ' • Ponto #' + activeBotPoint.order) : ''"></span>
                    </div>
                </div>

                <div class="ia-card">
                    <div class="ia-card-title">
                        <span>Câmera ao Vivo do Bot (Última Foto)</span>
                        <span class="ia-card-sub" x-show="latestCapture" x-text="latestCapture ? (latestCapture.angle_name + ' • ' + latestCapture.heading + '°') : ''"></span>
                    </div>
                    <template x-if="latestCapture">
                        <div>
                            <img :src="'/ia/geocollector-api/captures/' + latestCapture.id + '/image'" :alt="latestCapture.angle_name" style="width:100%;height:260px;object-fit:cover;border-radius:10px;border:1px solid var(--ia-border-strong);" />
                            <div style="margin-top:10px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-size:12px;">
                                <div>
                                    <div><strong x-text="latestCapture.angle_name.toUpperCase()"></strong> • Heading <span x-text="latestCapture.heading + '°'"></span> • Pitch <span x-text="latestCapture.pitch + '°'"></span> • FOV <span x-text="(latestCapture.fov || 90) + '°'"></span></div>
                                    <div style="color:var(--ia-muted);margin-top:2px;" x-text="'Lat: ' + latestCapture.latitude.toFixed(6) + ' | Lon: ' + latestCapture.longitude.toFixed(6)"></div>
                                    <div style="color:#34d399;margin-top:2px;" x-show="latestCapture.image_date" x-text="'Data original da imagem: ' + latestCapture.image_date"></div>
                                </div>
                                <a :href="'/ia/anotacao-areas?capture=' + latestCapture.id" class="ia-btn ia-btn-primary ia-btn-sm">Marcar Áreas</a>
                            </div>
                        </div>
                    </template>
                    <template x-if="!latestCapture">
                        <div style="height:260px;display:grid;place-items:center;border-radius:10px;background:var(--ia-bg);border:1px dashed var(--ia-border-strong);color:var(--ia-muted);font-size:13px;">
                            Aguardando a primeira foto desta coleção...
                        </div>
                    </template>
                </div>
            </div>

            <!-- Executions List -->
            <div class="ia-card">
                <div class="ia-card-title">
                    <span>Coleções & Controles de Execução</span>
                    <span class="ia-card-sub">Clique em uma coleção para acompanhar no mapa e câmera acima</span>
                </div>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <template x-for="c in collections" :key="c.id">
                        <div class="ia-exec-row" :class="selectedCollection === c.id ? 'ia-exec-row-active' : ''">
                            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;">
                                <div @click="selectCollection(c.id)" style="cursor:pointer;font-size:13px;">
                                    <strong x-text="c.name"></strong>
                                    <span style="margin-left:8px;padding:2px 8px;border-radius:999px;font-size:11px;background:var(--ia-surface-2);color:#38bdf8;" x-text="c.status"></span>
                                    <span style="margin-left:8px;color:var(--ia-muted);" x-text="c.completed_captures + '/' + c.total_expected_captures + ' fotos (' + c.progress_pct + '%)'"></span>
                                    <span style="margin-left:8px;font-size:11px;color:#71717a;" x-text="c.provider"></span>
                                </div>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <button @click="actionCollection(c.id, 'start')" class="ia-btn ia-btn-sm ia-btn-green">Iniciar</button>
                                    <button @click="actionCollection(c.id, 'pause')" class="ia-btn ia-btn-sm ia-btn-amber">Pausar</button>
                                    <button @click="actionCollection(c.id, 'resume')" class="ia-btn ia-btn-sm ia-btn-sky">Retomar</button>
                                    <button @click="actionCollection(c.id, 'cancel')" class="ia-btn ia-btn-sm ia-btn-red">Cancelar</button>
                                </div>
                            </div>
                            <div class="ia-bar"><div class="ia-bar-fill" :style="'width:' + c.progress_pct + '%'"></div></div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Points & Logs -->
            <div class="ia-grid-2">
                <div class="ia-card">
                    <div class="ia-card-title"><span>Pontos da Rota</span><span class="ia-card-sub" x-text="progressPoints.length + ' pontos'"></span></div>
                    <div class="ia-scroll">
                        <template x-for="pt in progressPoints" :key="pt.id">
                            <div class="ia-log-item">
                                <div>
                                    <strong>#<span x-text="pt.order"></span></strong>
                                    <span style="color:var(--ia-muted);margin-left:6px;font-family:monospace;" x-text="pt.latitude.toFixed(5) + ', ' + pt.longitude.toFixed(5)"></span>
                                    <div style="color:#fb7185;font-size:11px;margin-top:2px;" x-show="pt.last_error" x-text="pt.last_error"></div>
                                </div>
                                <span class="ia-pill" :class="pt.status === 'completed' ? 'ia-pill-ok' : (pt.status === 'failed' ? 'ia-pill-err' : 'ia-pill-warn')" x-text="pt.status"></span>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="ia-card">
                    <div class="ia-card-title"><span>Eventos & Logs em Tempo Real</span></div>
                    <div class="ia-scroll">
                        <template x-for="ev in progressEvents" :key="ev.id">
                            <div class="ia-log-item" style="justify-content:flex-start;">
                                <span style="color:#a78bfa;font-weight:600;white-space:nowrap;" x-text="ev.event_type"></span>
                                <span style="color:var(--ia-muted);" x-text="ev.message"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB: GALLERY -->
        <div x-show="tab === 'gallery'" class="ia-card">
            <div class="ia-card-title">
                <span x-text="'Galeria de Perspectivas (' + captures.length + ' fotos)'"></span>
                <select x-model="selectedCollection" @change="fetchDetails()" class="ia-input" style="max-width:340px;">
                    <template x-for="c in collections" :key="c.id">
                        <option :value="c.id" x-text="c.name + ' (' + c.completed_captures + ')'"></option>
                    </template>
                </select>
            </div>

            <template x-if="compareIds.length >= 2">
                <div style="margin-bottom:16px;padding:14px;border-radius:12px;background:var(--ia-bg);border:1px solid var(--ia-accent);">
                    <div style="font-size:12px;font-weight:600;color:#c4b5fd;margin-bottom:10px;">Comparação lado a lado</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">
                        <template x-for="cap in captures.filter(x => compareIds.includes(x.id))" :key="'cmp-' + cap.id">
                            <div>
                                <img :src="'/ia/geocollector-api/captures/' + cap.id + '/image'" :alt="cap.angle_name" style="width:100%;border-radius:8px;" />
                                <div style="font-size:12px;margin-top:4px;"><strong x-text="cap.angle_name"></strong> (<span x-text="cap.heading + '°'"></span>)</div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <div class="ia-gallery">
                <template x-for="cap in captures" :key="cap.id">
                    <div class="ia-photo-card">
                        <img :src="'/ia/geocollector-api/captures/' + cap.id + '/image'" :alt="cap.angle_name" />
                        <div class="ia-photo-body">
                            <div style="display:flex;justify-content:space-between;align-items:center;">
                                <strong x-text="cap.angle_name.toUpperCase()"></strong>
                                <span style="color:var(--ia-muted);font-size:11px;" x-text="cap.heading + '° / ' + cap.pitch + '°'"></span>
                            </div>
                            <div style="color:var(--ia-muted);font-family:monospace;font-size:11px;margin-top:3px;" x-text="cap.latitude.toFixed(6) + ', ' + cap.longitude.toFixed(6)"></div>
                            <div style="color:#34d399;font-size:11px;margin-top:2px;" x-show="cap.image_date" x-text="'Data: ' + cap.image_date"></div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;">
                                <a :href="'/ia/anotacao-areas?capture=' + cap.id" class="ia-btn ia-btn-sm ia-btn-primary">Marcar Áreas</a>
                                <a :href="'/ia/geocollector-api/captures/' + cap.id + '/image'" target="_blank" class="ia-btn ia-btn-sm ia-btn-ghost">JPEG</a>
                                <button @click="toggleCompare(cap.id)" class="ia-btn ia-btn-sm ia-btn-ghost" x-text="compareIds.includes(cap.id) ? 'Remover' : 'Comparar'"></button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- TAB: ROUTES -->
        <div x-show="tab === 'routes'" class="ia-hero-2col">
            <div class="ia-card">
                <div class="ia-card-title">
                    <span>Mapa Interativo — Cáceres (MT)</span>
                    <span class="ia-card-sub">Clique no mapa para marcar a sequência da rota</span>
                </div>
                <div id="geocollector-leaflet-map" style="height: 500px; width: 100%; border-radius: 10px; z-index: 1;"></div>
            </div>

            <div style="display:flex;flex-direction:column;gap:14px;">
                <div class="ia-card" style="border-color:rgba(139,92,246,0.4);">
                    <div class="ia-card-title"><span>Gerar Rota de Ruas por Distrito (47 Distritos + Azimute)</span></div>
                    <p style="font-size:12px;color:var(--ia-muted);margin:0 0 10px 0;">Gera pontos somente sobre as ruas reais (<code>mobility.via_transitos</code>) com ângulo exato para o modo <strong>2 Fachadas</strong> (4× mais economia na cota grátis).</p>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <select x-model="selectedDistrictId" class="ia-input">
                            <template x-for="d in districts" :key="d.id">
                                <option :value="d.id" x-text="d.nome + ' (' + d.vias_count + ' vias • ' + d.km_vias + ' km)'"></option>
                            </template>
                        </select>
                        <div style="display:flex;gap:8px;align-items:center;">
                            <select x-model.number="districtStepMeters" class="ia-input" style="max-width:170px;">
                                <option :value="50">A cada 50m (rápido)</option>
                                <option :value="35">A cada 35m (recomendado)</option>
                                <option :value="20">A cada 20m (lote a lote)</option>
                            </select>
                            <button @click="generateDistrictRoute()" class="ia-btn ia-btn-primary">Gerar Rota do Distrito</button>
                        </div>
                    </div>
                </div>

                <div class="ia-card">
                    <div class="ia-card-title"><span>Pré-varredura Grátis (/metadata) & Deduplicação</span></div>
                    <p style="font-size:12px;color:var(--ia-muted);margin:0 0 10px 0;">Remove pontos sem Street View e panoramas duplicados sem gastar nada da cota de 9.800/mês.</p>
                    <div style="display:flex;gap:8px;">
                        <select x-model="prescanRouteId" class="ia-input">
                            <template x-for="r in routes" :key="'ps-' + r.id">
                                <option :value="r.id" x-text="r.name + ' (' + r.points_count + ' pts)'"></option>
                            </template>
                        </select>
                        <button @click="prescanRoute()" class="ia-btn ia-btn-ghost" style="white-space:nowrap;">Varrer Grátis</button>
                    </div>
                </div>

                <div class="ia-card">
                    <div class="ia-card-title"><span>Explorar Cáceres (MT) — Grade Automática</span></div>
                    <p style="font-size:12px;color:var(--ia-muted);margin:0 0 12px 0;">Gera uma malha cobrindo toda a área urbana de Cáceres (-16.095, -57.705 até -16.045, -57.650).</p>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <button @click="createCaceresGridRoute(1000)" class="ia-btn ia-btn-primary">Grade 1km (~36 pts)</button>
                        <button @click="createCaceresGridRoute(500)" class="ia-btn ia-btn-ghost">Grade 500m (~132 pts)</button>
                    </div>
                </div>

                <div class="ia-card">
                    <div class="ia-card-title"><span>Cadastro Manual / Pontos Marcados</span></div>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <input type="text" x-model="routeName" placeholder="Nome da rota" class="ia-input" />
                        <textarea rows="4" x-model="coordsText" @input="renderDrawMapPoints()" class="ia-input" style="font-family:monospace;"></textarea>
                        <div style="display:flex;gap:8px;">
                            <button @click="createManualRoute()" class="ia-btn ia-btn-primary">Salvar Rota</button>
                            <button @click="coordsText = ''; renderDrawMapPoints()" class="ia-btn ia-btn-ghost">Limpar</button>
                        </div>
                    </div>
                </div>

                <div class="ia-card">
                    <div class="ia-card-title"><span>Importar GeoJSON / KML / KMZ / CSV</span></div>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <input type="text" x-model="importName" placeholder="Nome da rota importada" class="ia-input" />
                        <input type="file" @change="importFile = $event.target.files[0]" accept=".geojson,.json,.kml,.kmz,.csv" style="font-size:12px;color:var(--ia-muted);" />
                        <button @click="uploadRouteFile()" class="ia-btn ia-btn-ghost" style="align-self:flex-start;">Importar Arquivo</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB: COLLECTIONS -->
        <div x-show="tab === 'collections'" class="ia-card">
            <div class="ia-card-title"><span>Configurar Nova Coleção</span></div>
            <div class="ia-grid-2">
                <div style="display:flex;flex-direction:column;gap:12px;">
                    <div>
                        <label class="ia-label">Nome da Coleção</label>
                        <input type="text" x-model="colName" placeholder="Ex: Cáceres Ruas Centro 360" class="ia-input" />
                    </div>
                    <div>
                        <label class="ia-label">Rota Base</label>
                        <select x-model="colRouteId" class="ia-input">
                            <template x-for="r in routes" :key="r.id">
                                <option :value="r.id" x-text="r.name + ' (' + r.points_count + ' pts)'"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="ia-label">Provedor de Captura</label>
                        <select x-model="colProvider" class="ia-input">
                            <option value="google_street_view">Google Street View (Nível de Rua + Data da Foto)</option>
                            <option value="google_3d_tiles">Google Photorealistic 3D Tiles (Chave Google)</option>
                            <option value="cesium_osm">CesiumJS + Esri World Imagery (Satélite Aberto)</option>
                        </select>
                    </div>
                    <div>
                        <label class="ia-label">Modo de Câmera</label>
                        <select x-model="colMode" class="ia-input">
                            <option value="street_facades">2 Fachadas (Esq. + Dir. da Rua — 4× economia na cota grátis)</option>
                            <option value="fixed">Fixed Position (8 perspectivas por ponto)</option>
                            <option value="orbit">Orbit (ao redor do imóvel)</option>
                        </select>
                    </div>
                </div>

                <div style="display:flex;flex-direction:column;gap:12px;">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div><label class="ia-label">Altitude (m)</label><input type="number" x-model.number="altitude" class="ia-input" /></div>
                        <div><label class="ia-label">Distância Orbit (m)</label><input type="number" x-model.number="distance" class="ia-input" /></div>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div><label class="ia-label">Largura (px)</label><input type="number" x-model.number="width" class="ia-input" /></div>
                        <div><label class="ia-label">Altura (px)</label><input type="number" x-model.number="height" class="ia-input" /></div>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
                        <div><label class="ia-label">Pitch (°)</label><input type="number" x-model.number="pitch" class="ia-input" /></div>
                        <div><label class="ia-label">Roll (°)</label><input type="number" x-model.number="roll" class="ia-input" /></div>
                        <div><label class="ia-label">FOV (°)</label><input type="number" x-model.number="fov" class="ia-input" /></div>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
                        <div><label class="ia-label">Timeout (ms)</label><input type="number" x-model.number="loadTimeoutMs" class="ia-input" /></div>
                        <div><label class="ia-label">Estabiliz. (ms)</label><input type="number" x-model.number="stabilizeMs" class="ia-input" /></div>
                        <div><label class="ia-label">Tentativas</label><input type="number" x-model.number="maxRetries" class="ia-input" /></div>
                    </div>
                    <div style="padding:10px 12px;border-radius:9px;background:var(--ia-bg);border:1px solid var(--ia-border);font-size:12px;color:var(--ia-muted);">
                        Estimativa: <strong style="color:var(--ia-text);" x-text="estimatedImages() + ' imagens'"></strong> (~<span x-text="estimatedMb()"></span> MB no MinIO)
                    </div>
                </div>
            </div>
            <div style="margin-top:16px;">
                <button @click="createCollection()" class="ia-btn ia-btn-primary">Criar Coleção</button>
            </div>
        </div>
    </div>

    <script>
        function geoCollectorApp() {
            const API = '/ia/geocollector-api';
            const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            let drawMap = null;
            let drawLayer = null;
            let liveMap = null;
            let liveLayer = null;
            let liveCanvasRenderer = null;
            let fittedCollectionId = '';
            let routeMapPoints = [];
            let fullRouteBounds = null;

            function ensureLeaflet() {
                if (window.L) return Promise.resolve(window.L);
                return new Promise((resolve) => {
                    const existing = document.querySelector('script[data-leaflet-gc]');
                    if (existing) {
                        const wait = setInterval(() => { if (window.L) { clearInterval(wait); resolve(window.L); } }, 80);
                        return;
                    }
                    const s = document.createElement('script');
                    s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                    s.dataset.leafletGc = '1';
                    s.onload = () => resolve(window.L);
                    document.head.appendChild(s);
                });
            }

            return {
                tab: 'monitoring',
                health: {},
                providers: {},
                quota: null,
                districts: [],
                selectedDistrictId: '',
                districtStepMeters: 35,
                prescanRouteId: '',
                routes: [],
                collections: [],
                workers: [],
                selectedCollection: '',
                captures: [],
                compareIds: [],
                progressPoints: [],
                progressEvents: [],
                completedPointsCount: 0,
                routeMapTotal: 0,
                activeBotPoint: null,
                latestCapture: null,
                feedback: '',
                routeName: '',
                coordsText: '-16.0715,-57.6789\n-16.0735,-57.6810\n-16.0700,-57.6760',
                importName: '',
                importFile: null,
                colName: '',
                colRouteId: '',
                colProvider: 'google_street_view',
                colMode: 'street_facades',
                altitude: 250,
                distance: 80,
                width: 640,
                height: 640,
                pitch: 5,
                roll: 0,
                loadTimeoutMs: 20000,
                stabilizeMs: 1500,
                maxRetries: 3,
                fov: 90,

                async init() {
                    await ensureLeaflet();
                    this.initLiveMap();
                    this.loadDistricts();
                    await this.loadAll();
                    setInterval(() => this.loadAll(), 5000);
                    setInterval(() => { if (this.selectedCollection) this.fetchDetails(); }, 2500);
                    setInterval(() => {
                        const col = this.activeCollectionObj();
                        if (this.selectedCollection && col && (col.status === 'running' || col.status === 'queued')) {
                            this.fetchRouteMap();
                        }
                    }, 4000);
                },

                activeCollectionObj() {
                    return this.collections.find(c => c.id === this.selectedCollection) || null;
                },

                switchTab(id) {
                    this.tab = id;
                    if (id === 'routes') {
                        setTimeout(() => { this.initDrawMap(); drawMap?.invalidateSize(); }, 100);
                    }
                    if (id === 'monitoring') {
                        setTimeout(() => { this.initLiveMap(); liveMap?.invalidateSize(); this.renderLiveRoute(); }, 100);
                    }
                },

                initLiveMap() {
                    if (liveMap || !window.L || !document.getElementById('geocollector-live-map')) return;
                    liveMap = L.map('geocollector-live-map', { preferCanvas: true }).setView([-16.0715, -57.6789], 13);
                    const routePane = liveMap.createPane('routePane');
                    routePane.classList.add('leaflet-route-pane');
                    routePane.style.zIndex = '560';
                    routePane.style.pointerEvents = 'none';
                    liveCanvasRenderer = L.canvas({ pane: 'routePane', padding: 0.5 });
                    L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                        maxZoom: 17,
                        attribution: 'Esri World Imagery',
                    }).addTo(liveMap);
                    liveLayer = L.layerGroup().addTo(liveMap);
                    this.renderLiveRoute();
                },

                focusOnBot() {
                    if (!liveMap || !this.activeBotPoint) return;
                    liveMap.setView([this.activeBotPoint.latitude, this.activeBotPoint.longitude], 17, { animate: true });
                },

                fitFullRoute() {
                    if (!liveMap || !fullRouteBounds) return;
                    liveMap.fitBounds(fullRouteBounds.pad(0.08));
                },

                async fetchRouteMap() {
                    if (!this.selectedCollection) return;
                    try {
                        const data = await fetch(`${API}/collections/${this.selectedCollection}/route-map`).then(x => x.json());
                        routeMapPoints = data.points || [];
                        this.routeMapTotal = data.total_points || 0;
                        this.completedPointsCount = data.completed_points || 0;
                        this.activeBotPoint = data.active_point || null;
                        this.renderLiveRoute();
                    } catch (e) {}
                },

                renderLiveRoute() {
                    if (!liveLayer || !window.L) return;
                    liveLayer.clearLayers();
                    if (!routeMapPoints.length) return;

                    // Group compact points [lat, lon, statusCode, viaId, order] by street (viaId)
                    const byVia = new Map();
                    let minLat = 90, maxLat = -90, minLon = 180, maxLon = -180;

                    for (let i = 0; i < routeMapPoints.length; i++) {
                        const p = routeMapPoints[i];
                        const lat = p[0], lon = p[1], viaId = p[3];
                        if (lat < minLat) minLat = lat;
                        if (lat > maxLat) maxLat = lat;
                        if (lon < minLon) minLon = lon;
                        if (lon > maxLon) maxLon = lon;
                        const key = viaId != null ? String(viaId) : '__single__';
                        if (!byVia.has(key)) byVia.set(key, []);
                        byVia.get(key).push(p);
                    }

                    // Draw all street polylines on HTML5 Canvas above satellite tiles (routePane z-index 560)
                    byVia.forEach(pts => {
                        if (pts.length >= 2) {
                            L.polyline(pts.map(p => [p[0], p[1]]), {
                                pane: 'routePane',
                                renderer: liveCanvasRenderer,
                                color: '#c084fc',
                                weight: 3,
                                opacity: 0.92,
                            }).addTo(liveLayer);
                        }
                        const donePts = pts.filter(p => p[2] === 2);
                        if (donePts.length >= 2) {
                            L.polyline(donePts.map(p => [p[0], p[1]]), {
                                pane: 'routePane',
                                renderer: liveCanvasRenderer,
                                color: '#10b981',
                                weight: 4.5,
                                opacity: 0.98,
                            }).addTo(liveLayer);
                        }
                    });

                    // Draw equidistant capture dots on Canvas above satellite tiles
                    const stride = routeMapPoints.length > 12000 ? 2 : 1;
                    for (let i = 0; i < routeMapPoints.length; i += stride) {
                        const p = routeMapPoints[i];
                        const code = p[2];
                        const color = code === 2 ? '#10b981' : code === 1 ? '#f59e0b' : code === 3 ? '#f43f5e' : '#ffffff';
                        L.circleMarker([p[0], p[1]], {
                            pane: 'routePane',
                            renderer: liveCanvasRenderer,
                            radius: code === 1 ? 6 : 2.8,
                            color: '#18181b',
                            weight: 0.8,
                            fillColor: color,
                            fillOpacity: 0.95,
                        }).addTo(liveLayer);
                    }

                    // Animated pulsing Bot Marker at activeBotPoint
                    if (this.activeBotPoint) {
                        const botIcon = L.divIcon({
                            className: '',
                            html: '<div class="ia-bot-pulse"></div>',
                            iconSize: [16, 16],
                            iconAnchor: [8, 8],
                        });
                        L.marker([this.activeBotPoint.latitude, this.activeBotPoint.longitude], { icon: botIcon })
                            .bindTooltip(`BOT • Ponto #${this.activeBotPoint.order} • ${this.activeBotPoint.via_nome || 'Via'}`)
                            .addTo(liveLayer);

                        const az = this.latestCapture ? this.latestCapture.heading : ((this.activeBotPoint.azimuth || 0) + 90);
                        const rad = (az * Math.PI) / 180;
                        L.polyline([
                            [this.activeBotPoint.latitude, this.activeBotPoint.longitude],
                            [this.activeBotPoint.latitude + Math.cos(rad) * 0.001, this.activeBotPoint.longitude + Math.sin(rad) * 0.001],
                        ], { renderer: liveCanvasRenderer, color: '#38bdf8', weight: 4 }).addTo(liveLayer);
                    }

                    fullRouteBounds = L.latLngBounds([[minLat, minLon], [maxLat, maxLon]]);
                    if (fittedCollectionId !== this.selectedCollection) {
                        fittedCollectionId = this.selectedCollection;
                        liveMap.fitBounds(fullRouteBounds.pad(0.08));
                    }
                },

                initDrawMap() {
                    if (drawMap || !window.L || !document.getElementById('geocollector-leaflet-map')) return;
                    drawMap = L.map('geocollector-leaflet-map').setView([-16.0715, -57.6789], 14);
                    L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                        maxZoom: 17,
                        attribution: 'Esri World Imagery',
                    }).addTo(drawMap);
                    drawLayer = L.layerGroup().addTo(drawMap);
                    this.renderDrawMapPoints();

                    drawMap.on('click', (e) => {
                        const lat = e.latlng.lat.toFixed(6);
                        const lng = e.latlng.lng.toFixed(6);
                        this.coordsText = this.coordsText.trim() ? `${this.coordsText.trim()}\n${lat},${lng}` : `${lat},${lng}`;
                        this.renderDrawMapPoints();
                    });
                },

                renderDrawMapPoints() {
                    if (!drawLayer || !window.L) return;
                    drawLayer.clearLayers();
                    const pts = this.coordsText.split('\n').map(l => l.trim().split(',').map(Number)).filter(p => p.length === 2 && !isNaN(p[0]) && !isNaN(p[1]));
                    pts.forEach(([lat, lon], idx) => {
                        L.circleMarker([lat, lon], { radius: 6, color: '#fff', weight: 1.5, fillColor: '#8b5cf6', fillOpacity: 0.95 }).bindTooltip(`#${idx + 1}`).addTo(drawLayer);
                    });
                    if (pts.length >= 2) {
                        L.polyline(pts, { color: '#8b5cf6', weight: 3 }).addTo(drawLayer);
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
                        this.providers = h.providers || {};
                        this.quota = h.quota || null;
                        this.routes = r.items || [];
                        this.collections = c.items || [];
                        this.workers = w.items || [];
                        if (!this.colRouteId && this.routes[0]) this.colRouteId = this.routes[0].id;
                        if (!this.prescanRouteId && this.routes[0]) this.prescanRouteId = this.routes[0].id;
                        if (!this.selectedCollection && this.collections.length) {
                            const master = this.collections.find(x => x.name.includes('Rota Fixa Oficial'));
                            const withCaps = this.collections.find(x => x.completed_captures > 0);
                            this.selectedCollection = (master || withCaps || this.collections[0]).id;
                            this.fetchDetails();
                            this.fetchRouteMap();
                        }
                    } catch (e) {}
                },

                selectCollection(id) {
                    this.selectedCollection = id;
                    fittedCollectionId = '';
                    this.fetchDetails();
                    this.fetchRouteMap();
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
                        this.completedPointsCount = p.completed_points || 0;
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
                        camera_config: { altitude: this.altitude, distance: this.distance, width: this.width, height: this.height, pitch: this.pitch, roll: this.roll, fov: this.fov, load_timeout_ms: this.loadTimeoutMs, stabilize_ms: this.stabilizeMs, max_retries: this.maxRetries },
                    });
                    this.feedback = d.id ? `Coleção criada: ${d.name}` : `Erro: ${d.detail || 'falha'}`;
                    if (d.id) { this.selectedCollection = d.id; fittedCollectionId = ''; this.tab = 'monitoring'; }
                    this.colName = '';
                    this.loadAll();
                },

                async actionCollection(id, action) {
                    await this.apiPost(`/collections/${id}/${action}`);
                    this.feedback = `Ação '${action}' enviada!`;
                    this.loadAll();
                    this.fetchDetails();
                },

                toggleCompare(id) {
                    this.compareIds = this.compareIds.includes(id)
                        ? this.compareIds.filter(x => x !== id)
                        : [...this.compareIds.slice(-3), id];
                },

                async loadDistricts() {
                    try {
                        const d = await fetch('/ia/geocollector-districts').then(x => x.json());
                        this.districts = d.items || [];
                        if (!this.selectedDistrictId && this.districts[0]) this.selectedDistrictId = this.districts[0].id;
                    } catch (e) {}
                },

                async generateAndTraceDistrictOnLiveMap() {
                    if (!this.selectedDistrictId) return;
                    const res = await fetch(`/ia/geocollector-districts/${this.selectedDistrictId}/generate-route`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify({ step_meters: this.districtStepMeters }),
                    });
                    const routeData = await res.json();
                    if (!res.ok || !routeData.id) {
                        this.feedback = `Erro: ${routeData.detail || 'falha ao gerar rota'}`;
                        return;
                    }
                    const colData = await this.apiPost('/collections', {
                        name: `Street View • ${routeData.name}`,
                        route_id: routeData.id,
                        provider: 'google_street_view',
                        camera_mode: 'street_facades',
                        camera_config: { altitude: 2.5, distance: 0, width: 640, height: 640, pitch: 5, roll: 0, fov: 90, load_timeout_ms: 20000, stabilize_ms: 1000, max_retries: 3 },
                    });
                    if (colData.id) {
                        this.selectedCollection = colData.id;
                        fittedCollectionId = '';
                        this.feedback = `Rota traçada no mapa: ${routeData.name} (${routeData.points_count} pontos equidistantes de ${this.districtStepMeters}m • ${routeData.points_count * 2} fotos 2 fachadas).`;
                        await this.loadAll();
                        await this.fetchDetails();
                    }
                },

                async generateDistrictRoute() {
                    if (!this.selectedDistrictId) return;
                    const res = await fetch(`/ia/geocollector-districts/${this.selectedDistrictId}/generate-route`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify({ step_meters: this.districtStepMeters }),
                    });
                    const d = await res.json();
                    this.feedback = res.ok
                        ? `Rota gerada: ${d.name} (${d.points_count} pontos sobre ruas reais com azimute)!`
                        : `Erro: ${d.detail || 'falha ao gerar rota do distrito'}`;
                    if (d.id) { this.colRouteId = d.id; this.prescanRouteId = d.id; }
                    this.loadAll();
                },

                async prescanRoute() {
                    if (!this.prescanRouteId) return;
                    const d = await this.apiPost(`/routes/${this.prescanRouteId}/prescan-streetview`);
                    this.feedback = d.unique_panos !== undefined
                        ? `Pré-varredura grátis concluída: ${d.unique_panos} panoramas únicos (${d.estimated_photos_2_sides} fotos 2 lados ≈ ${d.estimated_free_months} mês grátis; ${d.removed_duplicates} duplicados e ${d.removed_uncovered} sem cobertura removidos).`
                        : `Aviso: ${d.detail || 'falha na pré-varredura'}`;
                    this.loadAll();
                },

                estimatedImages() {
                    const r = this.routes.find(x => x.id === this.colRouteId);
                    const angles = this.colMode === 'street_facades' ? 2 : 8;
                    return (r ? r.points_count : 0) * angles;
                },
                estimatedMb() {
                    return ((this.estimatedImages() * 280) / 1024).toFixed(2);
                },
            };
        }
    </script>
</x-filament-panels::page>
