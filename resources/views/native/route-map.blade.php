@php
    $ui = \App\Support\UiStyle::current();
@endphp
<stack fill class="bg-theme-background">
    <native:trip-map :key="'route-map'" class="h-full w-full" :segments="$segments" :interactive="true" :inset-bottom="72" a11y-label="Route coloured by speed. Pinch to zoom" />

    <column fill class="justify-end p-3">
        <row class="w-full flex-wrap justify-center gap-3 rounded-[20] bg-theme-surface p-3">
            @foreach ($legend as $entry)
                <row class="items-center gap-1">
                    <circle :width="10" :height="10" class="{{ $entry['color'] }}" />
                    <text class="text-xs text-theme-on-surface">{{ $entry['label'] }}</text>
                </row>
            @endforeach
        </row>
    </column>
</stack>
