<?php

use App\Models\SavedPlace;
use App\NativeComponents\Navigate;
use App\NativeComponents\PlaceForm;
use App\NativeComponents\Speedometer;
use App\Support\Navigation;
use App\Support\Polyline;
use App\Tasks\PlanRoute;
use App\Tasks\SearchPlaces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Testing\Native;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Native::fakeBridge();
    AsyncTask::fake();
    Http::fake([
        PlanRoute::ENDPOINT.'*' => Http::response(['code' => 'Ok', 'routes' => [[
            'geometry' => Polyline::encode([[33.0, 73.0], [33.01, 73.0]]), 'distance' => 1112.0, 'duration' => 60.0,
            'legs' => [['steps' => [['name' => '', 'distance' => 1112.0, 'duration' => 60.0, 'maneuver' => ['type' => 'depart']]]]],
        ]]]),
        SearchPlaces::ENDPOINT.'*' => Http::response([['name' => 'House 12', 'display_name' => 'House 12, Street 4, Islamabad', 'lat' => '33.7', 'lon' => '73.05']]),
    ]);
});

it('sets home from a search result', function () {
    Native::test(Navigate::class)
        ->call('addPlace', 'home')
        ->assertSee('Set your home')
        ->set('query', 'House 12')
        ->call('search')
        ->call('choosePlace', 0)
        ->assertSet('savingAs', null)
        ->assertSet('route', null)
        ->assertSee('House 12');

    expect(SavedPlace::ofKind('home'))->name->toBe('House 12')->latitude->toBe(33.7)->title->toBe('Home');
});

it('saves the current position only while it is fresh', function () {
    $screen = Native::test(Navigate::class)->call('addPlace', 'work')->call('saveHere');
    expect(SavedPlace::count())->toBe(0);
    $screen->assertSee('up to date');

    Navigation::rememberLocation(33.6, 73.1);
    $this->travel(10)->minutes();
    $screen->call('saveHere');
    expect(SavedPlace::count())->toBe(0);

    Navigation::rememberLocation(33.6, 73.1);
    $screen->call('saveHere');
    expect(SavedPlace::ofKind('work'))->latitude->toBe(33.6);
});

it('plans a route home in one tap from the speed screen', function () {
    $home = SavedPlace::factory()->home()->create(['latitude' => 33.01, 'longitude' => 73.0]);
    Navigation::rememberLocation(33.0, 73.0);

    Native::test(Speedometer::class)->tap('Home')->assertNavigatedTo("/navigate/{$home->id}");

    Native::test(Navigate::class, ['place' => $home->id])
        ->assertSee('Start navigation')
        ->tap('Start navigation');

    expect(Navigation::active()['destination'])->toBe(['name' => 'Home', 'latitude' => 33.01, 'longitude' => 73.0]);
});

it('has no shortcuts until home or work is saved', function () {
    SavedPlace::factory()->create(['name' => 'Gym']);

    Native::test(Speedometer::class)->assertDontSee('Home')->assertDontSee('Gym');
    Native::test(Navigate::class)->assertSee('Gym')->assertSee('Set');
});

it('bookmarks a destination once and keeps home as home', function () {
    $home = SavedPlace::factory()->home()->create(['latitude' => 33.01, 'longitude' => 73.0]);
    Navigation::rememberLocation(33.0, 73.0);

    Native::test(Navigate::class)
        ->set('query', '33.5, 73.2')->call('search')->call('choosePlace', 0)
        ->tap('Save place')
        ->assertDontSee('Save place');
    expect(SavedPlace::where('kind', 'other')->count())->toBe(1);

    Native::test(Navigate::class)->set('query', '33.01, 73.0')->call('search')->call('choosePlace', 0)->call('saveDestination');
    expect($home->fresh()->kind)->toBe('home');
});

it('renames a place and moves the home label', function () {
    $old = SavedPlace::factory()->home()->create(['name' => 'Old flat']);
    $new = SavedPlace::factory()->create(['name' => 'New house']);

    $screen = Native::test(PlaceForm::class, ['id' => $new->id])->set('name', ' ')->tap('Save')->assertSee('Give the place a name.');
    $screen->set('name', 'Our house')->call('setKind', 'home')->assertSee('Old flat is your home now')->tap('Save');

    expect($new->fresh())->kind->toBe('home')->name->toBe('Our house')
        ->and($old->fresh()->kind)->toBe('other');
});

it('deletes a place after confirming', function () {
    $place = SavedPlace::factory()->create();

    Native::visit("/places/{$place->id}")->tap('Delete place')
        ->emitNative(ButtonPressed::class, ['index' => 1, 'label' => 'Delete', 'id' => 'delete-place']);

    expect(SavedPlace::count())->toBe(0);
});
