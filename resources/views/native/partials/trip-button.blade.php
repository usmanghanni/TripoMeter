{{--
    Starts or stops a trip.
    @param \App\NativeComponents\Speedometer $screen
--}}
@use('App\Icons\Ios')
@use('App\Icons\Android')

@if ($screen->trip)
    <button variant="destructive" size="lg" :ios-icon="Ios::StopFill" :android-icon="Android::Stop" @press="stopTrip" class="w-full">Stop trip</button>
@else
    <button variant="primary" size="lg" :ios-icon="Ios::PlayFill" :android-icon="Android::PlayArrow" @press="startTrip" class="w-full">Start trip</button>
@endif
