<?php

use App\Models\FuelFill;
use App\Models\Trip;
use App\NativeComponents\FuelFillForm;
use App\NativeComponents\TripDetail;
use App\NativeComponents\TripList;
use App\Support\LocalTime;
use App\Support\Odometer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\Testing\Native;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->bridge = Native::fakeBridge()->respondTo('SpeedTracker.TimeZone', ['id' => 'Asia/Karachi']);
    LocalTime::useDeviceZone();

    // 02:30 on 16 October in Karachi (UTC+5), still the 15th in UTC.
    $this->travelTo('2026-10-15 21:30:00');
});

it('keeps the configured zone when the build cannot tell or names an unknown one', function (mixed $response) {
    config(['app.display_timezone' => 'UTC']);
    $this->bridge->respondTo('SpeedTracker.TimeZone', $response);

    LocalTime::useDeviceZone();

    expect(LocalTime::zone())->toBe('UTC');
})->with([[[]], [['id' => 'Not/AZone']]]);

it('shows trip times on the phone clock without changing what is stored', function () {
    $trip = Trip::factory()->create(['started_at' => '2026-10-15 20:00:00', 'ended_at' => '2026-10-15 20:30:00']);

    Native::test(TripList::class)->assertElement('list_section', fn (array $node) => str_starts_with($node['props']['header'], 'Today'))->assertSee('01:00 – 01:30');
    Native::test(TripDetail::class, ['id' => $trip->id])->assertSee('Fri 16 Oct 2026, 01:00 – 01:30');

    expect($trip->fresh()->started_at->toDateTimeString())->toBe('2026-10-15 20:00:00');
});

it('uses the phone date for new entries and accepts it', function () {
    Native::test(FuelFillForm::class)
        ->assertSet('filledOn', '2026-10-16')
        ->set('odometer', '1000')
        ->set('liters', '20')
        ->tap('Save');

    expect(FuelFill::sole()->filled_on->toDateString())->toBe('2026-10-16');
});

it('counts a trip on the day it was driven locally', function () {
    Trip::factory()->create(['started_at' => '2026-10-15 20:00:00', 'distance_m' => 5000]);
    Trip::factory()->create(['started_at' => '2026-10-15 10:00:00', 'distance_m' => 3000]);

    $days = Trip::distanceByPeriod('daily');

    expect($days[13])->toBe(['label' => '16', 'meters' => 5000.0])
        ->and($days[12])->toBe(['label' => '15', 'meters' => 3000.0]);
});

it('counts driving from local midnight for a reading logged on a later day', function () {
    FuelFill::factory()->create(['filled_on' => '2026-10-15', 'odometer_km' => 1000]);
    Trip::factory()->create(['started_at' => '2026-10-14 18:59:00', 'distance_m' => 1000]); // 23:59 on the 14th
    Trip::factory()->create(['started_at' => '2026-10-14 19:01:00', 'distance_m' => 2000]); // 00:01 on the 15th

    expect(Odometer::current()['km'])->toBe(1002.0);
});
