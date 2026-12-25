<?php

namespace App\Support;

use App\Models\Setting;
use Native\Mobile\UI\Theme;
use Throwable;

/**
 * Applies the chosen look: a style (minimal, glass, material), light, dark or
 * the phone's setting, and any accent colour.
 *
 * Renderers pick the light or dark token set from the system appearance, so
 * a forced mode makes both sets the same: "dark" copies the dark tokens over
 * the light ones and "light" the reverse.
 */
class Appearance
{
    /**
     * @var array<string, string>
     */
    public const MODES = ['system' => 'System', 'light' => 'Light', 'dark' => 'Dark'];

    /**
     * Dark text used on bright accents.
     */
    private const INK = '#0F172A';

    /**
     * Ready-made accents: primary colour for light and dark surfaces (each
     * pair keeps WCAG AA contrast with its on-primary colour). Any other
     * "#RRGGBB" works too; see palette().
     *
     * @var array<string, array{label: string, light: array{primary: string, on-primary: string}, dark: array{primary: string, on-primary: string}}>
     */
    public const ACCENTS = [
        'teal' => ['label' => 'Teal', 'light' => ['primary' => '#0F766E', 'on-primary' => '#FFFFFF'], 'dark' => ['primary' => '#14B8A6', 'on-primary' => '#0F172A']],
        'blue' => ['label' => 'Blue', 'light' => ['primary' => '#1D4ED8', 'on-primary' => '#FFFFFF'], 'dark' => ['primary' => '#60A5FA', 'on-primary' => '#0F172A']],
        'violet' => ['label' => 'Violet', 'light' => ['primary' => '#6D28D9', 'on-primary' => '#FFFFFF'], 'dark' => ['primary' => '#A78BFA', 'on-primary' => '#0F172A']],
        'orange' => ['label' => 'Orange', 'light' => ['primary' => '#C2410C', 'on-primary' => '#FFFFFF'], 'dark' => ['primary' => '#FB923C', 'on-primary' => '#0F172A']],
        'rose' => ['label' => 'Rose', 'light' => ['primary' => '#BE123C', 'on-primary' => '#FFFFFF'], 'dark' => ['primary' => '#FB7185', 'on-primary' => '#0F172A']],
        'green' => ['label' => 'Green', 'light' => ['primary' => '#15803D', 'on-primary' => '#FFFFFF'], 'dark' => ['primary' => '#4ADE80', 'on-primary' => '#0F172A']],
    ];

    /**
     * The theme from config/native-ui.php, captured before any change.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $baseTokens = null;

    /**
     * Apply the saved choice at app start. A database that isn't migrated yet
     * (first launch, tests) gets the defaults.
     */
    public static function applySaved(): void
    {
        try {
            $setting = Setting::current();
        } catch (Throwable) {
            self::apply('system', 'teal');

            return;
        }

        self::apply($setting->theme_mode ?? 'system', $setting->accent ?? 'teal', UiStyle::tryFrom((string) $setting->ui_style) ?? UiStyle::Minimal);
    }

    public static function apply(string $mode, string $accent, UiStyle $style = UiStyle::Minimal): void
    {
        Theme::load(self::tokens($mode, $accent, $style));
    }

    public static function isAccent(string $accent): bool
    {
        return isset(self::ACCENTS[$accent]) || Colour::isHex($accent);
    }

    /**
     * The accent as picked, for swatches.
     */
    public static function swatch(string $accent): string
    {
        return Colour::isHex($accent) ? strtoupper($accent) : (self::ACCENTS[$accent] ?? self::ACCENTS['teal'])['light']['primary'];
    }

    /**
     * The accent as it shows on the page now, for native props that take a
     * colour rather than a class.
     */
    public static function accentColour(): string
    {
        return (string) Theme::get((isDark() ? 'dark' : 'light').'.primary', self::ACCENTS['teal']['light']['primary']);
    }

    /**
     * Primary colours for an accent, darkened or lightened as needed so text
     * on them, and the colour itself on the page, stays readable.
     *
     * @return array{light: array{primary: string, on-primary: string}, dark: array{primary: string, on-primary: string}}
     */
    public static function palette(string $accent): array
    {
        if (! Colour::isHex($accent)) {
            $preset = self::ACCENTS[$accent] ?? self::ACCENTS['teal'];

            return ['light' => $preset['light'], 'dark' => $preset['dark']];
        }

        return [
            'light' => ['primary' => Colour::readable($accent, '#FFFFFF', '#000000'), 'on-primary' => '#FFFFFF'],
            'dark' => ['primary' => Colour::readable($accent, self::INK, '#FFFFFF'), 'on-primary' => self::INK],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function tokens(string $mode, string $accent, UiStyle $style = UiStyle::Minimal): array
    {
        self::$baseTokens ??= Theme::all();

        $tokens = self::$baseTokens;
        unset($tokens['fonts']); // kept by Theme itself and re-added on push

        $palette = self::palette($accent);
        $tokens['light'] = [...$tokens['light'] ?? [], ...$palette['light'], ...self::styleColours($style, $palette['light']['primary'], isDark: false)];
        $tokens['dark'] = [...$tokens['dark'] ?? [], ...$palette['dark'], ...self::styleColours($style, $palette['dark']['primary'], isDark: true)];

        if ($mode === 'dark') {
            $tokens['light'] = $tokens['dark'];
        } elseif ($mode === 'light') {
            $tokens['dark'] = $tokens['light'];
        }

        return [...$tokens, ...self::shape($style)];
    }

    /**
     * Colours a style changes or adds. `card` and `card-border` are the cards,
     * `tint` the accented card, and `wash-*` the ends of the glass backdrop.
     *
     * @return array<string, string>
     */
    private static function styleColours(UiStyle $style, string $primary, bool $isDark): array
    {
        $page = $isDark ? '#0D0F10' : '#FFFFFF';
        $wash = fn (float $amount): string => Colour::mix($primary, $page, $amount);

        // Washes of a very light or dark accent are toned down until muted
        // text reads on them, both directly and through a see-through card.
        $readableWash = function (float $amount, string $text) use ($wash): string {
            while ($amount > 0.04 && min(
                Colour::contrast($text, $wash($amount)),
                Colour::contrast($text, Colour::mix('#FFFFFF', $wash($amount), 0.13)),
            ) < Colour::READABLE) {
                $amount -= 0.03;
            }

            return $wash($amount);
        };
        $glassText = $isDark ? '#D6D6D2' : '#3F3F3B';

        // Secondary buttons are a quiet version of the accent.
        $quiet = $wash(0.15);
        $secondary = [
            'secondary' => $quiet,
            'on-secondary' => Colour::readable($primary, $quiet, $isDark ? '#FFFFFF' : '#000000'),
        ];

        return $secondary + match ($style) {
            UiStyle::Minimal => [
                'on-surface-variant' => $isDark ? '#A9A8A2' : '#565552',
                'card' => $isDark ? '#161615' : '#FFFFFF',
                'card-border' => $isDark ? '#2C2C2A' : '#E5E5E5',
                'tint' => $wash(0.12),
                'wash-from' => $page,
                'wash-to' => $page,
            ],
            UiStyle::Glass => [
                'background' => $wash(0.14),
                'surface' => $wash(0.08),
                'surface-variant' => $wash(0.16),
                'on-surface-variant' => $glassText,
                'outline' => $wash($isDark ? 0.45 : 0.6),
                'card' => $isDark ? '#FFFFFF1F' : '#FFFFFFA8',
                'card-border' => $isDark ? '#FFFFFF33' : '#FFFFFFD9',
                'tint' => $readableWash(0.3, $glassText),
                'wash-from' => $readableWash($isDark ? 0.34 : 0.42, $glassText),
                'wash-to' => $wash(0.08),
            ],
            UiStyle::Material => [
                'background' => $wash(0.05),
                'surface' => $wash(0.08),
                'surface-variant' => $wash(0.16),
                'on-surface-variant' => $isDark ? '#C4C7C5' : '#444746',
                'outline' => $wash(0.35),
                'card' => $wash(0.12),
                'card-border' => $wash(0.12),
                'tint' => $wash(0.26),
                'wash-from' => $wash(0.05),
                'wash-to' => $wash(0.05),
            ],
        };
    }

    /**
     * Corner radii for buttons, inputs and sheets.
     *
     * @return array<string, int>
     */
    private static function shape(UiStyle $style): array
    {
        return match ($style) {
            UiStyle::Minimal => ['radius-sm' => 6, 'radius-md' => 10, 'radius-lg' => 14],
            UiStyle::Glass => ['radius-sm' => 12, 'radius-md' => 18, 'radius-lg' => 24],
            UiStyle::Material => ['radius-sm' => 12, 'radius-md' => 24, 'radius-lg' => 28],
        };
    }
}
