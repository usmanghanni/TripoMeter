<?php

namespace App\SpeedTracker\Components;

use Native\Mobile\Edge\Components\Native\NativeBladeComponent;

class TripMap extends NativeBladeComponent
{
    protected bool $isSelfClosing = true;

    protected function elementType(): string
    {
        return 'trip_map';
    }
}
