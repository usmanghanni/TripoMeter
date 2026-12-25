<?php

namespace App\Support;

use App\SpeedTracker\SpeedTracker;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * The phone's local time. Moments are stored in the app timezone (UTC) and
 * converted for display and for deciding which day something happened on, so
 * records stay correct when the phone changes timezone.
 */
class LocalTime
{
    /**
     * Use the phone's timezone from here on. Builds that can't tell it keep
     * the configured one.
     */
    public static function useDeviceZone(): void
    {
        $zone = SpeedTracker::timeZone();

        if ($zone === null) {
            return;
        }

        try {
            config(['app.display_timezone' => (new DateTimeZone($zone))->getName()]);
        } catch (Throwable) {
            // An identifier PHP doesn't know: keep the current zone.
        }
    }

    public static function zone(): string
    {
        return config('app.display_timezone') ?: config('app.timezone');
    }

    /**
     * A stored moment on the phone's clock, for display.
     */
    public static function of(CarbonInterface $moment): CarbonInterface
    {
        return $moment->copy()->setTimezone(self::zone());
    }

    /**
     * Today's date on the phone, comparable with date-only columns.
     */
    public static function today(): CarbonInterface
    {
        return Date::parse(self::of(now())->toDateString());
    }

    /**
     * The moment a calendar date starts on the phone, comparable with stored
     * timestamps.
     */
    public static function startOfDay(CarbonInterface $date): CarbonInterface
    {
        return Date::parse($date->toDateString(), self::zone())->setTimezone(config('app.timezone'));
    }
}
