@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Support\LocalTime')
@use('App\Icons\Ios')
@use('App\Icons\Android')

@php
    $speed = number_format($this->settings->speed($speedMps), 0);
    $speedUnit = $this->settings->speedUnit();
    $distanceUnit = $this->settings->distanceUnit();
    $roadLimit = $roadLimitKmh ? $this->settings->fromKmh($roadLimitKmh) : null;
    $distance = number_format($this->settings->distance($this->trip ? $this->trip->distance_m : $this->tripMeter['meters']), $this->trip ? 2 : 1);
    $maxSpeed = number_format($this->settings->speed($this->trip ? $this->trip->max_speed_mps : $this->tripMeter['max_mps']), 0);
    $speedA11y = "{$speed} {$speedUnit}".($isOverLimit ? ', over limit' : '');
    $roadLimitA11y = $roadLimit ? "Road speed limit {$roadLimit} {$speedUnit}" : 'Road speed limit unknown';
    $personalLimit = $this->settings->speed_limit_kmh > 0 ? $this->settings->fromKmh($this->settings->speed_limit_kmh) : null;
    $alertLabel = collect([
        $personalLimit ? "above {$personalLimit} {$speedUnit}" : null,
        $this->settings->road_limit_alerts ? 'above road limit' : null,
    ])->filter()->implode(' or ');
    $errorMessage = match ($error) {
        null => null,
        'permission_required' => 'Allow location access to see your speed.',
        'permission_denied' => 'Location access is off. Turn it on for '.config('app.name').' in your phone\'s settings.',
        default => $error,
    };
@endphp

@if ($isHudMode)
    @include('native.partials.hud', ['screen' => $this])
@elseif ($isLandscape)
    {{-- On its side: the dial and trip button stay put, the rest scrolls beside them. --}}
    <row fill class="{{ $ui->screen() }} items-stretch gap-5 px-5">
        <column class="h-full w-[300] items-center justify-center gap-1 py-2">
            @include('native.partials.dial', ['screen' => $this, 'dialSize' => 190])
            @include('native.partials.trip-button', ['screen' => $this])
        </column>
        <scroll-view class="h-full flex-1">
            <column class="w-full items-center gap-3 py-3">
                @include('native.partials.drive-vehicle', ['screen' => $this])
                @include('native.partials.drive-cards', ['screen' => $this])
            </column>
        </scroll-view>
    </row>
@else
    <column fill class="{{ $ui->screen() }}">
        <scroll-view class="w-full flex-1">
            <column class="w-full items-center gap-4 px-5 pb-6 pt-3">
                @include('native.partials.drive-vehicle', ['screen' => $this])
                @include('native.partials.dial', ['screen' => $this, 'dialSize' => 280])
                @include('native.partials.drive-cards', ['screen' => $this])
            </column>
        </scroll-view>

        {{-- Always in reach, whatever the screen shows above. --}}
        <column class="w-full px-5 pb-4 pt-2">
            @include('native.partials.trip-button', ['screen' => $this])
        </column>
    </column>
@endif
