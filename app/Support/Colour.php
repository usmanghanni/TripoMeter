<?php

namespace App\Support;

/**
 * Small colour helpers for building themes from any accent. Colours are
 * "#RRGGBB".
 */
class Colour
{
    /**
     * WCAG AA contrast for normal text.
     */
    public const READABLE = 4.5;

    public static function isHex(string $value): bool
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1;
    }

    /**
     * $colour laid over $base at $amount (0-1) opacity.
     */
    public static function mix(string $colour, string $base, float $amount): string
    {
        $over = self::channels($colour);
        $under = self::channels($base);

        return self::fromChannels(array_map(
            fn (int $top, int $bottom): float => $top * $amount + $bottom * (1 - $amount),
            $over,
            $under,
        ));
    }

    /**
     * WCAG contrast ratio, 1 (none) to 21.
     */
    public static function contrast(string $first, string $second): float
    {
        $luminances = [self::luminance($first), self::luminance($second)];

        return (max($luminances) + 0.05) / (min($luminances) + 0.05);
    }

    /**
     * $colour moved towards $towards just far enough to be readable on
     * $background.
     */
    public static function readable(string $colour, string $background, string $towards): string
    {
        for ($amount = 0.0; $amount < 1.0; $amount += 0.04) {
            $candidate = self::mix($towards, $colour, $amount);

            if (self::contrast($candidate, $background) >= self::READABLE) {
                return $candidate;
            }
        }

        return $towards;
    }

    /**
     * A vivid colour from a hue (0-360) and a strength (0-100).
     */
    public static function fromHue(float $hue, float $strength = 75, float $lightness = 45): string
    {
        $hue = fmod(max(0.0, $hue), 360.0);
        $saturation = max(0.0, min(100.0, $strength)) / 100;
        $lightness = max(0.0, min(100.0, $lightness)) / 100;
        $chroma = $saturation * min($lightness, 1 - $lightness);

        $channel = function (int $offset) use ($hue, $lightness, $chroma): float {
            $position = fmod($offset + $hue / 30, 12);

            return ($lightness - $chroma * max(-1, min($position - 3, 9 - $position, 1))) * 255;
        };

        return self::fromChannels([$channel(0), $channel(8), $channel(4)]);
    }

    /**
     * @return array{hue: float, strength: float}
     */
    public static function hueOf(string $colour): array
    {
        [$red, $green, $blue] = array_map(fn (int $channel): float => $channel / 255, self::channels($colour));
        $max = max($red, $green, $blue);
        $min = min($red, $green, $blue);
        $chroma = $max - $min;
        $lightness = ($max + $min) / 2;

        $hue = match (true) {
            $chroma === 0.0 => 0.0,
            $max === $red => fmod(($green - $blue) / $chroma + 6, 6),
            $max === $green => ($blue - $red) / $chroma + 2,
            default => ($red - $green) / $chroma + 4,
        };

        return [
            'hue' => $hue * 60,
            'strength' => $chroma === 0.0 ? 0.0 : $chroma / (1 - abs(2 * $lightness - 1)) * 100,
        ];
    }

    private static function luminance(string $colour): float
    {
        [$red, $green, $blue] = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($colour));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /**
     * @return array{int, int, int}
     */
    private static function channels(string $colour): array
    {
        return array_map(hexdec(...), str_split(substr($colour, -6), 2));
    }

    /**
     * @param  array<int, float|int>  $channels
     */
    private static function fromChannels(array $channels): string
    {
        return '#'.implode('', array_map(
            fn (float|int $channel): string => sprintf('%02X', max(0, min(255, (int) round($channel)))),
            $channels,
        ));
    }
}
