@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Icons\Ios')
@use('App\Icons\Android')

<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        <column class="{{ $ui->card() }} items-center gap-1">
            <icon :ios="Ios::GaugeWithNeedle" :android="Android::Speed" :size="44" class="text-theme-primary" />
            <text class="text-2xl font-bold text-theme-on-surface">{{ config('app.name') }}</text>
            <text class="text-sm text-theme-on-surface-variant">
                {{ $this->appInfo ? 'Version '.$this->appInfo['version'].($this->appInfo['debug'] ? ' (debug build)' : '') : 'Version unknown' }}
            </text>
        </column>

        @if ($update)
            @include('native.partials.update', ['update' => $update, 'updateState' => $updateState, 'updatePercent' => $updatePercent, 'updateError' => $updateError, 'canDismiss' => false])
        @endif

        <column class="{{ $ui->card() }} gap-2">
            <text class="text-sm font-bold text-theme-on-surface">Updates</text>

            @if (! $update)
                <button variant="ghost" @press="checkNow" :disabled="$isChecking" class="w-full">{{ $isChecking ? 'Checking…' : 'Check for updates' }}</button>
            @endif

            @if ($checkMessage)
                <text class="text-sm text-theme-on-surface-variant">{{ $checkMessage }}</text>
            @endif

            <toggle label="Check automatically once a day" native:model="updateChecks" />
            <toggle label="Download new versions on Wi-Fi" native:model="autoUpdate" :disabled="! $updateChecks" />
        </column>

        <column class="{{ $ui->card() }} gap-1">
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::Globe, 'android' => \App\Icons\Android::Public, 'title' => 'Website', 'detail' => '', 'action' => "openLink('website')"])
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::HandRaised, 'android' => \App\Icons\Android::PrivacyTip, 'title' => 'Privacy policy', 'detail' => '', 'action' => "openLink('privacy')"])
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::ChevronLeftForwardslashChevronRight, 'android' => \App\Icons\Android::Code, 'title' => 'Source code', 'detail' => 'Open source under the MIT licence', 'action' => "openLink('source')"])
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::DocText, 'android' => \App\Icons\Android::Description, 'title' => 'Licence', 'detail' => 'MIT', 'action' => "openLink('license')"])
            @include('native.partials.link-row', ['ios' => \App\Icons\Ios::ArrowDownCircle, 'android' => \App\Icons\Android::NewReleases, 'title' => 'All releases', 'detail' => '', 'action' => "openLink('releases')"])
        </column>

        <column class="{{ $ui->card() }} gap-2">
            <text class="text-sm font-bold text-theme-on-surface">Open source licences</text>
            <text class="text-xs text-theme-on-surface-variant">{{ config('app.name') }} is built with these projects. Thank you to their authors.</text>
            @foreach ($this->licenses as $license)
                <row class="w-full items-center justify-between gap-3 py-1">
                    <text class="flex-1 text-sm text-theme-on-surface">{{ $license['name'] }}{{ isset($license['version']) && $license['version'] !== '' ? ' '.$license['version'] : '' }}</text>
                    <text class="text-xs text-theme-on-surface-variant">{{ $license['license'] }}</text>
                </row>
            @endforeach
        </column>
    </column>
</scroll-view>
