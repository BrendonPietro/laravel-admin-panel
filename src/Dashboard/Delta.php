<?php

namespace BrendonPietro\AdminPanel\Dashboard;

use BrendonPietro\AdminPanel\Formatting\Format;

/**
 * Change of a value against the previous period, for stat cards.
 *
 * - percent is relative to the size of the previous value, so it also reads
 *   right with negatives: from -100 to -50 is +50% (it went up);
 * - previous 0 and a new value is "new" (no percentage: it can't be divided by 0);
 * - tone says if the change is good news, from whether going up is good.
 */
final class Delta
{
    public const UP = 'up';

    public const DOWN = 'down';

    public const FLAT = 'flat';

    private function __construct(
        public readonly string $direction,
        public readonly ?float $percent,
        public readonly bool $isNew,
        public readonly bool $increaseIsGood,
    ) {}

    public static function between(int|float|null $current, int|float|null $previous, bool $increaseIsGood = true): ?self
    {
        if ($current === null || $previous === null) {
            return null;
        }

        $difference = $current - $previous;
        $direction = match (true) {
            $difference > 0 => self::UP,
            $difference < 0 => self::DOWN,
            default => self::FLAT,
        };

        if ($previous == 0) {
            return new self($direction, $direction === self::FLAT ? 0.0 : null, $direction !== self::FLAT, $increaseIsGood);
        }

        $percent = round($difference / abs($previous) * 100, 1);

        // Rounds to 0% (e.g. 1000 → 1000.4): no change worth an arrow.
        if ($percent == 0) {
            return new self(self::FLAT, 0.0, false, $increaseIsGood);
        }

        return new self($direction, $percent, false, $increaseIsGood);
    }

    /**
     * success (good news), danger (bad news) or neutral.
     */
    public function tone(): string
    {
        if ($this->direction === self::FLAT) {
            return 'neutral';
        }

        return ($this->direction === self::UP) === $this->increaseIsGood ? 'success' : 'danger';
    }

    public function icon(): string
    {
        return match ($this->direction) {
            self::UP => 'arrow-up',
            self::DOWN => 'arrow-down',
            default => 'minus',
        };
    }

    /**
     * "+12,5%", "−8%", "0%" or "new".
     */
    public function label(): string
    {
        if ($this->isNew) {
            return (string) __('admin-panel::messages.widget_delta_new');
        }

        $number = Format::decimal(abs((float) $this->percent), 1, trim: true).'%';

        return match ($this->direction) {
            self::UP => '+'.$number,
            self::DOWN => '−'.$number,
            default => $number,
        };
    }

    /**
     * Full sentence for screen readers: "Up 12.5% from the previous period".
     */
    public function description(): string
    {
        if ($this->isNew) {
            return (string) __('admin-panel::messages.widget_delta_new_description');
        }

        return (string) __('admin-panel::messages.widget_delta_'.$this->direction, [
            'percent' => Format::decimal(abs((float) $this->percent), 1, trim: true).'%',
        ]);
    }
}
