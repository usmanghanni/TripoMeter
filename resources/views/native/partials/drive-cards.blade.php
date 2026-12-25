{{--
    Everything on the Speed screen besides the dial and the trip button.
    @param \App\NativeComponents\Speedometer $screen
    Other variables come from speedometer.blade.php.
--}}
@use('App\Support\LocalTime')
@use('App\Icons\Ios')
@use('App\Icons\Android')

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

@if ($screen->navigation)
    @include('native.partials.next-turn', ['navigation' => $screen->navigation, 'guidance' => $guidance, 'isRerouting' => $isRerouting, 'settings' => $screen->settings, 'isHud' => false])
@endif

<row class="w-full gap-2">
    <button variant="secondary" :ios-icon="Ios::ArrowUpLeftAndArrowDownRight" :android-icon="Android::Fullscreen" @press="toggleHud" a11y-label="HUD mode" a11y-hint="Shows the map and your speed full screen" class="flex-1">HUD</button>
    @if ($screen->navigation)
        <button variant="ghost" :ios-icon="Ios::Xmark" :android-icon="Android::Close" @press="stopNavigation" class="flex-1">End route</button>
    @else
        <button variant="secondary" :ios-icon="Ios::LocationNorthFill" :android-icon="Android::Navigation" @press="openNavigate" a11y-hint="Find a place and get directions" class="flex-1">Navigate</button>
    @endif
</row>

@if (! $screen->navigation && $screen->shortcuts->isNotEmpty())
    <row class="w-full gap-2">
        @foreach ($screen->shortcuts as $place)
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
            <text class="text-xs text-theme-on-surface">About {{ number_format($screen->settings->distance($fuelForecast['remaining_km'] * 1000)) }} {{ $distanceUnit }} left on this tank, from your fuel history.</text>
        </column>
    </row>
@endif

@if ($oilChangeNotice)
    <row class="{{ $ui->notice() }} items-center gap-3" @press="openExpenses" a11y-hint="Opens expenses">
        <icon :ios="Ios::WrenchAndScrewdriverFill" :android="Android::OilBarrel" :size="24" class="text-theme-accent" />
        <text class="flex-1 text-sm font-bold text-theme-on-surface">{{ $oilChangeNotice }}</text>
    </row>
@endif

@if ($screen->trip)
    <row class="w-full gap-3">
        @include('native.partials.stat', ['label' => 'Distance', 'value' => $distance, 'unit' => $distanceUnit])
        @include('native.partials.stat', ['label' => 'Time', 'value' => $screen->trip->duration_label, 'unit' => 'h:m:s'])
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
        <text class="text-xs text-theme-on-surface-variant">Since {{ LocalTime::of(\Illuminate\Support\Carbon::createFromTimestamp($screen->tripMeter['since']))->format('j M, H:i') }}</text>
    </column>
@endif

@if ($update && ! $screen->trip)
    @include('native.partials.update', ['update' => $update, 'updateState' => $updateState, 'updatePercent' => $updatePercent, 'updateError' => $updateError, 'canDismiss' => true])
@endif

@include('native.partials.now-playing', ['nowPlaying' => $nowPlaying, 'isHud' => false, 'isAndroid' => ! $screen->isIos])
