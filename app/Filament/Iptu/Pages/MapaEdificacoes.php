<?php

namespace App\Filament\Iptu\Pages;

use App\Models\Distrito;
use App\Models\Iptu\ImageryAcquisition;
use Filament\Pages\Page;

class MapaEdificacoes extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationLabel = 'Mapa Digital Twin';

    protected static ?string $title = 'Mapa de Edificações e Digital Twin 3D';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.iptu.pages.mapa-edificacoes';

    public function getDistritosProperty(): array
    {
        return Distrito::query()->orderBy('nome')->pluck('nome', 'id')->all();
    }

    /** @return array{lat: float, lng: float} */
    public function getMapCenterProperty(): array
    {
        $avg = Distrito::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->selectRaw('AVG(latitude) as lat, AVG(longitude) as lng')
            ->first();

        if ($avg && $avg->lat !== null && $avg->lng !== null) {
            return ['lat' => (float) $avg->lat, 'lng' => (float) $avg->lng];
        }

        return [
            'lat' => (float) config('maps.center.latitude', -16.0714),
            'lng' => (float) config('maps.center.longitude', -57.6789),
        ];
    }

    /** @return array<int, array{0: float, 1: float}> */
    public function getDistrictCoordinatesProperty(): array
    {
        return Distrito::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'latitude', 'longitude'])
            ->mapWithKeys(fn ($d) => [$d->id => [(float) $d->longitude, (float) $d->latitude]])
            ->all();
    }

    public function getAcquisitionsProperty(): array
    {
        return ImageryAcquisition::query()
            ->with('source:id,name,code')
            ->where('status', 'concluido')
            ->latest('captured_at')
            ->limit(20)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'label' => ($a->source?->name ?? 'Imagem').' — '.($a->captured_at?->format('d/m/Y') ?? 's/d'),
                'titiler_url' => $a->assets()->where('role', 'cog')->value('titiler_url'),
            ])
            ->all();
    }
}
