<?php

namespace App\Filament\Iptu\Resources\BuildingDetections;

use App\Filament\Iptu\Resources\BuildingDetections\Pages\ListBuildingDetections;
use App\Models\Iptu\BuildingDetection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BuildingDetectionResource extends Resource
{
    protected static ?string $model = BuildingDetection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?string $navigationLabel = 'Detecções (Visão Comp.)';

    protected static ?string $modelLabel = 'detecção';

    protected static ?string $pluralModelLabel = 'detecções';

    protected static ?string $slug = 'deteccoes';

    protected static ?int $navigationSort = 50;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('detector_name')->label('Detector')->searchable(),
                TextColumn::make('confidence')->label('Confiança')->numeric(2)->sortable(),
                TextColumn::make('area_m2')->label('Área (m²)')->numeric(2),
                TextColumn::make('estimated_roof_shape')->label('Telhado'),
                IconColumn::make('is_missing_from_osm')->label('Ausente OSM')->boolean(),
                TextColumn::make('validation_status')->label('Validação')->badge(),
            ])
            ->filters([
                SelectFilter::make('validation_status')->label('Validação')->options([
                    'pendente' => 'Pendente',
                    'detectada_automaticamente' => 'Detectada Automaticamente',
                    'validada' => 'Validada',
                    'rejeitada' => 'Rejeitada',
                    'necessita_revisao' => 'Necessita de Revisão',
                ]),
            ])
            ->recordActions([
                Action::make('validate')
                    ->label('Validar')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->action(function (BuildingDetection $record): void {
                        $record->update(['validation_status' => 'validada']);
                        Notification::make()->title('Detecção validada')->success()->send();
                    }),
                Action::make('reject')
                    ->label('Rejeitar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->action(function (BuildingDetection $record): void {
                        $record->update(['validation_status' => 'rejeitada']);
                        Notification::make()->title('Detecção rejeitada')->warning()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBuildingDetections::route('/')];
    }
}
