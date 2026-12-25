@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Support\Navigation')
@use('App\Icons\Ios')
@use('App\Icons\Android')

<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        <column class="{{ $ui->card() }} gap-3">
            <outlined-text-input label="Where to?" native:model="query" placeholder="A place, street or 33.68, 73.05" @submit="search" />
            <button variant="primary" :ios-icon="Ios::Magnifyingglass" :android-icon="Android::Search" @press="search" :disabled="$isSearching" class="w-full">{{ $isSearching ? 'Searching…' : 'Search' }}</button>
        </column>

        @if ($error)
            <row class="{{ $ui->notice() }} items-center gap-3">
                <icon :ios="Ios::ExclamationmarkTriangle" :android="Android::Warning" :size="22" class="text-theme-accent" />
                <text class="flex-1 text-sm text-theme-on-surface">{{ $error }}</text>
            </row>
        @endif

        @if ($isPlanning)
            <row class="{{ $ui->card() }} items-center gap-3">
                <activity-indicator />
                <text class="flex-1 text-sm text-theme-on-surface">Planning the way to {{ $destination['name'] }}</text>
            </row>
        @elseif ($route)
            <column class="{{ $ui->hero() }} gap-3">
                <text class="text-xl font-bold text-theme-on-surface">{{ $destination['name'] }}</text>
                <native:trip-map
                    :key="'plan-map'"
                    class="h-[240] w-full"
                    :route="$route['polyline']"
                    :latitude="$this->location['latitude'] ?? null"
                    :longitude="$this->location['longitude'] ?? null"
                    :destination="$destination['latitude'].','.$destination['longitude']"
                    a11y-label="Route to {{ $destination['name'] }}"
                />
                <row class="w-full justify-between">
                    <text class="text-lg font-bold text-theme-on-surface">{{ Navigation::durationLabel($route['duration_s']) }}</text>
                    <text class="text-lg text-theme-on-surface">{{ Navigation::distanceLabel($route['distance_m'], $this->settings) }}</text>
                    <text class="text-lg text-theme-on-surface">arrive {{ $arrival }}</text>
                </row>
                <button variant="primary" size="lg" :ios-icon="Ios::LocationNorthFill" :android-icon="Android::Navigation" @press="start" class="w-full">Start navigation</button>
                <button variant="ghost" @press="clearRoute" class="w-full">Choose another place</button>
                <text class="text-xs text-theme-on-surface-variant">Arrival assumes clear roads; there is no live traffic. Follow road signs over the app.</text>
            </column>
        @elseif ($places !== null)
            @if ($places === [])
                <text class="w-full p-4 text-center text-theme-on-surface-variant">Nothing found. Try a nearby landmark, or add the city.</text>
            @else
                <column class="{{ $ui->card() }} gap-1">
                    @foreach ($places as $index => $place)
                        <row class="w-full items-center gap-3 py-3" @press="choosePlace({{ $index }})" a11y-hint="Plans a route here">
                            <icon :ios="Ios::MappinAndEllipse" :android="Android::Place" :size="24" class="text-theme-primary" />
                            <column class="flex-1">
                                <text class="text-base font-bold text-theme-on-surface">{{ $place['name'] }}</text>
                                <text class="text-sm text-theme-on-surface-variant" maxLines="2">{{ $place['detail'] }}</text>
                            </column>
                        </row>
                    @endforeach
                </column>
            @endif
        @elseif ($recent !== [])
            <column class="{{ $ui->card() }} gap-1">
                <text class="text-base font-bold text-theme-on-surface">Recent places</text>
                @foreach ($recent as $index => $place)
                    <row class="w-full items-center gap-3 py-3" @press="chooseRecent({{ $index }})" a11y-hint="Plans a route here">
                        <icon :ios="Ios::Clock" :android="Android::History" :size="24" class="text-theme-on-surface-variant" />
                        <text class="flex-1 text-base text-theme-on-surface">{{ $place['name'] }}</text>
                    </row>
                @endforeach
            </column>
        @endif

        <text class="w-full text-center text-xs text-theme-on-surface-variant">Places and routes © OpenStreetMap contributors</text>
    </column>
</scroll-view>
