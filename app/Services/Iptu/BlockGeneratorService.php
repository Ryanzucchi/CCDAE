<?php

namespace App\Services\Iptu;

use Illuminate\Support\Facades\DB;

class BlockGeneratorService
{
    /**
     * Extrai todas as quadras urbanas fechadas a partir da malha viária (mobility.via_transitos)
     * usando PostGIS ST_Polygonize, associa distrito/bairro e agrega edificações contidas.
     *
     * @return array<string, int>
     */
    public function generateFromStreets(float $minAreaM2 = 300.0, float $maxAreaM2 = 250000.0): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            return ['blocks' => 0, 'linked_buildings' => 0];
        }

        return DB::transaction(function () use ($minAreaM2, $maxAreaM2): array {
            DB::statement('UPDATE iptu.buildings SET block_id = NULL');
            DB::statement('UPDATE iptu.properties SET block_id = NULL');
            DB::statement('DELETE FROM iptu.blocks');

            DB::statement(<<<'SQL'
                WITH raw_lines AS (
                    SELECT (ST_Dump(ST_CollectionExtract(geom, 2))).geom AS g
                    FROM mobility.via_transitos
                    WHERE geom IS NOT NULL
                ),
                noded AS (
                    SELECT ST_Node(ST_Collect(g)) AS g FROM raw_lines
                ),
                polys AS (
                    SELECT (ST_Dump(ST_Polygonize(g))).geom AS g FROM noded
                ),
                filtered AS (
                    SELECT
                        ROW_NUMBER() OVER (ORDER BY ST_Y(ST_Centroid(g)) DESC, ST_X(ST_Centroid(g)) ASC) AS seq,
                        ST_Multi(ST_SetSRID(g, 4326)) AS geom,
                        ROUND(ST_Area(g::geography)::numeric, 2) AS area_m2,
                        ROUND(ST_Perimeter(g::geography)::numeric, 2) AS perimeter_m
                    FROM polys
                    WHERE ST_Area(g::geography) BETWEEN ? AND ?
                )
                INSERT INTO iptu.blocks (block_code, distrito_id, neighborhood, area_m2, perimeter_m, data_origin, geometry, created_at, updated_at)
                SELECT
                    'Q-' || LPAD(f.seq::text, 5, '0'),
                    d.id,
                    d.nome,
                    f.area_m2,
                    f.perimeter_m,
                    'generated',
                    f.geom,
                    NOW(),
                    NOW()
                FROM filtered f
                LEFT JOIN LATERAL (
                    SELECT id, nome
                    FROM geo.distritos
                    WHERE geom IS NOT NULL AND ST_Intersects(geom, ST_Centroid(f.geom))
                    LIMIT 1
                ) d ON true
            SQL, [$minAreaM2, $maxAreaM2]);

            // Vincular edificações às quadras
            $linkedBuildings = DB::update(<<<'SQL'
                UPDATE iptu.buildings b
                SET block_id = q.id
                FROM iptu.blocks q
                WHERE b.geometry IS NOT NULL
                  AND q.geometry IS NOT NULL
                  AND ST_Intersects(q.geometry, ST_Centroid(b.geometry))
            SQL);

            // Vincular lotes/imóveis às quadras
            DB::update(<<<'SQL'
                UPDATE iptu.properties p
                SET block_id = q.id
                FROM iptu.blocks q
                WHERE p.geometry IS NOT NULL
                  AND q.geometry IS NOT NULL
                  AND ST_Intersects(q.geometry, ST_Centroid(p.geometry))
            SQL);

            // Atualizar totais agregados por quadra
            DB::update(<<<'SQL'
                UPDATE iptu.blocks q
                SET
                    buildings_count = COALESCE(agg.cnt, 0),
                    built_area_m2 = COALESCE(agg.area_sum, 0)
                FROM (
                    SELECT block_id, COUNT(*) AS cnt, ROUND(SUM(COALESCE(footprint_area_m2, 0))::numeric, 2) AS area_sum
                    FROM iptu.buildings
                    WHERE block_id IS NOT NULL
                    GROUP BY block_id
                ) agg
                WHERE q.id = agg.block_id
            SQL);

            $totalBlocks = (int) (DB::selectOne('SELECT count(*) AS c FROM iptu.blocks')->c ?? 0);

            activity()
                ->useLog('iptu_block')
                ->withProperties(['blocks' => $totalBlocks, 'linked_buildings' => $linkedBuildings])
                ->log("Quadrização automática concluída: {$totalBlocks} quadras e {$linkedBuildings} edificações vinculadas.");

            return [
                'blocks' => $totalBlocks,
                'linked_buildings' => $linkedBuildings,
            ];
        });
    }
}
