<?php

namespace App\NativeComponents;

use App\Models\Setting;
use App\Support\Appearance;
use App\Support\Colour;
use App\Support\UiStyle;
use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;

/**
 * Style, light or dark, and accent colour. Every tap applies and saves at
 * once, so the screen is its own preview.
 */
class Look extends NativeComponent
{
    public string $style = 'minimal';

    public string $themeMode = 'system';

    /**
     * A name from Appearance::ACCENTS, or "#RRGGBB".
     */
    public string $accent = 'teal';

    /**
     * The custom colour sliders.
     */
    public float $hue = 175;

    public float $strength = 75;

    /**
     * Colour code as typed.
     */
    public string $code = '';

    public ?string $codeError = null;

    public function mount(): void
    {
        $setting = Setting::current();

        $this->style = UiStyle::current()->value;
        $this->themeMode = array_key_exists((string) $setting->theme_mode, Appearance::MODES) ? $setting->theme_mode : 'system';
        $this->accent = Appearance::isAccent((string) $setting->accent) ? $setting->accent : 'teal';
        $this->showAccent();
    }

    public function navTitle(): string
    {
        return 'Look';
    }

    public function setStyle(string $style): void
    {
        $this->style = UiStyle::tryFrom($style)->value ?? $this->style;
        $this->apply();
    }

    public function setThemeMode(string $mode): void
    {
        if (array_key_exists($mode, Appearance::MODES)) {
            $this->themeMode = $mode;
            $this->apply();
        }
    }

    public function setAccent(string $accent): void
    {
        if (Appearance::isAccent($accent)) {
            $this->accent = $accent;
            $this->showAccent();
            $this->apply();
        }
    }

    public function updatedHue(): void
    {
        $this->useSliders();
    }

    public function updatedStrength(): void
    {
        $this->useSliders();
    }

    public function useCode(): void
    {
        $code = '#'.strtoupper(ltrim(trim($this->code), '#'));

        if (! Colour::isHex($code)) {
            $this->codeError = 'Enter six digits or letters A to F, like 1D4ED8.';

            return;
        }

        $this->setAccent($code);
    }

    private function useSliders(): void
    {
        $this->accent = Colour::fromHue($this->hue, $this->strength);
        $this->code = $this->accent;
        $this->codeError = null;
        $this->apply();
    }

    /**
     * Move the sliders and the code to the chosen accent.
     */
    private function showAccent(): void
    {
        $swatch = Appearance::swatch($this->accent);

        ['hue' => $this->hue, 'strength' => $this->strength] = array_map(round(...), Colour::hueOf($swatch));
        $this->code = $swatch;
        $this->codeError = null;
    }

    private function apply(): void
    {
        Setting::current()->update(['ui_style' => $this->style, 'theme_mode' => $this->themeMode, 'accent' => $this->accent]);
        Appearance::apply($this->themeMode, $this->accent, UiStyle::from($this->style));
    }

    public function render(): View
    {
        return view('native.look', [
            'styles' => UiStyle::cases(),
            'modes' => Appearance::MODES,
            'accents' => Appearance::ACCENTS,
            'swatch' => Appearance::swatch($this->accent),
        ]);
    }
}
