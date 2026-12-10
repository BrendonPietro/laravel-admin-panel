<?php

namespace BrendonPietro\AdminPanel\Dashboard;

use BrendonPietro\AdminPanel\Formatting\Format;

/**
 * What a stat card shows:
 *
 *     Stat::make($thisMonth)->money()->previous($lastMonth)
 *         ->description(__('sales.vs_last_month'))->icon('wallet')->url(route('orders.index'))
 *         ->sparkline([1200, 900, 1500, 1800]);
 */
final class Stat
{
    private Format $format;

    private int|float|null $previous = null;

    private bool $increaseIsGood = true;

    private ?string $description = null;

    private ?string $icon = null;

    private ?string $url = null;

    /** @var list<int|float|null> */
    private array $sparkline = [];

    private function __construct(private readonly int|float|null $value)
    {
        $this->format = Format::number();
    }

    public static function make(int|float|null $value): self
    {
        return new self($value);
    }

    // Format ------------------------------------------------------------------------

    public function number(int $decimals = 0): self
    {
        $this->format = Format::number($decimals);

        return $this;
    }

    /** The value in cents (the currency's minor unit). */
    public function money(?string $symbol = null, ?int $decimals = null): self
    {
        $this->format = Format::money($symbol, $decimals);

        return $this;
    }

    /** The value in grams, shown in kg (or in g with unit "g"). */
    public function weight(string $unit = 'kg'): self
    {
        $this->format = Format::weight($unit);

        return $this;
    }

    /** The value already in percent (12.5 → "12,5%"). */
    public function percent(int $decimals = 1): self
    {
        $this->format = Format::percent($decimals);

        return $this;
    }

    // Comparison --------------------------------------------------------------------

    /**
     * The value of the previous period, in the same unit: shows the change in %.
     */
    public function previous(int|float|null $value): self
    {
        $this->previous = $value;

        return $this;
    }

    /**
     * Whether going up is good news (green) — false for costs, late orders…
     */
    public function increaseIsGood(bool $good = true): self
    {
        $this->increaseIsGood = $good;

        return $this;
    }

    // Extras ------------------------------------------------------------------------

    /** A short line under the value, e.g. "vs. last month". */
    public function description(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /** An icon of the panel's set (or one the app registered). */
    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /** Makes the card a link (e.g. to the list behind the number). */
    public function url(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Recent values, oldest first, drawn as a small line under the number.
     *
     * @param  iterable<int|float|null>  $values
     */
    public function sparkline(iterable $values): self
    {
        $this->sparkline = array_values(is_array($values) ? $values : iterator_to_array($values, false));

        return $this;
    }

    // Reading -----------------------------------------------------------------------

    public function value(): int|float|null
    {
        return $this->value;
    }

    public function formatted(): string
    {
        return $this->value === null ? '—' : $this->format->format($this->value);
    }

    public function format(): Format
    {
        return $this->format;
    }

    public function delta(): ?Delta
    {
        return Delta::between($this->value, $this->previous, $this->increaseIsGood);
    }

    public function previousFormatted(): ?string
    {
        return $this->previous === null ? null : $this->format->format($this->previous);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    /**
     * The sparkline as a chart (see Chart): null when there are fewer than 2 points.
     */
    public function sparklineChart(string $label): ?Chart
    {
        if (count($this->sparkline) < 2) {
            return null;
        }

        return Chart::line()
            ->labels(array_map('strval', array_keys($this->sparkline)))
            ->dataset($label, $this->sparkline)
            ->format($this->format)
            ->sparkline();
    }
}
