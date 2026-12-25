<?php

namespace App\Support;

use App\Models\Setting;
use Native\Mobile\UI\Theme;
use Throwable;

/**
 * The look the user picked. Colours live in the theme (Appearance adds the
 * `card`, `card-border`, `tint` and `wash-*` tokens per style); this supplies
 * the shapes and spacing, as classes for the screens. Each screen's view
 * starts by setting $ui, which its partials inherit.
 */
enum UiStyle: string
{
    case Minimal = 'minimal';
    case Glass = 'glass';
    case Material = 'material';

    public static function current(): self
    {
        try {
            return self::tryFrom((string) Setting::current()->ui_style) ?? self::Minimal;
        } catch (Throwable) {
            return self::Minimal;
        }
    }

    public function label(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return match ($this) {
            self::Minimal => 'Clean lines and quiet space',
            self::Glass => 'Clear panels over a wash of your colour',
            self::Material => 'Soft, rounded and full of your colour',
        };
    }

    /**
     * The screen behind everything.
     */
    public function screen(): string
    {
        if ($this !== self::Glass) {
            return 'bg-theme-background';
        }

        // Gradients have no dark: variant, so pick the side here.
        $mode = isDark() ? 'dark' : 'light';
        $stop = fn (string $end): string => '#'.substr((string) Theme::get("{$mode}.wash-{$end}", '#FFFFFF'), -6);

        return "bg-gradient-to-b from-{$stop('from')} to-{$stop('to')}";
    }

    private function radius(): string
    {
        return match ($this) {
            self::Minimal => 'rounded-[14]',
            self::Glass => 'rounded-[24]',
            self::Material => 'rounded-[28]',
        };
    }

    private function surface(): string
    {
        return 'bg-theme-card'.($this === self::Material ? '' : ' border border-theme-card-border');
    }

    /**
     * A standard card.
     */
    public function card(): string
    {
        return "w-full {$this->radius()} {$this->surface()} p-4";
    }

    /**
     * One of several equal tiles in a row.
     */
    public function tile(): string
    {
        return "flex-1 {$this->radius()} {$this->surface()} p-4";
    }

    /**
     * One of three tiles in a row, where width is short.
     */
    public function smallTile(): string
    {
        return "flex-1 {$this->radius()} {$this->surface()} p-3";
    }

    /**
     * The one card on a screen that carries the accent.
     */
    public function hero(): string
    {
        return match ($this) {
            self::Minimal => 'w-full rounded-[14] border-2 border-theme-primary bg-theme-card p-5',
            self::Glass => 'w-full rounded-[28] border border-theme-card-border bg-theme-card p-5',
            self::Material => 'w-full rounded-[32] bg-theme-tint p-5',
        };
    }

    /**
     * A card asking for attention: low fuel, oil due.
     */
    public function notice(): string
    {
        return "w-full {$this->radius()} bg-amber-500/15 p-4";
    }

    /**
     * Clips maps and pictures to the card shape.
     */
    public function media(): string
    {
        return "w-full {$this->radius()}";
    }

    /**
     * Font for the big numbers.
     */
    public function numerals(): string
    {
        return $this === self::Material ? 'System' : 'Archivo+Black-Regular';
    }

    /**
     * Weight that goes with numerals(): the display font has only one.
     */
    public function numeralWeight(): string
    {
        return $this === self::Material ? 'font-bold' : '';
    }

    /**
     * Thickness of the speed dial.
     */
    public function dialStroke(): int
    {
        return match ($this) {
            self::Minimal => 6,
            self::Glass => 12,
            self::Material => 22,
        };
    }
}
