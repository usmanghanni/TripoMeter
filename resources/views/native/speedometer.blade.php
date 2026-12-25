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
@else
    <column fill class="{{ $ui->screen() }}">
        <scroll-view class="w-full flex-1">
            <column class="w-full items-center gap-4 px-5 pb-6 pt-3">
                {{-- Trips are recorded for the current vehicle, so pick it before starting. --}}
                @if ($this->trip)
                    @if ($this->vehicles->count() > 1)
                        <text class="text-sm text-theme-on-surface-variant">Recording for {{ $this->trip->vehicle?->name }}</text>
                    @endif
                @else
                    @include('native.partials.vehicle-switcher', ['vehicles' => $this->vehicles, 'currentVehicle' => $this->currentVehicle])
                @endif

                <stack class="h-[280] w-[280]">
                    <native:speed-dial
                        class="h-[280] w-[280]"
                        :value="$this->dial['value']"
                        :limit="$this->dial['limit']"
                        :over="$isOverLimit"
                        :stroke="$ui->dialStroke()"
                    />
                    <column class="items-center">
                        <text font="{{ $ui->numerals() }}" class="text-8xl leading-none {{ $ui->numeralWeight() }} {{ $isOverLimit ? 'text-theme-destructive' : 'text-theme-on-surface' }}" a11y-label="{{ $speedA11y }}">{{ $speed }}</text>
                        <text class="text-lg text-theme-on-surface-variant">{{ $speedUnit }}</text>
                    </column>
                </stack>

                <row class="{{ $ui->card() }} items-center gap-3">
                    <column class="h-14 w-14 items-center justify-center rounded-full border-4 border-red-600 bg-white" a11y-label="{{ $roadLimitA11y }}">
                        <text class="text-lg font-bold text-black">{{ $roadLimit ?? '--' }}</text>
                    </column>
                    <column class="flex-1">
                        <text class="text-sm font-bold text-theme-on-surface">Road limit</text>
                        <text class="text-xs text-theme-on-surface-variant">{{ $alertLabel !== '' ? 'Alerts '.$alertLabel : 'Speed alerts are off. Turn them on in Settings.' }}</text>
                    </column>
                    <column class="items-center" a11y-label="{{ $personalLimit ? "Your alert speed {$personalLimit} {$speedUnit}" : 'Your alert speed is off' }}">
                        <text class="text-lg font-bold text-theme-on-surface">{{ $personalLimit ?? 'Off' }}</text>
                        <text class="text-xs text-theme-on-surface-variant">My alert</text>
                    </column>
                </row>

                @if ($this->navigation)
                    @include('native.partials.next-turn', ['navigation' => $this->navigation, 'guidance' => $guidance, 'isRerouting' => $isRerouting, 'settings' => $this->settings, 'isHud' => false])
                @endif

                <row class="w-full gap-2">
                    <button variant="secondary" :ios-icon="Ios::ArrowUpLeftAndArrowDownRight" :android-icon="Android::Fullscreen" @press="toggleHud" a11y-label="HUD mode" a11y-hint="Shows the map and your speed full screen" class="flex-1">HUD</button>
                    @if ($this->navigation)
                        <button variant="ghost" :ios-icon="Ios::Xmark" :android-icon="Android::Close" @press="stopNavigation" class="flex-1">End route</button>
                    @else
                        <button variant="secondary" :ios-icon="Ios::LocationNorthFill" :android-icon="Android::Navigation" @press="openNavigate" a11y-hint="Find a place and get directions" class="flex-1">Navigate</button>
                    @endif
                </row>

                @if (! $this->navigation && $this->shortcuts->isNotEmpty())
                    <row class="w-full gap-2">
                        @foreach ($this->shortcuts as $place)
                            <button variant="secondary" :ios-icon="\App\Models\SavedPlace::icon($place->kind)['ios']" :android-icon="\App\Models\SavedPlace::icon($place->kind)['android']" @press="goToPlace({{ $place->id }})" a11y-label="Navigate to {{ $place->title }}" class="flex-1">{{ $place->title }}</button>
                        @endforeach
                    </row>
                @endif

                @if ($errorMessage)
                    <row class="{{ $ui->notice() }} items-center gap-3">
                        <icon :ios="Ios::ExclamationmarkTriangle" :android="Android::Warning" :size="22" class="text-theme-destructive" />
                        <text class="flex-1 text-sm text-theme-on-surface">{{ $errorMessage }}</text>
                    </row>
                @endif

                @if ($fuelForecast && $fuelForecast['is_low'])
                    <row class="{{ $ui->notice() }} items-center gap-3" a11y-label="Fuel likely low">
                        <icon :ios="Ios::FuelpumpExclamationmarkFill" :android="Android::LocalGasStation" :size="24" class="text-theme-accent" />
                        <column class="flex-1">
                            <text class="text-sm font-bold text-theme-on-surface">Time to refuel</text>
                            <text class="text-xs text-theme-on-surface">About {{ number_format($this->settings->distance($fuelForecast['remaining_km'] * 1000)) }} {{ $distanceUnit }} left on this tank, from your fuel history.</text>
                        </column>
                    </row>
                @endif

                @if ($oilChangeNotice)
                    <row class="{{ $ui->notice() }} items-center gap-3" @press="openExpenses" a11y-hint="Opens expenses">
                        <icon :ios="Ios::WrenchAndScrewdriverFill" :android="Android::OilBarrel" :size="24" class="text-theme-accent" />
                        <text class="flex-1 text-sm font-bold text-theme-on-surface">{{ $oilChangeNotice }}</text>
                    </row>
                @endif

                @if ($this->trip)
                    <row class="w-full gap-3">
                        @include('native.partials.stat', ['label' => 'Distance', 'value' => $distance, 'unit' => $distanceUnit])
                        @include('native.partials.stat', ['label' => 'Time', 'value' => $this->trip->duration_label, 'unit' => 'h:m:s'])
                        @include('native.partials.stat', ['label' => 'Top speed', 'value' => $maxSpeed, 'unit' => $speedUnit])
                    </row>
                @else
                    <column class="{{ $ui->card() }} gap-2">
                        <row class="w-full items-center justify-between">
                            <text class="text-base font-bold text-theme-on-surface">Trip meter</text>
                            <button variant="ghost" :ios-icon="Ios::ArrowCounterclockwise" :android-icon="Android::RestartAlt" @press="resetTripMeter" a11y-label="Reset trip meter">Reset</button>
                        </row>
                        <row class="w-full items-end justify-between">
                            <text class="text-3xl font-bold text-theme-on-surface">{{ $distance }} {{ $distanceUnit }}</text>
                            <text class="text-sm text-theme-on-surface-variant">top {{ $maxSpeed }} {{ $speedUnit }}</text>
                        </row>
                        <text class="text-xs text-theme-on-surface-variant">Since {{ LocalTime::of(\Illuminate\Support\Carbon::createFromTimestamp($this->tripMeter['since']))->format('j M, H:i') }}</text>
                    </column>
                @endif

                @if ($update && ! $this->trip)
                    @include('native.partials.update', ['update' => $update, 'updateState' => $updateState, 'updatePercent' => $updatePercent, 'updateError' => $updateError, 'canDismiss' => true])
                @endif

                @include('native.partials.now-playing', ['nowPlaying' => $nowPlaying, 'isHud' => false, 'isAndroid' => ! $this->isIos])
            </column>
        </scroll-view>

        {{-- Always in reach, whatever the screen shows above. --}}
        <column class="w-full px-5 pb-4 pt-2">
            @if ($this->trip)
                <button variant="destructive" size="lg" :ios-icon="Ios::StopFill" :android-icon="Android::Stop" @press="stopTrip" class="w-full">Stop trip</button>
            @else
                <button variant="primary" size="lg" :ios-icon="Ios::PlayFill" :android-icon="Android::PlayArrow" @press="startTrip" class="w-full">Start trip</button>
            @endif
        </column>
    </column>
@endif
