<?php

namespace App\SpeedTracker\Components;

use Native\Mobile\Edge\Components\Native\NativeBladeComponent;

class SpeedDial extends NativeBladeComponent
{
    protected bool $isSelfClosing = true;

    protected function elementType(): string
    {
        return 'speed_dial';
    }
}
