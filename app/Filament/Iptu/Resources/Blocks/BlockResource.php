<?php

namespace App\Filament\Iptu\Resources\Blocks;

use App\Filament\Iptu\Resources\Blocks\Pages\ListBlocks;
use App\Models\Iptu\Block;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BlockResource extends Resource
{
    protected static ?string $model = Block::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'Quadras Urbanas';

    protected static ?string $modelLabel = 'quadra';

    protected static ?string $pluralModelLabel = 'quadras urbanas';

    protected static ?string $slug = 'quadras';

    protected static ?int $navigationSort = 35;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('block_code')->label('Código')->searchable()->sortable(),
                TextColumn::make('neighborhood')->label('Bairro / Distrito')->searchable()->sortable(),
                TextColumn::make('area_m2')->label('Área Quadra (m²)')->numeric(2)->sortable(),
                TextColumn::make('perimeter_m')->label('Perímetro (m)')->numeric(1)->sortable(),
                TextColumn::make('buildings_count')->label('Edificações')->numeric()->sortable(),
                TextColumn::make('built_area_m2')->label('Área Construída (m²)')->numeric(2)->sortable(),
                TextColumn::make('eii_imagery_status')->label('EII-satelite')->badge(),
                TextColumn::make('data_origin')->label('Origem')->badge(),
            ])
            ->filters([
                SelectFilter::make('neighborhood')->label('Bairro')
                    ->options(fn () => Block::query()->whereNotNull('neighborhood')->distinct()->pluck('neighborhood', 'neighborhood')->all()),
            ])
            ->defaultSort('buildings_count', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListBlocks::route('/')];
    }
}
