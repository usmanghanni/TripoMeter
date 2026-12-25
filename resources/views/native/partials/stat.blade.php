{{--
    One figure in a row of tiles.
    @param string $label
    @param string $value
    @param string $unit   optional
--}}
<column class="{{ $ui->smallTile() }} gap-1">
    <text class="text-xs text-theme-on-surface-variant">{{ $label }}</text>
    <text class="text-xl font-bold text-theme-on-surface">{{ $value }}</text>
    @if (($unit ?? '') !== '')
        <text class="text-xs text-theme-on-surface-variant">{{ $unit }}</text>
    @endif
</column>
