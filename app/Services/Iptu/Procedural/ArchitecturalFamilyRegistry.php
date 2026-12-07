<?php

namespace App\Services\Iptu\Procedural;

class ArchitecturalFamilyRegistry
{
    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return [
            'residencial_terrea' => [
                'category' => 'residencial',
                'default_floors' => 1,
                'floor_height' => 3.0,
                'roof_type' => 'pitched',
                'wall_color' => [0.88, 0.85, 0.78, 1.0],
                'roof_color' => [0.68, 0.31, 0.22, 1.0],
                'window_ratio' => 0.25,
                'has_porch' => true,
                'has_garage' => false,
            ],
            'residencial_sobrado' => [
                'category' => 'residencial',
                'default_floors' => 2,
                'floor_height' => 2.9,
                'roof_type' => 'pitched',
                'wall_color' => [0.85, 0.86, 0.88, 1.0],
                'roof_color' => [0.60, 0.28, 0.20, 1.0],
                'window_ratio' => 0.30,
                'has_porch' => true,
                'has_garage' => true,
            ],
            'residencial_garagem' => [
                'category' => 'residencial',
                'default_floors' => 1,
                'floor_height' => 3.0,
                'roof_type' => 'pitched',
                'wall_color' => [0.90, 0.87, 0.80, 1.0],
                'roof_color' => [0.55, 0.27, 0.19, 1.0],
                'window_ratio' => 0.22,
                'has_porch' => false,
                'has_garage' => true,
            ],
            'residencial_plana' => [
                'category' => 'residencial',
                'default_floors' => 2,
                'floor_height' => 3.0,
                'roof_type' => 'flat',
                'wall_color' => [0.92, 0.92, 0.92, 1.0],
                'roof_color' => [0.42, 0.45, 0.49, 1.0],
                'window_ratio' => 0.34,
                'has_porch' => true,
                'has_garage' => true,
            ],
            'comercial_loja' => [
                'category' => 'comercial',
                'default_floors' => 1,
                'floor_height' => 3.8,
                'roof_type' => 'flat',
                'wall_color' => [0.76, 0.82, 0.88, 1.0],
                'roof_color' => [0.35, 0.38, 0.43, 1.0],
                'window_ratio' => 0.45,
                'has_porch' => false,
                'has_garage' => false,
            ],
            'comercial_mercado' => [
                'category' => 'comercial',
                'default_floors' => 1,
                'floor_height' => 4.8,
                'roof_type' => 'flat',
                'wall_color' => [0.80, 0.83, 0.86, 1.0],
                'roof_color' => [0.32, 0.36, 0.42, 1.0],
                'window_ratio' => 0.30,
                'has_porch' => false,
                'has_garage' => false,
            ],
            'comercial_escritorio' => [
                'category' => 'comercial',
                'default_floors' => 4,
                'floor_height' => 3.2,
                'roof_type' => 'flat',
                'wall_color' => [0.68, 0.76, 0.84, 1.0],
                'roof_color' => [0.28, 0.32, 0.38, 1.0],
                'window_ratio' => 0.55,
                'has_porch' => false,
                'has_garage' => false,
            ],
            'hotelaria_hotel' => [
                'category' => 'hotelaria',
                'default_floors' => 5,
                'floor_height' => 3.1,
                'roof_type' => 'flat',
                'wall_color' => [0.89, 0.84, 0.74, 1.0],
                'roof_color' => [0.40, 0.36, 0.32, 1.0],
                'window_ratio' => 0.48,
                'has_porch' => true,
                'has_garage' => false,
            ],
            'institucional_escola' => [
                'category' => 'institucional',
                'default_floors' => 2,
                'floor_height' => 3.4,
                'roof_type' => 'pitched',
                'wall_color' => [0.91, 0.88, 0.78, 1.0],
                'roof_color' => [0.58, 0.30, 0.24, 1.0],
                'window_ratio' => 0.40,
                'has_porch' => true,
                'has_garage' => false,
            ],
            'institucional_publico' => [
                'category' => 'institucional',
                'default_floors' => 3,
                'floor_height' => 3.5,
                'roof_type' => 'flat',
                'wall_color' => [0.87, 0.88, 0.90, 1.0],
                'roof_color' => [0.38, 0.42, 0.47, 1.0],
                'window_ratio' => 0.42,
                'has_porch' => true,
                'has_garage' => false,
            ],
            'industrial_galpao' => [
                'category' => 'industrial',
                'default_floors' => 1,
                'floor_height' => 6.0,
                'roof_type' => 'pitched',
                'wall_color' => [0.64, 0.68, 0.72, 1.0],
                'roof_color' => [0.45, 0.48, 0.52, 1.0],
                'window_ratio' => 0.14,
                'has_porch' => false,
                'has_garage' => false,
            ],
            'industrial_fabrica' => [
                'category' => 'industrial',
                'default_floors' => 1,
                'floor_height' => 7.5,
                'roof_type' => 'pitched',
                'wall_color' => [0.58, 0.62, 0.66, 1.0],
                'roof_color' => [0.36, 0.40, 0.44, 1.0],
                'window_ratio' => 0.18,
                'has_porch' => false,
                'has_garage' => false,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function resolve(?string $family, ?string $typology = null): array
    {
        $all = $this->all();
        if ($family && isset($all[$family])) {
            return $all[$family] + ['library_preset' => $this->presetForFamily($family)];
        }

        $fallbackKey = match (strtolower((string) $typology)) {
            'comercial' => 'comercial_loja',
            'hotelaria' => 'hotelaria_hotel',
            'institucional' => 'institucional_publico',
            'industrial' => 'industrial_galpao',
            default => 'residencial_terrea',
        };

        return $all[$fallbackKey] + ['library_preset' => $this->presetForFamily($fallbackKey)];
    }

    public function presetForFamily(string $family): string
    {
        return match ($family) {
            'residencial_sobrado' => 'pb_residencial_sobrado',
            'residencial_garagem' => 'pb_residencial_garagem',
            'residencial_plana' => 'pb_residencial_plana',
            'comercial_loja' => 'pb_comercial_loja',
            'comercial_mercado' => 'pb_comercial_mercado',
            'comercial_escritorio' => 'pb_comercial_escritorio',
            'hotelaria_hotel' => 'pb_hotelaria_hotel',
            'institucional_escola', 'institucional_publico' => 'pb_institucional_escola',
            'industrial_galpao', 'industrial_fabrica' => 'pb_industrial_galpao',
            default => 'pb_residencial_terrea',
        };
    }
}
