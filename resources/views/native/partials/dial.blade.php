{{--
    The speed dial with the number in it.
    @param \App\NativeComponents\Speedometer $screen
    @param int $dialSize   points across
    Other variables come from speedometer.blade.php.
--}}
<stack class="h-[{{ $dialSize }}] w-[{{ $dialSize }}]">
    <native:speed-dial
        class="h-[{{ $dialSize }}] w-[{{ $dialSize }}]"
        :value="$screen->dial['value']"
        :limit="$screen->dial['limit']"
        :over="$isOverLimit"
        :stroke="$ui->dialStroke()"
    />
    <column class="items-center">
        <text font="{{ $ui->numerals() }}" class="{{ $dialSize < 280 ? 'text-7xl' : 'text-8xl' }} leading-none {{ $ui->numeralWeight() }} {{ $isOverLimit ? 'text-theme-destructive' : 'text-theme-on-surface' }}" a11y-label="{{ $speedA11y }}">{{ $speed }}</text>
        <text class="text-lg text-theme-on-surface-variant">{{ $speedUnit }}</text>
    </column>
</stack>
