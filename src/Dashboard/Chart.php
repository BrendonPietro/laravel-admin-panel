<?php

namespace BrendonPietro\AdminPanel\Dashboard;

use BrendonPietro\AdminPanel\Formatting\Format;
use InvalidArgumentException;

/**
 * Data of a chart, built in PHP and drawn by Chart.js in the browser:
 *
 *     Chart::line()
 *         ->labels(['Jan', 'Feb', 'Mar'])
 *         ->dataset('Sales', [120000, 98000, 143000])        // money in cents
 *         ->dataset('Costs', [80000, 75000, 90000], color: 'danger')
 *         ->money();
 *
 *     Chart::bar()->stacked()->labels([...])->dataset(...)->dataset(...);
 *     Chart::doughnut()->labels(['Cakes', 'Sweets'])->dataset('Orders', [42, 17]);
 *
 * Each dataset has one value per label (null for a gap). Colors come from the
 * theme's chart palette (--ap-chart-1…8) in order; pass color to pin one: a
 * palette position (1–8) or a theme color name (primary, success, danger…).
 * A doughnut colors its slices with the palette.
 */
final class Chart
{
    public const LINE = 'line';

    public const BAR = 'bar';

    public const DOUGHNUT = 'doughnut';

    /** @var list<string> */
    private array $labels = [];

    /** @var list<array{label: string, data: list<int|float|null>, color: string|null}> */
    private array $datasets = [];

    private Format $format;

    private bool $stacked = false;

    private bool $sparkline = false;

    private function __construct(public readonly string $type)
    {
        $this->format = Format::number();
    }

    public static function line(): self
    {
        return new self(self::LINE);
    }

    public static function bar(): self
    {
        return new self(self::BAR);
    }

    public static function doughnut(): self
    {
        return new self(self::DOUGHNUT);
    }

    /**
     * @param  iterable<string|int>  $labels  one per point (x axis) or per slice
     */
    public function labels(iterable $labels): self
    {
        $this->labels = array_map('strval', array_values(is_array($labels) ? $labels : iterator_to_array($labels, false)));

        return $this;
    }

    /**
     * @param  iterable<int|float|null>  $data  one value per label, in the chart's unit (cents, grams…)
     * @param  int|string|null  $color  palette position (1–8) or theme color name; default: next palette color
     */
    public function dataset(string $label, iterable $data, int|string|null $color = null): self
    {
        if (is_string($color) && ! preg_match('/^[a-z][a-z0-9-]*$/', $color)) {
            throw new InvalidArgumentException("Chart colors are a palette position or a theme color name, not [{$color}].");
        }

        $values = array_values(is_array($data) ? $data : iterator_to_array($data, false));

        $this->datasets[] = [
            'label' => $label,
            'data' => array_map(fn ($value) => is_numeric($value) ? $value + 0 : null, $values),
            'color' => $color === null ? null : (string) $color,
        ];

        return $this;
    }

    /** Bars (or lines) of each label stacked on top of each other. */
    public function stacked(bool $stacked = true): self
    {
        $this->stacked = $stacked;

        return $this;
    }

    // Format of the values (axis, tooltips and the accessible table) ----------------

    public function number(int $decimals = 0): self
    {
        return $this->format(Format::number($decimals));
    }

    /** Values in cents. */
    public function money(?string $symbol = null, ?int $decimals = null): self
    {
        return $this->format(Format::money($symbol, $decimals));
    }

    /** Values in grams, shown in kg (or g). */
    public function weight(string $unit = 'kg'): self
    {
        return $this->format(Format::weight($unit));
    }

    /** Values already in percent. */
    public function percent(int $decimals = 1): self
    {
        return $this->format(Format::percent($decimals));
    }

    public function format(Format $format): self
    {
        $this->format = $format;

        return $this;
    }

    /** A small line with no axes, legend or tooltips (stat cards). */
    public function sparkline(bool $sparkline = true): self
    {
        $this->sparkline = $sparkline;

        return $this;
    }

    // Reading -----------------------------------------------------------------------

    /** @return list<string> */
    public function getLabels(): array
    {
        return $this->labels;
    }

    /** @return list<array{label: string, data: list<int|float|null>, color: string|null}> */
    public function getDatasets(): array
    {
        return $this->datasets;
    }

    public function getFormat(): Format
    {
        return $this->format;
    }

    public function isStacked(): bool
    {
        return $this->stacked;
    }

    /** No dataset has a value. */
    public function isEmpty(): bool
    {
        foreach ($this->datasets as $dataset) {
            foreach ($dataset['data'] as $value) {
                if ($value !== null) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * What the browser receives (resources/js/charts.js):
     *
     *     {
     *         "type": "line" | "bar" | "doughnut",
     *         "stacked": false,
     *         "sparkline": false,
     *         "locale": "pt-BR",
     *         "labels": ["Jan", "Feb"],
     *         "datasets": [{ "label": "Sales", "data": [120000, null], "color": null }],
     *         "format": { "type": "money", "scale": 2, "minDecimals": 2, "maxDecimals": 2, "prefix": "R$ ", "suffix": "" }
     *     }
     *
     * Values stay in their unit (cents, grams); the browser divides by 10^scale to show them.
     *
     * @return array{type: string, stacked: bool, sparkline: bool, locale: string, labels: list<string>, datasets: list<array{label: string, data: list<int|float|null>, color: string|null}>, format: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'stacked' => $this->stacked,
            'sparkline' => $this->sparkline,
            'locale' => str_replace('_', '-', app()->getLocale()),
            'labels' => $this->labels,
            'datasets' => $this->datasets,
            'format' => $this->format->toArray(),
        ];
    }
}
