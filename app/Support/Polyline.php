<?php

namespace App\Support;

use App\Models\Trip;

/**
 * Google's encoded polyline format (five decimals, about 1 m): a compact way
 * to hand a route to the map. Points are [latitude, longitude].
 */
class Polyline
{
    /**
     * @param  list<array{float, float}>  $points
     */
    public static function encode(array $points): string
    {
        $encoded = '';
        $previous = [0, 0];

        foreach ($points as $point) {
            foreach ([0, 1] as $axis) {
                $value = (int) round($point[$axis] * 1e5);
                $delta = $value - $previous[$axis];
                $previous[$axis] = $value;
                $bits = $delta < 0 ? ~($delta << 1) : $delta << 1;

                while ($bits >= 0x20) {
                    $encoded .= chr((0x20 | ($bits & 0x1F)) + 63);
                    $bits >>= 5;
                }

                $encoded .= chr($bits + 63);
            }
        }

        return $encoded;
    }

    /**
     * @return list<array{float, float}>
     */
    public static function decode(string $encoded): array
    {
        $points = [];
        $values = [0, 0];
        $axis = $shift = $bits = 0;

        foreach (str_split($encoded) as $character) {
            $chunk = ord($character) - 63;
            $bits |= ($chunk & 0x1F) << $shift;
            $shift += 5;

            if ($chunk >= 0x20) {
                continue;
            }

            $values[$axis] += $bits & 1 ? ~($bits >> 1) : $bits >> 1;

            if ($axis === 1) {
                $points[] = [$values[0] / 1e5, $values[1] / 1e5];
            }

            $axis = 1 - $axis;
            $shift = $bits = 0;
        }

        return $points;
    }

    /**
     * Drop points that change the line by less than a tolerance, raising the
     * tolerance until at most $limit are left.
     *
     * @param  list<array{float, float}>  $points
     * @return array{points: list<array{float, float}>, tolerance_m: float}
     */
    public static function simplify(array $points, int $limit, float $toleranceMeters = 4): array
    {
        $simplified = self::douglasPeucker($points, $toleranceMeters);

        while (count($simplified) > $limit) {
            $toleranceMeters *= 2;
            $simplified = self::douglasPeucker($simplified, $toleranceMeters);
        }

        return ['points' => $simplified, 'tolerance_m' => $toleranceMeters];
    }

    /**
     * How far a point is from a segment, and how far along it (0-1) the
     * nearest spot is. Flat-earth maths, fine at road scale.
     *
     * @param  array{float, float}  $point
     * @param  array{float, float}  $from
     * @param  array{float, float}  $to
     * @return array{meters: float, fraction: float}
     */
    public static function project(array $point, array $from, array $to): array
    {
        $scale = cos(deg2rad($from[0]));
        $x = ($to[1] - $from[1]) * $scale;
        $y = $to[0] - $from[0];
        $pointX = ($point[1] - $from[1]) * $scale;
        $pointY = $point[0] - $from[0];
        $lengthSquared = $x ** 2 + $y ** 2;
        $fraction = $lengthSquared > 0 ? max(0.0, min(1.0, ($pointX * $x + $pointY * $y) / $lengthSquared)) : 0.0;

        return [
            'meters' => sqrt(($pointX - $x * $fraction) ** 2 + ($pointY - $y * $fraction) ** 2) * 111_195,
            'fraction' => $fraction,
        ];
    }

    /**
     * Metres from the start to each point.
     *
     * @param  list<array{float, float}>  $points
     * @return list<float>
     */
    public static function offsets(array $points): array
    {
        $offsets = [0.0];

        for ($index = 1; $index < count($points); $index++) {
            $offsets[] = $offsets[$index - 1] + Trip::distanceBetween(...$points[$index - 1], ...$points[$index]);
        }

        return $offsets;
    }

    /**
     * @param  list<array{float, float}>  $points
     * @return list<array{float, float}>
     */
    private static function douglasPeucker(array $points, float $toleranceMeters): array
    {
        $last = count($points) - 1;

        if ($last < 2) {
            return $points;
        }

        $keep = [0 => true, $last => true];
        $ranges = [[0, $last]];

        while ($ranges !== []) {
            [$start, $end] = array_pop($ranges);
            $farthest = 0.0;
            $split = null;

            for ($index = $start + 1; $index < $end; $index++) {
                $distance = self::project($points[$index], $points[$start], $points[$end])['meters'];

                if ($distance > $farthest) {
                    $farthest = $distance;
                    $split = $index;
                }
            }

            if ($split !== null && $farthest > $toleranceMeters) {
                $keep[$split] = true;
                $ranges[] = [$start, $split];
                $ranges[] = [$split, $end];
            }
        }

        ksort($keep);

        return array_values(array_intersect_key($points, $keep));
    }
}
