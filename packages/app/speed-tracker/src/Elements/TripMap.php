<?php

namespace App\SpeedTracker\Elements;

use Native\Mobile\Edge\CallbackRegistry;
use Native\Mobile\Edge\Element;

/**
 * <native:trip-map>: a zoomable street map (MapLibre with OpenFreeMap on
 * Android, Apple Maps on iOS).
 *
 * - route: encoded polyline of the way ahead
 * - trail: encoded polyline already driven
 * - segments: JSON list of {"p": encoded polyline, "c": "#RRGGBB"} for a trip
 *   coloured by speed; its ends are marked
 * - latitude, longitude, heading: the position arrow
 * - destination: "latitude,longitude" of the flag
 * - follow: keep the arrow in view, turned to the direction of travel;
 *   otherwise the map fits what it shows
 * - interactive: pan, pinch and zoom buttons; when off, @press gets the tap
 * - embedded: with interactive, inside a scrolling screen: one finger scrolls
 *   the screen, two move the map
 * - appearance: "light", "dark" or "system"
 * - inset-top, inset-bottom, inset-left, inset-right: points covered by other content
 *
 * Give it a :key when the elements around it change, or it is rebuilt.
 */
class TripMap extends Element
{
    /**
     * A prop's length is sent as 16 bits.
     */
    private const MAX_STRING = 60_000;

    protected string $type = 'trip_map';

    /**
     * @var array<string, mixed>
     */
    protected array $mapProps = ['appearance' => 'system'];

    public static function make(): static
    {
        return new static;
    }

    public function applyAttributes(array $attrs): void
    {
        foreach (['route', 'trail', 'segments', 'destination', 'appearance'] as $name) {
            if (is_string($attrs[$name] ?? null) && strlen($attrs[$name]) <= self::MAX_STRING) {
                $this->mapProps[$name] = $attrs[$name];
            }
        }

        // As text: the wire's 32-bit floats would move the arrow by a metre.
        foreach (['latitude', 'longitude', 'heading'] as $name) {
            if (is_numeric($attrs[$name] ?? null)) {
                $this->mapProps[$name] = (string) $attrs[$name];
            }
        }

        foreach (['follow', 'interactive', 'embedded'] as $name) {
            $this->mapProps[$name] = (bool) ($attrs[$name] ?? false);
        }

        foreach (['inset-top' => 'inset_top', 'inset-bottom' => 'inset_bottom', 'inset-left' => 'inset_left', 'inset-right' => 'inset_right'] as $name => $prop) {
            $this->mapProps[$prop] = (float) ($attrs[$name] ?? 0);
        }

        $this->applyA11yAttributes($attrs);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(CallbackRegistry $registry): array
    {
        return $this->mapProps;
    }
}
