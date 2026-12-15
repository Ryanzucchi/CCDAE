<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <x-filament::section>
                <div class="text-sm text-gray-500">Status da Plataforma GeoCollector</div>
                <div class="mt-1 text-2xl font-bold {{ ($health['status'] ?? 'offline') === 'ok' ? 'text-emerald-600' : 'text-amber-600' }}">
                    {{ strtoupper($health['status'] ?? 'offline') }}
                </div>
            </x-filament::section>

            <x-filament::section>
                <div class="text-sm text-gray-500">Rotas Cadastradas</div>
                <div class="mt-1 text-2xl font-bold">{{ $routesCount }}</div>
            </x-filament::section>

            <x-filament::section>
                <div class="text-sm text-gray-500">Coleções</div>
                <div class="mt-1 text-2xl font-bold">{{ count($collections) }}</div>
            </x-filament::section>
        </div>

        <x-filament::section heading="Interface Independente GeoCollector (React + CesiumJS)">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    O GeoCollector roda de forma independente (PostGIS, MinIO, Redis, Celery, Playwright/CesiumJS).
                    Você pode abrir o console dedicado ou operar diretamente abaixo.
                </p>
                <div class="flex gap-2">
                    <x-filament::button tag="a" href="{{ $frontendUrl }}" target="_blank" icon="heroicon-o-arrow-top-right-on-square">
                        Abrir GeoCollector UI
                    </x-filament::button>
                    <x-filament::button tag="a" href="http://localhost:8300/api/v1/docs" target="_blank" color="gray" icon="heroicon-o-code-bracket">
                        OpenAPI Docs
                    </x-filament::button>
                </div>
            </div>

            @if(($health['status'] ?? 'offline') === 'ok')
                <div class="mt-4 overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700" style="margin-top: 16px;">
                    <iframe src="{{ $frontendUrl }}" style="width: 100%; height: 820px; border: 0; display: block;" title="GeoCollector"></iframe>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
