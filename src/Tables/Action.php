<?php

namespace BrendonPietro\AdminPanel\Tables;

use Closure;
use Illuminate\Support\Str;
use LogicException;

/**
 * An action on one row: a link, or a method run on the server.
 *
 *     Action::make('edit', __('Edit'))->icon('pencil')->url(fn ($product) => route('products.edit', $product)),
 *     Action::make('delete', __('Delete'))->icon('trash')->danger()
 *         ->confirm(fn ($product) => __('products.delete_confirm', ['name' => $product->name]))
 *         ->visible(fn ($product) => auth()->user()->can('delete', $product))
 *         ->handle(function ($product) {
 *             $product->delete();
 *             $this->toast('success', __('products.deleted'));
 *         }),
 *
 * Server actions load the record through the table's query() and check
 * visible() again before running, so hidden actions cannot be called.
 */
class Action
{
    protected ?string $icon = null;

    protected string $variant = 'ghost';

    protected ?Closure $url = null;

    protected bool $newTab = false;

    protected ?Closure $handler = null;

    protected ?Closure $labelUsing = null;

    protected ?Closure $iconUsing = null;

    protected bool $textOnPhones = false;

    protected bool|Closure $visible = true;

    /** @var array{message: string|Closure|null, title: string|Closure|null, button: string|Closure|null}|null */
    protected ?array $confirmation = null;

    final protected function __construct(
        public readonly string $name,
        protected readonly ?string $label,
    ) {}

    public static function make(string $name, ?string $label = null): static
    {
        return new static($name, $label);
    }

    public function label(): string
    {
        return $this->label ?? Str::headline($this->name);
    }

    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * A label for each row, such as the next step of a record: fn ($record) => string.
     * It names the icon (tooltip and screen readers).
     */
    public function labelUsing(Closure $label): static
    {
        $this->labelUsing = $label;

        return $this;
    }

    /** An icon for each row: fn ($record) => string. */
    public function iconUsing(Closure $icon): static
    {
        $this->iconUsing = $icon;

        return $this;
    }

    /** On phones, where each row is a card, the button shows its text beside the icon. */
    public function textOnPhones(): static
    {
        $this->textOnPhones = true;

        return $this;
    }

    public function labelFor(mixed $record): string
    {
        return $this->labelUsing ? (string) ($this->labelUsing)($record) : $this->label();
    }

    public function iconFor(mixed $record): ?string
    {
        return $this->iconUsing ? (string) ($this->iconUsing)($record) : $this->icon;
    }

    public function showsTextOnPhones(): bool
    {
        return $this->textOnPhones;
    }

    /**
     * Button variant: ghost (default), any theme color, or outline.
     */
    public function variant(string $variant): static
    {
        $this->variant = $variant;

        return $this;
    }

    /**
     * Shows the action in the danger color and confirms with a danger button.
     */
    public function danger(): static
    {
        return $this->variant('danger');
    }

    public function url(Closure $url, bool $newTab = false): static
    {
        $this->url = $url;
        $this->newTab = $newTab;

        return $this;
    }

    public function handle(Closure $handler): static
    {
        $this->handler = $handler;

        return $this;
    }

    /**
     * Asks before running. Texts default to the generic confirmation, or to the
     * delete confirmation for danger actions. Each text may be a closure that
     * receives the row's record (e.g. to name it in the message).
     */
    public function confirm(string|Closure|null $message = null, string|Closure|null $title = null, string|Closure|null $button = null): static
    {
        $this->confirmation = ['message' => $message, 'title' => $title, 'button' => $button];

        return $this;
    }

    public function visible(bool|Closure $visible): static
    {
        $this->visible = $visible;

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getVariant(): string
    {
        return $this->variant;
    }

    public function isDanger(): bool
    {
        return $this->variant === 'danger';
    }

    public function opensInNewTab(): bool
    {
        return $this->newTab;
    }

    /**
     * Texts of the confirmation dialog, with closures called without arguments.
     *
     * @return array{message: string, title: ?string, button: ?string}|null
     */
    public function getConfirmation(): ?array
    {
        return $this->resolveConfirmation([]);
    }

    /**
     * Texts of the confirmation dialog for a row, with closures called with its record.
     *
     * @return array{message: string, title: ?string, button: ?string}|null
     */
    public function confirmationFor(mixed $record): ?array
    {
        return $this->resolveConfirmation([$record]);
    }

    /**
     * @param  list<mixed>  $arguments
     * @return array{message: string, title: ?string, button: ?string}|null
     */
    protected function resolveConfirmation(array $arguments): ?array
    {
        if ($this->confirmation === null) {
            return null;
        }

        $prefix = $this->isDanger() ? 'admin-panel::messages.confirm_delete_' : 'admin-panel::messages.confirm_';
        $text = fn (string|Closure|null $value) => $value instanceof Closure ? (string) $value(...$arguments) : $value;

        return [
            'message' => $text($this->confirmation['message']) ?? (string) __($prefix.'message'),
            'title' => $text($this->confirmation['title']) ?? (string) __($prefix.'title'),
            'button' => $text($this->confirmation['button']) ?? ($this->isDanger() ? $this->label() : null),
        ];
    }

    public function isVisible(mixed ...$arguments): bool
    {
        return $this->visible instanceof Closure ? (bool) ($this->visible)(...$arguments) : $this->visible;
    }

    public function hasHandler(): bool
    {
        return $this->handler !== null;
    }

    public function getUrl(mixed $record): ?string
    {
        return $this->url ? ($this->url)($record) : null;
    }

    public function run(mixed ...$arguments): mixed
    {
        if ($this->handler === null) {
            throw new LogicException("Table action [{$this->name}] has no handler.");
        }

        return ($this->handler)(...$arguments);
    }
}
