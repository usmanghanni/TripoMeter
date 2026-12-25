{{--
    A new version, for screens using App\Support\UpdatesItself.
    @param array $update
    @param string $updateState
    @param int $updatePercent
    @param string|null $updateError
    @param bool $canDismiss
--}}
@use('App\Icons\Ios')
@use('App\Icons\Android')

<column class="{{ $ui->card() }} gap-3" a11y-label="Update available: version {{ $update['version'] }}">
    <row class="w-full items-center gap-3">
        <icon :ios="Ios::ArrowDownCircleFill" :android="Android::SystemUpdate" :size="24" class="text-theme-primary" />
        <column class="flex-1">
            <text class="text-sm font-bold text-theme-on-surface">Update available: {{ $update['version'] }}</text>
            <text class="text-xs text-theme-on-surface-variant">You have {{ $update['installed'] }}. Your data is kept when you update.</text>
        </column>
    </row>
    @if ($update['notes'] !== '')
        <text class="text-xs text-theme-on-surface-variant" maxLines="6">{{ $update['notes'] }}</text>
    @endif
    @if ($updateState === 'downloading')
        <progress-bar :value="$updatePercent / 100" a11y-label="Downloading, {{ $updatePercent }} percent" />
        <text class="text-xs text-theme-on-surface-variant">Downloading, {{ $updatePercent }}%</text>
    @endif
    @if ($updateError)
        <text class="text-sm text-theme-destructive">{{ $updateError }}</text>
    @endif
    <row class="w-full gap-2">
        @if ($canDismiss)
            <button variant="ghost" @press="dismissUpdate" class="flex-1">Later</button>
        @endif
        @if ($updateState !== 'downloading')
            <button variant="primary" @press="updateNow" class="flex-1">{{ $updateState === 'ready' ? 'Install' : 'Update' }}</button>
        @endif
    </row>
</column>
