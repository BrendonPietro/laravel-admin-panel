<?php

namespace BrendonPietro\AdminPanel\Settings;

use BrendonPietro\AdminPanel\Tables\Column;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * One setting the app declares: key, type, label, default, validation rules
 * and hint. Values are stored as JSON and read back with the declared type.
 */
class SettingDefinition
{
    public const TYPES = ['text', 'phone', 'number', 'boolean', 'money', 'weight', 'date', 'list', 'json', 'select'];

    protected mixed $default = null;

    /** @var array<int, mixed> */
    protected array $rules = [];

    protected ?string $hint = null;

    /** @var array<string, string> */
    protected array $options = [];

    protected bool $multiline = false;

    protected string $unit = 'kg';

    /**
     * @param  string  $label  Plain text or a translation key.
     */
    public function __construct(
        public readonly string $group,
        public readonly string $name,
        public readonly string $type,
        protected string $label,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown setting type [{$type}].");
        }

        if (! preg_match('/^[a-z0-9_]+$/i', $name)) {
            throw new InvalidArgumentException("Setting names may only have letters, numbers and underscores: [{$name}].");
        }
    }

    public function key(): string
    {
        return $this->group.'.'.$this->name;
    }

    public function label(): string
    {
        return (string) __($this->label);
    }

    /**
     * The value when nothing was saved yet, in the stored form (cents, grams, 'Y-m-d', array…).
     */
    public function default(mixed $value): static
    {
        $this->default = $value;

        return $this;
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    /**
     * Extra validation rules (e.g. ['required', 'max:20']), added to the type's own.
     *
     * @param  array<int, mixed>|string  $rules
     */
    public function rules(array|string $rules): static
    {
        $this->rules = is_string($rules) ? explode('|', $rules) : $rules;

        return $this;
    }

    /**
     * @param  string  $hint  Plain text or a translation key.
     */
    public function hint(string $hint): static
    {
        $this->hint = $hint;

        return $this;
    }

    public function getHint(): ?string
    {
        return $this->hint === null ? null : (string) __($this->hint);
    }

    /**
     * @param  array<string, string>  $options  value => label (select settings)
     */
    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getOptions(): array
    {
        return array_map(fn ($label) => (string) __($label), $this->options);
    }

    /**
     * Shows a text setting as a textarea.
     */
    public function multiline(bool $multiline = true): static
    {
        $this->multiline = $multiline;

        return $this;
    }

    public function isMultiline(): bool
    {
        return $this->multiline;
    }

    /**
     * Unit a weight setting is shown in: kg or g (always stored in grams).
     */
    public function unit(string $unit): static
    {
        $this->unit = $unit === 'g' ? 'g' : 'kg';

        return $this;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function isRequired(): bool
    {
        return in_array('required', $this->rules, true);
    }

    /**
     * @return array<int, mixed>
     */
    public function validationRules(): array
    {
        $base = match ($this->type) {
            'text' => ['nullable', 'string', $this->multiline ? 'max:10000' : 'max:255'],
            // 10 or 11 digits, typed with or without the mask.
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\D*(?:\d\D*){10,11}$/'],
            'number' => ['nullable', 'numeric'],
            'boolean' => ['boolean'],
            'money' => ['nullable', 'integer'],
            'weight' => ['nullable', 'integer', 'min:0'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'list' => ['nullable', 'string', 'max:10000'],
            'json' => ['nullable', 'json'],
            'select' => ['nullable', Rule::in(array_keys($this->options))],
        };

        return [...$base, ...$this->rules];
    }

    /**
     * A stored value as the app reads it: int cents, int grams, bool,
     * CarbonImmutable dates, arrays for lists and JSON.
     */
    public function cast(mixed $stored): mixed
    {
        if ($stored === null) {
            return $this->type === 'boolean' ? false : ($this->type === 'list' ? [] : null);
        }

        return match ($this->type) {
            'text', 'select', 'phone' => (string) $stored,
            'number' => is_numeric($stored) ? $stored + 0 : null,
            'boolean' => (bool) $stored,
            'money', 'weight' => is_numeric($stored) ? (int) $stored : null,
            'date' => is_string($stored) && $stored !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $stored) ?: null : null,
            'list' => array_values(array_map('strval', (array) $stored)),
            'json' => $stored,
        };
    }

    /**
     * Turns a value the app passes (or the form sends) into the stored form.
     */
    public function toStored(mixed $value): mixed
    {
        if ($value === '' || $value === null) {
            return match ($this->type) {
                'boolean' => false,
                'list' => [],
                default => null,
            };
        }

        return match ($this->type) {
            'text', 'select' => (string) $value,
            'phone' => preg_replace('/\D/', '', (string) $value) ?: null,
            'number' => is_numeric($value) ? $value + 0 : null,
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'money', 'weight' => (int) $value,
            'date' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value,
            'list' => is_array($value)
                ? array_values(array_filter(array_map(fn ($item) => trim((string) $item), $value), fn ($item) => $item !== ''))
                : array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $value) ?: []), fn ($item) => $item !== '')),
            'json' => is_string($value) ? json_decode($value, true) : $value,
        };
    }

    /**
     * A stored value as the settings form shows it.
     */
    public function toForm(mixed $stored): mixed
    {
        return match ($this->type) {
            'boolean' => (bool) $stored,
            'money', 'weight' => is_numeric($stored) ? (int) $stored : null,
            'phone' => $stored === null ? '' : static::formatPhone((string) $stored),
            'number' => $stored === null ? '' : (string) $stored,
            'list' => implode("\n", (array) ($stored ?? [])),
            'json' => $stored === null ? '' : (string) json_encode($stored, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => $stored === null ? '' : (string) $stored,
        };
    }

    /**
     * A stored value as text (audit log, lists).
     */
    public function format(mixed $stored): string
    {
        if ($stored === null || $stored === '' || $stored === []) {
            return '';
        }

        $column = Column::make('value');

        return match ($this->type) {
            'money' => $column->money()->text(['value' => $stored]),
            'weight' => $column->weight($this->unit)->text(['value' => $stored]),
            'boolean' => $column->boolean()->text(['value' => (bool) $stored]),
            'date' => $column->date()->text(['value' => $stored]),
            'number' => is_numeric($stored) ? $column->number(is_float($stored + 0) ? 2 : 0)->text(['value' => $stored]) : (string) $stored,
            'select' => $this->getOptions()[(string) $stored] ?? (string) $stored,
            'phone' => static::formatPhone((string) $stored),
            'list' => implode(', ', array_map('strval', (array) $stored)),
            'json' => (string) json_encode($stored, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => is_scalar($stored) ? (string) $stored : (string) json_encode($stored),
        };
    }

    /**
     * Digits as the forms' phone mask shows them: (99) 9999-9999 or (99) 99999-9999.
     */
    public static function formatPhone(string $digits): string
    {
        $digits = preg_replace('/\D/', '', $digits) ?? '';

        return match (strlen($digits)) {
            10 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 4), substr($digits, 6)),
            11 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 5), substr($digits, 7)),
            default => $digits,
        };
    }
}
