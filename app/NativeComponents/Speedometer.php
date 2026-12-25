<?php

namespace App\NativeComponents;

use App\Models\SavedPlace;
use App\Models\Setting;
use App\Models\Trip;
use App\SpeedTracker\SpeedTracker;
use App\Support\FuelForecast;
use App\Support\NativeTrips;
use App\Support\Navigation;
use App\Support\OilChange;
use App\Support\Polyline;
use App\Support\SwitchesVehicle;
use App\Support\TripMeter;
use App\Support\UpdateCheck;
use App\Support\UpdatesItself;
use App\Tasks\CheckForUpdate;
use App\Tasks\LookUpSpeedLimit;
use App\Tasks\PlanRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Native\Mobile\Attributes\Computed;
use Native\Mobile\Attributes\On;
use Native\Mobile\Attributes\Poll;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Events\System\OrientationChanged;
use Native\Mobile\Facades\Geolocation;
use Native\Mobile\Facades\Haptics;
use Native\Mobile\Facades\System;

class Speedometer extends NativeComponent
{
    use SwitchesVehicle {
        switchVehicle as private switchToVehicle;
    }
    use UpdatesItself;

    private const LIMIT_LOOKUP_DISTANCE_M = 150;

    private const LIMIT_LOOKUP_SECONDS = 60;

    /**
     * Speeds at the end of the dial, in the display unit.
     */
    private const DIAL_MAX = ['kmh' => 180, 'mph' => 120];

    /**
     * Below this (m/s) a GPS heading is noise, so the last one is kept.
     */
    private const MIN_HEADING_SPEED_MPS = 1.5;

    private const TRAIL_STEP_M = 8;

    private const MAX_TRAIL_POINTS = 400;

    /**
     * Plan again after this many fixes off the route, at most this often.
     */
    private const REROUTE_AFTER_FIXES = 4;

    private const REROUTE_EVERY_SECONDS = 30;

    /**
     * Set by the Navigate screen: open the HUD as soon as this one shows.
     */
    public const OPEN_HUD_KEY = 'open_hud';

    /**
     * Foreground watch that shows live speed while no trip is recording.
     */
    public const LIVE_WATCH_ID = 'live-speed';

    public ?int $tripId = null;

    public float $speedMps = 0;

    public bool $isOverLimit = false;

    /**
     * Posted limit of the current road in km/h, null when unknown.
     */
    public ?int $roadLimitKmh = null;

    /**
     * @var array{latitude: float, longitude: float, at: int}|null
     */
    public ?array $lastLimitLookup = null;

    public bool $isLookingUpLimit = false;

    public ?string $error = null;

    /**
     * Full-screen, extra-large display (tab and nav bars hidden by the layout).
     */
    public bool $isHudMode = false;

    /**
     * What the active music app is playing; null when media info isn't available.
     *
     * @var array{supported: bool, access: bool, active: bool, playing?: bool, title?: string, artist?: string, app?: string}|null
     */
    public ?array $nowPlaying = null;

    /**
     * Fuel left on this tank, estimated; null without enough fuel history.
     *
     * @var array{remaining_km: float, is_low: bool}|null
     */
    public ?array $fuelForecast = null;

    /**
     * Oil change heads-up when due soon or overdue; null otherwise.
     */
    public ?string $oilChangeNotice = null;

    /**
     * Latest position, for the map.
     *
     * @var array{latitude: float, longitude: float, heading: float}|null
     */
    public ?array $location = null;

    /**
     * Recent positions as [latitude, longitude], the line behind the arrow.
     *
     * @var list<array{float, float}>
     */
    public array $trail = [];

    /**
     * Where we are along the route; null when not navigating or no fix yet.
     *
     * @var array{along_m: float, remaining_m: float, remaining_s: float, is_off_route: bool, has_arrived: bool, next: array<string, mixed>|null, next_in_m: float}|null
     */
    public ?array $guidance = null;

    public int $fixesOffRoute = 0;

    public bool $isRerouting = false;

    public int $lastRerouteAt = 0;

    /**
     * The phone is on its side: figures go beside the dial or map, not below.
     */
    public bool $isLandscape = false;

    #[On(OrientationChanged::class)]
    public function rotated(string $orientation): void
    {
        $this->isLandscape = $orientation === 'landscape';
    }

    public function mount(): void
    {
        $this->isLandscape = System::isLandscape();
        SpeedTracker::keepScreenOn();
        $this->openRequestedHud();
        SpeedTracker::setSpeedUnit(Setting::current()->unit);
        $this->refreshNowPlaying();
        $this->refreshFuelForecast();

        $setting = Setting::current();
        $this->checkForUpdate($setting);

        if ($setting->auto_record) {
            // Re-register without prompting; Settings asks for permissions.
            SpeedTracker::setAutoRecord(true, requestPermissions: false, mode: $setting->auto_record_mode ?? 'ask');
        }

        $activeTrip = NativeTrips::sync();

        if ($activeTrip) {
            $this->tripId = $activeTrip->id;
            $this->watchTrip($activeTrip->watch_id);
            $this->syncFixes();
            $this->loadTrail();

            return;
        }

        $this->watchLiveSpeed();
    }

    /**
     * While away, the trip may have been stopped from the notification or
     * widget, or started by the widget or driving detection.
     */
    public function onResume(): void
    {
        $this->isLandscape = System::isLandscape();
        $this->openRequestedHud();
        $this->guidance = Navigation::active() ? $this->guidance : null;
        $activeTrip = NativeTrips::sync();

        if ($this->tripId !== null && $activeTrip?->id !== $this->tripId) {
            $this->tripId = null;
            $this->speedMps = 0;
            $this->isOverLimit = false;
            FuelForecast::remindIfLow();
            OilChange::remindIfDue();
            $this->watchLiveSpeed();
        }

        if ($this->tripId === null && $activeTrip) {
            Geolocation::clearWatch(self::LIVE_WATCH_ID);
            $this->tripId = $activeTrip->id;
            $this->watchTrip($activeTrip->watch_id);
            $this->loadTrail();
        }

        $this->syncFixes();
        $this->refreshFuelForecast();
    }

    /**
     * onResume() only runs when navigating back to this screen, not when the
     * app returns to the foreground, so also watch for trips started or
     * stopped from the notification, widget or driving detection.
     */
    #[Poll(2000)]
    public function syncNativeTrip(): void
    {
        $state = SpeedTracker::nativeTrips();
        $activeId = $state['active']['id'] ?? null;
        $watchId = $this->tripId ? Trip::whereKey($this->tripId)->value('watch_id') : null;

        if ($state === null || ($state['finished'] === [] && ($activeId === null || $activeId === $watchId))) {
            return;
        }

        $this->onResume();
    }

    /**
     * Back leaves the full-screen display before it leaves the screen.
     */
    public function onBackPressed(): void
    {
        if ($this->isHudMode) {
            $this->isHudMode = false;

            return;
        }

        parent::onBackPressed();
    }

    public function navTitle(): string
    {
        return 'Speed';
    }

    #[Computed]
    public function settings(): Setting
    {
        return Setting::current();
    }

    /**
     * @return array{meters: float, max_mps: float, since: int, last: array{latitude: float, longitude: float, at: int}|null}
     */
    #[Computed]
    public function tripMeter(): array
    {
        return TripMeter::state();
    }

    #[Computed]
    public function trip(): ?Trip
    {
        return $this->tripId ? Trip::find($this->tripId) : null;
    }

    public function startTrip(): void
    {
        // A second tap before the button changes must not start another trip.
        if ($this->trip) {
            return;
        }

        Geolocation::clearWatch(self::LIVE_WATCH_ID);

        $trip = Trip::create(['started_at' => now(), 'watch_id' => (string) Str::uuid()]);

        $this->tripId = $trip->id;
        $this->trail = [];
        $this->error = null;
        $this->watchTrip($trip->watch_id);
    }

    public function stopTrip(): void
    {
        if (! $this->trip) {
            return;
        }

        $this->syncFixes();
        Geolocation::stopBackgroundWatch($this->trip->watch_id, clearBuffer: true);
        $this->trip->update(['ended_at' => now()]);
        FuelForecast::remindIfLow();
        OilChange::remindIfDue();
        $this->refreshFuelForecast();

        $this->tripId = null;
        $this->speedMps = 0;
        $this->isOverLimit = false;
        $this->watchLiveSpeed();
    }

    public function resetTripMeter(): void
    {
        TripMeter::reset();
    }

    /**
     * Music controls exist only on Android; asked once, it's a bridge call.
     */
    #[Computed(persist: true)]
    public function isIos(): bool
    {
        return System::isIos();
    }

    #[Poll(2000)]
    public function refreshNowPlaying(): void
    {
        $this->nowPlaying = SpeedTracker::nowPlaying();
    }

    /**
     * @param  'up'|'down'  $direction
     */
    public function adjustVolume(string $direction): void
    {
        SpeedTracker::adjustMusicVolume($direction === 'down' ? 'down' : 'up');
    }

    /**
     * Refreshed on mount, resume and trip stop rather than per render: GPS
     * fixes re-render every second.
     */
    private function refreshFuelForecast(): void
    {
        $setting = Setting::current();
        $forecast = $setting->refuel_reminders ? FuelForecast::current($setting) : null;

        $this->fuelForecast = $forecast ? ['remaining_km' => $forecast['remaining_km'], 'is_low' => $forecast['is_low']] : null;

        $oilChange = OilChange::status($setting);
        $this->oilChangeNotice = $oilChange && $oilChange['is_due_soon'] ? 'Oil change '.lcfirst(OilChange::summary($oilChange)) : null;
    }

    public function mediaCommand(string $command): void
    {
        if (! in_array($command, ['toggle', 'next', 'previous'], true)) {
            return;
        }

        SpeedTracker::mediaCommand($command);
        $this->refreshNowPlaying();
    }

    public function grantMediaAccess(): void
    {
        SpeedTracker::openMediaAccessSettings();
    }

    /**
     * Range and oil change notices are per vehicle.
     */
    public function switchVehicle(int $vehicleId): void
    {
        $this->switchToVehicle($vehicleId);
        $this->refreshFuelForecast();
    }

    public function dismissUpdate(): void
    {
        if ($this->update) {
            UpdateCheck::dismiss($this->update['version']);
            $this->update = null;
        }
    }

    /**
     * Offer the cached release now; refresh it in the background at most
     * once a day. Builds that can't tell their version skip all of it.
     */
    private function checkForUpdate(Setting $setting): void
    {
        if (! ($setting->update_checks ?? true) || SpeedTracker::appInfo() === null) {
            return;
        }

        $this->update = UpdateCheck::available();
        $this->downloadInBackground();

        if (UpdateCheck::isDue()) {
            CheckForUpdate::dispatch()
                ->timeout(20)
                ->finished(function (): void {
                    $this->update = UpdateCheck::available();
                    $this->downloadInBackground();
                });
        }
    }

    public function openExpenses(): void
    {
        $this->navigate('/expenses');
    }

    public function toggleHud(): void
    {
        $this->isHudMode = ! $this->isHudMode;
    }

    /**
     * Switch the HUD between the map and large numbers only.
     */
    public function toggleHudMap(): void
    {
        $setting = Setting::current();
        $setting->update(['hud_map' => ! $setting->hud_map]);
    }

    private function openRequestedHud(): void
    {
        if (Cache::pull(self::OPEN_HUD_KEY)) {
            $this->isHudMode = true;
        }
    }

    /**
     * Saved home and work, for one-tap directions.
     *
     * @return Collection<int, SavedPlace>
     */
    #[Computed]
    public function shortcuts(): Collection
    {
        return SavedPlace::whereIn('kind', ['home', 'work'])->orderBy('kind')->get();
    }

    public function goToPlace(int $placeId): void
    {
        $this->navigate("/navigate/{$placeId}");
    }

    public function openNavigate(): void
    {
        $this->navigate('/navigate');
    }

    /**
     * @return array{destination: array{name: string, latitude: float, longitude: float}, route: array<string, mixed>}|null
     */
    #[Computed]
    public function navigation(): ?array
    {
        return Navigation::active();
    }

    #[Computed]
    public function trailLine(): string
    {
        return Polyline::encode($this->trail);
    }

    /**
     * How far round the dial the speed and the lowest limit in force are.
     *
     * @return array{value: float, limit: float}
     */
    #[Computed]
    public function dial(): array
    {
        $setting = $this->settings;
        $max = self::DIAL_MAX[$setting->unit] ?? self::DIAL_MAX['kmh'];
        $limits = array_filter([$setting->speed_limit_kmh, $setting->road_limit_alerts ? $this->roadLimitKmh : null]);

        return [
            'value' => min(1.0, $setting->speed($this->speedMps) / $max),
            'limit' => $limits === [] ? 0.0 : min(1.0, $setting->fromKmh(min($limits)) / $max),
        ];
    }

    public function stopNavigation(): void
    {
        Navigation::stop();
        $this->guidance = null;
        $this->fixesOffRoute = 0;
    }

    /**
     * Draw the part of a trip driven before this screen opened.
     */
    private function loadTrail(): void
    {
        $points = $this->trip?->points()->toBase()->get(['latitude', 'longitude'])
            ->map(fn (object $point): array => [(float) $point->latitude, (float) $point->longitude])
            ->all() ?? [];

        $this->trail = Polyline::simplify($points, intdiv(self::MAX_TRAIL_POINTS, 2))['points'];
    }

    private function follow(float $latitude, float $longitude, ?float $heading, ?float $accuracy): void
    {
        if ($accuracy !== null && $accuracy > Trip::MAX_ACCURACY_M) {
            return;
        }

        $isTurning = $heading !== null && $this->speedMps >= self::MIN_HEADING_SPEED_MPS;
        $this->location = [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'heading' => $isTurning ? $heading : ($this->location['heading'] ?? 0.0),
        ];
        Navigation::rememberLocation($latitude, $longitude);

        $last = $this->trail === [] ? null : $this->trail[array_key_last($this->trail)];

        if ($last === null || Trip::distanceBetween(...$last, ...[$latitude, $longitude]) >= self::TRAIL_STEP_M) {
            $this->trail[] = [$latitude, $longitude];

            if (count($this->trail) > self::MAX_TRAIL_POINTS) {
                $this->trail = Polyline::simplify($this->trail, intdiv(self::MAX_TRAIL_POINTS, 2))['points'];
            }
        }

        $this->guide($latitude, $longitude);
    }

    private function guide(float $latitude, float $longitude): void
    {
        $navigation = Navigation::active();

        if (! $navigation) {
            $this->guidance = null;

            return;
        }

        $hadArrived = $this->guidance['has_arrived'] ?? false;
        $this->guidance = Navigation::progress($navigation['route'], $latitude, $longitude, $this->guidance['along_m'] ?? null);

        if ($hadArrived) {
            $this->guidance['has_arrived'] = true;

            return;
        }

        $this->fixesOffRoute = $this->guidance['is_off_route'] ? $this->fixesOffRoute + 1 : 0;

        if ($this->fixesOffRoute >= self::REROUTE_AFTER_FIXES) {
            $this->reroute($navigation['destination'], $latitude, $longitude);
        }
    }

    /**
     * @param  array{name: string, latitude: float, longitude: float}  $destination
     */
    private function reroute(array $destination, float $latitude, float $longitude): void
    {
        $now = now()->getTimestamp();

        if ($this->isRerouting || $now - $this->lastRerouteAt < self::REROUTE_EVERY_SECONDS) {
            return;
        }

        $this->isRerouting = true;
        $this->lastRerouteAt = $now;

        PlanRoute::dispatch($latitude, $longitude, $destination['latitude'], $destination['longitude'])
            ->timeout(25)
            ->finished(function (?array $route) use ($destination): void {
                $this->isRerouting = false;

                // Stopped or changed while planning.
                if ($route && (Navigation::active()['destination'] ?? null) === $destination) {
                    Navigation::start($destination, $route);
                    $this->guidance = null;
                    $this->fixesOffRoute = 0;
                }
            })
            ->failed(function (): void {
                $this->isRerouting = false;
            });
    }

    /**
     * Start (or re-attach to) the background trip watch. Live events drive the
     * display; persistence always goes through the native buffer so nothing is
     * lost while this screen isn't listening.
     */
    private function watchTrip(string $watchId): void
    {
        Geolocation::watchPosition(fineAccuracy: true)
            ->id($watchId)
            ->background()
            ->interval(1000)
            ->locationUpdated(function (object $event): void {
                $this->handleFix($event);
                $this->syncFixes();
            })
            ->start();
    }

    /**
     * Foreground-only watch for live speed without recording; it stops by
     * itself when this screen unmounts.
     */
    private function watchLiveSpeed(): void
    {
        Geolocation::watchPosition(fineAccuracy: true)
            ->id(self::LIVE_WATCH_ID)
            ->interval(1000)
            ->locationUpdated(fn (object $event) => $this->handleFix($event))
            ->start();
    }

    private function handleFix(object $event): void
    {
        if (! $event->success) {
            $this->error = $event->error ?? 'Location unavailable';

            return;
        }

        $this->error = null;
        $this->speedMps = Trip::displaySpeed($event->speed ?? null, $event->accuracy ?? null);

        if (isset($event->latitude, $event->longitude)) {
            TripMeter::record($event->latitude, $event->longitude, $event->accuracy ?? null, $event->speed ?? null);
            $this->follow($event->latitude, $event->longitude, $event->heading ?? null, $event->accuracy ?? null);
        }

        $this->lookUpRoadLimit($event->latitude ?? null, $event->longitude ?? null);
        $this->alertIfOverLimit();
    }

    /**
     * Refresh the posted road limit in the background after moving
     * LIMIT_LOOKUP_DISTANCE_M or every LIMIT_LOOKUP_SECONDS (keeps Overpass usage polite).
     */
    private function lookUpRoadLimit(?float $latitude, ?float $longitude): void
    {
        if ($latitude === null || $longitude === null || $this->isLookingUpLimit) {
            return;
        }

        $last = $this->lastLimitLookup;
        $isDue = $last === null
            || time() - $last['at'] >= self::LIMIT_LOOKUP_SECONDS
            || Trip::distanceBetween($last['latitude'], $last['longitude'], $latitude, $longitude) >= self::LIMIT_LOOKUP_DISTANCE_M;

        if (! $isDue) {
            return;
        }

        $this->isLookingUpLimit = true;
        $this->lastLimitLookup = ['latitude' => $latitude, 'longitude' => $longitude, 'at' => time()];

        LookUpSpeedLimit::dispatch($latitude, $longitude)
            ->timeout(15)
            ->finished(function (?int $limitKmh): void {
                $this->isLookingUpLimit = false;
                $this->roadLimitKmh = $limitKmh;
                $this->alertIfOverLimit();
            })
            ->failed(function (): void {
                $this->isLookingUpLimit = false;
            });
    }

    /**
     * Vibrate and/or beep (per settings) once each time the speed crosses above the limit.
     */
    private function alertIfOverLimit(): void
    {
        $setting = Setting::current();
        $wasOverLimit = $this->isOverLimit;
        $this->isOverLimit = $setting->isOverLimit($this->speedMps, $this->roadLimitKmh);

        if (! $this->isOverLimit || $wasOverLimit) {
            return;
        }

        if ($setting->alertVibrates()) {
            Haptics::vibrate();
        }

        if ($setting->alertPlaysSound()) {
            SpeedTracker::playAlertSound($setting->alert_volume ?? 100);
        }
    }

    private function syncFixes(): void
    {
        if (! $this->trip) {
            return;
        }

        $buffer = Geolocation::drainWatch($this->trip->watch_id);

        if ($buffer['fixes'] === []) {
            return;
        }

        $this->trip->recordFixes($buffer['fixes']);
        Geolocation::trimWatch($this->trip->watch_id, $buffer['cursor']);
    }

    public function render(): View
    {
        return view('native.speedometer');
    }
}
