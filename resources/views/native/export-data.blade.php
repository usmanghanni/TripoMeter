@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Support\LocalTime')
@use('App\Icons\Ios')
@use('App\Icons\Android')

<column fill class="{{ $ui->screen() }}">
    <list class="w-full" transparent>
        <column class="w-full gap-4 px-4 pt-4">
            <column class="{{ $ui->hero() }} gap-3">
                <text class="text-xl font-bold text-theme-on-surface">Trips · {{ count($selectedTripIds) }} of {{ $this->trips->count() }} selected</text>
                <text class="text-sm text-theme-on-surface-variant">Saves a backup file with each trip's full route and speed timeline. Keep it in Drive, Files or Downloads and import it on any phone.</text>
                <button
                    variant="primary"
                    size="lg"
                    :ios-icon="Ios::SquareAndArrowUp"
                    :android-icon="Android::FileDownload"
                    @press="export"
                    :disabled="$isSaving"
                    class="w-full"
                >{{ $isSaving ? 'Saving…' : 'Export' }}</button>
            </column>

            <column class="{{ $ui->card() }}">
                <toggle label="Include fuel log and expenses ({{ $this->carLogCount }} {{ str('entry')->plural($this->carLogCount) }})" native:model="includeFuel" :disabled="$this->carLogCount === 0" />
            </column>

            @if ($this->trips->isNotEmpty())
                <row class="w-full gap-2">
                    <button variant="secondary" @press="selectAll" a11y-label="Select all trips" class="flex-1">All</button>
                    <button variant="secondary" @press="selectNone" a11y-label="Select no trips" class="flex-1">None</button>
                </row>
            @endif
        </column>

        @if ($this->trips->isEmpty())
            @include('native.partials.empty', ['ios' => Ios::ListBullet, 'android' => Android::History, 'title' => 'No trips to export', 'detail' => 'Finished trips are listed here so you can choose which to back up.'])
        @else
            <list-section :key="'trips'">
                @foreach ($this->trips as $trip)
                    <list-item
                        :key="$trip->id"
                        headline="{{ $trip->title ?: LocalTime::of($trip->started_at)->format('D j M Y, H:i') }}"
                        supporting="{{ number_format($this->settings->distance($trip->distance_m), 2) }} {{ $this->settings->distanceUnit() }} · {{ $trip->duration_label }}{{ $trip->title ? ' · '.LocalTime::of($trip->started_at)->format('j M Y') : '' }}"
                        :leadingCheckbox="in_array($trip->id, $selectedTripIds, true)"
                        on-leading-change="toggleTrip({{ $trip->id }})"
                        @press="toggleTrip({{ $trip->id }})"
                        a11y-hint="Toggles whether this trip is exported"
                    />
                @endforeach
            </list-section>
        @endif
        <column class="h-6 w-full" />
    </list>
</column>
