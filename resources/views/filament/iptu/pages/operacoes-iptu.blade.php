<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Parâmetros Regionais</x-slot>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px;">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Bounding Box (minLng,minLat,maxLng,maxLat)</label>
                <x-filament::input.wrapper>
                    <x-filament::input type="text" wire:model="bbox" />
                </x-filament::input.wrapper>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Distrito</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model="distritoId">
                        <option value="">Todos / Sem vínculo</option>
                        @foreach ($this->distritos as $id => $nome)
                            <option value="{{ $id }}">{{ $nome }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Provedor de Imagens</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model="imageryProvider">
                        <option value="openaerialmap">OpenAerialMap</option>
                        <option value="cbers4a">INPE / CBERS-4</option>
                        <option value="sentinel2">Copernicus Sentinel-2</option>
                        <option value="municipal_ortho">Ortofotos Municipais / Estaduais</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500">Limite por Lote</label>
                <x-filament::input.wrapper>
                    <x-filament::input type="number" wire:model="batchLimit" min="1" max="100000" />
                </x-filament::input.wrapper>
            </div>
        </div>

        <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:16px;">
            <x-filament::button wire:click="importLocalOsm" icon="heroicon-o-arrow-down-tray" color="gray">
                Consolidar OSM Local
            </x-filament::button>
            <x-filament::button wire:click="syncOverture" icon="heroicon-o-globe-alt" color="primary">
                Sincronizar Overture Maps
            </x-filament::button>
            <x-filament::button wire:click="syncMicrosoft" icon="heroicon-o-building-office" color="info">
                Sincronizar Microsoft Footprints
            </x-filament::button>
            <x-filament::button wire:click="acquireImagery" icon="heroicon-o-photo" color="warning">
                Adquirir Imagens (Catálogo)
            </x-filament::button>
            <x-filament::button wire:click="reconstructBatch" icon="heroicon-o-cube" color="success">
                Reconstruir 3D em Lote (GLB)
            </x-filament::button>
            <x-filament::button wire:click="generateBlocks" icon="heroicon-o-squares-2x2" color="primary">
                Quadrizar Cidade (Gerar Quadras)
            </x-filament::button>
            <x-filament::button wire:click="mapLibrary3D" icon="heroicon-o-home-modern" color="info">
                Mapear Casas 3D (Biblioteca)
            </x-filament::button>
        </div>

        @php($native = $this->nativeEngines)
        <div style="display:flex; flex-wrap:wrap; gap:14px; margin-top:14px; padding-top:12px; border-top:1px solid rgba(148,163,184,0.25); font-size:12px;">
            <span>
                <strong>Laravel for Rust (Alta RAM / 3D GLB):</strong>
                {{ !empty($native['rust']['available']) ? ($native['rust']['name'] ?? 'laravel-rust').' v'.($native['rust']['version'] ?? '0.2.0') : 'Fallback PHP' }}
            </span>
            <span>
                <strong>Laravel for Go (Baixa RAM / Concorrência):</strong>
                {{ !empty($native['go']['available']) ? ($native['go']['name'] ?? 'laravel-go').' '.($native['go']['go_version'] ?? '').' · '.($native['go']['alloc_kb'] ?? 0).' KB RAM' : 'Fallback PHP' }}
            </span>
        </div>
    </x-filament::section>

    <x-filament::section style="margin-top: 16px;">
        <x-slot name="heading">Histórico e Progresso dos Jobs Assíncronos</x-slot>
        {{ $this->table }}
    </x-filament::section>
</x-filament-panels::page>
