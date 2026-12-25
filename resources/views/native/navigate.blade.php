@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Support\Navigation')
@use('App\Icons\Ios')
@use('App\Icons\Android')

<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        @if ($savingAs)
            <column class="{{ $ui->hero() }} gap-3">
                <text class="text-xl font-bold text-theme-on-surface">{{ $savingAs === 'other' ? 'Save a place' : 'Set your '.$savingAs }}</text>
                <text class="text-sm text-theme-on-surface-variant">Search for it below and tap the result, or save where you are now.</text>
                <row class="w-full gap-2">
                    <button variant="secondary" :ios-icon="Ios::LocationFill" :android-icon="Android::MyLocation" @press="saveHere" class="flex-1">Where I am</button>
                    <button variant="ghost" @press="cancelSaving" class="flex-1">Cancel</button>
                </row>
            </column>
        @endif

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
                    class="h-[280] {{ $ui->media() }}"
                    :interactive="true"
                    :embedded="true"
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
                <row class="w-full gap-2">
                    @if (! $isDestinationSaved)
                        <button variant="secondary" :ios-icon="Ios::Bookmark" :android-icon="Android::BookmarkAdd" @press="saveDestination" class="flex-1">Save place</button>
                    @endif
                    <button variant="ghost" @press="clearRoute" class="flex-1">Choose another</button>
                </row>
                <text class="text-xs text-theme-on-surface-variant">Arrival assumes clear roads; there is no live traffic. Follow road signs over the app.</text>
            </column>
        @elseif ($places !== null)
            @if ($places === [])
                <text class="w-full p-4 text-center text-theme-on-surface-variant">Nothing found. Try a nearby landmark, or add the city.</text>
            @else
                <column class="{{ $ui->card() }} gap-1">
                    @foreach ($places as $index => $place)
                        <row class="w-full items-center gap-3 py-3" @press="choosePlace({{ $index }})" a11y-hint="{{ $savingAs ? 'Saves this place' : 'Plans a route here' }}">
                            <icon :ios="Ios::MappinAndEllipse" :android="Android::Place" :size="24" class="text-theme-primary" />
                            <column class="flex-1">
                                <text class="text-base font-bold text-theme-on-surface">{{ $place['name'] }}</text>
                                <text class="text-sm text-theme-on-surface-variant" maxLines="2">{{ $place['detail'] }}</text>
                            </column>
                        </row>
                    @endforeach
                </column>
            @endif
        @else
            @if (! $savingAs)
                <column class="{{ $ui->card() }} gap-1">
                    <text class="text-base font-bold text-theme-on-surface">Saved places</text>
                    @include('native.partials.saved-place', ['place' => $home, 'kind' => 'home'])
                    @include('native.partials.saved-place', ['place' => $work, 'kind' => 'work'])
                    @foreach ($otherPlaces as $otherPlace)
                        @include('native.partials.saved-place', ['place' => $otherPlace, 'kind' => 'other'])
                    @endforeach
                    <button variant="ghost" :ios-icon="Ios::Plus" :android-icon="Android::Add" @press="addPlace('other')" class="w-full">Add a place</button>
                </column>
            @endif

            @if ($recent !== [])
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
        @endif

        <text class="w-full text-center text-xs text-theme-on-surface-variant">Places and routes © OpenStreetMap contributors</text>
    </column>
</scroll-view>
