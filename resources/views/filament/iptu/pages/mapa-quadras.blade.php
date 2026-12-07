<x-filament-panels::page>
    @vite('resources/js/maps/iptu-blocks-map.js')

    @php
        $stats = $this->stats;
        $center = $this->mapCenter;
    @endphp

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="text-xs text-gray-500 dark:text-gray-400">Quadras Registradas</div>
            <div class="text-xl font-bold text-gray-900 dark:text-white">{{ number_format($stats['total_blocks'], 0, ',', '.') }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="text-xs text-gray-500 dark:text-gray-400">Edificações Vinculadas</div>
            <div class="text-xl font-bold text-teal-600 dark:text-teal-400">{{ number_format($stats['total_buildings'], 0, ',', '.') }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="text-xs text-gray-500 dark:text-gray-400">Área Total das Quadras</div>
            <div class="text-xl font-bold text-gray-900 dark:text-white">{{ number_format($stats['total_area'] / 10000, 1, ',', '.') }} ha</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="text-xs text-gray-500 dark:text-gray-400">Área Construída</div>
            <div class="text-xl font-bold text-gray-900 dark:text-white">{{ number_format($stats['total_built_area'], 0, ',', '.') }} m²</div>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
        <select id="quadras-base-layer" class="rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            <option value="osm">Mapa Base (OSM)</option>
            <option value="satellite">Satélite (Esri)</option>
        </select>

        <select id="quadras-filter-distrito" class="rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            <option value="">Todos os Distritos / Bairros</option>
            @foreach ($this->distritos as $id => $nome)
                <option value="{{ $id }}">{{ $nome }}</option>
            @endforeach
        </select>

        <input
            id="quadras-search-code"
            type="text"
            placeholder="Filtrar código (ex: QDR-0001)"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-white"
        />

        <label class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 dark:text-gray-300">
            <input type="checkbox" id="quadras-toggle-distritos" checked class="rounded border-gray-300 text-teal-600">
            Limites de Distritos
        </label>

        <label class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 dark:text-gray-300">
            <input type="checkbox" id="quadras-toggle-buildings" class="rounded border-gray-300 text-teal-600">
            Edificações
        </label>

        <div class="ml-auto flex flex-wrap items-center gap-3 text-xs text-gray-600 dark:text-gray-300">
            <span class="inline-flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-slate-400"></span> 0 edif.</span>
            <span class="inline-flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-teal-500"></span> 1–9</span>
            <span class="inline-flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-amber-500"></span> 10–24</span>
            <span class="inline-flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-red-500"></span> 25+</span>
        </div>
    </div>

    <div class="relative overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800">
        <div
            wire:ignore
            id="iptu-blocks-map"
            data-quadras-map="true"
            data-hud-id="quadras-map-hud"
            data-show-buildings="false"
            class="h-[640px] w-full"
            data-center-lng="{{ $center['lng'] }}"
            data-center-lat="{{ $center['lat'] }}"
            data-zoom="{{ $center['zoom'] }}"
            data-martin-url="{{ config('maps.martin.tilejson_base_url', '/tiles') }}"
            data-raster-tile-url="{{ config('maps.raster_tile_url') }}"
            data-raster-dark-tile-url="{{ config('maps.raster_dark_tile_url') }}"
            data-raster-attribution="{{ config('maps.raster_attribution') }}"
            data-districts='@json($this->districtCoords)'
        ></div>

        <div
            id="quadras-map-hud"
            class="pointer-events-none absolute bottom-3 left-3 rounded-lg bg-slate-900/80 px-3 py-1.5 text-xs text-white backdrop-blur"
        >
            Carregando mapa de quadras...
        </div>

        <div
            id="quadras-selected-details"
            class="hidden absolute top-3 left-3 w-72 rounded-xl border border-gray-200 bg-white/95 p-3 shadow-lg backdrop-blur dark:border-gray-700 dark:bg-gray-900/95"
        >
            <div class="mb-2 flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wide text-teal-600 dark:text-teal-400">Quadra Selecionada</span>
                <span id="quadra-detail-code" class="text-sm font-bold text-gray-900 dark:text-white">—</span>
            </div>
            <dl class="space-y-1 text-xs">
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">Bairro/Distrito</dt>
                    <dd id="quadra-detail-neighborhood" class="font-medium text-gray-900 dark:text-white">—</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">Edificações</dt>
                    <dd id="quadra-detail-buildings" class="font-medium text-gray-900 dark:text-white">0</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">Área da Quadra</dt>
                    <dd id="quadra-detail-area" class="font-medium text-gray-900 dark:text-white">0 m²</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">Área Construída</dt>
                    <dd id="quadra-detail-built" class="font-medium text-gray-900 dark:text-white">0 m²</dd>
                </div>
            </dl>
        </div>
    </div>
</x-filament-panels::page>
