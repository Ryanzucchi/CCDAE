<?php

namespace App\Services\Maps;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * Cache de alto desempenho em Redis para camadas e endpoints GeoJSON/Analíticos dos mapas.
 */
class MapCacheService
{
    private const INDEX_KEY = 'ccdae:maps:cache_keys';

    /**
     * @template T
     *
     * @param  Closure(): T  $resolver
     * @return T
     */
    public function remember(string $key, int $ttlSeconds, Closure $resolver): mixed
    {
        $fullKey = "ccdae:maps:{$key}";

        if (app()->runningUnitTests()) {
            return Cache::remember($fullKey, $ttlSeconds, $resolver);
        }

        try {
            $store = Cache::store('redis');
            $cached = $store->get($fullKey);
            if ($cached !== null) {
                return $cached;
            }

            $value = $resolver();
            $store->put($fullKey, $value, $ttlSeconds);
            $keys = $store->get(self::INDEX_KEY, []);
            if (! in_array($fullKey, $keys, true)) {
                $keys[] = $fullKey;
                $store->put(self::INDEX_KEY, array_slice($keys, -250), 86400);
            }

            return $value;
        } catch (\Throwable) {
            return Cache::remember($fullKey, $ttlSeconds, $resolver);
        }
    }

    public function flush(): int
    {
        try {
            $store = Cache::store('redis');
            $keys = $store->get(self::INDEX_KEY, []);
            $count = 0;
            foreach ($keys as $k) {
                if ($store->forget($k)) {
                    $count++;
                }
            }
            $store->forget(self::INDEX_KEY);

            return $count;
        } catch (\Throwable) {
            return 0;
        }
    }

    public function isRedisHealthy(): bool
    {
        try {
            return (bool) Redis::connection('cache')->ping();
        } catch (\Throwable) {
            return false;
        }
    }
}
