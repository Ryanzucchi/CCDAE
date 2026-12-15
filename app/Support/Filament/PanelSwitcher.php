<?php

namespace App\Support\Filament;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;

class PanelSwitcher
{
    /**
     * @var array<string, array{label: string, icon: string}>
     */
    private const PANELS = [
        'admin' => [
            'label' => 'Painel Admin',
            'icon' => 'heroicon-o-shield-check',
        ],
        'transito' => [
            'label' => 'Trânsito e Mobilidade',
            'icon' => 'heroicon-o-truck',
        ],
        'energia' => [
            'label' => 'Energia',
            'icon' => 'heroicon-o-bolt',
        ],
        'internet' => [
            'label' => 'Internet',
            'icon' => 'heroicon-o-wifi',
        ],
        'iptu' => [
            'label' => 'IPTU e Cadastro',
            'icon' => 'heroicon-o-building-office-2',
        ],
        'ia' => [
            'label' => 'IA & GeoCollector',
            'icon' => 'heroicon-o-cpu-chip',
        ],
    ];

    /**
     * Returns Filament user menu actions for switching between panels.
     *
     * @return array<int, Action>
     */
    public static function userMenuItems(): array
    {
        $items = [];

        foreach (self::PANELS as $panelId => $meta) {
            $items[] = Action::make("switch_panel_{$panelId}")
                ->label($meta['label'])
                ->icon($meta['icon'])
                ->url(fn (): string => Filament::getPanel($panelId)->getUrl() ?? url("/{$panelId}"))
                ->visible(function () use ($panelId): bool {
                    if (Filament::getCurrentPanel()?->getId() === $panelId) {
                        return false;
                    }

                    $user = auth()->user();
                    if ($user instanceof FilamentUser) {
                        return $user->canAccessPanel(Filament::getPanel($panelId));
                    }

                    return true;
                });
        }

        return $items;
    }
}
