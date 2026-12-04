<?php

namespace App\Filament\Iptu\Resources\Properties;

use App\Filament\Iptu\Resources\Properties\Pages\CreateProperty;
use App\Filament\Iptu\Resources\Properties\Pages\EditProperty;
use App\Filament\Iptu\Resources\Properties\Pages\ListProperties;
use App\Models\Iptu\Property;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PropertyResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static ?string $navigationLabel = 'Imóveis / Lotes';

    protected static ?string $modelLabel = 'imóvel';

    protected static ?string $pluralModelLabel = 'imóveis';

    protected static ?string $slug = 'imoveis';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('cadastral_code')->label('Inscrição Cadastral')->maxLength(80),
            Select::make('distrito_id')->label('Distrito')->relationship('distrito', 'nome')->searchable()->preload(),
            TextInput::make('neighborhood')->label('Bairro')->maxLength(120),
            TextInput::make('address')->label('Logradouro')->maxLength(255),
            TextInput::make('address_number')->label('Número')->maxLength(30),
            TextInput::make('postal_code')->label('CEP')->maxLength(20),
            TextInput::make('parcel_area_m2')->label('Área do Lote (m²)')->numeric(),
            TextInput::make('land_use')->label('Uso do Solo')->maxLength(60),
            Select::make('data_origin')->label('Origem dos Dados')->options([
                'manual' => 'Manual',
                'estimated' => 'Estimado',
                'osm' => 'OSM',
                'overture' => 'Overture',
            ])->default('manual'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cadastral_code')->label('Inscrição')->searchable()->sortable(),
                TextColumn::make('address')->label('Endereço')->searchable(),
                TextColumn::make('neighborhood')->label('Bairro')->searchable(),
                TextColumn::make('parcel_area_m2')->label('Área Lote (m²)')->numeric(2)->sortable(),
                TextColumn::make('buildings_count')->counts('buildings')->label('Edificações'),
                TextColumn::make('data_origin')->label('Origem')->badge(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProperties::route('/'),
            'create' => CreateProperty::route('/create'),
            'edit' => EditProperty::route('/{record}/edit'),
        ];
    }
}
