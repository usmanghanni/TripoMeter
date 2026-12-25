{{--
    Which vehicle trips are recorded for.
    @param \App\NativeComponents\Speedometer $screen
--}}
{{-- Trips are recorded for the current vehicle, so pick it before starting. --}}
@if ($screen->trip)
    @if ($screen->vehicles->count() > 1)
        <text class="text-sm text-theme-on-surface-variant">Recording for {{ $screen->trip->vehicle?->name }}</text>
    @endif
@else
    @include('native.partials.vehicle-switcher', ['vehicles' => $screen->vehicles, 'currentVehicle' => $screen->currentVehicle])
@endif
