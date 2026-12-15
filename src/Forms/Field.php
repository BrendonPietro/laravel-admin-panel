<?php

namespace BrendonPietro\AdminPanel\Forms;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Js;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ComponentAttributeBag;

/**
 * What every form component needs to know about its field: the input name,
 * the element id, the old value and the validation error.
 *
 * A field is either a regular one (`name="price"`, `name="items[0][qty]"`)
 * or a column of a repeater row (`row="qty"`), whose name, id, value and error
 * are bound on the client by the repeater.
 */
final class Field
{
    private static int $sequence = 0;

    private function __construct(
        public readonly ?string $name,
        public readonly string $id,
        public readonly ?string $row,
        public readonly ?string $error,
    ) {}

    public static function make(
        ?string $name = null,
        ?string $id = null,
        ?string $row = null,
        ?ViewErrorBag $errors = null,
        bool $includeNested = false,
    ): self {
        $dot = self::dotName($name);
        $error = null;

        if ($row === null && $dot !== null && $errors !== null) {
            $bag = $errors->getBag('default');
            $error = $bag->first($dot) ?: null;

            if ($error === null && $includeNested) {
                $error = $bag->first($dot.'.*') ?: null;
            }
        }

        // In a repeater row the id is bound on the client (fieldId()).
        $id ??= $dot !== null && $row === null ? 'ap-field-'.self::slug($dot) : 'ap-field-'.++self::$sequence;

        return new self($name, $id, $row, $error);
    }

    /**
     * items[0][qty] → items.0.qty (the key used by old() and the error bag).
     */
    public static function dotName(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        $name = preg_replace('/\[\]$/', '', $name);

        return trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    }

    public function dot(): ?string
    {
        return self::dotName($this->name);
    }

    public function inRow(): bool
    {
        return $this->row !== null;
    }

    public function hasError(): bool
    {
        return $this->error !== null;
    }

    /**
     * The value to show: the old input after a failed validation, otherwise $default.
     */
    public function value(mixed $default = null): mixed
    {
        $dot = $this->dot();

        if ($this->inRow() || $dot === null) {
            return $default;
        }

        return old($dot, $default);
    }

    public function hintId(): string
    {
        return $this->id.'-hint';
    }

    public function errorId(): string
    {
        return $this->id.'-error';
    }

    /**
     * Attributes for the element that holds the value (input, select, textarea).
     *
     * In a repeater row the name, id, value and aria state are bound to the row.
     *
     * @return array<string, mixed>
     */
    public function controlAttributes(bool $hasHint = false, bool $model = true, string $nameSuffix = ''): array
    {
        if ($this->inRow()) {
            $key = Js::from($this->row);
            $describedBy = "[rowError(index, {$key}) ? fieldId(index, {$key}) + '-error' : null"
                .($hasHint ? ", fieldId(index, {$key}) + '-hint'" : '')
                ."].filter(Boolean).join(' ') || null";

            return array_filter([
                'x-bind:name' => "fieldName(index, {$key})".($nameSuffix !== '' ? " + '{$nameSuffix}'" : ''),
                'x-bind:id' => "fieldId(index, {$key})",
                'x-model' => $model ? 'row['.$key.']' : null,
                'x-bind:aria-invalid' => "rowError(index, {$key}) ? 'true' : null",
                'x-bind:aria-describedby' => $describedBy,
            ]);
        }

        $describedBy = array_filter([
            $this->hasError() ? $this->errorId() : null,
            $hasHint ? $this->hintId() : null,
        ]);

        return array_filter([
            'name' => $this->name !== null ? $this->name.$nameSuffix : null,
            'id' => $this->id,
            'aria-invalid' => $this->hasError() ? 'true' : null,
            'aria-describedby' => $describedBy ? implode(' ', $describedBy) : null,
        ]);
    }

    /**
     * Splits the component attributes: the ones that must sit on the element
     * holding the value (wire:model, x-model…) and the rest.
     *
     * @return array{0: ComponentAttributeBag, 1: ComponentAttributeBag}
     */
    public static function splitModel(ComponentAttributeBag $attributes): array
    {
        $isModel = fn ($value, string $key) => Str::startsWith($key, ['wire:model', 'x-model']);

        return [$attributes->filter($isModel), $attributes->filter(fn ($value, string $key) => ! $isModel($value, $key))];
    }

    /**
     * Normalizes select options to a list of ['value' => string, 'label' => string, 'disabled' => bool].
     *
     * Accepts ['value' => 'Label'] maps, lists of arrays with value/label/disabled keys,
     * and collections of either. An option may also have `keywords` (a string or a list):
     * more terms the searchable select finds it by, kept as a list of strings.
     *
     * @return list<array{value: string, label: string, disabled: bool, keywords?: list<string>}>
     */
    public static function options(iterable $options): array
    {
        if ($options instanceof Collection) {
            $options = $options->all();
        }

        $normalized = [];

        foreach ($options as $key => $option) {
            if (is_array($option)) {
                $keywords = array_values(array_filter(array_map(strval(...), (array) ($option['keywords'] ?? [])), fn (string $keyword) => $keyword !== ''));

                $normalized[] = [
                    'value' => (string) ($option['value'] ?? $key),
                    'label' => (string) ($option['label'] ?? $option['value'] ?? $key),
                    'disabled' => (bool) ($option['disabled'] ?? false),
                    ...($keywords === [] ? [] : ['keywords' => $keywords]),
                ];

                continue;
            }

            $normalized[] = ['value' => (string) $key, 'label' => (string) $option, 'disabled' => false];
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    public static function selectedValues(mixed $value): array
    {
        if ($value instanceof Collection) {
            $value = $value->all();
        }

        return array_values(array_map(
            fn ($item) => (string) ($item instanceof \BackedEnum ? $item->value : $item),
            array_filter(Arr::wrap($value), fn ($item) => $item !== null && $item !== ''),
        ));
    }

    /**
     * Errors of a repeater, per row and column: [0 => ['qty' => 'message']].
     *
     * @return array<int, array<string, string>>
     */
    public static function rowErrors(?ViewErrorBag $errors, ?string $name): array
    {
        $dot = self::dotName($name);

        if ($errors === null || $dot === null) {
            return [];
        }

        $rows = [];
        $bag = $errors->getBag('default');

        foreach ($bag instanceof MessageBag ? $bag->messages() : [] as $key => $messages) {
            if (! preg_match('/^'.preg_quote($dot, '/').'\.(\d+)\.([^.]+)/', $key, $match)) {
                continue;
            }

            $rows[(int) $match[1]][$match[2]] ??= $messages[0];
        }

        return $rows;
    }

    private static function slug(string $dot): string
    {
        return Str::slug(str_replace(['.', '_'], '-', $dot)) ?: 'field';
    }
}
