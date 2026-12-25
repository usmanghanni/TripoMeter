<?php

use App\Layouts\TabsLayout;
use App\Models\Setting;
use App\Models\Trip;
use App\NativeComponents\Speedometer;
use App\Tasks\LookUpSpeedLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Native\Mobile\Events\Geolocation\LocationUpdated;
use Native\Mobile\Events\System\OrientationChanged;
use Native\Mobile\System;
use Native\Mobile\Testing\Native;

uses(RefreshDatabase::class);

// The framework remembers the orientation for the whole process.
afterEach(fn () => System::rememberOrientation('portrait'));

it('records a trip from start to stop', function () {
    $buffered = [
        ['latitude' => 0.0, 'longitude' => 0.0, 'speed' => 10.0, 'accuracy' => 5, 'timestamp' => 1_000_000],
        ['latitude' => 0.001, 'longitude' => 0.0, 'speed' => 10.0, 'accuracy' => 5, 'timestamp' => 1_011_000],
    ];

    $bridge = Native::fakeBridge()->respondTo('Geolocation.DrainWatchBuffer', function () use (&$buffered) {
        [$fixes, $buffered] = [$buffered, []];

        return ['fixes' => $fixes, 'cursor' => count($fixes), 'size' => count($fixes)];
    });

    $screen = Native::test(Speedometer::class)
        ->assertSee('Start trip')
        ->tap('Start trip')
        ->assertSee('Stop trip');

    $trip = Trip::sole();
    $bridge->assertCalled('Geolocation.StartBackgroundWatch', fn (array $params) => $params['id'] === $trip->watch_id);

    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 10.0, 'id' => $trip->watch_id])
        ->assertSet('speedMps', 10.0);

    expect($trip->points()->count())->toBe(2)
        ->and($trip->fresh()->distance_m)->toEqualWithDelta(111.2, 0.5);

    $screen->tap('Stop trip')->assertSee('Start trip');

    $bridge->assertCalled('Geolocation.StopBackgroundWatch');
    expect($trip->fresh()->ended_at)->not->toBeNull();
});

it('shows a permission hint when location is not granted', function () {
    Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');

    $screen->emitNative(LocationUpdated::class, ['success' => false, 'error' => 'permission_required', 'id' => Trip::sole()->watch_id])
        ->assertSee('Allow location access to see your speed.');
});

it('vibrates once each time the speed crosses the limit', function () {
    Setting::current()->update(['unit' => 'kmh', 'speed_limit_kmh' => 50]);
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');
    $watchId = Trip::sole()->watch_id;
    $emitSpeed = fn (float $metersPerSecond) => $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => $metersPerSecond, 'id' => $watchId]);

    $emitSpeed(20.0); // 72 km/h
    $emitSpeed(21.0);
    $bridge->assertCalledTimes('Device.Vibrate', 1);

    $emitSpeed(10.0); // 36 km/h, back under
    $emitSpeed(20.0);
    $bridge->assertCalledTimes('Device.Vibrate', 2);
});

it('shows speed in the selected unit', function () {
    Setting::current()->update(['unit' => 'mph']);
    Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');

    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 10.0, 'id' => Trip::sole()->watch_id])
        ->assertSee('22')
        ->assertSee('mph');
});

it('shows the road limit in mph and alerts on the converted limit', function () {
    Setting::current()->update(['unit' => 'mph', 'speed_limit_kmh' => 0]);
    Http::fake([LookUpSpeedLimit::ENDPOINT => Http::response(['elements' => [['tags' => ['maxspeed' => '50']]]])]);
    AsyncTask::fake();
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');

    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 15.0, 'latitude' => 0.0, 'longitude' => 0.0, 'id' => Trip::sole()->watch_id])
        ->assertSee('31') // 50 km/h road limit in mph
        ->assertSee('34'); // 15 m/s in mph, over the limit

    $bridge->assertCalledTimes('Device.Vibrate', 1);
    $bridge->assertCalled('SpeedTracker.SetUnit', fn (array $params) => $params['unit'] === 'mph');
});

it('shows the road limit, throttles lookups, and alerts above it', function () {
    Http::fake([LookUpSpeedLimit::ENDPOINT => Http::response(['elements' => [['tags' => ['maxspeed' => '50']]]])]);
    $tasks = AsyncTask::fake();
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');
    $watchId = Trip::sole()->watch_id;

    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 10.0, 'latitude' => 0.0, 'longitude' => 0.0, 'id' => $watchId])
        ->assertSet('roadLimitKmh', 50)
        ->assertSee('Road limit');
    $bridge->assertNotCalled('Device.Vibrate');

    // 50 m further, 72 km/h: no new lookup yet, but over the road limit.
    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 20.0, 'latitude' => 0.00045, 'longitude' => 0.0, 'id' => $watchId]);
    $tasks->assertDispatchedTimes(1);
    $bridge->assertCalledTimes('Device.Vibrate', 1);
});

it('ignores the road limit when road alerts are off', function () {
    Setting::current()->update(['road_limit_alerts' => false]);
    Http::fake([LookUpSpeedLimit::ENDPOINT => Http::response(['elements' => [['tags' => ['maxspeed' => '50']]]])]);
    AsyncTask::fake();
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');

    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 20.0, 'latitude' => 0.0, 'longitude' => 0.0, 'id' => Trip::sole()->watch_id]);
    $bridge->assertNotCalled('Device.Vibrate');
});

it('alerts with vibration, sound, or both per settings', function (string $mode, int $vibrations, int $sounds) {
    Setting::current()->update(['speed_limit_kmh' => 50, 'alert_mode' => $mode]);
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');
    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 20.0, 'id' => Trip::sole()->watch_id]);

    $bridge->assertCalledTimes('Device.Vibrate', $vibrations);
    $bridge->assertCalledTimes('SpeedTracker.PlayAlert', $sounds);
})->with([
    'vibrate' => ['vibrate', 1, 0],
    'sound' => ['sound', 0, 1],
    'both' => ['both', 1, 1],
]);

it('keeps the screen awake while the app is open', function () {
    $bridge = Native::fakeBridge();

    Native::test(Speedometer::class);

    $bridge->assertCalled('SpeedTracker.KeepScreenOn', fn (array $params) => $params['enabled'] === true);
});

it('shows live speed and the trip meter without starting a trip', function () {
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->assertSee('Trip meter');
    $bridge->assertCalled('Geolocation.WatchPosition', fn (array $params) => $params['id'] === Speedometer::LIVE_WATCH_ID);
    $bridge->assertNotCalled('Geolocation.StartBackgroundWatch');

    $fix = fn (float $latitude, float $speed) => ['success' => true, 'id' => Speedometer::LIVE_WATCH_ID, 'latitude' => $latitude, 'longitude' => 0.0, 'accuracy' => 5.0, 'speed' => $speed];
    $screen->emitNative(LocationUpdated::class, $fix(0.0, 15.0))
        ->emitNative(LocationUpdated::class, $fix(0.009, 15.0)) // ~1 km
        ->assertSet('speedMps', 15.0)
        ->assertSee('54') // km/h
        ->assertSee('1.0');

    expect(Trip::count())->toBe(0);

    $screen->tap('Reset')->assertSee('0.0');
});

it('switches from the live watch to the trip watch and back', function () {
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');
    $bridge->assertCalled('Geolocation.ClearWatch', fn (array $params) => $params['id'] === Speedometer::LIVE_WATCH_ID);
    $bridge->assertCalled('Geolocation.StartBackgroundWatch');

    $screen->tap('Stop trip');
    $bridge->assertCalledTimes('Geolocation.WatchPosition', 2);
});

it('toggles a full screen HUD without tab or nav bars', function () {
    Native::fakeBridge();

    $screen = Native::visit('/')
        ->assertSee('HUD')
        ->tap('HUD')
        ->assertSet('isHudMode', true)
        ->assertElement('trip_map', fn (array $node) => $node['props']['follow'] === true)
        ->tap('Numbers')
        ->assertMissingElement('trip_map')
        ->assertSee('Tap anywhere to exit');

    expect((new TabsLayout)->tabBar($screen->instance()))->toBeNull()
        ->and((new TabsLayout)->navBar($screen->instance()))->toBeNull();

    $screen->call('toggleHud')->assertSet('isHudMode', false)->assertSee('Start trip');
    expect((new TabsLayout)->tabBar($screen->instance()))->not->toBeNull();
});

it('shows 0 while the phone is standing still', function () {
    Native::fakeBridge();

    Native::test(Speedometer::class)
        ->emitNative(LocationUpdated::class, ['success' => true, 'id' => Speedometer::LIVE_WATCH_ID, 'latitude' => 0.0, 'longitude' => 0.0, 'accuracy' => 12.0, 'speed' => 0.9])
        ->assertSet('speedMps', 0.0)
        ->emitNative(LocationUpdated::class, ['success' => true, 'id' => Speedometer::LIVE_WATCH_ID, 'latitude' => 0.0, 'longitude' => 0.0, 'accuracy' => 60.0, 'speed' => 8.0])
        ->assertSet('speedMps', 0.0);
});

it('shows the personal alert speed next to the road limit', function () {
    Setting::current()->update(['unit' => 'kmh', 'speed_limit_kmh' => 100, 'road_limit_alerts' => true]);
    Native::fakeBridge();

    Native::test(Speedometer::class)
        ->assertSee('My alert')
        ->assertSee('100')
        ->assertSee('Alerts above 100 km/h or above road limit');
});

it('says when speed alerts are off', function () {
    Setting::current()->update(['speed_limit_kmh' => 0, 'road_limit_alerts' => false]);
    Native::fakeBridge();

    Native::test(Speedometer::class)
        ->assertSee('Off')
        ->assertSee('Speed alerts are off. Turn them on in Settings.');
});

it('plays the alert at the configured volume', function () {
    Setting::current()->update(['speed_limit_kmh' => 50, 'alert_mode' => 'sound', 'alert_volume' => 40]);
    $bridge = Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('Start trip');
    $screen->emitNative(LocationUpdated::class, ['success' => true, 'speed' => 20.0, 'id' => Trip::sole()->watch_id]);

    $bridge->assertCalled('SpeedTracker.PlayAlert', fn (array $params) => $params['volume'] === 40);
});

it('steps the music volume', function () {
    $bridge = Native::fakeBridge();

    Native::test(Speedometer::class)->call('adjustVolume', 'down')->call('adjustVolume', 'up');

    $bridge->assertCalled('SpeedTracker.AdjustVolume', fn (array $params) => $params['direction'] === 'down');
    $bridge->assertCalled('SpeedTracker.AdjustVolume', fn (array $params) => $params['direction'] === 'up');
});

it('stores heading and altitude with each point', function () {
    $trip = Trip::factory()->create();

    $trip->recordFixes([['latitude' => 1.0, 'longitude' => 2.0, 'speed' => 3.0, 'accuracy' => 5, 'heading' => 180.0, 'altitude' => 250.5, 'timestamp' => 1_000_000]]);

    expect($trip->points()->sole())
        ->heading->toBe(180.0)
        ->altitude->toBe(250.5);
});

it('leaves the HUD on back instead of leaving the screen', function () {
    Native::fakeBridge();

    Native::test(Speedometer::class)
        ->tap('HUD')
        ->pressBack()
        ->assertSet('isHudMode', false)
        ->assertSee('Start trip');
});

it('starts only one trip on a double tap', function () {
    Native::fakeBridge();

    Native::test(Speedometer::class)->call('startTrip')->call('startTrip');

    expect(Trip::count())->toBe(1);
});

it('explains a denied location permission in words', function () {
    Native::fakeBridge();

    Native::test(Speedometer::class)
        ->emitNative(LocationUpdated::class, ['success' => false, 'error' => 'permission_denied', 'id' => Speedometer::LIVE_WATCH_ID])
        ->assertSee('Location access is off.')
        ->assertDontSee('permission_denied');
});

it('keeps the dial and trip button beside the cards on its side', function () {
    Native::fakeBridge();

    $screen = Native::test(Speedometer::class)
        ->emitNative(OrientationChanged::class, ['orientation' => 'landscape'])
        ->assertSet('isLandscape', true)
        ->assertElement('speed_dial', fn (array $node) => $node['layout']['width'] === 190.0 || $node['layout']['width'] === 190)
        ->assertSee('Trip meter')
        ->tap('Start trip')
        ->assertSee('Stop trip');

    $screen->emitNative(OrientationChanged::class, ['orientation' => 'portrait'])
        ->assertSet('isLandscape', false)
        ->assertSee('Stop trip');
});

it('drops the title bar on its side but keeps the tabs', function () {
    Native::fakeBridge();
    $screen = Native::test(Speedometer::class)->instance();
    $layout = new TabsLayout;

    expect($layout->navBar($screen))->not->toBeNull();

    $screen->rotated('landscape');

    expect($layout->navBar($screen))->toBeNull()
        ->and($layout->tabBar($screen))->not->toBeNull();
});

it('moves the HUD figures beside the map on its side', function () {
    Native::fakeBridge();

    $screen = Native::test(Speedometer::class)->tap('HUD')
        ->assertElement('trip_map', fn (array $node) => $node['props']['inset_left'] === 0.0 && $node['props']['inset_bottom'] === 250.0)
        ->emitNative(OrientationChanged::class, ['orientation' => 'landscape'])
        ->assertElement('trip_map', fn (array $node) => $node['props']['inset_left'] > 300 && $node['props']['inset_bottom'] === 0.0)
        ->assertSee('Exit');

    $screen->tap('Numbers')->assertSee('Show map')->tap('Show map')->assertElement('trip_map');
});
