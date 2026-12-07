<x-filament-widgets::widget>
    @vite('resources/js/maps/iptu-blocks-map.js')

    @php
        $summary = $this->getSummary();
    @endphp

    <x-filament::section>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-gray-900 dark:text-white">Mapa de Quadras Urbanas (IPTU)</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    {{ number_format($summary['total_blocks'], 0, ',', '.') }} quadras mapeadas ·
                    {{ number_format($summary['total_buildings'], 0, ',', '.') }} edificações vinculadas
                </p>
            </div>
            <a
                href="/iptu/mapa-quadras"
                class="inline-flex items-center gap-1.5 rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-500"
            >
                Abrir Mapa Completo
            </a>
        </div>

        <div
            wire:ignore
            id="admin-quadras-widget-map"
            data-quadras-map="true"
            data-show-buildings="false"
            class="ccdae-map-surface w-full rounded-lg border border-gray-200 dark:border-gray-800"
            style="width: 100%; height: 420px;"
            data-center-lng="{{ config('maps.center.longitude', -57.6789) }}"
            data-center-lat="{{ config('maps.center.latitude', -16.0714) }}"
            data-zoom="13.2"
            data-martin-url="{{ config('maps.martin.tilejson_base_url', '/tiles') }}"
            data-raster-tile-url="{{ config('maps.raster_tile_url') }}"
            data-raster-dark-tile-url="{{ config('maps.raster_dark_tile_url') }}"
            data-raster-attribution="{{ config('maps.raster_attribution') }}"
        ></div>
    </x-filament::section>
</x-filament-widgets::widget>
