@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Icons\Ios')
@use('App\Icons\Android')

<column fill class="{{ $ui->screen() }}">
    <scroll-view class="w-full flex-1">
    <column class="w-full gap-4 px-5 py-4">
        <row class="{{ $ui->hero() }} items-center gap-4" @press="openLook" a11y-label="Look: {{ $ui->label() }} style" a11y-hint="Change the style, theme and colour">
            <native:speed-dial class="h-[56] w-[56]" :value="0.7" :stroke="$ui->dialStroke() / 2" />
            <column class="flex-1">
                <text class="text-lg font-bold text-theme-on-surface">Look</text>
                <text class="text-sm text-theme-on-surface-variant">{{ $ui->label() }} style. Change it, or pick your own colour</text>
            </column>
            <icon :ios="Ios::ChevronRight" :android="Android::ChevronRight" :size="24" class="text-theme-on-surface-variant" />
        </row>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Units</text>
            @include('native.partials.segmented', ['options' => $units, 'selected' => $unit, 'action' => 'setUnit', 'a11y' => 'Speed unit'])
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Alert</text>
            @include('native.partials.segmented', ['options' => $alertModes, 'selected' => $alertMode, 'action' => 'setAlertMode', 'a11y' => 'Alert'])
        </column>

        @if ($alertMode !== 'vibrate')
            <column class="{{ $ui->card() }} gap-3">
                <row class="w-full items-center justify-between">
                    <text class="text-base font-bold text-theme-on-surface">Alert volume · {{ (int) round($alertVolume) }}%</text>
                    <button variant="ghost" @press="testAlert" a11y-hint="Plays the alert sound at this volume">Test</button>
                </row>
                <slider min="0" max="100" step="10" native:model="alertVolume" a11y-label="Alert volume" />
                <text class="text-xs text-theme-on-surface-variant">Relative to your phone's notification volume. Music volume is on the Speed screen, or use the phone's volume buttons.</text>
            </column>
        @endif

        <column class="{{ $ui->card() }} gap-3">
            <toggle label="Alert above the road's speed limit" native:model="roadLimitAlerts" />
            <text class="text-xs text-theme-on-surface-variant">Road limits come from OpenStreetMap and need an internet connection. They may be missing or out of date.</text>
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Personal speed limit alert</text>
            <text class="text-theme-on-surface-variant">
                {{ $limitLabel > 0 ? "Alert above {$limitLabel} {$unitLabel}" : 'Off' }}
            </text>
            <slider min="0" :max="$sliderMax" step="5" native:model="speedLimit" a11y-label="Speed limit" />
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Automatic recording</text>
            <toggle label="Detect when I'm driving" native:model="autoRecord" />
            @if ($autoRecord)
                @include('native.partials.segmented', ['options' => $autoRecordModes, 'selected' => $autoRecordMode, 'action' => 'setAutoRecordMode', 'a11y' => 'When driving is detected:'])
            @endif
            <text class="text-xs text-theme-on-surface-variant">{{ $autoRecordMode === 'auto'
                ? 'Starts a trip when your phone detects you\'re in a vehicle and stops it when you get out, even with '.config('app.name').' closed. Very short trips are discarded.'
                : 'When your phone detects you\'re in a vehicle, a notification asks whether to record the trip, and asks again when you get out. Handy if you\'re often a passenger.' }} Needs location "Allow all the time" and Physical activity access. You can also add the {{ config('app.name') }} widget to your home screen to start and stop trips.</text>
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Refuel reminders</text>
            <toggle label="Remind me when fuel is likely low" native:model="refuelReminders" />
            <text class="text-xs text-theme-on-surface-variant">Estimated from your fuel log and the trips recorded since the last full tank. Set each vehicle's tank size under Vehicles for a better estimate.</text>
        </column>

        <column class="{{ $ui->card() }} gap-1">
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::CarFill, 'android' => \App\Icons\Android::DirectionsCar, 'title' => 'Vehicles', 'detail' => $vehicleLabel, 'action' => "openVehicles", 'hint' => 'Add vehicles, tank sizes and oil change intervals'])
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::SquareAndArrowUp, 'android' => \App\Icons\Android::FileDownload, 'title' => 'Export a backup', 'detail' => 'A file with your trips, fuel and expenses', 'action' => "openExport"])
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::ArrowDownDoc, 'android' => \App\Icons\Android::FileUpload, 'title' => 'Import a backup', 'detail' => 'Bring them back on this or another phone', 'action' => "openImport"])
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::InfoCircle, 'android' => \App\Icons\Android::Info, 'title' => 'About '.config('app.name'), 'detail' => 'Version, updates, licence and privacy policy', 'action' => "openAbout"])
        </column>
    </column>
    </scroll-view>

    @if ($hasUnsavedChanges)
        <column class="w-full gap-2 bg-theme-surface px-5 pb-4 pt-3">
            <text class="text-center text-sm text-theme-on-surface-variant">Unsaved changes</text>
            <button variant="primary" size="lg" @press="save" class="w-full">Save</button>
        </column>
    @endif
</column>
