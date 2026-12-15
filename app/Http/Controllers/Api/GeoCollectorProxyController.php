<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class GeoCollectorProxyController
{
    public function listDistricts(): JsonResponse
    {
        $rows = DB::select("
            SELECT
                d.id,
                d.nome,
                COUNT(v.id)::int AS vias_count,
                ROUND((COALESCE(SUM(ST_Length(v.geom::geography)), 0) / 1000.0)::numeric, 2) AS km_vias
            FROM geo.distritos d
            LEFT JOIN mobility.via_transitos v ON v.distrito_id = d.id AND v.geom IS NOT NULL
            GROUP BY d.id, d.nome
            ORDER BY d.nome ASC
        ");

        return response()->json(['items' => $rows]);
    }

    public function generateDistrictRoadRoute(Request $request, int $distritoId): JsonResponse
    {
        $stepMeters = max(15.0, min(200.0, (float) $request->input('step_meters', 35.0)));
        $distrito = DB::table('geo.distritos')->where('id', $distritoId)->first(['id', 'nome']);
        if (! $distrito) {
            return response()->json(['detail' => 'Distrito não encontrado'], 404);
        }

        // Sample points at EXACT fixed distance (step_meters) along real streets with road azimuth
        $sampled = DB::select("
            WITH lines AS (
                SELECT
                    id AS via_id,
                    COALESCE(nome, 'Via') AS nome,
                    (ST_Dump(ST_LineMerge(geom))).geom AS line_geom
                FROM mobility.via_transitos
                WHERE distrito_id = ? AND geom IS NOT NULL
            ),
            valid_lines AS (
                SELECT via_id, nome, line_geom, ST_Length(line_geom::geography) AS len_m
                FROM lines
                WHERE GeometryType(line_geom) = 'LINESTRING' AND ST_Length(line_geom::geography) >= ?
            ),
            steps AS (
                SELECT
                    via_id,
                    nome,
                    line_geom,
                    len_m,
                    generate_series(0, FLOOR(len_m / ?)::int) AS idx
                FROM valid_lines
            ),
            pts AS (
                SELECT
                    via_id,
                    nome,
                    (idx * ?)::float AS distance_m,
                    ST_LineInterpolatePoint(line_geom, LEAST(1.0, (idx * ?)::float / len_m)) AS pt,
                    ST_LineInterpolatePoint(line_geom, LEAST(1.0, ((idx * ?) + 1.0)::float / len_m)) AS pt_next,
                    ST_LineInterpolatePoint(line_geom, GREATEST(0.0, ((idx * ?) - 1.0)::float / len_m)) AS pt_prev
                FROM steps
            )
            SELECT
                via_id,
                ROUND(ST_Y(pt)::numeric, 6)::float AS latitude,
                ROUND(ST_X(pt)::numeric, 6)::float AS longitude,
                ROUND(distance_m::numeric, 2)::float AS distance_m,
                ROUND(
                    COALESCE(
                        DEGREES(ST_Azimuth(pt_prev, pt_next)),
                        0
                    )::numeric,
                    1
                )::float AS azimuth,
                nome AS via_nome
            FROM pts
            ORDER BY via_id ASC, distance_m ASC
            LIMIT 4000
        ", [$distritoId, $stepMeters, $stepMeters, $stepMeters, $stepMeters, $stepMeters, $stepMeters]);

        if (empty($sampled)) {
            return response()->json(['detail' => 'Nenhuma via com geometria suficiente encontrada neste distrito.'], 400);
        }

        $points = array_map(fn ($r) => [
            'latitude' => (float) $r->latitude,
            'longitude' => (float) $r->longitude,
            'metadata' => [
                'via_id' => (int) $r->via_id,
                'via_nome' => $r->via_nome,
                'azimuth' => (float) $r->azimuth,
                'step_meters' => (float) $stepMeters,
                'distance_m' => (float) $r->distance_m,
                'distrito_id' => $distritoId,
                'distrito_nome' => $distrito->nome,
            ],
        ], $sampled);

        $baseUrl = rtrim((string) env('GEOCOLLECTOR_API_URL', 'http://geocollector-api:8000'), '/');
        $resp = Http::timeout(30)->acceptJson()->asJson()->post("{$baseUrl}/api/v1/routes", [
            'name' => "Ruas {$distrito->nome} (fixo " . (int) $stepMeters . 'm)',
            'description' => "Rota equidistante exata ({$stepMeters}m) sobre mobility.via_transitos do distrito {$distrito->nome}.",
            'points' => $points,
        ]);

        return response()->json($resp->json(), $resp->status());
    }

    public function proxy(Request $request, string $path = ''): Response
    {
        $baseUrl = rtrim((string) env('GEOCOLLECTOR_API_URL', 'http://geocollector-api:8000'), '/');
        $targetUrl = "{$baseUrl}/api/v1/" . ltrim($path, '/');

        if ($request->getQueryString()) {
            $targetUrl .= '?' . $request->getQueryString();
        }

        $client = Http::timeout(30);

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $resp = $client->attach(
                'file',
                file_get_contents($file->getRealPath()),
                $file->getClientOriginalName()
            )->post($targetUrl, $request->except('file'));
        } else {
            $method = strtoupper($request->method());
            $options = [];
            if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                $options['body'] = $request->getContent();
                $client = $client->withHeaders([
                    'Content-Type' => $request->header('Content-Type', 'application/json'),
                ]);
            }
            $resp = $client->send($method, $targetUrl, $options);
        }

        $contentType = $resp->header('Content-Type') ?: 'application/json';

        return response($resp->body(), $resp->status(), [
            'Content-Type' => $contentType,
        ]);
    }
}
