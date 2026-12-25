{{--
    The HUD's figures and buttons, over the map. Variables come from
    hud.blade.php.
--}}
<column class="w-full gap-3 rounded-[28] border border-white/20 bg-black/80 p-4">
    <row class="w-full items-center justify-between">
        <row class="items-end gap-2">
            <text font="{{ $ui->numerals() }}" class="{{ $ui->numeralWeight() }} {{ $speedSize }} leading-none {{ $isOverLimit ? 'text-red-500' : 'text-white' }}" a11y-label="{{ $speedA11y }}">{{ $speed }}</text>
            <text class="pb-3 text-lg text-zinc-300">{{ $speedUnit }}</text>
        </row>
        <row class="items-center gap-2">
            <column class="h-16 w-16 items-center justify-center rounded-full border-[6] border-red-600 bg-white" a11y-label="{{ $roadLimitA11y }}">
                <text class="text-2xl font-bold text-black">{{ $roadLimit ?? '--' }}</text>
            </column>
            @if ($personalLimit)
                <column class="h-12 w-12 items-center justify-center rounded-full border-4 border-amber-500 bg-black" a11y-label="Your alert speed {{ $personalLimit }} {{ $speedUnit }}">
                    <text class="text-base font-bold text-white">{{ $personalLimit }}</text>
                </column>
            @endif
        </row>
    </row>

    <row class="w-full justify-between">
        @foreach ($figures as [$value, $label])
            <column class="flex-1 items-center">
                <text class="text-xl font-bold text-white">{{ $value }}</text>
                <text class="text-sm text-zinc-300">{{ $label }}</text>
            </column>
        @endforeach
    </row>

    <row class="w-full items-center justify-between gap-2">
        <row class="flex-1 h-12 items-center justify-center rounded-full bg-white/15" @press="toggleHud" a11y-label="Exit HUD">
            <text class="text-base font-bold text-white">Exit</text>
        </row>
        <row class="flex-1 h-12 items-center justify-center rounded-full bg-white/15" @press="toggleHudMap" a11y-label="Hide the map and show large numbers">
            <text class="text-base font-bold text-white">Numbers</text>
        </row>
        @if ($screen->navigation)
            <row class="flex-1 h-12 items-center justify-center rounded-full bg-red-600" @press="stopNavigation" a11y-label="Stop navigation">
                <text class="text-base font-bold text-white">End route</text>
            </row>
        @else
            <row class="flex-1 h-12 items-center justify-center rounded-full bg-theme-primary" @press="openNavigate" a11y-label="Choose a destination">
                <text class="text-base font-bold text-theme-on-primary">Navigate</text>
            </row>
        @endif
    </row>
</column>
