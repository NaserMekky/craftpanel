<?php

namespace CraftPanel\Definitions;

/**
 * A project-level setting declared under `project.settings` in craft.yaml.
 *
 * Settings are stack-agnostic: the Blade and Livewire stacks generate one
 * admin page backed by a `craft_settings` key/value table, the API stack
 * currently ignores them.
 */
final class SettingDefinition
{
    /** @var list<string> */
    public const TYPES = [
        'string',
        'text',
        'email',
        'url',
        'integer',
        'decimal',
        'boolean',
        'date',
        'color',
        'select',
    ];

    /**
     * @param  array<string, string>  $label
     * @param  list<string>  $options
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type = 'string',
        public readonly mixed $default = null,
        public readonly array $label = [],
        public readonly array $options = [],
        public readonly bool $required = false,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $label = $raw['label'] ?? [];

        if (is_string($label)) {
            $label = ['en' => $label];
        }

        $options = array_values(array_map('strval', (array) ($raw['options'] ?? [])));

        return new self(
            key: strval($raw['key'] ?? ''),
            type: strval($raw['type'] ?? 'string'),
            default: $raw['default'] ?? null,
            label: array_map('strval', (array) $label),
            options: $options,
            required: (bool) ($raw['required'] ?? false),
        );
    }

    /**
     * The display label for a locale, falling back to English and then to a
     * humanised key.
     */
    public function labelFor(string $locale): string
    {
        return $this->label[$locale]
            ?? $this->label['en']
            ?? ucfirst(str_replace('_', ' ', $this->key));
    }

    /**
     * The value rendered in the form and used as the fallback when no row
     * exists in the database yet.
     */
    public function defaultValue(): string
    {
        if ($this->type === 'boolean') {
            return $this->isTruthy($this->default) ? '1' : '0';
        }

        if ($this->default === null) {
            return '';
        }

        return strval($this->default);
    }

    protected function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(strval($value)), ['1', 'true', 'yes', 'on'], true);
    }
}
