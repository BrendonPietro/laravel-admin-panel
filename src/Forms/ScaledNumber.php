<?php

namespace BrendonPietro\AdminPanel\Forms;

/**
 * Integers stored in a minor unit (cents, grams) shown as decimals.
 *
 * Mirrors the formatting done in the browser by the apScaledNumber component,
 * so the server-rendered value matches what the user sees after typing.
 */
final class ScaledNumber
{
    /**
     * @param  int  $decimals  digits of the minor unit (2 for cents, 3 for grams shown as kg)
     * @param  int  $minDecimals  fraction digits always shown; trailing zeros beyond it are trimmed
     */
    public function __construct(
        public readonly int $decimals,
        public readonly int $minDecimals,
        public readonly string $decimalSeparator,
        public readonly string $thousandsSeparator,
    ) {}

    public static function fromLang(int $decimals, ?int $minDecimals = null): self
    {
        return new self(
            $decimals,
            $minDecimals ?? $decimals,
            (string) __('admin-panel::messages.decimal_separator'),
            (string) __('admin-panel::messages.thousands_separator'),
        );
    }

    public function format(int|float|string|null $units): string
    {
        if ($units === null || $units === '' || ! is_numeric($units)) {
            return '';
        }

        $units = (int) round((float) $units);
        $negative = $units < 0;
        $units = abs($units);
        $factor = 10 ** $this->decimals;

        $integer = number_format(intdiv($units, $factor), 0, '', $this->thousandsSeparator);
        $fraction = $this->decimals > 0 ? str_pad((string) ($units % $factor), $this->decimals, '0', STR_PAD_LEFT) : '';
        $fraction = substr($fraction, 0, max($this->minDecimals, strlen(rtrim($fraction, '0'))));

        return ($negative ? '-' : '').$integer.($fraction !== '' ? $this->decimalSeparator.$fraction : '');
    }

    /**
     * @return array{decimals: int, minDecimals: int, decimal: string, thousands: string}
     */
    public function toArray(): array
    {
        return [
            'decimals' => $this->decimals,
            'minDecimals' => $this->minDecimals,
            'decimal' => $this->decimalSeparator,
            'thousands' => $this->thousandsSeparator,
        ];
    }
}
