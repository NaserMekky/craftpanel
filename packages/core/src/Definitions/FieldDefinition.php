<?php

namespace CraftPanel\Definitions;

final class FieldDefinition
{
    /**
     * @param  array<string>  $options
     * @param  array<string>  $rules
     * @param  array<string, mixed>  $list
     * @param  array<string, mixed>  $form
     * @param  array<string, string>  $label
     * @param  array<string, array<string, int>>  $conversions
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly ?int $length = null,
        public readonly ?int $precision = null,
        public readonly ?int $scale = null,
        public readonly ?bool $nullable = null,
        public readonly bool $unique = false,
        public readonly mixed $default = null,
        public readonly array $options = [],
        public readonly array $rules = [],
        public readonly array $list = [],
        public readonly array $form = [],
        public readonly array $label = [],
        public readonly bool $translatable = false,
        public readonly bool $multiple = false,
        public readonly array $conversions = [],
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            name: strval($raw['name'] ?? ''),
            type: strval($raw['type'] ?? ''),
            length: isset($raw['length']) ? intval($raw['length']) : null,
            precision: isset($raw['precision']) ? intval($raw['precision']) : null,
            scale: isset($raw['scale']) ? intval($raw['scale']) : null,
            nullable: isset($raw['nullable']) ? boolval($raw['nullable']) : null,
            unique: boolval($raw['unique'] ?? false),
            default: $raw['default'] ?? null,
            options: array_map('strval', (array) ($raw['options'] ?? [])),
            rules: array_map('strval', (array) ($raw['rules'] ?? [])),
            list: (array) ($raw['list'] ?? []),
            form: (array) ($raw['form'] ?? []),
            label: array_map('strval', (array) ($raw['label'] ?? [])),
            translatable: boolval($raw['translatable'] ?? false),
            multiple: boolval($raw['multiple'] ?? false),
            conversions: self::normalizeConversions($raw['conversions'] ?? []),
        );
    }

    /**
     * @return array<string, array<string, int>>
     */
    private static function normalizeConversions(mixed $raw): array
    {
        $conversions = [];

        foreach ((array) $raw as $name => $options) {
            if (! is_string($name) || ! is_array($options)) {
                continue;
            }

            $normalized = [];

            foreach ($options as $key => $value) {
                if (is_string($key) && is_scalar($value)) {
                    $normalized[$key] = intval($value);
                }
            }

            $conversions[$name] = $normalized;
        }

        return $conversions;
    }

    public function hasRule(string $rule): bool
    {
        foreach ($this->rules as $candidate) {
            if ($candidate === $rule || str_starts_with($candidate, $rule.':')) {
                return true;
            }
        }

        return false;
    }

    public function numericMax(): ?int
    {
        foreach ($this->rules as $rule) {
            if (str_starts_with($rule, 'max:')) {
                $max = intval(substr($rule, 4));

                return $max > 0 ? $max : null;
            }
        }

        return null;
    }
}
