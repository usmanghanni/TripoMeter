@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Support\LocalTime')
<scroll-view fill class="{{ $ui->screen() }}">
    @if ($this->trip)
        <column class="w-full gap-4 px-5 py-4">
            <text class="text-sm text-theme-on-surface-variant">
                {{ LocalTime::of($this->trip->started_at)->format('D j M Y, H:i') }}{{ $this->trip->ended_at ? ' – '.LocalTime::of($this->trip->ended_at)->format('H:i') : ' · recording' }}
            </text>

            @if ($this->timeline->hasRoute())
                <column class="{{ $ui->card() }} items-center gap-3">
                    <text class="w-full text-base font-bold text-theme-on-surface">Route by speed</text>
                    <native:trip-map
                        :key="'trip-map'"
                        class="h-[300] {{ $ui->media() }}"
                        :segments="$this->mapSegments"
                        :interactive="true"
                        :embedded="true"
                        a11y-label="Map of the route, coloured by speed. Pinch to zoom"
                    />
                    <text class="w-full text-xs text-theme-on-surface-variant">Pinch to zoom, move the map with two fingers.</text>
                    <row class="w-full gap-2">
                        <button variant="secondary" @press="openMap" class="flex-1">Full screen</button>
                        <button variant="ghost" @press="openRouteInMaps" a11y-hint="Opens the route in Google Maps" class="flex-1">Google Maps</button>
                    </row>
                </column>
            @endif

            <row class="w-full gap-3">
                <column class="{{ $ui->tile() }}">
                    <text class="text-xs text-theme-on-surface-variant">Distance</text>
                    <text class="text-xl font-bold text-theme-on-surface">{{ number_format($this->settings->distance($this->trip->distance_m), 2) }} {{ $this->settings->distanceUnit() }}</text>
                </column>
                <column class="{{ $ui->tile() }}">
                    <text class="text-xs text-theme-on-surface-variant">Duration</text>
                    <text class="text-xl font-bold text-theme-on-surface">{{ $this->trip->duration_label }}</text>
                </column>
            </row>
            <row class="w-full gap-3">
                <column class="{{ $ui->tile() }}">
                    <text class="text-xs text-theme-on-surface-variant">Average</text>
                    <text class="text-xl font-bold text-theme-on-surface">{{ number_format($this->settings->speed($this->trip->average_speed_mps), 0) }} {{ $this->settings->speedUnit() }}</text>
                </column>
                <column class="{{ $ui->tile() }}">
                    <text class="text-xs text-theme-on-surface-variant">Top speed</text>
                    <text class="text-xl font-bold text-theme-on-surface">{{ number_format($this->settings->speed($this->trip->max_speed_mps), 0) }} {{ $this->settings->speedUnit() }}</text>
                </column>
            </row>

            @if ($this->timeline->hasRoute())
                @php
                    $speedBars = $this->timeline->speedBars();
                    $secondsByBand = $this->timeline->secondsByBand();
                    $movingSeconds = max(1, array_sum($secondsByBand));
                    $speedUnit = $this->settings->speedUnit();
                    $distanceUnit = $this->settings->distanceUnit();
                @endphp

                <column class="{{ $ui->card() }} gap-2" a11y-label="Average speed over time bar chart">
                    <text class="text-base font-bold text-theme-on-surface">Speed over time</text>
                    <row class="w-full h-[{{ \App\Support\TripTimeline::CHART_HEIGHT }}] items-end gap-[2]">
                        @foreach ($speedBars as $bar)
                            <column class="flex-1 h-[{{ max($bar['height'], 1) }}] rounded-t-sm {{ $bar['height'] > 0 ? $bar['color'] : 'bg-theme-outline' }}" a11y-label="{{ $bar['a11y'] }}" />
                        @endforeach
                    </row>
                    <row class="w-full justify-between">
                        <text class="text-[10] text-theme-on-surface-variant">{{ $speedBars[0]['label'] }}</text>
                        <text class="text-[10] text-theme-on-surface-variant">{{ $speedBars[array_key_last($speedBars)]['label'] }}</text>
                    </row>
                </column>

                <column class="{{ $ui->card() }} gap-2">
                    <text class="text-base font-bold text-theme-on-surface">Time at each speed</text>
                    @foreach ($this->timeline->legend() as $entry)
                        <row class="w-full items-center gap-3">
                            <circle :width="12" :height="12" class="{{ $entry['color'] }}" />
                            <column class="flex-1">
                                <text class="text-sm text-theme-on-surface">{{ $entry['label'] }}</text>
                                <text class="text-xs text-theme-on-surface-variant">{{ $entry['range'] }}</text>
                            </column>
                            <text class="text-sm text-theme-on-surface">{{ \App\Support\TripTimeline::shortDuration($secondsByBand[$entry['band']]) }} · {{ round($secondsByBand[$entry['band']] / $movingSeconds * 100) }}%</text>
                        </row>
                    @endforeach
                </column>

                <column class="{{ $ui->card() }} gap-1">
                    <text class="text-base font-bold text-theme-on-surface">Timeline</text>
                    <text class="text-xs text-theme-on-surface-variant">Tap a stretch to see where it was on a map.</text>
                    @foreach ($this->timeline->segments() as $index => $segment)
                        <row
                            class="w-full items-center gap-3 py-2"
                            @press="openSegment({{ $index }})"
                            a11y-label="{{ $segment['from'] }} to {{ $segment['to'] }}, {{ \App\Support\TripTimeline::BAND_LABELS[$segment['band']] }}, average {{ number_format($segment['average']) }} {{ $speedUnit }}"
                            a11y-hint="Opens this spot in Google Maps"
                        >
                            <column class="w-[6] h-[36] rounded-full {{ $segment['color'] }}" />
                            <column class="flex-1">
                                <text class="text-sm font-bold text-theme-on-surface">{{ $segment['from'] }} – {{ $segment['to'] }}</text>
                                <text class="text-xs text-theme-on-surface-variant">{{ number_format($segment['distance'], 2) }} {{ $distanceUnit }} · max {{ number_format($segment['max']) }} {{ $speedUnit }}</text>
                            </column>
                            <text class="text-base font-bold text-theme-on-surface">{{ number_format($segment['average']) }}</text>
                            <text class="text-xs text-theme-on-surface-variant">{{ $speedUnit }}</text>
                        </row>
                    @endforeach
                </column>
            @endif

            <column class="{{ $ui->card() }} gap-3">
                <text class="text-base font-bold text-theme-on-surface">Title and notes</text>
                <outlined-text-input label="Title" native:model="title" placeholder="e.g. Office commute" />
                <outlined-text-input label="Notes" native:model="notes" multiline :minLines="3" />
            </column>

            <button variant="primary" size="lg" @press="save" class="w-full">Save</button>
            <button variant="destructive" @press="confirmDelete" class="w-full">Delete trip</button>
        </column>
    @endif
</scroll-view>
