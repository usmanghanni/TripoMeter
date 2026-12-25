@php
    $ui = \App\Support\UiStyle::current();
@endphp
<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        @include('native.partials.vehicle-switcher', ['vehicles' => $this->vehicles, 'currentVehicle' => $this->currentVehicle])

        @include('native.partials.segmented', ['options' => ['daily' => 'Daily', 'monthly' => 'Monthly'], 'selected' => $period, 'action' => 'setPeriod', 'a11y' => 'Chart'])

        <column class="{{ $ui->hero() }} gap-1">
            <text class="text-sm text-theme-on-surface-variant">{{ $period === 'monthly' ? 'Last 12 months' : 'Last 14 days' }}</text>
            <text font="{{ $ui->numerals() }}" class="{{ $ui->numeralWeight() }} text-5xl text-theme-on-surface">{{ number_format($total, 1) }} {{ $this->settings->distanceUnit() }}</text>
        </column>

        @include('native.partials.bar-chart', [
            'bars' => array_map(fn (array $bar): array => [
                'label' => $bar['label'],
                'height' => $bar['height'],
                'a11y' => $bar['label'].': '.number_format($bar['distance'], 1).' '.$this->settings->distanceUnit(),
            ], $this->bars),
            'chartHeight' => $chartHeight,
            'a11yLabel' => 'Distance per '.($period === 'monthly' ? 'month' : 'day').' bar chart',
        ])

        <row class="w-full gap-3">
            <column class="{{ $ui->tile() }}">
                <text class="text-xs text-theme-on-surface-variant">Avg per active {{ $period === 'monthly' ? 'month' : 'day' }}</text>
                <text class="text-xl font-bold text-theme-on-surface">{{ number_format($average, 1) }} {{ $this->settings->distanceUnit() }}</text>
            </column>
            <column class="{{ $ui->tile() }}">
                <text class="text-xs text-theme-on-surface-variant">Best {{ $period === 'monthly' ? 'month' : 'day' }}</text>
                <text class="text-xl font-bold text-theme-on-surface">{{ number_format($best, 1) }} {{ $this->settings->distanceUnit() }}</text>
            </column>
        </row>
    </column>
</scroll-view>
