<?php

use App\Support\TripMeter;

it('adds distance only while moving and ignores inaccurate fixes', function () {
    TripMeter::reset();

    TripMeter::record(0.0, 0.0, 5, 10.0);
    TripMeter::record(0.001, 0.0, 5, 10.0); // ~111 m moving
    TripMeter::record(0.0011, 0.0, 5, 0.1); // jitter while parked
    TripMeter::record(0.5, 0.0, 200, 30.0); // inaccurate, ignored entirely

    $state = TripMeter::state();

    expect($state['meters'])->toEqualWithDelta(111.2, 0.5)
        ->and($state['max_mps'])->toBe(10.0)
        ->and($state['last'])->toMatchArray(['latitude' => 0.0011, 'longitude' => 0.0]);

    TripMeter::reset();
    expect(TripMeter::state()['meters'])->toBe(0.0);
});

it('does not count the distance covered while the screen was closed', function () {
    TripMeter::reset();
    TripMeter::record(0.0, 0.0, 5, 15.0);

    $this->travel(30)->minutes();
    TripMeter::record(1.0, 0.0, 5, 15.0); // ~111 km away
    $this->travel(1)->seconds();

    expect(TripMeter::record(1.001, 0.0, 5, 15.0)['meters'])->toEqualWithDelta(111.2, 0.5);
});
