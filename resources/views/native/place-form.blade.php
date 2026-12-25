@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Models\SavedPlace')
<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        @if ($position)
            <native:trip-map :key="'place-map'" class="h-[200] {{ $ui->media() }}" :destination="$position" :interactive="true" :embedded="true" a11y-label="Where this place is" />
        @endif

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">What is it?</text>
            @include('native.partials.segmented', ['options' => SavedPlace::KINDS, 'selected' => $kind, 'action' => 'setKind', 'a11y' => 'Label'])
            @if ($replaces)
                <text class="text-sm text-theme-on-surface-variant">{{ $replaces->name }} is your {{ $kind }} now. It stays in your saved places.</text>
            @endif

            <outlined-text-input label="Name" native:model="name" />
            @if ($nameError)
                <text class="text-xs text-theme-destructive">{{ $nameError }}</text>
            @endif
        </column>

        <button variant="primary" size="lg" @press="save" class="w-full">Save</button>
        <button variant="destructive" @press="confirmDelete" class="w-full">Delete place</button>
    </column>
</scroll-view>
