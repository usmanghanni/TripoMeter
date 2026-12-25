@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Support\LocalTime')
<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">When</text>
            <date-picker mode="date" label="Date" native:model="filledOn" :max="LocalTime::today()->toDateString()" />
            @include('native.partials.field-error', ['field' => 'filled_on'])

            <outlined-text-input label="Odometer (km)" keyboard="decimal" native:model="odometer"
                placeholder="{{ $lastOdometer ? 'Last: '.number_format($lastOdometer, 0, '.', '') : '' }}" />
            @include('native.partials.field-error', ['field' => 'odometer_km'])
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Fuel</text>
            <row class="w-full gap-2">
                <outlined-text-input label="Litres" keyboard="decimal" native:model="liters" class="flex-1" />
                <outlined-text-input label="Total cost" keyboard="decimal" native:model="totalCost" class="flex-1" />
            </row>
            @include('native.partials.field-error', ['field' => 'liters'])
            @include('native.partials.field-error', ['field' => 'total_cost'])

            @if ($pricePerLiter)
                <text class="text-base font-bold text-theme-primary">Price per litre: {{ number_format($pricePerLiter, 2) }}</text>
            @endif
        </column>

        <column class="{{ $ui->card() }} gap-2">
            <toggle label="Filled to full tank" native:model="isFullTank" />
            <text class="text-xs text-theme-on-surface-variant">Fuel average is calculated between full-tank fill-ups. Partial fills are counted toward the next full one.</text>
        </column>

        <button variant="primary" size="lg" @press="save" class="w-full">Save</button>

        @if ($fillId)
            <button variant="destructive" @press="confirmDelete" class="w-full">Delete fill-up</button>
        @endif
    </column>
</scroll-view>
