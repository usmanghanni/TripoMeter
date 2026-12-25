@php
    $ui = \App\Support\UiStyle::current();
@endphp
<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Vehicle</text>
            <outlined-text-input label="Name" native:model="name" placeholder="e.g. Corolla, CD 70" />
            @include('native.partials.field-error', ['field' => 'name'])

            <outlined-text-input label="Tank size (litres, optional)" keyboard="decimal" native:model="tankCapacity" />
            @include('native.partials.field-error', ['field' => 'tank_capacity_l'])
            <text class="text-xs text-theme-on-surface-variant">Makes the "range left" estimate more accurate.</text>
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Oil change interval</text>
            <row class="w-full gap-2">
                <outlined-text-input label="Every (km)" keyboard="number" native:model="oilIntervalKm" class="flex-1" />
                <outlined-text-input label="Or months" keyboard="number" native:model="oilIntervalMonths" class="flex-1" />
            </row>
            @include('native.partials.field-error', ['field' => 'oil_change_interval_km'])
            @include('native.partials.field-error', ['field' => 'oil_change_interval_months'])
            <text class="text-xs text-theme-on-surface-variant">Used when an oil change has no next-change reading. The month limit always applies, whichever comes first. 0 ignores one.</text>
        </column>

        <button variant="primary" size="lg" @press="save" class="w-full">Save</button>

        @if ($vehicleId)
            @if ($isCurrent)
                <text class="w-full text-center text-sm text-theme-on-surface-variant">This is the current vehicle.</text>
            @else
                <button variant="secondary" @press="makeCurrent" class="w-full">Use this vehicle</button>
            @endif
            <button variant="destructive" @press="confirmDelete" class="w-full">Delete vehicle</button>
        @endif
    </column>
</scroll-view>
