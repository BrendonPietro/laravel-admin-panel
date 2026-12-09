<?php

namespace BrendonPietro\AdminPanel\Tables;

use BackedEnum;
use BrendonPietro\AdminPanel\Forms\ScaledNumber;
use BrendonPietro\AdminPanel\View\Components\Icon;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;
use LogicException;
use Stringable;
use UnitEnum;

/**
 * A table column: where its value comes from, how it is shown, and whether it
 * can be searched, sorted or hidden by the user.
 *
 *     Column::make('name', __('products.name'))->searchable()->sortable(),
 *     Column::make('category.name', __('products.category'))->searchable(),
 *     Column::make('price', __('products.price'))->money()->sortable(),
 *     Column::make('active', __('products.active'))->boolean(),
 *     Column::make('created_at', __('products.created_at'))->date()->hiddenByDefault(),
 */
final class Column
{
    private ?Closure $value = null;

    private ?Closure $formatter = null;

    private ?string $view = null;

    private bool|Closure $sortable = false;

    private bool|Closure $searchable = false;

    private bool $toggleable = true;

    private bool $hiddenByDefault = false;

    private bool $exportable = true;

    private string $align = 'start';

    private string $type = 'text';

    /** @var array<string, mixed> */
    private array $options = [];

    private function __construct(
        public readonly string $name,
        private readonly ?string $label,
    ) {}

    /**
     * @param  string  $name  attribute or dotted relation path (`category.name`)
     */
    public static function make(string $name, ?string $label = null): self
    {
        return new self($name, $label);
    }

    public function label(): string
    {
        return $this->label ?? Str::headline(str_replace('.', ' ', $this->name));
    }

    // Value and display -----------------------------------------------------------

    /**
     * Computes the raw value instead of reading the attribute: fn ($record) => …
     */
    public function value(Closure $value): self
    {
        $this->value = $value;

        return $this;
    }

    /**
     * Formats the value for display: fn ($value, $record) => string|Htmlable.
     * Strings are escaped; return an HtmlString for markup.
     */
    public function format(Closure $formatter): self
    {
        $this->formatter = $formatter;

        return $this;
    }

    /**
     * Renders the cell with a view, which receives `$record`, `$value` and `$column`.
     */
    public function view(string $view): self
    {
        $this->view = $view;

        return $this;
    }

    /**
     * Integer in cents shown as money: "R$ 1.234,56".
     */
    public function money(?string $symbol = null, ?int $decimals = null): self
    {
        return $this->as('money', ['symbol' => $symbol, 'decimals' => $decimals])->alignEnd();
    }

    /**
     * Integer in grams shown as "1,5 kg" (or "350 g" with unit g).
     */
    public function weight(string $unit = 'kg'): self
    {
        return $this->as('weight', ['unit' => $unit === 'g' ? 'g' : 'kg'])->alignEnd();
    }

    public function number(int $decimals = 0): self
    {
        return $this->as('number', ['decimals' => $decimals])->alignEnd();
    }

    public function boolean(): self
    {
        return $this->as('boolean')->alignCenter();
    }

    /**
     * @param  string|null  $format  PHP date format; defaults to the translation's date_format
     */
    public function date(?string $format = null): self
    {
        return $this->as('date', ['format' => $format]);
    }

    public function dateTime(?string $format = null): self
    {
        return $this->as('datetime', ['format' => $format]);
    }

    /**
     * Shows the value as a colored badge.
     *
     * @param  array<string, string>|Closure  $colors  value => theme color (`success`, `warning`…), or fn ($value, $record)
     * @param  array<string, string>  $labels  value => label; enums use their label() method or case name
     */
    public function badge(array|Closure $colors = [], array $labels = []): self
    {
        return $this->as('badge', ['colors' => $colors, 'labels' => $labels]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function as(string $type, array $options = []): self
    {
        $this->type = $type;
        $this->options = $options;

        return $this;
    }

    // Behaviour -------------------------------------------------------------------

    /**
     * @param  bool|Closure  $sortable  true, or fn (Builder $query, string $direction) for computed or relation columns
     */
    public function sortable(bool|Closure $sortable = true): self
    {
        $this->sortable = $sortable;

        return $this;
    }

    /**
     * @param  bool|Closure  $searchable  true, or fn (Builder $query, string $term) adding where clauses
     */
    public function searchable(bool|Closure $searchable = true): self
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * Whether the user can hide the column.
     */
    public function toggleable(bool $toggleable = true): self
    {
        $this->toggleable = $toggleable;

        return $this;
    }

    /**
     * Starts hidden; the user can show it from the columns menu.
     */
    public function hiddenByDefault(bool $hidden = true): self
    {
        $this->hiddenByDefault = $hidden;

        return $this;
    }

    /**
     * Whether the column goes to Excel, CSV and PDF exports (when visible).
     */
    public function exportable(bool $exportable = true): self
    {
        $this->exportable = $exportable;

        return $this;
    }

    public function isExportable(): bool
    {
        return $this->exportable;
    }

    public function alignEnd(): self
    {
        $this->align = 'end';

        return $this;
    }

    public function alignCenter(): self
    {
        $this->align = 'center';

        return $this;
    }

    public function alignStart(): self
    {
        $this->align = 'start';

        return $this;
    }

    public function isSortable(): bool
    {
        return $this->sortable !== false;
    }

    public function isSearchable(): bool
    {
        return $this->searchable !== false;
    }

    public function isToggleable(): bool
    {
        return $this->toggleable;
    }

    public function isHiddenByDefault(): bool
    {
        return $this->toggleable && $this->hiddenByDefault;
    }

    public function align(): string
    {
        return $this->align;
    }

    public function type(): string
    {
        return $this->type;
    }

    // Exports ---------------------------------------------------------------------

    /**
     * The value for an Excel cell: numbers and dates as real numbers and
     * dates (money in units, weight in kg), everything else as the text shown.
     */
    public function spreadsheetValue(mixed $record): mixed
    {
        if ($this->formatter !== null) {
            return $this->text($record);
        }

        $value = $this->getValue($record);

        if ($value === null || $value === '') {
            return null;
        }

        return match ($this->type) {
            'money' => is_numeric($value) ? (float) $value / (10 ** $this->moneyDecimals()) : $this->text($record),
            'weight' => is_numeric($value) ? ($this->options['unit'] === 'g' ? (int) $value : (float) $value / 1000) : $this->text($record),
            'number' => is_numeric($value) ? $value + 0 : $this->text($record),
            'date', 'datetime' => $value instanceof DateTimeInterface ? $value : Carbon::parse((string) $value),
            default => $this->text($record),
        };
    }

    /**
     * The Excel number format of the column's cells, or null for text.
     */
    public function spreadsheetFormat(): ?string
    {
        if ($this->formatter !== null) {
            return null;
        }

        return match ($this->type) {
            'money' => $this->excelNumberFormat($this->moneyDecimals(), $this->options['symbol'] ?? config('admin-panel.forms.currency.symbol'), true),
            'weight' => $this->options['unit'] === 'g' ? '#,##0" g"' : '#,##0.000" kg"',
            'number' => $this->excelNumberFormat((int) $this->options['decimals']),
            'date' => self::excelDateFormat((string) ($this->options['format'] ?? __('admin-panel::messages.date_format'))),
            'datetime' => self::excelDateFormat((string) ($this->options['format'] ?? __('admin-panel::messages.datetime_format'))),
            default => null,
        };
    }

    /**
     * The value for a CSV cell: numbers without symbol or thousands
     * separator (so spreadsheets read them as numbers), the rest as shown.
     */
    public function csvValue(mixed $record): string
    {
        $value = $this->spreadsheetValue($record);

        if (is_int($value) || is_float($value)) {
            $decimals = match ($this->type) {
                'money' => $this->moneyDecimals(),
                'weight' => $this->options['unit'] === 'g' ? 0 : 3,
                default => (int) ($this->options['decimals'] ?? 0),
            };

            $text = number_format((float) $value, $decimals, (string) __('admin-panel::messages.decimal_separator'), '');

            // 1,500 kg → 1,5
            return $this->type === 'weight' && $decimals > 0 ? rtrim(rtrim($text, '0'), (string) __('admin-panel::messages.decimal_separator')) : $text;
        }

        return $this->text($record);
    }

    private function moneyDecimals(): int
    {
        return $this->options['decimals'] ?? (int) config('admin-panel.forms.currency.decimals', 2);
    }

    private function excelNumberFormat(int $decimals, ?string $symbol = null, bool $money = false): string
    {
        $format = '#,##0'.($decimals > 0 ? '.'.str_repeat('0', $decimals) : '');

        if ($money && $symbol) {
            $format = '"'.str_replace('"', '', $symbol).' "'.$format;
        }

        return $format;
    }

    /**
     * A PHP date format as an Excel one: d/m/Y H:i → dd/mm/yyyy hh:mm.
     */
    private static function excelDateFormat(string $format): string
    {
        $map = ['d' => 'dd', 'j' => 'd', 'm' => 'mm', 'n' => 'm', 'Y' => 'yyyy', 'y' => 'yy', 'H' => 'hh', 'G' => 'h', 'h' => 'hh', 'g' => 'h', 'i' => 'mm', 's' => 'ss', 'A' => 'AM/PM', 'a' => 'am/pm'];
        $excel = '';

        foreach (str_split($format) as $char) {
            $excel .= $map[$char] ?? (ctype_alpha($char) ? '' : $char);
        }

        return trim($excel) !== '' ? trim($excel) : 'dd/mm/yyyy';
    }

    // Query -----------------------------------------------------------------------

    public function applySort(Builder $query, string $direction): void
    {
        if ($this->sortable instanceof Closure) {
            ($this->sortable)($query, $direction);

            return;
        }

        if (str_contains($this->name, '.')) {
            throw new LogicException("Column [{$this->name}] is a relation: pass a closure to sortable() to sort it.");
        }

        $query->orderBy($query->qualifyColumn($this->name), $direction);
    }

    /**
     * Adds an OR condition matching the term; call it inside a where group.
     */
    public function applySearch(Builder $query, string $term): void
    {
        if ($this->searchable instanceof Closure) {
            $query->orWhere(fn (Builder $query) => ($this->searchable)($query, $term));

            return;
        }

        if (! str_contains($this->name, '.')) {
            $query->orWhereLike($query->qualifyColumn($this->name), '%'.$term.'%');

            return;
        }

        $relation = Str::beforeLast($this->name, '.');
        $attribute = Str::afterLast($this->name, '.');

        $query->orWhereHas($relation, fn (Builder $query) => $query->whereLike($query->qualifyColumn($attribute), '%'.$term.'%'));
    }

    // Values ----------------------------------------------------------------------

    /**
     * The raw value (used for display and by exporters).
     */
    public function getValue(mixed $record): mixed
    {
        return $this->value ? ($this->value)($record) : data_get($record, $this->name);
    }

    /**
     * The value as plain text, formatted like the cell (for exports and labels).
     */
    public function text(mixed $record): string
    {
        $value = $this->getValue($record);

        if ($this->formatter) {
            $formatted = ($this->formatter)($value, $record);

            return $formatted instanceof Htmlable ? trim(strip_tags($formatted->toHtml())) : (string) $formatted;
        }

        return match ($this->type) {
            'money' => $this->formatMoney($value),
            'weight' => $this->formatWeight($value),
            'number' => $this->formatNumber($value),
            'boolean' => $value === null ? '' : (string) __($value ? 'admin-panel::messages.yes' : 'admin-panel::messages.no'),
            'date', 'datetime' => $this->formatDate($value),
            'badge' => $this->badgeLabel($value),
            default => $this->stringify($value),
        };
    }

    /**
     * The cell content as HTML.
     */
    public function render(mixed $record): Htmlable
    {
        if ($this->view !== null) {
            return new HtmlString(view($this->view, ['record' => $record, 'value' => $this->getValue($record), 'column' => $this])->render());
        }

        if ($this->formatter) {
            $formatted = ($this->formatter)($this->getValue($record), $record);

            return $formatted instanceof Htmlable ? $formatted : new HtmlString(e((string) $formatted));
        }

        $value = $this->getValue($record);

        if ($value === null || $value === '') {
            return new HtmlString('<span class="ap-table__empty-value" aria-hidden="true">—</span>');
        }

        return match ($this->type) {
            'boolean' => $this->renderBoolean((bool) $value),
            'badge' => $this->renderBadge($value, $record),
            default => new HtmlString(e($this->text($record))),
        };
    }

    private function formatMoney(mixed $value): string
    {
        $decimals = $this->options['decimals'] ?? (int) config('admin-panel.forms.currency.decimals', 2);
        $formatted = ScaledNumber::fromLang($decimals)->format($value);

        if ($formatted === '') {
            return '';
        }

        $symbol = $this->options['symbol'] ?? config('admin-panel.forms.currency.symbol');

        return $symbol ? $symbol.' '.$formatted : $formatted;
    }

    private function formatWeight(mixed $value): string
    {
        $grams = $this->options['unit'] === 'g';
        $formatted = ScaledNumber::fromLang($grams ? 0 : 3, 0)->format($value);

        return $formatted === '' ? '' : $formatted.' '.($grams ? 'g' : 'kg');
    }

    private function formatNumber(mixed $value): string
    {
        if (! is_numeric($value)) {
            return $this->stringify($value);
        }

        $decimals = $this->options['decimals'];

        return number_format((float) $value, $decimals, (string) __('admin-panel::messages.decimal_separator'), (string) __('admin-panel::messages.thousands_separator'));
    }

    private function formatDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse((string) $value);
        $format = $this->options['format'] ?? (string) __($this->type === 'date' ? 'admin-panel::messages.date_format' : 'admin-panel::messages.datetime_format');

        return $date->translatedFormat($format);
    }

    private function badgeLabel(mixed $value): string
    {
        $key = $this->key($value);

        if (array_key_exists($key, $this->options['labels'])) {
            return (string) $this->options['labels'][$key];
        }

        if ($value instanceof UnitEnum) {
            return method_exists($value, 'label') ? (string) $value->label() : $value->name;
        }

        return $this->stringify($value);
    }

    private function renderBoolean(bool $value): Htmlable
    {
        $label = e(__($value ? 'admin-panel::messages.yes' : 'admin-panel::messages.no'));
        $icon = (new Icon($value ? 'check' : 'x', size: 'sm'))->svg(new ComponentAttributeBag);
        $class = $value ? 'ap-table__bool ap-table__bool--yes' : 'ap-table__bool ap-table__bool--no';

        return new HtmlString('<span class="'.$class.'">'.$icon.'<span class="ap-sr-only">'.$label.'</span></span>');
    }

    private function renderBadge(mixed $value, mixed $record): Htmlable
    {
        $colors = $this->options['colors'];
        $color = $colors instanceof Closure ? $colors($value, $record) : ($colors[$this->key($value)] ?? null);

        if ($color === null && $value instanceof UnitEnum && method_exists($value, 'color')) {
            $color = $value->color();
        }

        $color = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($color ?: 'secondary')));

        return new HtmlString('<span class="ap-badge ap-badge--'.$color.'">'.e($this->badgeLabel($value)).'</span>');
    }

    private function key(mixed $value): string
    {
        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $this->formatDateValue($value),
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value), $value instanceof Stringable => (string) $value,
            default => '',
        };
    }

    private function formatDateValue(DateTimeInterface $value): string
    {
        return Carbon::instance($value)->translatedFormat((string) __('admin-panel::messages.datetime_format'));
    }
}
