<?php

namespace App\SpeedTracker\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * How a download from SpeedTracker::downloadUpdate(), or the install after
 * it, is going.
 */
class UpdateProgress
{
    use Dispatchable;

    /**
     * @param  'downloading'|'ready'|'failed'  $state
     * @param  int  $percent  0-100 while downloading
     */
    public function __construct(
        public string $state,
        public string $version = '',
        public int $percent = 0,
        public ?string $error = null,
    ) {}
}
