<?php

use App\Models\Trip;
use App\NativeComponents\TripList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\Testing\Native;

uses(RefreshDatabase::class);

it('lists finished trips and deletes them', function () {
    $finished = Trip::factory()->create(['ended_at' => now(), 'distance_m' => 12_340]);
    $active = Trip::factory()->create();

    Native::test(TripList::class)
        ->assertSee('12.34 km')
        ->call('deleteTrip', $finished->id)
        ->call('deleteTrip', $active->id)
        ->assertSee('No trips yet');

    expect(Trip::find($finished->id))->toBeNull()
        ->and(Trip::find($active->id))->not->toBeNull();
});

it('shows when a titled trip was driven', function () {
    Trip::factory()->create(['title' => 'Auto-recorded trip', 'started_at' => '2026-10-12 08:15:00', 'ended_at' => '2026-10-12 08:45:00']);

    Native::test(TripList::class)->assertElement('list_section', fn (array $node) => str_starts_with($node['props']['header'], 'Mon 12 Oct'))->assertSee('08:15');
});

it('keeps counting hours in trips longer than a day', function () {
    $trip = Trip::factory()->create(['started_at' => '2026-10-12 08:00:00', 'ended_at' => '2026-10-13 14:05:09']);

    expect($trip->duration_label)->toBe('30:05:09');
});
