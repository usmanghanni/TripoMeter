<?php

use App\Models\Setting;
use App\NativeComponents\Look;
use App\Support\Appearance;
use App\Support\Colour;
use App\Support\UiStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Native\Mobile\Testing\Native;
use Native\Mobile\UI\Theme;

uses(RefreshDatabase::class);

beforeEach(function () {
    Native::fakeBridge();
});

it('forces dark mode by using the dark tokens for both appearances', function () {
    $tokens = Appearance::tokens('dark', 'teal');

    expect($tokens['light'])->toBe($tokens['dark'])
        ->and($tokens['light']['background'])->toBe(Theme::all()['dark']['background']);
});

it('forces light mode by using the light tokens for both appearances', function () {
    $tokens = Appearance::tokens('light', 'teal');

    expect($tokens['dark'])->toBe($tokens['light'])
        ->and($tokens['dark']['background'])->toBe(Theme::all()['light']['background']);
});

it('follows the system with the accent applied to each appearance', function () {
    $tokens = Appearance::tokens('system', 'violet');

    expect($tokens['light']['primary'])->toBe('#6D28D9')
        ->and($tokens['dark']['primary'])->toBe('#A78BFA')
        ->and($tokens['light']['background'])->not->toBe($tokens['dark']['background']);
});

it('saves and applies each choice on the look screen at once', function () {
    Native::test(Look::class)
        ->tap('Dark')
        ->call('setAccent', 'blue');

    expect(Setting::current())
        ->theme_mode->toBe('dark')
        ->accent->toBe('blue')
        ->and(Theme::all()['light']['primary'])->toBe('#60A5FA'); // dark blue used in both appearances

    Appearance::apply('system', 'teal');
});

it('keeps every accent readable on its own colour', function (string $primary, string $onPrimary) {
    $luminance = function (string $hex): float {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    };
    $pair = [$luminance($primary), $luminance($onPrimary)];

    expect((max($pair) + 0.05) / (min($pair) + 0.05))->toBeGreaterThanOrEqual(4.5);
})->with(function () {
    foreach (Appearance::ACCENTS as $name => $accent) {
        yield "{$name} light" => array_values($accent['light']);
        yield "{$name} dark" => array_values($accent['dark']);
    }
});

it('lets the user switch between the three styles', function (string $style, string $label) {
    Native::test(Look::class)->call('setStyle', $style)->assertSet('style', $style);

    expect(Setting::current()->ui_style)->toBe($style)
        ->and(UiStyle::current()->label())->toBe($label);

    // Every main screen draws in it.
    foreach (['/', '/trips', '/stats', '/fuel', '/settings', '/settings/look', '/navigate', '/expenses', '/vehicles', '/about'] as $path) {
        Native::visit($path)->assertElement('column');
    }

    Appearance::apply('system', 'teal');
})->with([['minimal', 'Minimal'], ['glass', 'Glass'], ['material', 'Material']]);

it('takes any colour by slider or code', function () {
    $screen = Native::test(Look::class)->set('code', 'ffe600')->tap('Use code')->assertSet('accent', '#FFE600');

    expect(Setting::current()->accent)->toBe('#FFE600');

    $screen->set('code', 'yellow')->tap('Use code')
        ->assertSee('Enter six digits or letters A to F, like 1D4ED8.')
        ->assertSet('accent', '#FFE600');

    $screen->set('hue', 240)->assertSet('accent', Colour::fromHue(240, 100));

    Appearance::apply('system', 'teal');
});

it('keeps text readable in every style, mode and colour', function (string $accent) {
    foreach (UiStyle::cases() as $style) {
        $tokens = Appearance::tokens('system', $accent, $style);

        foreach (['light', 'dark'] as $mode) {
            $colours = $tokens[$mode];

            // See-through cards sit on either end of the backdrop.
            foreach (['wash-from', 'wash-to'] as $wash) {
                $behind = $style === UiStyle::Glass ? $colours[$wash] : $colours['background'];
                $card = strlen($colours['card']) === 9
                    ? Colour::mix(substr($colours['card'], 0, 7), $behind, hexdec(substr($colours['card'], 7)) / 255)
                    : $colours['card'];

                foreach ([$card, $behind, $colours['tint']] as $surface) {
                    foreach (['on-surface', 'on-surface-variant'] as $text) {
                        expect(Colour::contrast($colours[$text], $surface))->toBeGreaterThanOrEqual(4.5, "{$style->value} {$mode} {$text} on {$surface}");
                    }
                }
            }

            expect(Colour::contrast($colours['primary'], $colours['on-primary']))->toBeGreaterThanOrEqual(4.5)
                ->and(Colour::contrast($colours['secondary'], $colours['on-secondary']))->toBeGreaterThanOrEqual(4.5);
        }
    }
})->with(['teal', 'orange', '#FFE600', '#000000', '#FFFFFF', '#1400FF', '#7CFC00']);

it('converts colours to a hue and back', function () {
    expect(Colour::fromHue(0, 100, 50))->toBe('#FF0000')
        ->and(Colour::fromHue(120, 100, 50))->toBe('#00FF00')
        ->and(Colour::hueOf('#0000FF')['hue'])->toBe(240.0);
});
