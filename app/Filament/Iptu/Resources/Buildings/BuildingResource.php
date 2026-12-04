<?php

namespace App\Filament\Iptu\Resources\Buildings;

use App\Filament\Iptu\Resources\Buildings\Pages\CreateBuilding;
use App\Filament\Iptu\Resources\Buildings\Pages\EditBuilding;
use App\Filament\Iptu\Resources\Buildings\Pages\ListBuildings;
use App\Jobs\Iptu\ReconstructBuilding3D;
use App\Models\Iptu\Building;
use App\Services\Iptu\Procedural\ArchitecturalFamilyRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BuildingResource extends Resource
{
    protected static ?string $model = Building::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'Edificações';

    protected static ?string $modelLabel = 'edificação';

    protected static ?string $pluralModelLabel = 'edificações';

    protected static ?string $slug = 'edificacoes';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        $families = array_combine(
            array_keys((new ArchitecturalFamilyRegistry)->all()),
            array_keys((new ArchitecturalFamilyRegistry)->all())
        );

        return $schema->components([
            TextInput::make('internal_code')->label('Código Interno')->required()->maxLength(64),
            TextInput::make('external_source_id')->label('ID Original da Fonte')->maxLength(160),
            Select::make('property_id')->label('Imóvel / Lote')->relationship('property', 'cadastral_code')->searchable()->preload(),
            Select::make('distrito_id')->label('Distrito')->relationship('distrito', 'nome')->searchable()->preload(),
            TextInput::make('neighborhood')->label('Bairro')->maxLength(120),
            TextInput::make('address')->label('Endereço')->maxLength(255),
            TextInput::make('footprint_area_m2')->label('Área Implantação (m²)')->numeric(),
            TextInput::make('perimeter_m')->label('Perímetro (m)')->numeric(),
            TextInput::make('estimated_height_m')->label('Altura Estimada (m)')->numeric(),
            TextInput::make('floors_count')->label('Pavimentos')->numeric(),
            Select::make('typology')->label('Tipologia')->options([
                'residencial' => 'Residencial',
                'comercial' => 'Comercial',
                'hotelaria' => 'Hotelaria',
                'institucional' => 'Institucional',
                'industrial' => 'Industrial',
            ]),
            Select::make('architectural_family')->label('Família Arquitetônica')->options($families),
            TextInput::make('roof_shape')->label('Formato do Telhado')->maxLength(50),
            TextInput::make('roof_material')->label('Material de Cobertura')->maxLength(50),
            Select::make('data_origin')->label('Origem dos Dados')->options([
                'osm' => 'OSM',
                'overture' => 'Overture Maps',
                'microsoft' => 'Microsoft ML',
                'imagery' => 'Imagem Aérea/Satélite',
                'estimated' => 'Estimado',
                'generated' => 'Gerado Proceduralmente',
                'manual' => 'Manual',
            ])->default('manual'),
            Select::make('validation_status')->label('Situação de Validação')->options([
                'pendente' => 'Pendente',
                'detectada_automaticamente' => 'Detectada Automaticamente',
                'validada' => 'Validada',
                'rejeitada' => 'Rejeitada',
                'necessita_revisao' => 'Necessita de Revisão',
            ])->default('pendente'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('internal_code')->label('Código')->searchable()->sortable(),
                TextColumn::make('address')->label('Endereço')->searchable()->limit(30),
                TextColumn::make('neighborhood')->label('Bairro')->searchable()->sortable(),
                TextColumn::make('typology')->label('Tipologia')->badge(),
                TextColumn::make('footprint_area_m2')->label('Área (m²)')->numeric(2)->sortable(),
                TextColumn::make('estimated_height_m')->label('Altura (m)')->numeric(1)->sortable(),
                TextColumn::make('data_origin')->label('Origem')->badge(),
                IconColumn::make('has_3d_model')->label('3D')->boolean(),
                TextColumn::make('validation_status')->label('Validação')->badge(),
            ])
            ->filters([
                SelectFilter::make('neighborhood')->label('Bairro')
                    ->options(fn () => Building::query()->whereNotNull('neighborhood')->distinct()->pluck('neighborhood', 'neighborhood')->all()),
                SelectFilter::make('typology')->label('Tipologia')->options([
                    'residencial' => 'Residencial',
                    'comercial' => 'Comercial',
                    'hotelaria' => 'Hotelaria',
                    'institucional' => 'Institucional',
                    'industrial' => 'Industrial',
                ]),
                SelectFilter::make('data_origin')->label('Origem')->options([
                    'osm' => 'OSM',
                    'overture' => 'Overture',
                    'microsoft' => 'Microsoft',
                    'imagery' => 'Imagem',
                    'estimated' => 'Estimado',
                    'manual' => 'Manual',
                ]),
                TernaryFilter::make('has_3d_model')->label('Modelo 3D'),
                SelectFilter::make('validation_status')->label('Validação')->options([
                    'pendente' => 'Pendente',
                    'detectada_automaticamente' => 'Detectada Automaticamente',
                    'validada' => 'Validada',
                    'rejeitada' => 'Rejeitada',
                    'necessita_revisao' => 'Necessita Revisão',
                ]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('reconstruct')
                    ->label('Gerar 3D')
                    ->icon('heroicon-o-cube')
                    ->action(function (Building $record): void {
                        ReconstructBuilding3D::dispatch($record->id, auth()->id());
                        Notification::make()->title('Reconstrução 3D enfileirada')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBuildings::route('/'),
            'create' => CreateBuilding::route('/create'),
            'edit' => EditBuilding::route('/{record}/edit'),
        ];
    }
}
