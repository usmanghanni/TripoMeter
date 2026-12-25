<?php

namespace App\Support;

use App\Icons\Android;
use App\Icons\Ios;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Turn-by-turn guidance to one destination, along a route from OSRM
 * (Tasks\PlanRoute). The route is kept in the cache, so guidance carries on
 * after switching tabs or reopening the app.
 *
 * ponytail: guidance only advances while the Speed screen is receiving fixes,
 * and there is no voice.
 */
class Navigation
{
    /**
     * Further from the route than this (plus how much the route line was
     * simplified) counts as off it.
     */
    public const OFF_ROUTE_M = 60;

    public const ARRIVED_M = 35;

    private const MAX_ROUTE_POINTS = 2500;

    private const MAX_RECENT = 6;

    private const CACHE_KEY = 'navigation.active';

    private const RECENT_KEY = 'navigation.recent';

    private const LOCATION_KEY = 'navigation.last_location';

    /**
     * The decoded route, so it isn't unpacked for every GPS fix.
     *
     * @var array{key: string, points: list<array{float, float}>, offsets: list<float>}|null
     */
    private static ?array $geometry = null;

    /**
     * @return array{destination: array{name: string, latitude: float, longitude: float}, route: array{polyline: string, distance_m: float, duration_s: float, tolerance_m: float, steps: list<array{type: string, modifier: string, name: string, exit: int|null, offset_m: float, duration_s: float}>}}|null
     */
    public static function active(): ?array
    {
        return Cache::get(self::CACHE_KEY);
    }

    /**
     * @param  array{name: string, latitude: float, longitude: float}  $destination
     * @param  array{polyline: string, distance_m: float, duration_s: float, tolerance_m: float, steps: list<array<string, mixed>>}  $route
     */
    public static function start(array $destination, array $route): void
    {
        Cache::forever(self::CACHE_KEY, ['destination' => $destination, 'route' => $route]);

        $others = array_filter(self::recent(), fn (array $place): bool => $place['name'] !== $destination['name']);
        Cache::forever(self::RECENT_KEY, array_slice([$destination, ...$others], 0, self::MAX_RECENT));
    }

    public static function stop(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Latest destinations, newest first.
     *
     * @return list<array{name: string, latitude: float, longitude: float}>
     */
    public static function recent(): array
    {
        return Cache::get(self::RECENT_KEY, []);
    }

    public static function rememberLocation(float $latitude, float $longitude): void
    {
        Cache::put(self::LOCATION_KEY, ['latitude' => $latitude, 'longitude' => $longitude, 'at' => now()->timestamp], now()->addDay());
    }

    /**
     * Where the phone last was, for planning from other screens.
     *
     * @param  int|null  $maxAgeSeconds  ignore positions older than this
     * @return array{latitude: float, longitude: float}|null
     */
    public static function lastLocation(?int $maxAgeSeconds = null): ?array
    {
        $location = Cache::get(self::LOCATION_KEY);

        if (! $location || ($maxAgeSeconds !== null && now()->timestamp - ($location['at'] ?? 0) > $maxAgeSeconds)) {
            return null;
        }

        return ['latitude' => $location['latitude'], 'longitude' => $location['longitude']];
    }

    /**
     * The parts of an OSRM response guidance needs.
     *
     * @param  array<string, mixed>|null  $json
     * @return array{polyline: string, distance_m: float, duration_s: float, tolerance_m: float, steps: list<array{type: string, modifier: string, name: string, exit: int|null, offset_m: float, duration_s: float}>}|null
     */
    public static function parseRoute(?array $json): ?array
    {
        $route = $json['routes'][0] ?? null;

        if (($json['code'] ?? null) !== 'Ok' || ! is_string($route['geometry'] ?? null)) {
            return null;
        }

        $line = Polyline::simplify(Polyline::decode($route['geometry']), self::MAX_ROUTE_POINTS);

        if (count($line['points']) < 2) {
            return null;
        }

        $offset = 0.0;
        $steps = [];

        foreach ($route['legs'][0]['steps'] ?? [] as $step) {
            $steps[] = [
                'type' => (string) ($step['maneuver']['type'] ?? 'continue'),
                'modifier' => (string) ($step['maneuver']['modifier'] ?? ''),
                'name' => (string) (($step['name'] ?? '') ?: ($step['ref'] ?? '')),
                'exit' => isset($step['maneuver']['exit']) ? (int) $step['maneuver']['exit'] : null,
                'offset_m' => $offset,
                'duration_s' => (float) ($step['duration'] ?? 0),
            ];
            $offset += (float) ($step['distance'] ?? 0);
        }

        return [
            'polyline' => Polyline::encode($line['points']),
            'distance_m' => (float) ($route['distance'] ?? 0),
            'duration_s' => (float) ($route['duration'] ?? 0),
            'tolerance_m' => $line['tolerance_m'],
            'steps' => $steps,
        ];
    }

    /**
     * Where a position is along a route and what comes next.
     *
     * @param  array{polyline: string, distance_m: float, duration_s: float, tolerance_m: float, steps: list<array{type: string, modifier: string, name: string, exit: int|null, offset_m: float, duration_s: float}>}  $route
     * @param  float|null  $previousAlong  metres along at the last fix, so a route that crosses itself doesn't jump
     * @return array{along_m: float, remaining_m: float, remaining_s: float, is_off_route: bool, has_arrived: bool, next: array{type: string, modifier: string, name: string, exit: int|null, offset_m: float, duration_s: float}|null, next_in_m: float}
     */
    public static function progress(array $route, float $latitude, float $longitude, ?float $previousAlong = null): array
    {
        ['points' => $points, 'offsets' => $offsets] = self::geometry($route['polyline']);
        $limit = self::OFF_ROUTE_M + $route['tolerance_m'];

        $nearest = $previousAlong === null ? null : self::nearest($points, $offsets, [$latitude, $longitude], $previousAlong - 300, $previousAlong + 3000);

        if ($nearest === null || $nearest['meters'] > $limit) {
            $nearest = self::nearest($points, $offsets, [$latitude, $longitude]);
        }

        // Step distances are OSRM's; ours come from the simplified line.
        $length = max(1.0, end($offsets));
        $along = $nearest['along'] / $length * $route['distance_m'];
        $remaining = max(0.0, $route['distance_m'] - $along);

        $next = null;
        $remainingSeconds = 0.0;

        foreach ($route['steps'] as $index => $step) {
            $end = $route['steps'][$index + 1]['offset_m'] ?? $route['distance_m'];

            if ($step['offset_m'] > $along) {
                $next ??= $step;
                $remainingSeconds += $step['duration_s'];
            } elseif ($end > $along) {
                $remainingSeconds += $step['duration_s'] * ($end - $along) / max(1.0, $end - $step['offset_m']);
            }
        }

        return [
            'along_m' => $nearest['along'],
            'remaining_m' => $remaining,
            'remaining_s' => $remainingSeconds,
            'is_off_route' => $nearest['meters'] > $limit,
            'has_arrived' => $remaining <= self::ARRIVED_M && $nearest['meters'] <= $limit,
            'next' => $next,
            'next_in_m' => $next ? $next['offset_m'] - $along : $remaining,
        ];
    }

    /**
     * "Turn left onto Jinnah Avenue".
     *
     * @param  array{type: string, modifier: string, name: string, exit: int|null}  $step
     */
    public static function instruction(array $step): string
    {
        $onto = $step['name'] !== '' ? " onto {$step['name']}" : '';
        $side = str_contains($step['modifier'], 'left') ? 'left' : 'right';

        return match ($step['type']) {
            'depart' => $step['name'] !== '' ? "Head along {$step['name']}" : 'Start driving',
            'arrive' => 'Arrive at your destination',
            'roundabout', 'rotary' => ($step['exit'] ? 'At the roundabout, take exit '.$step['exit'] : 'Enter the roundabout').$onto,
            'exit roundabout', 'exit rotary' => 'Leave the roundabout'.$onto,
            'merge' => 'Merge'.$onto,
            'on ramp' => 'Take the ramp'.$onto,
            'off ramp' => "Take the exit on the {$side}".$onto,
            'fork' => "Keep {$side}".$onto,
            default => match ($step['modifier']) {
                'uturn' => 'Make a U-turn'.$onto,
                'straight', '' => 'Continue'.$onto,
                default => 'Turn '.$step['modifier'].$onto,
            },
        };
    }

    /**
     * @param  array{type: string, modifier: string}  $step
     * @return array{ios: Ios, android: Android}
     */
    public static function icon(array $step): array
    {
        [$ios, $android] = match (true) {
            $step['type'] === 'arrive' => [Ios::FlagCheckered, Android::SportsScore],
            str_contains($step['type'], 'roundabout'), str_contains($step['type'], 'rotary') => [Ios::ArrowTriangle2Circlepath, Android::RoundaboutLeft],
            $step['type'] === 'merge' => [Ios::ArrowTriangleMerge, Android::Merge],
            $step['modifier'] === 'uturn' => [Ios::ArrowUturnRight, Android::UTurnRight],
            $step['type'] === 'fork' => [Ios::ArrowTriangleBranch, str_contains($step['modifier'], 'left') ? Android::ForkLeft : Android::ForkRight],
            $step['modifier'] === 'left' => [Ios::ArrowTurnUpLeft, Android::TurnLeft],
            $step['modifier'] === 'right' => [Ios::ArrowTurnUpRight, Android::TurnRight],
            $step['modifier'] === 'slight left' => [Ios::ArrowUpLeft, Android::TurnSlightLeft],
            $step['modifier'] === 'slight right' => [Ios::ArrowUpRight, Android::TurnSlightRight],
            $step['modifier'] === 'sharp left' => [Ios::ArrowTurnUpLeft, Android::TurnSharpLeft],
            $step['modifier'] === 'sharp right' => [Ios::ArrowTurnUpRight, Android::TurnSharpRight],
            default => [Ios::ArrowUp, Android::Straight],
        };

        return ['ios' => $ios, 'android' => $android];
    }

    /**
     * A distance as a driver would say it: "250 m", "1.2 km", "400 ft", "3 mi".
     */
    public static function distanceLabel(float $meters, Setting $setting): string
    {
        $large = $setting->distance($meters);

        if ($large >= ($setting->isImperial() ? 0.19 : 0.95)) {
            return number_format($large, $large < 10 ? 1 : 0).' '.$setting->distanceUnit();
        }

        $small = $setting->isImperial() ? $meters * 3.28084 : $meters;
        $step = $small < 100 ? 10 : 50;

        return max(0, (int) (round($small / $step) * $step)).($setting->isImperial() ? ' ft' : ' m');
    }

    /**
     * "45 min" or "1 h 05 min".
     */
    public static function durationLabel(float $seconds): string
    {
        $minutes = max(1, (int) round($seconds / 60));

        return $minutes < 60 ? "{$minutes} min" : sprintf('%d h %02d min', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @return array{points: list<array{float, float}>, offsets: list<float>}
     */
    private static function geometry(string $polyline): array
    {
        $key = md5($polyline);

        if ((self::$geometry['key'] ?? null) !== $key) {
            $points = Polyline::decode($polyline);
            self::$geometry = ['key' => $key, 'points' => $points, 'offsets' => Polyline::offsets($points)];
        }

        return self::$geometry;
    }

    /**
     * The nearest spot on the line, optionally only between two offsets.
     *
     * @param  list<array{float, float}>  $points
     * @param  list<float>  $offsets
     * @param  array{float, float}  $position
     * @return array{meters: float, along: float}|null
     */
    private static function nearest(array $points, array $offsets, array $position, float $from = 0, float $to = INF): ?array
    {
        $nearest = null;

        for ($index = 1; $index < count($points); $index++) {
            if ($offsets[$index] < $from) {
                continue;
            }

            if ($offsets[$index - 1] > $to) {
                break;
            }

            $spot = Polyline::project($position, $points[$index - 1], $points[$index]);

            if ($nearest === null || $spot['meters'] < $nearest['meters']) {
                $nearest = [
                    'meters' => $spot['meters'],
                    'along' => $offsets[$index - 1] + ($offsets[$index] - $offsets[$index - 1]) * $spot['fraction'],
                ];
            }
        }

        return $nearest;
    }
}
