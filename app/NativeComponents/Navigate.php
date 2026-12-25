<?php

namespace App\NativeComponents;

use App\Models\Setting;
use App\Support\LocalTime;
use App\Support\Navigation;
use App\Tasks\PlanRoute;
use App\Tasks\SearchPlaces;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Native\Mobile\Attributes\Computed;
use Native\Mobile\Edge\NativeComponent;

/**
 * Find a destination, look at the way there, then start guidance on the
 * Speed screen's HUD.
 */
class Navigate extends NativeComponent
{
    public string $query = '';

    public bool $isSearching = false;

    /**
     * Search results; null before the first search.
     *
     * @var list<array{name: string, detail: string, latitude: float, longitude: float}>|null
     */
    public ?array $places = null;

    /**
     * The place whose route is planned or being planned.
     *
     * @var array{name: string, latitude: float, longitude: float}|null
     */
    public ?array $destination = null;

    public bool $isPlanning = false;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $route = null;

    public ?string $error = null;

    public function navTitle(): string
    {
        return 'Navigate';
    }

    #[Computed]
    public function settings(): Setting
    {
        return Setting::current();
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    #[Computed]
    public function location(): ?array
    {
        return Navigation::lastLocation();
    }

    public function search(): void
    {
        $query = trim($this->query);

        if ($query === '' || $this->isSearching) {
            return;
        }

        $this->error = null;
        $this->clearRoute();

        // "33.6844, 73.0479" needs no search.
        if (preg_match('/^(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/', $query, $matches) && abs((float) $matches[1]) <= 90 && abs((float) $matches[2]) <= 180) {
            $this->places = [['name' => $query, 'detail' => 'Coordinates', 'latitude' => (float) $matches[1], 'longitude' => (float) $matches[2]]];

            return;
        }

        $this->isSearching = true;

        SearchPlaces::dispatch($query, $this->location['latitude'] ?? null, $this->location['longitude'] ?? null)
            ->timeout(15)
            ->finished(function (?array $places): void {
                $this->isSearching = false;
                $this->places = $places;
                $this->error = $places === null ? 'Couldn\'t search. Check your connection and try again.' : null;
            })
            ->failed(function (): void {
                $this->isSearching = false;
                $this->error = 'Couldn\'t search. Check your connection and try again.';
            });
    }

    public function choosePlace(int $index): void
    {
        if ($place = $this->places[$index] ?? null) {
            $this->plan($place);
        }
    }

    public function chooseRecent(int $index): void
    {
        if ($place = Navigation::recent()[$index] ?? null) {
            $this->plan($place);
        }
    }

    /**
     * @param  array{name: string, latitude: float, longitude: float}  $place
     */
    private function plan(array $place): void
    {
        if ($this->isPlanning) {
            return;
        }

        if (! $this->location) {
            $this->error = 'Your position isn\'t known yet. Open the Speed screen until it shows your speed, then try again.';

            return;
        }

        $this->error = null;
        $this->route = null;
        $this->isPlanning = true;
        $this->destination = ['name' => $place['name'], 'latitude' => $place['latitude'], 'longitude' => $place['longitude']];

        PlanRoute::dispatch($this->location['latitude'], $this->location['longitude'], $place['latitude'], $place['longitude'])
            ->timeout(25)
            ->finished(function (?array $route): void {
                $this->isPlanning = false;
                $this->route = $route;

                if ($route === null) {
                    $this->destination = null;
                    $this->error = 'No driving route found. Check your connection, or pick a place nearer a road.';
                }
            })
            ->failed(function (): void {
                $this->isPlanning = false;
                $this->destination = null;
                $this->error = 'Couldn\'t plan the route. Check your connection and try again.';
            });
    }

    public function clearRoute(): void
    {
        $this->route = null;
        $this->destination = null;
    }

    public function start(): void
    {
        if (! $this->route || ! $this->destination) {
            return;
        }

        Navigation::start($this->destination, $this->route);
        Cache::put(Speedometer::OPEN_HUD_KEY, true, now()->addMinute());
        $this->back();
    }

    public function render(): View
    {
        return view('native.navigate', [
            'recent' => $this->places === null ? Navigation::recent() : [],
            'arrival' => $this->route ? LocalTime::of(now()->addSeconds((int) $this->route['duration_s']))->format('H:i') : null,
        ]);
    }
}
