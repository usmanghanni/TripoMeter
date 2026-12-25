<?php

use App\Models\Setting;
use App\Models\Trip;
use App\NativeComponents\Navigate;
use App\NativeComponents\RouteMap;
use App\NativeComponents\Speedometer;
use App\Support\Navigation;
use App\Support\Polyline;
use App\Tasks\PlanRoute;
use App\Tasks\SearchPlaces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Native\Mobile\Events\Geolocation\LocationUpdated;
use Native\Mobile\Testing\Native;

uses(RefreshDatabase::class);

beforeEach(function () {
    Native::fakeBridge();
    AsyncTask::fake();
    Navigation::stop();

    // East 0.01 deg (~1112 m), then north 0.01 deg; 60 s each.
    $this->osrm = [
        'code' => 'Ok',
        'routes' => [[
            'geometry' => Polyline::encode([[0.0, 0.0], [0.0, 0.01], [0.01, 0.01]]),
            'distance' => 2224.0,
            'duration' => 120.0,
            'legs' => [['steps' => [
                ['name' => 'First Street', 'distance' => 1112.0, 'duration' => 60.0, 'maneuver' => ['type' => 'depart', 'modifier' => 'straight']],
                ['name' => 'Second Avenue', 'distance' => 1112.0, 'duration' => 60.0, 'maneuver' => ['type' => 'turn', 'modifier' => 'left']],
                ['name' => '', 'distance' => 0.0, 'duration' => 0.0, 'maneuver' => ['type' => 'arrive']],
            ]]],
        ]],
    ];
    $this->destination = ['name' => 'Centaurus Mall', 'latitude' => 0.01, 'longitude' => 0.01];
    $this->fix = fn (float $latitude, float $longitude, float $heading = 90.0): array => [
        'success' => true, 'id' => Speedometer::LIVE_WATCH_ID, 'latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => 5.0, 'speed' => 15.0, 'heading' => $heading,
    ];
});

it('encodes routes the way maps expect and reads them back', function () {
    // The example from Google's documentation of the format.
    $points = [[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]];

    expect(Polyline::encode($points))->toBe('_p~iF~ps|U_ulLnnqC_mqNvxq`@')
        ->and(Polyline::decode('_p~iF~ps|U_ulLnnqC_mqNvxq`@'))->toBe($points)
        ->and(Polyline::decode(''))->toBe([]);
});

it('simplifies long routes but keeps their corners', function () {
    $points = [...array_map(fn (int $step): array => [0.0, (float) ($step / 10000)], range(0, 100)), [0.01, 0.01]];

    expect(Polyline::simplify($points, 50)['points'])->toBe([[0.0, 0.0], [0.0, 0.01], [0.01, 0.01]]);
});

it('follows progress along a route', function () {
    $route = Navigation::parseRoute($this->osrm);
    $progress = Navigation::progress($route, 0.0001, 0.005);

    expect($progress['next']['name'])->toBe('Second Avenue')
        ->and($progress['next_in_m'])->toEqualWithDelta(556, 3)
        ->and($progress['remaining_m'])->toEqualWithDelta(1668, 3)
        ->and($progress['remaining_s'])->toEqualWithDelta(90, 0.5)
        ->and($progress['is_off_route'])->toBeFalse()
        ->and(Navigation::progress($route, -0.002, 0.005)['is_off_route'])->toBeTrue()
        ->and(Navigation::progress($route, 0.01, 0.01)['has_arrived'])->toBeTrue();
});

it('gives no route for a failed answer', function () {
    expect(Navigation::parseRoute(['code' => 'NoRoute']))->toBeNull()
        ->and(Navigation::parseRoute(null))->toBeNull();
});

it('words instructions and distances', function () {
    $step = fn (string $type, string $modifier = '', string $name = '', ?int $exit = null): string => Navigation::instruction(['type' => $type, 'modifier' => $modifier, 'name' => $name, 'exit' => $exit]);
    $metric = new Setting(['unit' => 'kmh']);
    $imperial = new Setting(['unit' => 'mph']);

    expect($step('turn', 'left', 'Jinnah Avenue'))->toBe('Turn left onto Jinnah Avenue')
        ->and($step('roundabout', 'right', 'Kashmir Highway', 2))->toBe('At the roundabout, take exit 2 onto Kashmir Highway')
        ->and($step('continue', 'uturn'))->toBe('Make a U-turn')
        ->and($step('fork', 'slight right'))->toBe('Keep right')
        ->and(Navigation::distanceLabel(243, $metric))->toBe('250 m')
        ->and(Navigation::distanceLabel(1240, $metric))->toBe('1.2 km')
        ->and(Navigation::distanceLabel(100, $imperial))->toBe('350 ft')
        ->and(Navigation::durationLabel(3900))->toBe('1 h 05 min');
});

it('searches, plans a route and starts it in the HUD', function () {
    Http::fake([
        SearchPlaces::ENDPOINT.'*' => Http::response([['name' => 'Centaurus Mall', 'display_name' => 'Centaurus Mall, Jinnah Avenue, Islamabad', 'lat' => '0.01', 'lon' => '0.01']]),
        PlanRoute::ENDPOINT.'*' => Http::response($this->osrm),
    ]);
    Navigation::rememberLocation(0.0, 0.0);

    Native::test(Navigate::class)
        ->set('query', 'centaurus')
        ->tap('Search')
        ->assertSee('Jinnah Avenue, Islamabad')
        ->call('choosePlace', 0)
        ->assertSee('2 min')
        ->assertSee('2.2 km')
        ->assertElement('trip_map', fn (array $node) => $node['props']['route'] !== '')
        ->tap('Start navigation');

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), SearchPlaces::ENDPOINT) && str_contains($request->header('User-Agent')[0], 'github.com'));
    // Longitude first, as OSRM wants.
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '0.000000,0.000000;0.010000,0.010000'));

    expect(Navigation::active()['destination']['name'])->toBe('Centaurus Mall')
        ->and(Navigation::recent())->toHaveCount(1);

    Native::test(Speedometer::class)
        ->assertSet('isHudMode', true)
        ->emitNative(LocationUpdated::class, ($this->fix)(0.0, 0.005))
        ->assertSee('Turn left onto Second Avenue')
        ->assertSee('550 m')
        ->tap('End route')
        ->assertDontSee('Turn left onto Second Avenue');

    expect(Navigation::active())->toBeNull();
});

it('explains when the search or the route fails', function () {
    Http::fake([SearchPlaces::ENDPOINT.'*' => Http::response(null, 503), PlanRoute::ENDPOINT.'*' => Http::response(['code' => 'NoRoute'], 400)]);

    $screen = Native::test(Navigate::class)->set('query', 'somewhere')->tap('Search')->assertSee('Couldn\'t search.');

    $screen->set('query', '0.01, 0.01')->tap('Search')->assertSee('Coordinates')
        ->call('choosePlace', 0)->assertSee('Your position isn\'t known yet.');

    Navigation::rememberLocation(0.0, 0.0);
    Native::test(Navigate::class)->set('query', '0.01, 0.01')->tap('Search')->call('choosePlace', 0)->assertSee('No driving route found.');
});

it('plans again after leaving the route, but not repeatedly', function () {
    Http::fake([PlanRoute::ENDPOINT.'*' => Http::response($this->osrm), '*' => Http::response([])]);
    Navigation::start($this->destination, Navigation::parseRoute($this->osrm));

    $screen = Native::test(Speedometer::class);

    foreach (range(1, 12) as $second) {
        $screen->emitNative(LocationUpdated::class, ($this->fix)(-0.005, 0.005 + $second / 10000));
    }

    expect(Http::recorded(fn (Request $request) => str_starts_with($request->url(), PlanRoute::ENDPOINT)))->toHaveCount(1);
});

it('follows the driver on the HUD map with a trail', function () {
    $screen = Native::test(Speedometer::class)->tap('HUD');

    $screen->emitNative(LocationUpdated::class, ($this->fix)(0.0, 0.0, 45.0))
        ->emitNative(LocationUpdated::class, [...($this->fix)(0.001, 0.0, 200.0), 'speed' => 0.5])
        ->assertElement('trip_map', fn (array $node) => $node['props']['latitude'] === '0.001'
            && $node['props']['heading'] === '45' // too slow for the new heading to mean anything
            && Polyline::decode($node['props']['trail']) === [[0.0, 0.0], [0.001, 0.0]]);
});

it('shows a trip on a zoomable map', function () {
    $trip = Trip::factory()->create(['started_at' => now()->subMinutes(5), 'ended_at' => now()]);
    $start = $trip->started_at->getTimestampMs();
    $trip->recordFixes([
        ['latitude' => 0.0, 'longitude' => 0.0, 'speed' => 20.0, 'accuracy' => 5, 'timestamp' => $start],
        ['latitude' => 0.001, 'longitude' => 0.0, 'speed' => 20.0, 'accuracy' => 5, 'timestamp' => $start + 6000],
        ['latitude' => 0.0015, 'longitude' => 0.0, 'speed' => 5.0, 'accuracy' => 5, 'timestamp' => $start + 16_000],
    ]);

    Native::visit("/trips/{$trip->id}")->assertElement('trip_map', fn (array $node) => $node['props']['interactive'] === true && $node['props']['embedded'] === true)
        ->tap('Full screen')->assertNavigatedTo("/trips/{$trip->id}/map");

    Native::test(RouteMap::class, ['id' => $trip->id])->assertElement('trip_map', function (array $node): bool {
        $segments = json_decode($node['props']['segments'], true);

        return $node['props']['interactive'] === true
            && count($segments) === 2
            && $segments[0]['c'] !== $segments[1]['c']
            && Polyline::decode($segments[0]['p'])[1] === Polyline::decode($segments[1]['p'])[0]; // no gap
    });
});
