<?php

namespace App\NativeComponents;

use App\Models\FuelFill;
use App\Support\Appearance;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Native\Mobile\Attributes\Computed;
use Native\Mobile\Edge\NativeComponent;

/**
 * Every fill-up, newest odometer first, with the economy each full tank gave.
 */
class FuelHistory extends NativeComponent
{
    public function navTitle(): string
    {
        return 'Fill-ups';
    }

    /**
     * @return Collection<int, FuelFill>
     */
    #[Computed]
    public function fills(): Collection
    {
        return FuelFill::forVehicle()->orderByDesc('odometer_km')->get();
    }

    /**
     * @return Collection<string, Collection<int, FuelFill>>
     */
    #[Computed]
    public function fillsByMonth(): Collection
    {
        return $this->fills->groupBy(fn (FuelFill $fill): string => $fill->filled_on->format('F Y'));
    }

    /**
     * Fuel economy (km/L) per full fill-up, keyed by fill id.
     *
     * @return array<int, float>
     */
    #[Computed]
    public function economyByFill(): array
    {
        return FuelFill::economyReport()['by_fill'];
    }

    public function addFill(): void
    {
        $this->navigate('/fuel/add');
    }

    public function openFill(int $fillId): void
    {
        $this->navigate("/fuel/{$fillId}");
    }

    public function deleteFill(int $fillId): void
    {
        FuelFill::whereKey($fillId)->delete();
    }

    public function render(): View
    {
        return view('native.fuel-history', ['accent' => Appearance::accentColour()]);
    }
}
