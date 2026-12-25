@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Icons\Ios')
@use('App\Icons\Android')

<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-6 px-5 py-4">
        <column class="w-full gap-3">
            <text class="text-lg font-bold text-theme-on-surface">Style</text>
            @foreach ($styles as $option)
                @php
                    $isSelected = $style === $option->value;
                @endphp
                {{-- Each option is drawn in its own style. --}}
                <row
                    class="{{ $option->card() }} items-center gap-4 {{ $isSelected ? 'border-2 border-theme-primary' : '' }}"
                    @press="setStyle('{{ $option->value }}')"
                    a11y-label="{{ $option->label() }} style{{ $isSelected ? ', selected' : '' }}. {{ $option->description() }}"
                >
                    <native:speed-dial class="h-[56] w-[56]" :value="0.6" :stroke="$option->dialStroke() / 2" />
                    <column class="flex-1">
                        <text class="text-base font-bold text-theme-on-surface">{{ $option->label() }}</text>
                        <text class="text-sm text-theme-on-surface-variant">{{ $option->description() }}</text>
                    </column>
                    @if ($isSelected)
                        <icon :ios="Ios::Checkmark" :android="Android::Check" :size="24" class="text-theme-primary" />
                    @endif
                </row>
            @endforeach
        </column>

        <column class="w-full gap-3">
            <text class="text-lg font-bold text-theme-on-surface">Light or dark</text>
            @include('native.partials.segmented', ['options' => $modes, 'selected' => $themeMode, 'action' => 'setThemeMode', 'a11y' => 'Theme'])
        </column>

        <column class="w-full gap-3">
            <text class="text-lg font-bold text-theme-on-surface">Colour</text>
            <row class="w-full justify-between">
                @foreach ($accents as $value => $palette)
                    <column
                        class="h-12 w-12 items-center justify-center rounded-full bg-[{{ $palette['light']['primary'] }}]"
                        @press="setAccent('{{ $value }}')"
                        a11y-label="{{ $palette['label'] }}{{ $accent === $value ? ', selected' : '' }}"
                    >
                        @if ($accent === $value)
                            <icon :ios="Ios::Checkmark" :android="Android::Check" :size="22" class="text-white" />
                        @endif
                    </column>
                @endforeach
            </row>

            <column class="{{ $ui->card() }} gap-3">
                <row class="w-full items-center gap-3">
                    <column class="h-10 w-10 rounded-full bg-[{{ $swatch }}]" />
                    <text class="flex-1 text-base font-bold text-theme-on-surface">Your own colour</text>
                </row>
                <text class="text-sm text-theme-on-surface-variant">Shade</text>
                <slider min="0" max="360" step="5" native:model="hue" a11y-label="Colour shade" />
                <text class="text-sm text-theme-on-surface-variant">Strength</text>
                <slider min="0" max="100" step="5" native:model="strength" a11y-label="Colour strength" />
                <row class="w-full items-center gap-2">
                    <outlined-text-input label="Colour code" native:model="code" class="flex-1" />
                    <button variant="secondary" @press="useCode">Use code</button>
                </row>
                @if ($codeError)
                    <text class="text-xs text-theme-destructive">{{ $codeError }}</text>
                @endif
                <text class="text-xs text-theme-on-surface-variant">Buttons and highlights use the nearest version of your colour that stays easy to read.</text>
            </column>
        </column>
    </column>
</scroll-view>
