@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Icons\Ios')
@use('App\Icons\Android')
@use('App\Support\LocalTime')
@use('App\Support\TripTimeline')

<column fill class="{{ $ui->screen() }}">
    <list class="w-full" transparent>
        <column class="w-full gap-3 px-4 pt-4">
            @include('native.partials.vehicle-switcher', ['vehicles' => $this->vehicles, 'currentVehicle' => $this->currentVehicle])

            @if ($this->trips->isNotEmpty())
                <column class="{{ $ui->hero() }} gap-1">
                    <text class="text-sm text-theme-on-surface-variant">This week</text>
                    <text font="{{ $ui->numerals() }}" class="{{ $ui->numeralWeight() }} text-4xl text-theme-on-surface">{{ number_format($this->settings->distance($this->week['meters']), 1) }} {{ $this->settings->distanceUnit() }}</text>
                    <text class="text-sm text-theme-on-surface-variant">{{ $this->week['count'] }} {{ str('trip')->plural($this->week['count']) }}{{ $this->week['seconds'] > 0 ? ', '.TripTimeline::shortDuration($this->week['seconds']).' on the road' : '' }}</text>
                </column>
            @endif
        </column>

        @if ($this->trips->isEmpty())
            <column class="w-full items-center gap-2 px-8 py-16">
                <text class="text-center text-xl font-bold text-theme-on-surface">No trips yet</text>
                <text class="text-center text-theme-on-surface-variant">Tap Start trip on the Speed tab before your next drive, and it will show up here with its map.</text>
            </column>
        @endif

        @foreach ($this->tripsByDay as $date => $trips)
            <list-section :key="$date" header="{{ $this->dayLabel($date) }} · {{ number_format($this->settings->distance($trips->sum('distance_m')), 1) }} {{ $this->settings->distanceUnit() }}">
                @foreach ($trips as $trip)
                    <list-item
                        :key="$trip->id"
                        :leadingIconIos="Ios::CarFill"
                        :leadingIconAndroid="Android::DirectionsCar"
                        leadingIconColor="{{ $accent }}"
                        headline="{{ $trip->title ?: LocalTime::of($trip->started_at)->format('H:i').' – '.LocalTime::of($trip->ended_at)->format('H:i') }}"
                        supporting="{{ $trip->title ? LocalTime::of($trip->started_at)->format('H:i').' · ' : '' }}{{ TripTimeline::shortDuration((int) $trip->started_at->diffInSeconds($trip->ended_at)) }} · avg {{ number_format($this->settings->speed($trip->average_speed_mps), 0) }}, max {{ number_format($this->settings->speed($trip->max_speed_mps), 0) }} {{ $this->settings->speedUnit() }}"
                        trailingText="{{ number_format($this->settings->distance($trip->distance_m), 2) }} {{ $this->settings->distanceUnit() }}"
                        on-swipe-delete="deleteTrip({{ $trip->id }})"
                        @press="openTrip({{ $trip->id }})"
                        a11y-hint="Opens trip details. Swipe left to delete"
                    />
                @endforeach
            </list-section>
        @endforeach
        <column class="h-6 w-full" />
    </list>
</column>
