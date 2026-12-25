<?php

namespace App\SpeedTracker\Elements;

use Native\Mobile\Edge\CallbackRegistry;
use Native\Mobile\Edge\Element;

/**
 * <native:speed-dial>: a 270° gauge in the theme's colours. Put the number
 * over it with a <stack>.
 *
 * - value, limit: 0-1 around the dial; limit 0 hides its mark
 * - over: draws the arc in the destructive colour
 * - stroke: thickness in points
 */
class SpeedDial extends Element
{
    protected string $type = 'speed_dial';

    /**
     * @var array<string, mixed>
     */
    protected array $dialProps = [];

    public static function make(): static
    {
        return new static;
    }

    public function applyAttributes(array $attrs): void
    {
        foreach (['value', 'limit'] as $name) {
            $this->dialProps[$name] = max(0.0, min(1.0, (float) ($attrs[$name] ?? 0)));
        }

        $this->dialProps['over'] = (bool) ($attrs['over'] ?? false);
        $this->dialProps['stroke'] = (float) ($attrs['stroke'] ?? 12);

        $this->applyA11yAttributes($attrs);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(CallbackRegistry $registry): array
    {
        return $this->dialProps;
    }
}
