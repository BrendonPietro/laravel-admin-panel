<?php

namespace BrendonPietro\AdminPanel\Formatting;

use BrendonPietro\AdminPanel\Forms\ScaledNumber;

/**
 * How a value is shown: a number, money (from cents), a weight (from grams)
 * or a percentage. Used by table columns and dashboard widgets, and sent to
 * the browser so charts format their axes and tooltips the same way.
 */
final class Format
{
    public const NUMBER = 'number';

    public const MONEY = 'money';

    public const WEIGHT = 'weight';

    public const PERCENT = 'percent';

    /**
     * @param  array<string, mixed>  $options
     */
    private function __construct(
        public readonly string $type,
        public readonly array $options = [],
    ) {}

    public static function number(int $decimals = 0): self
    {
        return new self(self::NUMBER, ['decimals' => max(0, $decimals)]);
    }

    /**
     * Integer in the minor unit (cents when decimals is 2): 123456 → "R$ 1.234,56".
     */
    public static function money(?string $symbol = null, ?int $decimals = null): self
    {
        return new self(self::MONEY, ['symbol' => $symbol, 'decimals' => $decimals]);
    }

    /**
     * Integer in grams: 1500 → "1,5 kg" (or "1.500 g" with unit g).
     */
    public static function weight(string $unit = 'kg'): self
    {
        return new self(self::WEIGHT, ['unit' => $unit === 'g' ? 'g' : 'kg']);
    }

    /**
     * A value already in percent: 12.5 → "12,5%".
     */
    public static function percent(int $decimals = 1): self
    {
        return new self(self::PERCENT, ['decimals' => max(0, $decimals)]);
    }

    public function format(int|float|string|null $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '';
        }

        return match ($this->type) {
            self::MONEY => $this->formatMoney($value),
            self::WEIGHT => $this->formatWeight($value),
            self::PERCENT => self::decimal((float) $value, $this->options['decimals'], trim: true).'%',
            default => self::decimal((float) $value, $this->options['decimals']),
        };
    }

    /**
     * What the browser needs to format like format() does (resources/js/chart-format.js):
     * the value is divided by 10^scale (cents, grams shown as kg), then shown by
     * Intl with minDecimals–maxDecimals fraction digits, between prefix and suffix.
     *
     * @return array{type: string, scale: int, minDecimals: int, maxDecimals: int, prefix: string, suffix: string}
     */
    public function toArray(): array
    {
        $scaled = $this->scaledNumber();

        return [
            'type' => $this->type,
            'scale' => $scaled === null ? 0 : $scaled->decimals,
            'minDecimals' => $scaled === null ? ($this->type === self::PERCENT ? 0 : $this->options['decimals']) : $scaled->minDecimals,
            'maxDecimals' => $scaled === null ? $this->options['decimals'] : $scaled->decimals,
            'prefix' => $this->type === self::MONEY && $this->symbol() ? $this->symbol().' ' : '',
            'suffix' => match ($this->type) {
                self::WEIGHT => ' '.$this->options['unit'],
                self::PERCENT => '%',
                default => '',
            },
        ];
    }

    private function formatMoney(int|float|string $value): string
    {
        $formatted = $this->scaledNumber()?->format($value) ?? '';

        return $formatted !== '' && $this->symbol() ? $this->symbol().' '.$formatted : $formatted;
    }

    private function formatWeight(int|float|string $value): string
    {
        $formatted = $this->scaledNumber()?->format($value) ?? '';

        return $formatted === '' ? '' : $formatted.' '.$this->options['unit'];
    }

    private function scaledNumber(): ?ScaledNumber
    {
        return match ($this->type) {
            self::MONEY => ScaledNumber::fromLang($this->options['decimals'] ?? (int) config('admin-panel.forms.currency.decimals', 2)),
            self::WEIGHT => ScaledNumber::fromLang($this->options['unit'] === 'g' ? 0 : 3, 0),
            default => null,
        };
    }

    private function symbol(): ?string
    {
        return $this->options['symbol'] ?? config('admin-panel.forms.currency.symbol');
    }

    /**
     * Number with the language's separators; trim drops trailing zeros ("12,0" → "12").
     */
    public static function decimal(float $value, int $decimals, bool $trim = false): string
    {
        $formatted = number_format($value, $decimals, (string) __('admin-panel::messages.decimal_separator'), (string) __('admin-panel::messages.thousands_separator'));

        if ($trim && $decimals > 0) {
            $separator = (string) __('admin-panel::messages.decimal_separator');
            $formatted = rtrim(rtrim($formatted, '0'), $separator);
        }

        // "-0" after rounding a tiny negative number.
        return $formatted === '-0' ? '0' : $formatted;
    }
}
