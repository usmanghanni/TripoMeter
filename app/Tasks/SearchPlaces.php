<?php

namespace App\Tasks;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Throwable;

/**
 * Finds places by name with OpenStreetMap's Nominatim, on a background PHP
 * thread.
 *
 * Its usage policy (https://operations.osmfoundation.org/policies/nominatim/)
 * forbids search-as-you-type and allows one request per second for the whole
 * app, so this only runs when the user taps Search and answers are cached.
 */
class SearchPlaces extends AsyncTask
{
    public const ENDPOINT = 'https://nominatim.openstreetmap.org/search';

    private const LIMIT = 8;

    /**
     * Results are nudged, not limited, to about this many degrees around.
     */
    private const NEARBY_DEGREES = 0.7;

    /**
     * @return list<array{name: string, detail: string, latitude: float, longitude: float}>|null null when the search couldn't be made
     */
    public function handle(string $query, ?float $latitude = null, ?float $longitude = null): ?array
    {
        $parameters = ['q' => $query, 'format' => 'jsonv2', 'limit' => self::LIMIT];

        if ($latitude !== null && $longitude !== null) {
            $parameters['viewbox'] = implode(',', [
                round($longitude - self::NEARBY_DEGREES, 1),
                round($latitude + self::NEARBY_DEGREES, 1),
                round($longitude + self::NEARBY_DEGREES, 1),
                round($latitude - self::NEARBY_DEGREES, 1),
            ]);
        }

        $cacheKey = 'places.'.md5(json_encode($parameters));

        if (is_array($cached = Cache::get($cacheKey))) {
            return $cached;
        }

        try {
            $response = Http::timeout(12)->withUserAgent(self::userAgent())->acceptJson()->get(self::ENDPOINT, $parameters);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $places = self::parse($response->json() ?? []);
        Cache::put($cacheKey, $places, now()->addDays(14));

        return $places;
    }

    /**
     * Identifies the app, as the OpenStreetMap services require.
     */
    public static function userAgent(): string
    {
        return config('app.name').'/1.0 (+https://github.com/usmanghanni/TripoMeter)';
    }

    /**
     * @param  array<int, mixed>  $results
     * @return list<array{name: string, detail: string, latitude: float, longitude: float}>
     */
    public static function parse(array $results): array
    {
        return collect($results)
            ->filter(fn (mixed $place): bool => is_array($place) && is_numeric($place['lat'] ?? null) && is_numeric($place['lon'] ?? null))
            ->map(function (array $place): array {
                $parts = array_map(trim(...), explode(',', (string) ($place['display_name'] ?? '')));
                $name = (string) (($place['name'] ?? '') ?: $parts[0]);

                return [
                    'name' => $name,
                    'detail' => implode(', ', array_slice(array_values(array_filter($parts, fn (string $part): bool => $part !== $name)), 0, 3)),
                    'latitude' => (float) $place['lat'],
                    'longitude' => (float) $place['lon'],
                ];
            })
            ->values()
            ->all();
    }
}
