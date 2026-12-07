<x-filament-panels::page>
    @vite('resources/js/maps/iptu-buildings-map.js')

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/controls/OrbitControls.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/loaders/GLTFLoader.js"></script>

    <style>
        .iptu-filters-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; }
        .iptu-workspace-grid { display: grid; grid-template-columns: 1fr; gap: 16px; margin-top: 16px; }
        @media (min-width: 1024px) {
            .iptu-workspace-grid { grid-template-columns: 2fr 1fr; }
        }
        .iptu-map-wrapper { position: relative; }
        .iptu-base-switch {
            position: absolute; top: 12px; left: 12px; z-index: 10;
            display: inline-flex; gap: 4px; padding: 4px; border-radius: 10px;
            background: rgba(255, 255, 255, 0.92); border: 1px solid rgba(148, 163, 184, 0.45);
            backdrop-filter: blur(8px); box-shadow: 0 8px 20px rgba(15, 23, 42, 0.14);
        }
        .dark .iptu-base-switch {
            background: rgba(15, 23, 42, 0.88); border-color: rgba(100, 116, 139, 0.45);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35);
        }
        .iptu-base-btn {
            padding: 6px 12px; border-radius: 7px; font-size: 12px; font-weight: 600;
            color: #334155; background: transparent; border: none; cursor: pointer; transition: all 0.15s;
        }
        .dark .iptu-base-btn { color: #cbd5e1; }
        .iptu-base-btn:hover { background: rgba(148, 163, 184, 0.18); }
        .iptu-base-btn.is-active { background: #10b981; color: #ffffff; }
        .iptu-map-hud {
            position: absolute; bottom: 12px; left: 12px; z-index: 10;
            padding: 5px 10px; border-radius: 8px; font-size: 12px; font-weight: 600;
            font-variant-numeric: tabular-nums;
            background: rgba(255, 255, 255, 0.92); color: #0f172a;
            border: 1px solid rgba(148, 163, 184, 0.45); backdrop-filter: blur(8px);
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
        }
        .dark .iptu-map-hud {
            background: rgba(15, 23, 42, 0.88); color: #e2e8f0; border-color: rgba(100, 116, 139, 0.45);
        }
        .iptu-calibrate-bar {
            display: none; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;
            margin-top: 14px; padding: 12px 16px; border-radius: 10px;
            background: #fffbeb; color: #78350f; font-size: 13px;
            border: 1px solid #fcd34d;
        }
        .dark .iptu-calibrate-bar {
            background: rgba(15, 23, 42, 0.92); color: #f8fafc; border-color: rgba(250, 204, 21, 0.5);
        }
        .iptu-calibrate-status { font-weight: 600; color: #b45309; }
        .dark .iptu-calibrate-status { color: #fde047; }
        .iptu-calibrate-bar.is-open { display: flex; }
        #iptu-buildings-map { height: 70vh; min-height: 540px; width: 100%; border-radius: 12px; overflow: hidden; border: 1px solid rgba(148, 163, 184, 0.35); }
        #iptu-three-viewer { height: 320px; width: 100%; border-radius: 10px; overflow: hidden; background: #f1f5f9; border: 1px solid rgba(148, 163, 184, 0.35); }
        .dark #iptu-three-viewer { background: #090f1d; }
    </style>

    <x-tech-debug-badge :items="[
        ['engine' => 'js', 'label' => 'Mapa: MapLibre GL + Three.js'],
        ['engine' => 'rust', 'label' => 'Tiles MVT: Martin (Rust)'],
        ['engine' => 'rust', 'label' => 'GLB 3D: Rust (ccdae-core)'],
        ['engine' => 'python', 'label' => 'COG Raster: TiTiler (Python)'],
        ['engine' => 'php', 'label' => 'Backend: PHP '.PHP_VERSION.' / Laravel '.app()->version()],
    ]" />

    <x-filament::section>
        <div class="iptu-filters-grid">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Distrito</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="iptu-filter-distrito">
                        <option value="">Todos os distritos</option>
                        @foreach ($this->distritos as $id => $nome)
                            <option value="{{ $id }}">{{ $nome }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Tipologia</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="iptu-filter-typology">
                        <option value="">Todas</option>
                        <option value="residencial">Residencial</option>
                        <option value="comercial">Comercial</option>
                        <option value="hotelaria">Hotelaria</option>
                        <option value="institucional">Institucional</option>
                        <option value="industrial">Industrial</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Origem dos Dados</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="iptu-filter-origin">
                        <option value="">Todas</option>
                        <option value="osm">OSM</option>
                        <option value="overture">Overture Maps</option>
                        <option value="microsoft">Microsoft ML</option>
                        <option value="imagery">Imagem Aérea/Satélite</option>
                        <option value="manual">Manual</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Visão Base (Superzoom)</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="iptu-base-layer">
                        <option value="osm">Mapa Base (OSM)</option>
                        <option value="satellite" selected>Satélite Alta Resolução</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Camada de Imagem (TiTiler)</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="iptu-imagery-layer">
                        <option value="">Somente Mapa Base</option>
                        @foreach ($this->acquisitions as $acq)
                            <option
                                value="{{ $acq['titiler_url'] }}"
                                data-acq-id="{{ $acq['id'] }}"
                                data-bbox='@json($acq['bbox'])'
                                data-meta="{{ $acq['meta'] ?? $acq['label'] }}"
                                @selected((string) request('imagery_id') === (string) $acq['id'])
                            >{{ $acq['label'] }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div style="display:flex; gap:14px; align-items:center; flex-wrap:wrap; padding-bottom: 4px;">
                <label style="display:flex; align-items:center; gap:6px; font-size:13px; font-weight:500;">
                    <input type="checkbox" id="iptu-toggle-3d" checked>
                    <span>Extrusão 3D</span>
                </label>
                <label style="display:flex; align-items:center; gap:6px; font-size:13px; font-weight:500;">
                    <input type="checkbox" id="iptu-toggle-properties" checked>
                    <span>Lotes</span>
                </label>
                <label style="display:flex; align-items:center; gap:6px; font-size:13px; font-weight:500;">
                    <input type="checkbox" id="iptu-toggle-blocks" checked>
                    <span>Quadras</span>
                </label>
                <x-filament::button type="button" id="iptu-open-calibrate" color="warning" size="sm" icon="heroicon-o-adjustments-horizontal">
                    Calibrar Offset
                </x-filament::button>
            </div>
        </div>
        <div id="iptu-calibrate-bar" class="iptu-calibrate-bar">
            <span id="iptu-calibrate-status" class="iptu-calibrate-status">
                Passo 1: Clique no canto de um polígono desenhado.
            </span>
            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:8px;">
                <x-filament::input.wrapper>
                    <x-filament::input.select id="iptu-calibrate-provider">
                        <option value="all">Todas as fontes automáticas</option>
                        <option value="overture">Somente Overture</option>
                        <option value="osm">Somente OSM</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::button type="button" id="iptu-calibrate-apply-bbox" color="info" size="sm" style="opacity:0.5;">
                    Aplicar na Área Visível
                </x-filament::button>
                <x-filament::button type="button" id="iptu-calibrate-apply-all" color="success" size="sm" style="opacity:0.5;">
                    Aplicar em Toda a Cidade
                </x-filament::button>
                <x-filament::button type="button" id="iptu-calibrate-cancel" color="gray" size="sm">
                    Cancelar
                </x-filament::button>
            </div>
        </div>
    </x-filament::section>

    <div class="iptu-workspace-grid">
        <div class="iptu-map-wrapper">
            <div class="iptu-base-switch" role="group" aria-label="Alternar visão do mapa">
                <button type="button" class="iptu-base-btn" data-base-mode="osm">Mapa Normal</button>
                <button type="button" class="iptu-base-btn is-active" data-base-mode="satellite">Satélite (Superzoom)</button>
                <span style="width:1px; background:rgba(148,163,184,0.35); margin:2px 4px;"></span>
                <button type="button" class="iptu-base-btn" data-pitch-mode="0">2D Topo</button>
                <button type="button" class="iptu-base-btn is-active" data-pitch-mode="45">3D Inclinado</button>
            </div>
            <div id="iptu-map-hud" class="iptu-map-hud">Zoom: 13.0x · Inclinação: 45°</div>
            <div
                id="iptu-buildings-map"
                data-center-lat="{{ $this->mapCenter['lat'] }}"
                data-center-lng="{{ $this->mapCenter['lng'] }}"
                data-zoom="13"
                data-districts='@json($this->districtCoordinates)'
                data-raster-tile-url="{{ config('maps.raster_tile_url') }}"
                data-raster-dark-tile-url="{{ config('maps.raster_dark_tile_url') }}"
                data-raster-attribution="{{ config('maps.raster_attribution') }}"
                data-martin-url="{{ config('maps.martin.tilejson_base_url', '/tiles') }}"
                data-terrain-enabled="{{ config('maps.terrain.enabled') ? 'true' : 'false' }}"
                data-terrain-tile-url="{{ config('maps.terrain.terrarium_tile_url') }}"
                data-terrain-exaggeration="{{ config('maps.terrain.exaggeration', 1.35) }}"
            ></div>
        </div>

        <x-filament::section>
            <x-slot name="heading">Inspeção Individual & Modelo 3D</x-slot>
            <div style="margin-bottom:10px;">
                <label class="mb-1 block text-xs font-medium text-gray-500">Biblioteca 3D (Presets & Componentes GLB)</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="iptu-library-preset-select">
                        <option value="">Selecionar preset/peça da Biblioteca 3D...</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div id="iptu-building-detail" style="font-size:13px; color:#6b7280; margin-bottom:12px;">
                Clique em uma edificação no mapa para visualizar atributos, proveniência e modelo GLB.
            </div>
            <div id="iptu-three-viewer"></div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
