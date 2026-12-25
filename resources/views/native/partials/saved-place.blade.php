{{--
    One saved place, or the offer to set it.
    @param App\Models\SavedPlace|null $place
    @param string $kind
--}}
@php
    $placeIcon = \App\Models\SavedPlace::icon($kind);
    $placeLabel = \App\Models\SavedPlace::KINDS[$kind];
@endphp
@if ($place)
    <row class="w-full items-center gap-2">
        <row class="flex-1 items-center gap-4 py-3" @press="openPlace({{ $place->id }})" a11y-label="Navigate to {{ $place->title }}">
            <icon :ios="$placeIcon['ios']" :android="$placeIcon['android']" :size="24" class="text-theme-primary" />
            <column class="flex-1">
                <text class="text-base font-bold text-theme-on-surface">{{ $place->title }}</text>
                @if ($place->kind !== 'other')
                    <text class="text-sm text-theme-on-surface-variant" maxLines="1">{{ $place->name }}</text>
                @endif
            </column>
        </row>
        <button variant="ghost" :ios-icon="\App\Icons\Ios::Pencil" :android-icon="\App\Icons\Android::Edit" @press="editPlace({{ $place->id }})" a11y-label="Edit {{ $place->title }}" />
    </row>
@else
    <row class="w-full items-center gap-4 py-3" @press="addPlace('{{ $kind }}')" a11y-label="Set {{ $placeLabel }}">
        <icon :ios="$placeIcon['ios']" :android="$placeIcon['android']" :size="24" class="text-theme-on-surface-variant" />
        <text class="flex-1 text-base text-theme-on-surface">{{ $placeLabel }}</text>
        <text class="text-sm font-bold text-theme-primary">Set</text>
    </row>
@endif
