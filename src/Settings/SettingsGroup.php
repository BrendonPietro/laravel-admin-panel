<?php

namespace BrendonPietro\AdminPanel\Settings;

use InvalidArgumentException;

/**
 * A section of the settings screen and the prefix of its keys ("store.whatsapp").
 */
class SettingsGroup
{
    /** @var array<string, SettingDefinition> */
    protected array $settings = [];

    protected ?string $description = null;

    protected int $sort = 0;

    /**
     * @param  string  $label  Plain text or a translation key.
     */
    public function __construct(public readonly string $name, protected string $label)
    {
        if (! preg_match('/^[a-z0-9_]+$/i', $name)) {
            throw new InvalidArgumentException("Settings group names may only have letters, numbers and underscores: [{$name}].");
        }
    }

    public function label(): string
    {
        return (string) __($this->label);
    }

    /**
     * @param  string  $description  Plain text or a translation key.
     */
    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description === null ? null : (string) __($this->description);
    }

    public function sort(int $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    public function getSort(): int
    {
        return $this->sort;
    }

    public function text(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'text', $label);
    }

    /**
     * A phone number with the forms' phone mask, stored as digits only
     * ("19999990000"), so it can go straight into tel: or WhatsApp links.
     */
    public function phone(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'phone', $label);
    }

    public function number(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'number', $label);
    }

    public function boolean(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'boolean', $label);
    }

    /** Money in cents (integer). */
    public function money(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'money', $label);
    }

    /** Weight in grams (integer). */
    public function weight(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'weight', $label);
    }

    /** A date, stored as "Y-m-d". */
    public function date(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'date', $label);
    }

    /** A list of texts, one per line on the screen. */
    public function list(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'list', $label);
    }

    /** Any JSON value, edited as JSON text. */
    public function json(string $name, string $label): SettingDefinition
    {
        return $this->add($name, 'json', $label);
    }

    /**
     * @param  array<string, string>  $options  value => label
     */
    public function select(string $name, string $label, array $options): SettingDefinition
    {
        return $this->add($name, 'select', $label)->options($options);
    }

    /**
     * @return array<string, SettingDefinition>
     */
    public function settings(): array
    {
        return $this->settings;
    }

    protected function add(string $name, string $type, string $label): SettingDefinition
    {
        return $this->settings[$name] = new SettingDefinition($this->name, $name, $type, $label);
    }
}
