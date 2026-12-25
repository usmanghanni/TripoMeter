{{--
    A row in a card that opens something.
    @param App\Icons\Ios $ios
    @param App\Icons\Android $android
    @param string $title
    @param string $detail   optional
    @param string $action   the press expression
    @param string $hint     optional
--}}
<row class="w-full items-center gap-4 py-3" @press="{{ $action }}" a11y-hint="{{ $hint ?? '' }}">
    <icon :ios="$ios" :android="$android" :size="24" class="text-theme-primary" />
    <column class="flex-1">
        <text class="text-base text-theme-on-surface">{{ $title }}</text>
        @if (($detail ?? '') !== '')
            <text class="text-xs text-theme-on-surface-variant">{{ $detail }}</text>
        @endif
    </column>
    <icon :ios="\App\Icons\Ios::ChevronRight" :android="\App\Icons\Android::ChevronRight" :size="18" class="text-theme-on-surface-variant" />
</row>
