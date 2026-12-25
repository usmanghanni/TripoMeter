<?php

namespace App\NativeComponents;

use App\Models\Setting;
use App\Models\Trip;
use App\Support\Appearance;
use App\Support\LocalTime;
use App\Support\NativeTrips;
use App\Support\SwitchesVehicle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Native\Mobile\Attributes\Computed;
use Native\Mobile\Edge\NativeComponent;

class TripList extends NativeComponent
{
    use SwitchesVehicle;

    /**
     * Pick up trips recorded from the widget or by driving detection.
     */
    public function mount(): void
    {
        NativeTrips::sync();
    }

    public function navTitle(): string
    {
        return 'Trips';
    }

    /**
     * @return Collection<int, Trip>
     */
    #[Computed]
    public function trips(): Collection
    {
        return Trip::forVehicle()->whereNotNull('ended_at')->latest('started_at')->get();
    }

    /**
     * Trips by local day, newest first.
     *
     * @return Collection<string, Collection<int, Trip>>
     */
    #[Computed]
    public function tripsByDay(): Collection
    {
        return $this->trips->groupBy(fn (Trip $trip): string => LocalTime::of($trip->started_at)->toDateString());
    }

    /**
     * "Today", "Yesterday" or "Mon 12 Oct", with the year when it isn't this one.
     */
    public function dayLabel(string $date): string
    {
        $day = Date::parse($date);
        $today = LocalTime::today();

        return match (true) {
            $day->isSameDay($today) => 'Today',
            $day->isSameDay($today->subDay()) => 'Yesterday',
            default => $day->format($day->year === $today->year ? 'D j M' : 'D j M Y'),
        };
    }

    /**
     * This calendar week so far, Monday first.
     *
     * @return array{meters: float, seconds: int, count: int}
     */
    #[Computed]
    public function week(): array
    {
        $start = LocalTime::startOfDay(LocalTime::today()->startOfWeek());
        $trips = $this->trips->filter(fn (Trip $trip): bool => $trip->started_at->gte($start));

        return [
            'meters' => (float) $trips->sum('distance_m'),
            'seconds' => (int) $trips->sum('duration_seconds'),
            'count' => $trips->count(),
        ];
    }

    #[Computed]
    public function settings(): Setting
    {
        return Setting::current();
    }

    public function openTrip(int $tripId): void
    {
        $this->navigate("/trips/{$tripId}");
    }

    public function deleteTrip(int $tripId): void
    {
        Trip::whereKey($tripId)->whereNotNull('ended_at')->delete();
    }

    public function render(): View
    {
        return view('native.trip-list', ['accent' => Appearance::accentColour()]);
    }
}
