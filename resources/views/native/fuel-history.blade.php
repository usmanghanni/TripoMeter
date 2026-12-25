@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Icons\Ios')
@use('App\Icons\Android')

<column fill class="{{ $ui->screen() }}">
    <list class="w-full" transparent>
        <column class="w-full gap-3 px-4 pt-4">
            @if ($this->fills->isNotEmpty())
                <column class="{{ $ui->hero() }} gap-1">
                    <text class="text-sm text-theme-on-surface-variant">{{ $this->fills->count() }} {{ str('fill-up')->plural($this->fills->count()) }}</text>
                    <text font="{{ $ui->numerals() }}" class="{{ $ui->numeralWeight() }} text-4xl text-theme-on-surface">{{ number_format($this->fills->sum('liters')) }} L</text>
                    <text class="text-sm text-theme-on-surface-variant">{{ number_format($this->fills->sum('total_cost')) }} spent on fuel</text>
                </column>
            @endif
            <button variant="primary" size="lg" :ios-icon="Ios::Plus" :android-icon="Android::Add" @press="addFill" class="w-full">Add fill-up</button>
        </column>

        @if ($this->fills->isEmpty())
            @include('native.partials.empty', ['ios' => Ios::FuelpumpFill, 'android' => Android::LocalGasStation, 'title' => 'No fill-ups yet', 'detail' => 'Fill the tank completely and log it to start tracking your average.'])
        @endif

        @foreach ($this->fillsByMonth as $month => $fills)
            <list-section :key="$month" header="{{ $month }}">
                @foreach ($fills as $fill)
                    <list-item
                        :key="$fill->id"
                        :leadingIconIos="Ios::FuelpumpFill"
                        :leadingIconAndroid="Android::LocalGasStation"
                        leadingIconColor="{{ $accent }}"
                        headline="{{ $fill->filled_on->format('D j M') }} · {{ number_format($fill->odometer_km) }} km"
                        supporting="{{ $fill->summary }}"
                        trailingText="{{ isset($this->economyByFill[$fill->id]) ? number_format($this->economyByFill[$fill->id], 1).' km/L' : '' }}"
                        on-swipe-delete="deleteFill({{ $fill->id }})"
                        @press="openFill({{ $fill->id }})"
                        a11y-hint="Opens to edit. Swipe left to delete"
                    />
                @endforeach
            </list-section>
        @endforeach
        <column class="h-6 w-full" />
    </list>
</column>
