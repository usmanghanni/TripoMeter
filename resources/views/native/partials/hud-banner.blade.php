{{--
    The HUD's next turn and any problem, over the map. Variables come from
    hud.blade.php.
--}}
<column class="w-full gap-2">
    @if ($screen->navigation)
        @include('native.partials.next-turn', ['navigation' => $screen->navigation, 'guidance' => $guidance, 'isRerouting' => $isRerouting, 'settings' => $screen->settings, 'isHud' => true])
    @endif
    @if ($errorMessage)
        <text class="w-full rounded-[14] bg-black/80 p-3 text-center text-base text-amber-400">{{ $errorMessage }}</text>
    @endif
</column>
