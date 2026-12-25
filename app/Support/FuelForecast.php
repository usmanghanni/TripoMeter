<?php

namespace App\Support;

use App\Models\FuelFill;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\Vehicle;
use App\SpeedTracker\SpeedTracker;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Estimates how far the car can still go since the last full tank, from the
 * fuel log's average economy and the distance of trips recorded since then.
 *
 * ponytail: only recorded trips count, so driving without recording makes the
 * estimate optimistic. The full-tank range uses the tank size when set,
 * otherwise the average distance driven between full fills.
 */
class FuelForecast
{
    /**
     * Remind when the estimated range left is at or below this share of a full tank.
     */
    public const LOW_FRACTION = 0.15;

    private const REMINDED_FILL_CACHE_KEY = 'refuel_reminded_fill_id';

    /**
     * @return array{since: CarbonInterface, driven_km: float, full_range_km: float, remaining_km: float, fraction_left: float, is_low: bool}|null null until there is enough fuel history
     */
    public static function current(?Setting $setting = null): ?array
    {
        $setting ??= Setting::current();
        $kmPerLiter = FuelFill::economyReport()['km_per_liter'];
        $lastFull = FuelFill::forVehicle()->where('is_full_tank', true)->orderByDesc('odometer_km')->first();

        if (! $kmPerLiter || ! $lastFull) {
            return null;
        }

        $tankLiters = Vehicle::current()->tank_capacity_l;

        $fullRangeKm = $tankLiters > 0
            ? $tankLiters * $kmPerLiter
            : self::averageKmBetweenFullFills();

        if (! $fullRangeKm) {
            return null;
        }

        $since = self::fillMoment($lastFull);
        $trips = Trip::forVehicle()->where('started_at', '>=', $since)->get(['started_at', 'distance_m']);
        $drivenKm = (float) $trips->sum('distance_m') / 1000;
        $remainingKm = self::remainingKm($lastFull, $trips, $fullRangeKm, $kmPerLiter, isCapped: $tankLiters > 0);
        $fractionLeft = $remainingKm / $fullRangeKm;

        return [
            'since' => $since,
            'driven_km' => $drivenKm,
            'full_range_km' => $fullRangeKm,
            'remaining_km' => $remainingKm,
            'fraction_left' => min(1.0, $fractionLeft),
            'is_low' => $fractionLeft <= self::LOW_FRACTION,
        ];
    }

    /**
     * Notify once per refuel when the estimate runs low.
     *
     * @return bool whether a reminder was sent
     */
    public static function remindIfLow(): bool
    {
        $setting = Setting::current();

        if (! $setting->refuel_reminders) {
            return false;
        }

        $forecast = self::current($setting);
        $lastFillId = FuelFill::forVehicle()->orderByDesc('odometer_km')->value('id');
        $cacheKey = self::REMINDED_FILL_CACHE_KEY.'.'.Vehicle::current()->id;

        if (! $forecast || ! $forecast['is_low'] || Cache::get($cacheKey) === $lastFillId) {
            return false;
        }

        Cache::forever($cacheKey, $lastFillId);

        $remaining = number_format($setting->distance($forecast['remaining_km'] * 1000)).' '.$setting->distanceUnit();
        SpeedTracker::notify('Time to refuel', "About {$remaining} left on this tank, based on your fuel history.");

        return true;
    }

    /**
     * Follow the tank from the last full fill: driving uses range up and each
     * partial fill adds some back, never beyond a full tank when its size is
     * known.
     *
     * @param  Collection<int, Trip>  $trips
     */
    private static function remainingKm(FuelFill $lastFull, Collection $trips, float $fullRangeKm, float $kmPerLiter, bool $isCapped): float
    {
        $remainingKm = $fullRangeKm;
        $partialFills = FuelFill::forVehicle()->where('odometer_km', '>', $lastFull->odometer_km)->orderBy('odometer_km')->get();

        foreach ($partialFills as $fill) {
            $filledAt = self::fillMoment($fill);
            [$before, $trips] = $trips->partition(fn (Trip $trip): bool => $trip->started_at->lt($filledAt));

            $remainingKm = max(0.0, $remainingKm - $before->sum('distance_m') / 1000) + $fill->liters * $kmPerLiter;
            $remainingKm = $isCapped ? min($fullRangeKm, $remainingKm) : $remainingKm;
        }

        return max(0.0, $remainingKm - $trips->sum('distance_m') / 1000);
    }

    /**
     * Average odometer distance between consecutive full fills.
     */
    private static function averageKmBetweenFullFills(): ?float
    {
        $odometers = FuelFill::forVehicle()->where('is_full_tank', true)->orderBy('odometer_km')->pluck('odometer_km');

        if ($odometers->count() < 2) {
            return null;
        }

        return ($odometers->last() - $odometers->first()) / ($odometers->count() - 1);
    }

    private static function fillMoment(FuelFill $fill): CarbonInterface
    {
        return Odometer::readingMoment($fill->filled_on, $fill->created_at);
    }
}
