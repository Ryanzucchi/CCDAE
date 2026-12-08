<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ibge' => [
        'census_sectors_url' => env(
            'IBGE_CENSUS_SECTORS_URL',
            'https://ftp.ibge.gov.br/Censos/Censo_Demografico_2022/Agregados_por_Setores_Censitarios/malha_com_atributos/setores/gpkg/UF/MT/MT_setores_CD2022.gpkg',
        ),
    ],

    'chronos' => [
        'url' => env('CHRONOS_URL', 'http://chronos-chronos-1:8000'),
        'timeout' => (int) env('CHRONOS_TIMEOUT_SECONDS', 45),
        'allow_simulated_fallback' => filter_var(env('ALLOW_SIMULATED_TRAFFIC_FALLBACK', false), FILTER_VALIDATE_BOOLEAN),
    ],

];
