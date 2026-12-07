<x-filament-panels::page>
    @vite('resources/js/maps/iptu-blocks-map.js')

    @php
        $stats = $this->stats;
        $center = $this->mapCenter;
    @endphp

    <style>
        .quadras-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px;
        }
        .quadras-stat-card {
            padding: 14px 16px;
            border-radius: 12px;
            background: #ffffff;
            border: 1px solid rgba(148, 163, 184, 0.3);
        }
        .dark .quadras-stat-card {
            background: #18181b;
            border-color: rgba(63, 63, 70, 0.8);
        }
        .quadras-stat-label { font-size: 12px; color: #64748b; margin-bottom: 4px; }
        .dark .quadras-stat-label { color: #94a3b8; }
        .quadras-stat-value { font-size: 22px; font-weight: 700; color: #0f172a; font-variant-numeric: tabular-nums; }
        .dark .quadras-stat-value { color: #f8fafc; }
        .quadras-stat-value.is-teal { color: #0d9488; }
        .dark .quadras-stat-value.is-teal { color: #2dd4bf; }

        .quadras-filters-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .quadras-legend {
            margin-left: auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            font-size: 12px;
            color: #475569;
        }
        .dark .quadras-legend { color: #cbd5e1; }
        .quadras-legend-item { display: inline-flex; align-items: center; gap: 5px; }
        .quadras-legend-dot { width: 10px; height: 10px; border-radius: 2px; display: inline-block; }

        .quadras-map-wrapper { position: relative; margin-top: 12px; }
        #iptu-blocks-map {
            height: 70vh;
            min-height: 560px;
            width: 100%;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid rgba(148, 163, 184, 0.35);
        }
        .quadras-map-hud {
            position: absolute;
            bottom: 12px;
            left: 12px;
            z-index: 10;
            padding: 6px 10px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            background: rgba(15, 23, 42, 0.85);
            color: #f8fafc;
            backdrop-filter: blur(8px);
            pointer-events: none;
        }
        #quadras-selected-details {
            display: none;
            position: absolute;
            top: 12px;
            left: 12px;
            z-index: 10;
            width: 280px;
            padding: 12px 14px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.95);
            border: 1px solid rgba(148, 163, 184, 0.4);
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.16);
            backdrop-filter: blur(8px);
            font-size: 12px;
        }
        .dark #quadras-selected-details {
            background: rgba(15, 23, 42, 0.94);
            border-color: rgba(100, 116, 139, 0.45);
            color: #f8fafc;
        }
        .quadras-detail-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            padding-bottom: 6px;
            border-bottom: 1px solid rgba(148, 163, 184, 0.25);
        }
        .quadras-detail-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-top: 4px;
        }
    </style>

    <x-tech-debug-badge :items="[
        ['engine' => 'js', 'label' => 'Mapa: MapLibre GL'],
        ['engine' => 'rust', 'label' => 'Tiles MVT: Martin (Rust) · tiles.iptu_blocks'],
        ['engine' => 'db', 'label' => 'Geometria: PostGIS ST_Polygonize'],
        ['engine' => 'php', 'label' => 'Backend: PHP '.PHP_VERSION.' / Laravel '.app()->version()],
    ]" />

    <div class="quadras-stats-grid">
        <div class="quadras-stat-card">
            <div class="quadras-stat-label">Quadras Registradas</div>
            <div class="quadras-stat-value">{{ number_format($stats['total_blocks'], 0, ',', '.') }}</div>
        </div>
        <div class="quadras-stat-card">
            <div class="quadras-stat-label">Edificações Vinculadas</div>
            <div class="quadras-stat-value is-teal">{{ number_format($stats['total_buildings'], 0, ',', '.') }}</div>
        </div>
        <div class="quadras-stat-card">
            <div class="quadras-stat-label">Área Total das Quadras</div>
            <div class="quadras-stat-value">{{ number_format($stats['total_area'] / 10000, 1, ',', '.') }} ha</div>
        </div>
        <div class="quadras-stat-card">
            <div class="quadras-stat-label">Área Construída</div>
            <div class="quadras-stat-value">{{ number_format($stats['total_built_area'], 0, ',', '.') }} m²</div>
        </div>
    </div>

    <x-filament::section>
        <div class="quadras-filters-bar">
            <div style="min-width: 170px;">
                <x-filament::input.wrapper>
                    <x-filament::input.select id="quadras-base-layer">
                        <option value="osm">Mapa Base (OSM)</option>
                        <option value="satellite">Satélite (Esri)</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div style="min-width: 220px;">
                <x-filament::input.wrapper>
                    <x-filament::input.select id="quadras-filter-distrito">
                        <option value="">Todos os Distritos / Bairros</option>
                        @foreach ($this->distritos as $id => $nome)
                            <option value="{{ $id }}">{{ $nome }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div style="min-width: 210px;">
                <x-filament::input.wrapper>
                    <x-filament::input
                        id="quadras-search-code"
                        type="text"
                        placeholder="Filtrar código (ex: QDR-0001)"
                    />
                </x-filament::input.wrapper>
            </div>

            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer;">
                <input type="checkbox" id="quadras-toggle-distritos" checked>
                Limites de Distritos
            </label>

            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer;">
                <input type="checkbox" id="quadras-toggle-buildings">
                Edificações
            </label>

            <div class="quadras-legend">
                <span class="quadras-legend-item"><span class="quadras-legend-dot" style="background:#94a3b8;"></span> 0 edif.</span>
                <span class="quadras-legend-item"><span class="quadras-legend-dot" style="background:#14b8a6;"></span> 1–9</span>
                <span class="quadras-legend-item"><span class="quadras-legend-dot" style="background:#f59e0b;"></span> 10–24</span>
                <span class="quadras-legend-item"><span class="quadras-legend-dot" style="background:#ef4444;"></span> 25+</span>
            </div>
        </div>

        <div class="quadras-map-wrapper">
            <div
                wire:ignore
                id="iptu-blocks-map"
                data-quadras-map="true"
                data-hud-id="quadras-map-hud"
                data-show-buildings="false"
                class="ccdae-map-surface"
                data-center-lng="{{ $center['lng'] }}"
                data-center-lat="{{ $center['lat'] }}"
                data-zoom="{{ $center['zoom'] }}"
                data-martin-url="{{ config('maps.martin.tilejson_base_url', '/tiles') }}"
                data-raster-tile-url="{{ config('maps.raster_tile_url') }}"
                data-raster-dark-tile-url="{{ config('maps.raster_dark_tile_url') }}"
                data-raster-attribution="{{ config('maps.raster_attribution') }}"
                data-districts='@json($this->districtCoords)'
            ></div>

            <div id="quadras-map-hud" class="quadras-map-hud">
                Carregando mapa de quadras...
            </div>

            <div id="quadras-selected-details">
                <div class="quadras-detail-head">
                    <span style="font-weight: 700; color: #0d9488; text-transform: uppercase; font-size: 11px;">Quadra Selecionada</span>
                    <span id="quadra-detail-code" style="font-weight: 700; font-size: 13px;">—</span>
                </div>
                <div class="quadras-detail-row">
                    <span style="color: #64748b;">Bairro/Distrito</span>
                    <strong id="quadra-detail-neighborhood">—</strong>
                </div>
                <div class="quadras-detail-row">
                    <span style="color: #64748b;">Edificações</span>
                    <strong id="quadra-detail-buildings">0</strong>
                </div>
                <div class="quadras-detail-row">
                    <span style="color: #64748b;">Área da Quadra</span>
                    <strong id="quadra-detail-area">0 m²</strong>
                </div>
                <div class="quadras-detail-row">
                    <span style="color: #64748b;">Área Construída</span>
                    <strong id="quadra-detail-built">0 m²</strong>
                </div>
            </div>
        </div>
    </x-filament::section>
</x-filament-panels::page>
