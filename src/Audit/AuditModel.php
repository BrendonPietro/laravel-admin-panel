<?php

namespace BrendonPietro\AdminPanel\Audit;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * How the audit screens show one model: its name, the title of each record
 * and the label and format of its fields.
 *
 *     $audit->model(Order::class, 'orders.title')
 *         ->title(fn (Order $order) => '#'.$order->number)
 *         ->field('total', 'orders.total', 'money')
 *         ->field('weight', 'orders.weight', 'weight');
 */
class AuditModel
{
    /** @var array<string, array{label: string|null, format: string|Closure|null}> */
    protected array $fields = [];

    protected ?Closure $title = null;

    /**
     * @param  string|null  $label  Plain text or a translation key.
     */
    public function __construct(public readonly string $class, protected ?string $label = null) {}

    /**
     * @param  string  $label  Plain text or a translation key.
     */
    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function label(): string
    {
        return $this->label !== null ? (string) __($this->label) : class_basename($this->class);
    }

    /**
     * How a record is named in the log, saved when the entry is written
     * (so it survives the record). Default: its name, title or e-mail.
     *
     * @param  Closure(Model): ?string  $title
     */
    public function title(Closure $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @param  string|null  $label  Plain text or a translation key.
     * @param  string|Closure|null  $format  money, weight, number, boolean, date, datetime, or fn ($value): string
     */
    public function field(string $name, ?string $label = null, string|Closure|null $format = null): static
    {
        $this->fields[$name] = ['label' => $label, 'format' => $format];

        return $this;
    }

    public function fieldLabel(string $name): ?string
    {
        $label = $this->fields[$name]['label'] ?? null;

        return $label !== null ? (string) __($label) : null;
    }

    public function fieldFormat(string $name): string|Closure|null
    {
        return $this->fields[$name]['format'] ?? null;
    }

    /**
     * The declared fields, in order (the details screen lists them first).
     *
     * @return list<string>
     */
    public function fieldNames(): array
    {
        return array_keys($this->fields);
    }

    public function describe(Model $model): ?string
    {
        if ($this->title !== null) {
            return ($this->title)($model);
        }

        return static::defaultTitle($model);
    }

    public static function defaultTitle(Model $model): ?string
    {
        foreach (['name', 'title', 'email'] as $attribute) {
            $value = $model->getAttribute($attribute);

            if (is_scalar($value) && $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }
}
