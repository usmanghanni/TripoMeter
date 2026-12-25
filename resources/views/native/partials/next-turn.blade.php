{{--
    The next instruction while navigating.
    @param array $navigation       Navigation::active()
    @param array|null $guidance    Navigation::progress(), null before the first fix
    @param bool $isRerouting
    @param \App\Models\Setting $settings
    @param bool $isHud             white on a solid accent, readable at a glance
--}}
@use('App\Support\Navigation')
@use('App\Icons\Ios')
@use('App\Icons\Android')

@php
    $step = $guidance['next'] ?? null;
    $icon = $step ? Navigation::icon($step) : ['ios' => Ios::LocationNorthFill, 'android' => Android::Navigation];
    $headline = match (true) {
        ! $guidance => 'Waiting for GPS',
        $guidance['has_arrived'] => 'You have arrived',
        $isRerouting => 'Finding a new route',
        $guidance['is_off_route'] => 'Off the route',
        default => Navigation::distanceLabel($guidance['next_in_m'], $settings),
    };
    $detail = match (true) {
        ! $guidance, $guidance['has_arrived'] => $navigation['destination']['name'],
        $guidance['is_off_route'] || $isRerouting => 'Head back, or keep going for a new route',
        $step !== null => Navigation::instruction($step),
        default => 'Continue to '.$navigation['destination']['name'],
    };
    $ink = $isHud ? 'text-theme-on-primary' : 'text-theme-on-surface';
@endphp

<row class="{{ $isHud ? 'w-full rounded-[20] bg-theme-primary p-4' : $ui->hero() }} items-center gap-4" a11y-label="{{ $headline }}. {{ $detail }}">
    <icon :ios="$icon['ios']" :android="$icon['android']" :size="$isHud ? 44 : 32" class="{{ $isHud ? $ink : 'text-theme-primary' }}" />
    <column class="flex-1">
        <text class="{{ $isHud ? 'text-3xl' : 'text-xl' }} font-bold {{ $ink }}">{{ $headline }}</text>
        <text class="{{ $isHud ? 'text-lg' : 'text-sm' }} {{ $ink }}" maxLines="2">{{ $detail }}</text>
    </column>
</row>
