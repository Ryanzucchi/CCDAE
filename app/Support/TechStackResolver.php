<?php

namespace App\Support;

class TechStackResolver
{
    /**
     * Resolve os motores e runtimes ativos para a rota atual (exibido na barra Debug Stack).
     *
     * @return array<int, array{engine: string, label: string}>
     */
    public static function forPath(string $path): array
    {
        $clean = ltrim($path, '/');
        $items = [
            ['engine' => 'php', 'label' => 'Laravel PHP ('.PHP_VERSION.' / v'.app()->version().')'],
        ];

        if (str_contains($clean, 'system-health') || str_contains($clean, 'operacoes-iptu')) {
            $items[] = ['engine' => 'go', 'label' => 'Laravel Go (ccdaelib): Probes & Concorrência'];
        }

        if (str_contains($clean, 'mapa-edificacoes') || str_contains($clean, 'operacoes-iptu') || str_contains($clean, 'imagens')) {
            $items[] = ['engine' => 'rust', 'label' => 'Laravel Rust (ccdae-core): GLB 3D (Alta RAM)'];
        }

        if (str_contains($clean, 'mapa-infraestrutura') || str_starts_with($clean, 'energia') || str_starts_with($clean, 'internet')) {
            $items[] = ['engine' => 'rust', 'label' => 'Laravel Rust (ccdae-core): Grade Espacial'];
        }

        if (str_contains($clean, 'mapa-transito') || str_starts_with($clean, 'transito') || str_contains($clean, 'mapa-clima')) {
            $items[] = ['engine' => 'go', 'label' => 'Laravel Go (ccdaelib): Probes de APIs'];
        }

        if (str_contains($clean, 'mapa') || $clean === 'admin' || str_starts_with($clean, 'energia') || str_starts_with($clean, 'internet') || str_starts_with($clean, 'transito')) {
            $items[] = ['engine' => 'rust', 'label' => 'Martin (Rust): Vector Tiles MVT'];
            $items[] = ['engine' => 'go', 'label' => 'Redis Cache: Camadas GeoJSON'];
            $items[] = ['engine' => 'js', 'label' => str_contains($clean, 'edificacoes') || str_contains($clean, 'infraestrutura') ? 'MapLibre GL + Three.js' : 'MapLibre GL'];
        }

        if (str_contains($clean, 'mapa-edificacoes') || str_contains($clean, 'imagens')) {
            $items[] = ['engine' => 'python', 'label' => 'TiTiler (Python): COG Raster'];
        }

        $items[] = ['engine' => 'db', 'label' => 'PostgreSQL / PostGIS'];

        return $items;
    }
}
