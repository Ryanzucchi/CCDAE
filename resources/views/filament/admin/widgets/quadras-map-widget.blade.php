<x-filament-widgets::widget>
    @vite('resources/js/maps/iptu-blocks-map.js')

    @php
        $summary = $this->getSummary();
    @endphp

    <x-filament::section>
        <x-tech-debug-badge :items="[
            ['engine' => 'js', 'label' => 'Mapa: MapLibre GL'],
            ['engine' => 'rust', 'label' => 'Tiles MVT: Martin (Rust)'],
            ['engine' => 'db', 'label' => 'Dados: PostgreSQL/PostGIS'],
        ]" />

        <div style="margin-bottom: 12px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px;">
            <div>
                <h2 style="font-size: 16px; font-weight: 700; margin: 0;">Mapa de Quadras Urbanas (IPTU)</h2>
                <p style="font-size: 12px; color: #64748b; margin: 2px 0 0;">
                    {{ number_format($summary['total_blocks'], 0, ',', '.') }} quadras mapeadas ·
                    {{ number_format($summary['total_buildings'], 0, ',', '.') }} edificações vinculadas
                </p>
            </div>
            <x-filament::button tag="a" href="/iptu/mapa-quadras" size="sm" color="primary">
                Abrir Mapa Completo
            </x-filament::button>
        </div>

        <div
            wire:ignore
            id="admin-quadras-widget-map"
            data-quadras-map="true"
            data-show-buildings="false"
            class="ccdae-map-surface"
            style="width: 100%; height: 420px; border-radius: 10px; overflow: hidden; border: 1px solid rgba(148, 163, 184, 0.35);"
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
