<?php

namespace App\Filament\Iptu\Pages;

use App\Jobs\Iptu\AcquireImagery;
use App\Jobs\Iptu\GenerateEiiSatelliteBlockJob;
use App\Jobs\Iptu\ImportMicrosoftFootprints;
use App\Jobs\Iptu\ImportOvertureBuildings;
use App\Jobs\Iptu\ReconstructBuildingsBatch;
use App\Models\Distrito;
use App\Models\Iptu\Block;
use App\Models\Iptu\ReconstructionJob;
use App\Services\Geo\BoundingBox;
use App\Services\Iptu\BlockGeneratorService;
use App\Services\Iptu\BuildingConsolidationService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class OperacoesIptu extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlayCircle;

    protected static ?string $navigationLabel = 'Operações & Pipelines';

    protected static ?string $title = 'Central de Operações e Pipelines IPTU';

    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.iptu.pages.operacoes-iptu';

    public string $bbox = '-57.76,-16.15,-57.61,-15.99';

    public ?int $distritoId = null;

    public string $imageryProvider = 'openaerialmap';

    public int $batchLimit = 60000;

    public function getDistritosProperty(): array
    {
        return Distrito::query()->orderBy('nome')->pluck('nome', 'id')->all();
    }

    public function syncOverture(): void
    {
        $bbox = BoundingBox::parse($this->bbox, 1.0);
        ImportOvertureBuildings::dispatch($bbox, $this->distritoId, null, $this->batchLimit);
        Notification::make()->title('Sincronização Overture Maps enfileirada (iptu-geo).')->success()->send();
    }

    public function syncMicrosoft(): void
    {
        $bbox = BoundingBox::parse($this->bbox, 1.0);
        ImportMicrosoftFootprints::dispatch($bbox, $this->distritoId, $this->batchLimit);
        Notification::make()->title('Sincronização Microsoft Footprints enfileirada (iptu-geo).')->success()->send();
    }

    public function acquireImagery(): void
    {
        $bbox = BoundingBox::parse($this->bbox, 2.0);
        AcquireImagery::dispatch($this->imageryProvider, $bbox, ['auto_download' => true]);
        Notification::make()->title("Aquisição de imagens ({$this->imageryProvider}) enfileirada com salvamento local automático (iptu-imagery).")->success()->send();
    }

    public function reconstructBatch(): void
    {
        ReconstructBuildingsBatch::dispatch($this->distritoId, $this->batchLimit, true, auth()->id());
        Notification::make()->title('Reconstrução procedural 3D em lote enfileirada (iptu-3d).')->success()->send();
    }

    public function generateBlocks(BlockGeneratorService $generator): void
    {
        $stats = $generator->generateFromStreets();
        Notification::make()
            ->title("Quadrização concluída: {$stats['blocks']} quadras geradas e {$stats['linked_buildings']} edificações vinculadas.")
            ->success()
            ->send();
    }

    public function importLocalOsm(BuildingConsolidationService $consolidation): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $query = DB::table('osm_buildings')
            ->select(['id', 'osm_id', 'osm_type', 'building', 'name', 'height', 'render_height', 'building_levels', 'tags'])
            ->limit($this->batchLimit);

        if ($isPgsql) {
            $query->selectRaw('ST_AsGeoJSON(geometry)::json AS geometry_json')->whereNotNull('geometry');
        } else {
            $query->addSelect('geometry as geometry_json')->whereNotNull('geometry');
        }

        $items = [];
        foreach ($query->get() as $row) {
            $geom = is_string($row->geometry_json) ? json_decode($row->geometry_json, true) : (array) $row->geometry_json;
            if (! $geom) {
                continue;
            }
            $tags = is_string($row->tags) ? (json_decode($row->tags, true) ?: []) : (array) ($row->tags ?? []);
            $items[] = [
                'provider' => 'osm',
                'source_id' => ($row->osm_type ?? 'way').':'.$row->osm_id,
                'source_release' => 'local_osm_buildings',
                'geometry' => $geom,
                'height_m' => $row->height !== null ? (float) $row->height : (float) $row->render_height,
                'floors_count' => $row->building_levels !== null ? (int) round((float) $row->building_levels) : null,
                'typology' => $row->building ?: 'residencial',
                'roof_shape' => $tags['roof:shape'] ?? null,
                'roof_material' => $tags['roof:material'] ?? null,
                'confidence' => 0.85,
                'raw_attributes' => $tags,
            ];
        }

        $stats = $consolidation->consolidate($items, $this->distritoId);
        Notification::make()
            ->title("OSM Local consolidado: {$stats['created_buildings']} criadas, {$stats['matched_auto']} vinculadas.")
            ->success()
            ->send();
    }

    public function generateEiiSatellite(): void
    {
        $query = Block::query()->orderByDesc('buildings_count');
        if ($this->distritoId) {
            $query->where('distrito_id', $this->distritoId);
        } else {
            $query->where('eii_imagery_status', '!=', 'concluido')->limit(50);
        }

        $blocks = $query->get();
        if ($blocks->isEmpty()) {
            Notification::make()->title('Todas as quadras selecionadas já possuem EII-satelite.')->info()->send();

            return;
        }

        foreach ($blocks as $idx => $block) {
            GenerateEiiSatelliteBlockJob::dispatch($block->id, 0.60, $idx === $blocks->count() - 1);
        }

        Notification::make()
            ->title("EII-satelite enfileirado para {$blocks->count()} quadra(s) na fila iptu-imagery.")
            ->success()
            ->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ReconstructionJob::query()->latest('id'))
            ->poll('5s')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('job_type')->label('Tipo')->badge(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('total_items')->label('Total'),
                TextColumn::make('processed_items')->label('Processados'),
                TextColumn::make('failed_items')->label('Falhas'),
                TextColumn::make('started_at')->label('Início')->dateTime('d/m/Y H:i:s'),
                TextColumn::make('finished_at')->label('Fim')->dateTime('d/m/Y H:i:s'),
                TextColumn::make('error_message')->label('Erro')->limit(40),
            ]);
    }
}
