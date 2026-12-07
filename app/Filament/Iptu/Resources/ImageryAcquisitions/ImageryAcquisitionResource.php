<?php

namespace App\Filament\Iptu\Resources\ImageryAcquisitions;

use App\Filament\Iptu\Resources\ImageryAcquisitions\Pages\ListImageryAcquisitions;
use App\Jobs\Iptu\ProcessImagery;
use App\Models\Iptu\ImageryAcquisition;
use App\Services\Geo\BoundingBox;
use App\Services\Iptu\Imagery\ImageryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ImageryAcquisitionResource extends Resource
{
    protected static ?string $model = ImageryAcquisition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $navigationLabel = 'Catálogo de Imagens';

    protected static ?string $modelLabel = 'aquisição de imagem';

    protected static ?string $pluralModelLabel = 'catálogo de imagens';

    protected static ?string $slug = 'imagens';

    protected static ?int $navigationSort = 40;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('source.name')->label('Provedor')->searchable(),
                TextColumn::make('sensor')->label('Sensor / Equipamento')->searchable(),
                TextColumn::make('captured_at')->label('Captura')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('spatial_resolution_m')->label('Resolução (m)')->numeric(3),
                TextColumn::make('cloud_cover_pct')->label('Nuvens (%)')->numeric(1),
                TextColumn::make('license')->label('Licença')->limit(25),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('imagery_source_id')->label('Provedor')->relationship('source', 'name'),
                SelectFilter::make('status')->label('Status')->options([
                    'catalogada' => 'Catalogada',
                    'concluido' => 'COG Local Salvo',
                    'erro' => 'Erro',
                ]),
            ])
            ->headerActions([
                Action::make('import_ortho')
                    ->label('Importar Ortofoto Municipal/Estadual')
                    ->icon('heroicon-o-cloud-arrow-up')
                    ->color('primary')
                    ->schema([
                        TextInput::make('sensor')->label('Órgão / Sensor')->default('Ortofoto Municipal/Estadual')->required(),
                        TextInput::make('bbox')->label('Bounding Box (minLng,minLat,maxLng,maxLat)')->default('-57.76,-16.15,-57.61,-15.99')->required(),
                        TextInput::make('resolution')->label('Resolução (m/px)')->numeric()->default(0.20),
                        TextInput::make('source_url')->label('URL GeoTIFF/COG Pública (opcional)')->url(),
                        FileUpload::make('uploaded_file')->label('Ou enviar GeoTIFF (.tif)')->disk('local')->directory('iptu/orthophotos')->acceptedFileTypes(['image/tiff', 'application/octet-stream']),
                    ])
                    ->action(function (array $data, ImageryService $imagery): void {
                        $bbox = BoundingBox::parse((string) $data['bbox'], 2.0);
                        $sourcePath = ! empty($data['uploaded_file'])
                            ? storage_path('app/private/'.$data['uploaded_file'])
                            : null;

                        $acquired = $imagery->acquire('municipal_ortho', $bbox, [
                            'sensor' => $data['sensor'],
                            'resolution' => $data['resolution'] ?? 0.20,
                            'source_path' => $sourcePath,
                            'source_url' => $data['source_url'] ?? null,
                            'auto_download' => true,
                        ]);

                        Notification::make()->title(count($acquired).' ortofoto(s) importada(s) e enfileirada(s) para COG!')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('preview')
                    ->label('Ver Imagem')
                    ->icon('heroicon-o-eye')
                    ->color('primary')
                    ->modalHeading(fn (ImageryAcquisition $record): string => 'Imagem #'.$record->id.' — '.($record->source?->name ?? 'Provedor'))
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar')
                    ->modalContent(fn (ImageryAcquisition $record) => view('filament.iptu.components.imagery-preview-modal', ['record' => $record])),
                Action::make('open_map')
                    ->label('Ver no Mapa')
                    ->icon('heroicon-o-map')
                    ->color('success')
                    ->url(fn (ImageryAcquisition $record): string => url('/iptu/mapa-edificacoes?imagery_id='.$record->id)),
                Action::make('save_local_cog')
                    ->label('Salvar COG Local')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('warning')
                    ->action(function (ImageryAcquisition $record): void {
                        ProcessImagery::dispatch($record->id, is_array($record->bbox) ? $record->bbox : null, true);
                        Notification::make()->title("Download/COG local da imagem #{$record->id} enfileirado (iptu-imagery).")->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListImageryAcquisitions::route('/')];
    }
}
