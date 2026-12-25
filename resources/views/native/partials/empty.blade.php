{{--
    What a list says before it has anything in it.
    @param App\Icons\Ios $ios
    @param App\Icons\Android $android
    @param string $title
    @param string $detail
--}}
<column class="w-full items-center gap-2 px-8 py-12">
    <icon :ios="$ios" :android="$android" :size="40" class="text-theme-primary" />
    <text class="text-center text-xl font-bold text-theme-on-surface">{{ $title }}</text>
    <text class="text-center text-sm text-theme-on-surface-variant">{{ $detail }}</text>
</column>
