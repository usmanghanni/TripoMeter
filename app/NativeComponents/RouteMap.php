<?php

namespace App\NativeComponents;

use App\Models\Setting;
use App\Models\Trip;
use App\Support\TripTimeline;
use Illuminate\View\View;
use Native\Mobile\Attributes\Computed;
use Native\Mobile\Edge\NativeComponent;

/**
 * A trip's route on a full-screen, zoomable map.
 */
class RouteMap extends NativeComponent
{
    public int $tripId = 0;

    public function mount(): void
    {
        $this->tripId = (int) $this->param('id');

        if (! $this->trip) {
            $this->back();
        }
    }

    public function navTitle(): string
    {
        return $this->trip?->title ?: 'Route';
    }

    #[Computed]
    public function trip(): ?Trip
    {
        return Trip::find($this->tripId);
    }

    #[Computed]
    public function timeline(): ?TripTimeline
    {
        return $this->trip ? TripTimeline::for($this->trip, Setting::current()) : null;
    }

    public function render(): View
    {
        return view('native.route-map', [
            'segments' => json_encode($this->timeline?->mapSegments() ?? []),
            'legend' => $this->timeline?->legend() ?? [],
        ]);
    }
}
