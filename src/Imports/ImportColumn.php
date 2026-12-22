<?php

namespace BrendonPietro\AdminPanel\Imports;

use BackedEnum;
use BrendonPietro\AdminPanel\Forms\ScaledNumber;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A column an importer reads: its header in the spreadsheet, the field it
 * fills, its type, validation, example and hint.
 *
 *     ImportColumn::make('name', 'products.name')->required()->rules(['max:100'])->example('Chocolate cake'),
 *     ImportColumn::make('price', 'products.price')->money()->required()->example(4590),
 *     ImportColumn::make('weight', 'products.weight')->weight()->example(1500),
 *     ImportColumn::make('active', 'products.active')->boolean()->default(true),
 *
 * Values are converted from what people type in spreadsheets: money
 * "1.234,56" to cents, weight "1,5" (kg) to grams, yes/no, dates in the
 * app's date format, options by value or label.
 */
final class ImportColumn
{
    public const TYPES = ['text', 'integer', 'number', 'money', 'weight', 'boolean', 'date', 'select'];

    private string $type = 'text';

    private bool $required = false;

    /** @var array<int, mixed> */
    private array $rules = [];

    /** @var list<mixed> */
    private array $examples = [];

    private ?string $hint = null;

    private mixed $default = null;

    /** @var list<string> */
    private array $aliases = [];

    /** @var array<string, string> */
    private array $options = [];

    private int $decimals = 2;

    private string $unit = 'kg';

    private ?Closure $using = null;

    /**
     * @param  string  $field  The attribute it fills (the key in the row data).
     * @param  string|null  $label  The spreadsheet header: plain text or a translation key.
     */
    private function __construct(public readonly string $field, private readonly ?string $label) {}

    public static function make(string $field, ?string $label = null): self
    {
        return new self($field, $label);
    }

    public function label(): string
    {
        return $this->label !== null ? (string) __($this->label) : Str::headline($this->field);
    }

    // Types ---------------------------------------------------------------------------

    public function text(): self
    {
        return $this->type('text');
    }

    public function integer(): self
    {
        return $this->type('integer');
    }

    public function number(int $decimals = 2): self
    {
        $this->decimals = $decimals;

        return $this->type('number');
    }

    /** "1.234,56" or "R$ 1.234,56" → 123456 (cents). */
    public function money(): self
    {
        return $this->type('money');
    }

    /** "1,5" (kg) → 1500 (grams); with unit g, "350" → 350. */
    public function weight(string $unit = 'kg'): self
    {
        $this->unit = $unit === 'g' ? 'g' : 'kg';

        return $this->type('weight');
    }

    /** Yes/no, true/false, 1/0 (in English and the app's language). */
    public function boolean(): self
    {
        return $this->type('boolean');
    }

    /** In the app's date format (d/m/Y in pt_BR) or Y-m-d → "Y-m-d". */
    public function date(): self
    {
        return $this->type('date');
    }

    /**
     * One of the options, typed as the value or the label.
     *
     * @param  array<string|int, string>  $options  value => label (labels may be translation keys)
     */
    public function select(array $options): self
    {
        $this->options = array_combine(array_map('strval', array_keys($options)), array_values($options));

        return $this->type('select');
    }

    public function getType(): string
    {
        return $this->type;
    }

    // Options --------------------------------------------------------------------------

    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    /**
     * Laravel validation rules for the converted value (cents, grams, "Y-m-d"…).
     *
     * @param  array<int, mixed>|string  $rules
     */
    public function rules(array|string $rules): self
    {
        $this->rules = is_string($rules) ? explode('|', $rules) : $rules;

        return $this;
    }

    /**
     * @return array<int, mixed>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * Rules implied by the type, so size rules compare numbers (min:0 on a
     * money column means at least zero, not one character).
     *
     * @return list<string>
     */
    public function typeRules(): array
    {
        return in_array($this->type, ['integer', 'number', 'money', 'weight'], true) ? ['numeric'] : [];
    }

    /**
     * Example values for the template rows (one or two), in the stored form
     * (cents, grams, "Y-m-d", option value).
     */
    public function example(mixed ...$examples): self
    {
        $this->examples = array_slice(array_values($examples), 0, 2);

        return $this;
    }

    public function exampleCount(): int
    {
        return count($this->examples);
    }

    /**
     * @param  string  $hint  Plain text or a translation key.
     */
    public function hint(string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    public function getHint(): ?string
    {
        return $this->hint === null ? null : (string) __($this->hint);
    }

    /**
     * Value used when the cell is empty (in the stored form).
     */
    public function default(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    /**
     * Other header names that map to this column automatically.
     *
     * @param  list<string>  $aliases
     */
    public function aliases(array $aliases): self
    {
        $this->aliases = $aliases;

        return $this;
    }

    /**
     * Normalized names that match this column: the label, the field and the aliases.
     *
     * @return list<string>
     */
    public function matchNames(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $name) => self::normalizeHeader($name),
            [$this->label(), $this->field, ...$this->aliases],
        ))));
    }

    /**
     * Converts the value after the type conversion: fn ($value, array $row) => mixed.
     */
    public function using(Closure $using): self
    {
        $this->using = $using;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getOptions(): array
    {
        return array_map(fn (string $label) => (string) __($label), $this->options);
    }

    // Conversion -----------------------------------------------------------------------

    /**
     * Reads a cell. Returns the converted value, or a ParseError message when
     * the text does not fit the type.
     */
    public function parse(mixed $raw): mixed
    {
        if (self::isBlank($raw)) {
            return $this->default;
        }

        // A formula is kept as typed in a text; anywhere else it is no value: the
        // number readers would keep its digits ("=1+1" as 11).
        if ($this->type !== 'text' && is_string($raw) && str_starts_with(ltrim($raw), '=')) {
            return new ParseError(__('admin-panel::messages.import_error_formula'));
        }

        $value = match ($this->type) {
            'text' => $this->parseText($raw),
            'integer' => $this->parseInteger($raw),
            'number' => $this->parseDecimal($raw, $this->decimals, false),
            'money' => $this->parseScaled($raw, (int) config('admin-panel.forms.currency.decimals', 2)),
            'weight' => $this->unit === 'g' ? $this->parseInteger($raw) : $this->parseScaled($raw, 3),
            'boolean' => $this->parseBoolean($raw),
            'date' => $this->parseDate($raw),
            'select' => $this->parseOption($raw),
        };

        return $value;
    }

    /**
     * Applies using() to a value that converted without errors.
     *
     * @param  array<string, mixed>  $row
     */
    public function transform(mixed $value, array $row): mixed
    {
        return $this->using ? ($this->using)($value, $row) : $value;
    }

    /**
     * A stored value as people type it in the spreadsheet (template examples).
     */
    public function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        // A model may hold a choice as an enum.
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        return match ($this->type) {
            'money' => ScaledNumber::fromLang((int) config('admin-panel.forms.currency.decimals', 2))->format($value),
            'weight' => $this->unit === 'g' ? (string) $value : ScaledNumber::fromLang(3, 0)->format($value),
            'number' => number_format((float) $value, $this->decimals, (string) __('admin-panel::messages.decimal_separator'), ''),
            'boolean' => (string) __($value ? 'admin-panel::messages.yes' : 'admin-panel::messages.no'),
            'date' => CarbonImmutable::parse((string) $value)->format(self::dateFormat()),
            'select' => $this->getOptions()[(string) $value] ?? (string) $value,
            default => (string) $value,
        };
    }

    public function getExample(int $index = 0): string
    {
        return $this->display($this->examples[$index] ?? null);
    }

    /**
     * How to fill the column, for the template instructions.
     */
    public function typeDescription(): string
    {
        return match ($this->type) {
            'money' => (string) __('admin-panel::messages.import_type_money', ['example' => ScaledNumber::fromLang(2)->format(123456)]),
            'weight' => (string) __($this->unit === 'g' ? 'admin-panel::messages.import_type_weight_g' : 'admin-panel::messages.import_type_weight', ['example' => ScaledNumber::fromLang(3, 0)->format(1500)]),
            'number' => (string) __('admin-panel::messages.import_type_number', ['example' => number_format(1234.5, $this->decimals, (string) __('admin-panel::messages.decimal_separator'), '')]),
            'boolean' => (string) __('admin-panel::messages.import_type_boolean', ['yes' => __('admin-panel::messages.yes'), 'no' => __('admin-panel::messages.no')]),
            'date' => (string) __('admin-panel::messages.import_type_date', ['format' => self::dateFormatHint()]),
            'select' => (string) __('admin-panel::messages.import_type_select', ['options' => implode(', ', $this->getOptions())]),
            default => (string) __('admin-panel::messages.import_type_'.$this->type),
        };
    }

    // Helpers ---------------------------------------------------------------------------

    public static function isBlank(mixed $raw): bool
    {
        return $raw === null || (is_string($raw) && trim($raw) === '');
    }

    /**
     * Lower case, no accents, single spaces: "Preço (R$)" → "preco r".
     */
    public static function normalizeHeader(string $header): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($header))));
    }

    public static function dateFormat(): string
    {
        return (string) __('admin-panel::messages.date_format');
    }

    private static function dateFormatHint(): string
    {
        // The letters people read: dd/mm/aaaa in pt_BR, mm/dd/yyyy in English.
        return strtr(self::dateFormat(), [
            'd' => (string) __('admin-panel::messages.date_hint_day'),
            'm' => (string) __('admin-panel::messages.date_hint_month'),
            'Y' => (string) __('admin-panel::messages.date_hint_year'),
        ]);
    }

    private function type(string $type): self
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown import column type [{$type}].");
        }

        $this->type = $type;

        return $this;
    }

    private function parseText(mixed $raw): string
    {
        if ($raw instanceof DateTimeInterface) {
            return $raw->format(self::dateFormat());
        }

        if (is_float($raw) && floor($raw) === $raw && abs($raw) < 1e15) {
            return (string) (int) $raw;
        }

        return trim((string) $raw);
    }

    private function parseInteger(mixed $raw): int|ParseError
    {
        if (is_int($raw)) {
            return $raw;
        }

        $number = $this->parseDecimal($raw, 0, false);

        return $number instanceof ParseError || floor((float) $number) !== (float) $number
            ? new ParseError(__('admin-panel::messages.import_error_integer'))
            : (int) $number;
    }

    /**
     * A decimal number as an integer in the minor unit: "1.234,56" with 2 decimals → 123456.
     */
    private function parseScaled(mixed $raw, int $decimals): int|ParseError
    {
        $number = $this->parseDecimal($raw, $decimals, true);

        return $number instanceof ParseError ? $number : (int) round((float) $number * (10 ** $decimals));
    }

    /**
     * Numbers as people type them: "1.234,56", "1,234.56", "1234,5", "R$ 10", or a numeric cell.
     */
    private function parseDecimal(mixed $raw, int $decimals, bool $scaled): float|int|ParseError
    {
        $error = new ParseError(__($this->type === 'money' ? 'admin-panel::messages.import_error_money' : 'admin-panel::messages.import_error_number'));

        if (is_int($raw) || is_float($raw)) {
            return $raw;
        }

        if (! is_string($raw)) {
            return $error;
        }

        $text = (string) preg_replace('/[^\d,.\-]/', '', $raw);
        $negative = str_starts_with($text, '-');
        $text = ltrim($text, '-');

        if ($text === '' || ! preg_match('/^[\d.,]+$/', $text)) {
            return $error;
        }

        $decimalSeparator = (string) __('admin-panel::messages.decimal_separator');
        $lastComma = strrpos($text, ',');
        $lastDot = strrpos($text, '.');

        if ($lastComma !== false && $lastDot !== false) {
            // Both: the last one is the decimal separator.
            $decimal = $lastComma > $lastDot ? ',' : '.';
        } elseif ($lastComma !== false || $lastDot !== false) {
            $separator = $lastComma !== false ? ',' : '.';
            $groups = explode($separator, $text);
            $isThousands = count($groups) > 2
                || ($separator !== $decimalSeparator && strlen(end($groups)) === 3);
            $decimal = $isThousands ? null : $separator;
        } else {
            $decimal = null;
        }

        $integer = $decimal === null ? str_replace([',', '.'], '', $text) : str_replace([',', '.'], '', substr($text, 0, (int) strrpos($text, $decimal)));
        $fraction = $decimal === null ? '' : substr($text, (int) strrpos($text, $decimal) + 1);

        if ($integer === '' && $fraction === '') {
            return $error;
        }

        $number = (float) (($integer === '' ? '0' : $integer).($fraction === '' ? '' : '.'.$fraction));

        return $negative ? -$number : $number;
    }

    private function parseBoolean(mixed $raw): bool|ParseError
    {
        if (is_bool($raw)) {
            return $raw;
        }

        $text = self::normalizeHeader((string) $raw);
        $yes = ['1', 'true', 'yes', 'y', 'x', self::normalizeHeader((string) __('admin-panel::messages.yes'))];
        $no = ['0', 'false', 'no', 'n', self::normalizeHeader((string) __('admin-panel::messages.no'))];

        foreach (explode(',', (string) __('admin-panel::messages.import_boolean_true')) as $word) {
            $yes[] = self::normalizeHeader($word);
        }

        foreach (explode(',', (string) __('admin-panel::messages.import_boolean_false')) as $word) {
            $no[] = self::normalizeHeader($word);
        }

        return match (true) {
            in_array($text, $yes, true) => true,
            in_array($text, $no, true) => false,
            default => new ParseError(__('admin-panel::messages.import_error_boolean', ['yes' => __('admin-panel::messages.yes'), 'no' => __('admin-panel::messages.no')])),
        };
    }

    private function parseDate(mixed $raw): string|ParseError
    {
        if ($raw instanceof DateTimeInterface) {
            return $raw->format('Y-m-d');
        }

        // A spreadsheet date stored as a number (days since 1899-12-30).
        if ((is_int($raw) || is_float($raw)) && $raw >= 1 && $raw < 2958466) {
            return (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) floor($raw).' days')->format('Y-m-d');
        }

        $text = trim((string) $raw);

        foreach ([self::dateFormat(), 'Y-m-d', str_replace('Y', 'y', self::dateFormat())] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $text);

            if ($date !== false && $date->format($format) === $text) {
                return $date->format('Y-m-d');
            }

            // Days and months without a leading zero: 5/3/2026.
            $loose = strtr($format, ['d' => 'j', 'm' => 'n']);
            $date = DateTimeImmutable::createFromFormat('!'.$loose, $text);

            if ($date !== false && $date->format($loose) === $text) {
                return $date->format('Y-m-d');
            }
        }

        return new ParseError(__('admin-panel::messages.import_error_date', ['format' => self::dateFormatHint()]));
    }

    private function parseOption(mixed $raw): string|ParseError
    {
        $text = self::normalizeHeader($this->parseText($raw));

        foreach ($this->getOptions() as $value => $label) {
            if ($text === self::normalizeHeader((string) $value) || $text === self::normalizeHeader($label)) {
                return (string) $value;
            }
        }

        return new ParseError(__('admin-panel::messages.import_error_select', ['options' => implode(', ', $this->getOptions())]));
    }
}
