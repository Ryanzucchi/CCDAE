<?php

return [
    'analytics_cache_seconds' => (int) env('ANALYTICS_CACHE_SECONDS', 300),
    'antennas' => [
        'overpass_url' => env('ANTENNA_OVERPASS_URL', 'https://overpass.kumi.systems/api/interpreter'),
        'timeout' => (int) env('ANTENNA_OVERPASS_TIMEOUT', 120),
    ],
    'traffic' => [
        'provider' => env('TRAFFIC_DATA_PROVIDER', 'tomtom'),
        'tomtom_key' => env('TOMTOM_TRAFFIC_API_KEY'),
        'timeout' => (int) env('TRAFFIC_API_TIMEOUT', 10),
        'provider_cooldown_seconds' => (int) env('TRAFFIC_PROVIDER_COOLDOWN_SECONDS', 3600),
        'max_segments_per_run' => (int) env('TRAFFIC_MAX_SEGMENTS_PER_RUN', 250),
        'vector_zoom' => max(0, min(22, (int) env('TOMTOM_VECTOR_FLOW_ZOOM', 13))),
        'vector_max_tiles_per_run' => max(1, (int) env('TOMTOM_VECTOR_MAX_TILES_PER_RUN', 64)),
        'daily_request_limit' => max(1, (int) env('TOMTOM_TRAFFIC_DAILY_REQUEST_LIMIT', 10000)),
        'road_match_distance_meters' => max(5, (int) env('TOMTOM_ROAD_MATCH_DISTANCE_METERS', 80)),
    ],
    'iptu' => [
        'duckdb_binary' => env('IPTU_DUCKDB_BIN', 'duckdb'),
        'overture' => [
            'release' => env('IPTU_OVERTURE_RELEASE', '2026-11-18.0'),
            's3_base_url' => env('IPTU_OVERTURE_S3_URL', 's3://overturemaps-us-west-2/release'),
            'batch_size' => (int) env('IPTU_OVERTURE_BATCH_SIZE', 60000),
            'timeout' => (int) env('IPTU_OVERTURE_TIMEOUT', 600),
        ],
        'microsoft' => [
            'index_url' => env('IPTU_MICROSOFT_INDEX_URL', 'https://minedbuildings.z5.web.core.windows.net/global-buildings/dataset-links.csv'),
            'batch_size' => (int) env('IPTU_MICROSOFT_BATCH_SIZE', 500),
            'timeout' => (int) env('IPTU_MICROSOFT_TIMEOUT', 180),
        ],
        'consolidation' => [
            'match_distance_meters' => (float) env('IPTU_MATCH_DISTANCE_METERS', 15.0),
            'min_iou_auto_match' => (float) env('IPTU_MIN_IOU_AUTO_MATCH', 0.45),
            'low_confidence_threshold' => (float) env('IPTU_LOW_CONFIDENCE_THRESHOLD', 0.60),
        ],
        'imagery' => [
            'disk' => env('IPTU_IMAGERY_DISK', 'local'),
            'base_path' => env('IPTU_IMAGERY_PATH', 'iptu/imagery'),
            'titiler_url' => env('IPTU_TITILER_URL', '/titiler'),
            'openaerialmap_url' => env('IPTU_OPENAERIALMAP_URL', 'https://api.openaerialmap.org/meta'),
            'cbers_stac_url' => env('IPTU_CBERS_STAC_URL', 'https://data.inpe.br/bdc/stac/v1/search'),
            'sentinel_stac_url' => env('IPTU_SENTINEL_STAC_URL', 'https://earth-search.aws.element84.com/v1/search'),
        ],
        'models' => [
            'disk' => env('IPTU_MODELS_DISK', 'local'),
            'base_path' => env('IPTU_MODELS_PATH', 'iptu/models'),
        ],
    ],
];
