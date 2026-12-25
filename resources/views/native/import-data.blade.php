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
                @if ($filePath === null)
                    <text class="text-xl font-bold text-theme-on-surface">Bring back a backup</text>
                    <text class="text-sm text-theme-on-surface-variant">Open a {{ config('app.name') }} backup (.json) to choose which trips and fill-ups to bring in. Anything already on this phone is skipped.</text>
                @else
                    <text class="text-xl font-bold text-theme-on-surface">{{ $fileName ?: 'Backup' }}</text>
                    <text class="text-sm text-theme-on-surface-variant">{{ count($fileTrips) }} {{ str('trip')->plural(count($fileTrips)) }}, {{ $carLogCount }} fuel and expense {{ str('entry')->plural($carLogCount) }}</text>
                    <button variant="primary" size="lg" @press="import" class="w-full">Import</button>
                @endif

                <button variant="{{ $filePath === null ? 'primary' : 'ghost' }}" :ios-icon="Ios::ArrowDownDoc" :android-icon="Android::FileUpload" @press="chooseFile" class="w-full">
                    {{ $filePath === null ? 'Choose backup file' : 'Choose another file' }}
                </button>
            </column>

            @if ($error)
                <row class="{{ $ui->notice() }} items-center gap-3">
                    <icon :ios="Ios::ExclamationmarkTriangle" :android="Android::Warning" :size="22" class="text-theme-destructive" />
                    <text class="flex-1 text-sm text-theme-on-surface">{{ $error }}</text>
                </row>
            @endif

            @if ($filePath !== null && $carLogCount > 0)
                <column class="{{ $ui->card() }}">
                    <toggle
                        label="{{ $newCarLogCount > 0 ? "Import fuel log and expenses ({$newCarLogCount} new)" : 'Fuel log and expenses already imported' }}"
                        native:model="includeFuel"
                        :disabled="$newCarLogCount === 0"
                    />
                </column>
            @endif

            @if ($filePath !== null && $fileTrips !== [])
                <row class="w-full items-center gap-2">
                    <text class="flex-1 text-base font-bold text-theme-on-surface">Trips · {{ count($selectedIndexes) }} selected</text>
                    <button variant="secondary" @press="selectAll" a11y-label="Select all trips">All</button>
                    <button variant="secondary" @press="selectNone" a11y-label="Select no trips">None</button>
                </row>
            @endif
        </column>

        @if ($fileTrips !== [])
            <list-section :key="'trips'">
                @foreach ($fileTrips as $trip)
                    <list-item
                        :key="$trip['index']"
                        headline="{{ $trip['title'] ?: LocalTime::of(\Illuminate\Support\Carbon::parse($trip['started_at']))->format('D j M Y, H:i') }}"
                        supporting="{{ number_format($this->settings->distance($trip['distance_m']), 2) }} {{ $this->settings->distanceUnit() }} · {{ $trip['points'] }} points{{ $trip['exists'] ? ' · already on this phone' : '' }}"
                        :leadingCheckbox="$trip['exists'] || in_array($trip['index'], $selectedIndexes, true)"
                        on-leading-change="toggleTrip({{ $trip['index'] }})"
                        @press="toggleTrip({{ $trip['index'] }})"
                        :disabled="$trip['exists']"
                        a11y-hint="{{ $trip['exists'] ? 'Already imported' : 'Toggles whether this trip is imported' }}"
                    />
                @endforeach
            </list-section>
        @endif
        <column class="h-6 w-full" />
    </list>
</column>
