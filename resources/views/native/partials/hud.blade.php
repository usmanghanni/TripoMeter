{{--
    HUD: full screen, dark, made to be read from the dashboard. With the map
    on, it fills the screen and the figures sit over its foot; with it off,
    the numbers take everything and a tap anywhere leaves.
    @param \App\NativeComponents\Speedometer $screen
    The figures come from speedometer.blade.php.
--}}
@use('App\Support\Navigation')
@use('App\Support\LocalTime')
@use('App\Icons\Ios')
@use('App\Icons\Android')

@php
    $guidance = $screen->navigation ? $screen->guidance : null;
    $figures = $guidance && ! $guidance['has_arrived']
        ? [
            [Navigation::distanceLabel($guidance['remaining_m'], $screen->settings), 'to go'],
            [Navigation::durationLabel($guidance['remaining_s']), 'left'],
            [LocalTime::of(now()->addSeconds((int) $guidance['remaining_s']))->format('H:i'), 'arrival'],
        ]
        : array_filter([
            [$distance.' '.$distanceUnit, $screen->trip ? 'this trip' : 'trip meter'],
            $screen->trip ? [$screen->trip->duration_label, 'time'] : null,
            [$maxSpeed.' '.$speedUnit, 'top speed'],
        ]);
@endphp

@if ($screen->settings->hud_map)
    <stack fill class="bg-black">
        <native:trip-map
            :key="'hud-map'"
            class="w-full h-full"
            :latitude="$location['latitude'] ?? null"
            :longitude="$location['longitude'] ?? null"
            :heading="$location['heading'] ?? null"
            :trail="$screen->trailLine"
            :route="$screen->navigation['route']['polyline'] ?? ''"
            :destination="$screen->navigation ? $screen->navigation['destination']['latitude'].','.$screen->navigation['destination']['longitude'] : ''"
            :follow="true"
            :interactive="true"
            appearance="dark"
            :inset-top="$screen->navigation ? 150 : 44"
            :inset-bottom="250"
            a11y-label="Map following your position"
        />

        <column fill class="justify-between p-3 safe-area">
            <column class="w-full gap-2">
                @if ($screen->navigation)
                    @include('native.partials.next-turn', ['navigation' => $screen->navigation, 'guidance' => $guidance, 'isRerouting' => $isRerouting, 'settings' => $screen->settings, 'isHud' => true])
                @endif
                @if ($errorMessage)
                    <text class="w-full rounded-[14] bg-black/80 p-3 text-center text-base text-amber-400">{{ $errorMessage }}</text>
                @endif
            </column>

            <column class="w-full gap-3 rounded-[28] border border-white/20 bg-black/80 p-4">
                <row class="w-full items-center justify-between">
                    <row class="items-end gap-2">
                        <text font="{{ $ui->numerals() }}" class="{{ $ui->numeralWeight() }} text-[84] leading-none {{ $isOverLimit ? 'text-red-500' : 'text-white' }}" a11y-label="{{ $speedA11y }}">{{ $speed }}</text>
                        <text class="pb-3 text-lg text-zinc-300">{{ $speedUnit }}</text>
                    </row>
                    <row class="items-center gap-2">
                        <column class="h-16 w-16 items-center justify-center rounded-full border-[6] border-red-600 bg-white" a11y-label="{{ $roadLimitA11y }}">
                            <text class="text-2xl font-bold text-black">{{ $roadLimit ?? '--' }}</text>
                        </column>
                        @if ($personalLimit)
                            <column class="h-12 w-12 items-center justify-center rounded-full border-4 border-amber-500 bg-black" a11y-label="Your alert speed {{ $personalLimit }} {{ $speedUnit }}">
                                <text class="text-base font-bold text-white">{{ $personalLimit }}</text>
                            </column>
                        @endif
                    </row>
                </row>

                <row class="w-full justify-between">
                    @foreach ($figures as [$value, $label])
                        <column class="flex-1 items-center">
                            <text class="text-xl font-bold text-white">{{ $value }}</text>
                            <text class="text-sm text-zinc-300">{{ $label }}</text>
                        </column>
                    @endforeach
                </row>

                <row class="w-full items-center justify-between gap-2">
                    <row class="flex-1 h-12 items-center justify-center rounded-full bg-white/15" @press="toggleHud" a11y-label="Exit HUD">
                        <text class="text-base font-bold text-white">Exit</text>
                    </row>
                    <row class="flex-1 h-12 items-center justify-center rounded-full bg-white/15" @press="toggleHudMap" a11y-label="Hide the map and show large numbers">
                        <text class="text-base font-bold text-white">Numbers</text>
                    </row>
                    @if ($screen->navigation)
                        <row class="flex-1 h-12 items-center justify-center rounded-full bg-red-600" @press="stopNavigation" a11y-label="Stop navigation">
                            <text class="text-base font-bold text-white">End route</text>
                        </row>
                    @else
                        <row class="flex-1 h-12 items-center justify-center rounded-full bg-theme-primary" @press="openNavigate" a11y-label="Choose a destination">
                            <text class="text-base font-bold text-theme-on-primary">Navigate</text>
                        </row>
                    @endif
                </row>
            </column>
        </column>
    </stack>
@else
    <column fill class="items-center justify-center gap-5 bg-black px-6 safe-area" @press="toggleHud" a11y-label="Head-up display" a11y-hint="Tap to exit">
        @if ($screen->navigation)
            @include('native.partials.next-turn', ['navigation' => $screen->navigation, 'guidance' => $guidance, 'isRerouting' => $isRerouting, 'settings' => $screen->settings, 'isHud' => true])
        @endif

        <column class="items-center">
            <text font="{{ $ui->numerals() }}" class="{{ $ui->numeralWeight() }} text-[128] leading-none {{ $isOverLimit ? 'text-red-500' : 'text-white' }}" a11y-label="{{ $speedA11y }}">{{ $speed }}</text>
            <text class="text-2xl text-zinc-300">{{ $speedUnit }}</text>
        </column>

        <row class="w-full items-center justify-center gap-8">
            <column class="h-20 w-20 items-center justify-center rounded-full border-[6] border-red-600 bg-white" a11y-label="{{ $roadLimitA11y }}">
                <text class="text-3xl font-bold text-black">{{ $roadLimit ?? '--' }}</text>
            </column>
            @if ($personalLimit)
                <column class="h-20 w-20 items-center justify-center rounded-full border-[6] border-amber-500 bg-black" a11y-label="Your alert speed {{ $personalLimit }} {{ $speedUnit }}">
                    <text class="text-3xl font-bold text-white">{{ $personalLimit }}</text>
                </column>
            @endif
        </row>

        <row class="w-full justify-between">
            @foreach ($figures as [$value, $label])
                <column class="flex-1 items-center">
                    <text class="text-2xl font-bold text-white">{{ $value }}</text>
                    <text class="text-base text-zinc-300">{{ $label }}</text>
                </column>
            @endforeach
        </row>

        @if ($errorMessage)
            <text class="text-center text-lg text-amber-400">{{ $errorMessage }}</text>
        @endif

        {{-- No room for both on a small phone; directions matter more. --}}
        @if (! $screen->navigation)
            @include('native.partials.now-playing', ['nowPlaying' => $nowPlaying, 'isHud' => true, 'isAndroid' => ! $screen->isIos])
        @endif

        <button variant="secondary" :ios-icon="Ios::Map" :android-icon="Android::Map" @press="toggleHudMap" a11y-hint="Shows the map in the HUD">Show map</button>
        <text class="text-sm text-zinc-400">Tap anywhere to exit</text>
    </column>
@endif
