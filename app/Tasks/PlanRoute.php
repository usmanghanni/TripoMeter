<?php

namespace App\Tasks;

use App\Support\Navigation;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Throwable;

/**
 * Plans a driving route with FOSSGIS's public OSRM server, on a background
 * PHP thread.
 *
 * ponytail: the server allows about one request per second for the whole app,
 * not per user. Move to a paid or self-hosted OSRM before a wide release.
 */
class PlanRoute extends AsyncTask
{
    public const ENDPOINT = 'https://routing.openstreetmap.de/routed-car/route/v1/driving/';

    /**
     * @return array<string, mixed>|null see Navigation::parseRoute()
     */
    public function handle(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): ?array
    {
        $coordinates = sprintf('%.6F,%.6F;%.6F,%.6F', $fromLongitude, $fromLatitude, $toLongitude, $toLatitude);

        try {
            $response = Http::timeout(20)
                ->withUserAgent(SearchPlaces::userAgent())
                ->get(self::ENDPOINT.$coordinates, ['overview' => 'full', 'geometries' => 'polyline', 'steps' => 'true']);
        } catch (Throwable) {
            return null;
        }

        return $response->successful() ? Navigation::parseRoute($response->json()) : null;
    }
}
