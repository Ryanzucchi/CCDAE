<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

class GeoCollectorProxyController
{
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
