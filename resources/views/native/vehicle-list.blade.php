@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Icons\Ios')
@use('App\Icons\Android')

<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        @foreach ($this->vehicles as $vehicle)
            <column class="{{ $vehicle->id === $this->currentVehicleId ? $ui->hero() : $ui->card() }} gap-4" @press="openVehicle({{ $vehicle->id }})" a11y-hint="Opens to edit">
                <row class="w-full items-center gap-3">
                    <icon :ios="Ios::CarFill" :android="Android::DirectionsCar" :size="28" class="text-theme-primary" />
                    <text class="flex-1 text-xl font-bold text-theme-on-surface">{{ $vehicle->name }}</text>
                    @if ($vehicle->id === $this->currentVehicleId)
                        <text class="text-sm font-bold text-theme-primary">Current</text>
                    @endif
                    <icon :ios="Ios::ChevronRight" :android="Android::ChevronRight" :size="18" class="text-theme-on-surface-variant" />
                </row>
                <row class="w-full">
                    @foreach (['trip' => $vehicle->trips_count, 'fill-up' => $vehicle->fuel_fills_count, 'expense' => $vehicle->expenses_count] as $noun => $count)
                        <column class="flex-1">
                            <text class="text-lg font-bold text-theme-on-surface">{{ number_format($count) }}</text>
                            <text class="text-xs text-theme-on-surface-variant">{{ str($noun)->plural($count) }}</text>
                        </column>
                    @endforeach
                </row>
            </column>
        @endforeach

        <button variant="primary" size="lg" :ios-icon="Ios::Plus" :android-icon="Android::Add" @press="addVehicle" class="w-full">Add vehicle</button>
        <text class="w-full text-center text-xs text-theme-on-surface-variant">Trips, fill-ups and expenses are kept per vehicle. New trips are recorded for the current one.</text>
    </column>
</scroll-view>
