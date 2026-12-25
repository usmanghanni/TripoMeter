<?php

namespace App\NativeComponents;

use App\Models\SavedPlace;
use App\Models\Setting;
use App\Support\LocalTime;
use App\Support\Navigation;
use App\Tasks\PlanRoute;
use App\Tasks\SearchPlaces;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Native\Mobile\Attributes\Computed;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Facades\Dialog;

/**
 * Find a destination, look at the way there, then start guidance on the
 * Speed screen's HUD. /navigate/{place} plans the way to a saved place.
 */
class Navigate extends NativeComponent
{
    /**
     * How old a position may be to be saved as a place.
     */
    private const HERE_MAX_AGE_SECONDS = 120;

    public string $query = '';

    /**
     * What the next chosen place is saved as (a SavedPlace kind), instead of
     * planning a route to it.
     */
    public ?string $savingAs = null;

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

    public function mount(): void
    {
        if ($id = $this->param('place')) {
            $this->openPlace((int) $id);
        }
    }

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
            $this->savingAs ? $this->savePlace($place) : $this->plan($place);
        }
    }

    public function chooseRecent(int $index): void
    {
        if ($place = Navigation::recent()[$index] ?? null) {
            $this->savingAs ? $this->savePlace($place) : $this->plan($place);
        }
    }

    public function openPlace(int $placeId): void
    {
        if ($place = SavedPlace::find($placeId)) {
            $this->savingAs = null;
            $this->plan($place->destination());
        }
    }

    public function editPlace(int $placeId): void
    {
        $this->navigate("/places/{$placeId}");
    }

    /**
     * Ask for the place to save as home, work or another bookmark.
     */
    public function addPlace(string $kind): void
    {
        if (array_key_exists($kind, SavedPlace::KINDS)) {
            $this->clearRoute();
            $this->error = null;
            $this->places = null;
            $this->savingAs = $kind;
        }
    }

    public function cancelSaving(): void
    {
        $this->savingAs = null;
        $this->places = null;
        $this->error = null;
    }

    public function saveHere(): void
    {
        $here = Navigation::lastLocation(self::HERE_MAX_AGE_SECONDS);

        if (! $here) {
            $this->error = 'Your position isn\'t up to date. Open the Speed screen until it shows your speed, then try again.';

            return;
        }

        $this->savePlace(['name' => 'Saved from my position', ...$here]);
    }

    /**
     * Bookmark the destination on screen.
     */
    public function saveDestination(): void
    {
        if ($this->destination) {
            $this->savingAs = 'other';
            $this->savePlace($this->destination);
        }
    }

    /**
     * @param  array{name: string, latitude: float, longitude: float}  $place
     */
    private function savePlace(array $place): void
    {
        $kind = $this->savingAs ?? 'other';
        $saved = SavedPlace::at($place['latitude'], $place['longitude'])
            ?? new SavedPlace(['latitude' => $place['latitude'], 'longitude' => $place['longitude']]);

        // Bookmarking the spot of your home again shouldn't unset it.
        if (! $saved->exists || $kind !== 'other') {
            $saved->change($kind, mb_strimwidth($place['name'], 0, 80));
        }

        $this->savingAs = null;
        $this->places = null;
        $this->query = '';
        $this->error = null;
        Dialog::toast("{$saved->title} saved");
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
            'recent' => $this->places === null
                // Bookmarked ones are already listed.
                ? array_filter(Navigation::recent(), fn (array $place): bool => ! SavedPlace::at($place['latitude'], $place['longitude']))
                : [],
            'home' => SavedPlace::ofKind('home'),
            'work' => SavedPlace::ofKind('work'),
            'otherPlaces' => SavedPlace::where('kind', 'other')->orderBy('name')->get(),
            'isDestinationSaved' => $this->destination && SavedPlace::at($this->destination['latitude'], $this->destination['longitude']),
            'arrival' => $this->route ? LocalTime::of(now()->addSeconds((int) $this->route['duration_s']))->format('H:i') : null,
        ]);
    }
}
