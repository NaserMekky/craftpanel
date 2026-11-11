<?php

namespace CraftPanel\Fields;

use CraftPanel\Definitions\FieldDefinition;

class FieldRegistry
{
    /** @var array<string, FieldType> */
    protected array $types = [];

    public function __construct()
    {
        foreach ($this->defaults() as $type) {
            $this->register($type);
        }
    }

    public function register(FieldType $type): void
    {
        $this->types[$type->name] = $type;
    }

    public function has(string $name): bool
    {
        return isset($this->types[$name]);
    }

    public function get(string $name): ?FieldType
    {
        return $this->types[$name] ?? null;
    }

    /** @return array<string, FieldType> */
    public function all(): array
    {
        return $this->types;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->types);
    }

    /**
     * The default field type catalogue for v1.
     *
     * @return list<FieldType>
     */
    protected function defaults(): array
    {
        return [
            new FieldType('string', 'string', null, 'string', 'input-text'),
            new FieldType('text', 'text', null, 'string', 'textarea'),
            new FieldType('rich-editor', 'longText', null, 'string', 'textarea'),
            new FieldType('markdown', 'longText', null, 'string', 'textarea'),
            new FieldType('integer', 'integer', 'integer', 'integer', 'input-number'),
            new FieldType('decimal', 'decimal', 'decimal', 'numeric', 'input-number'),
            new FieldType('currency', 'decimal', 'decimal', 'numeric', 'input-number'),
            new FieldType('boolean', 'boolean', 'boolean', 'boolean', 'toggle'),
            new FieldType('date', 'date', 'date', 'date', 'input-date'),
            new FieldType('datetime', 'dateTime', 'datetime', 'date', 'input-datetime'),
            new FieldType('time', 'time', null, 'string', 'input-time'),
            new FieldType('enum', 'string', null, 'string', 'select', supportsOptions: true),
            new FieldType('select', 'string', null, 'string', 'select', supportsOptions: true),
            new FieldType('multiselect', 'json', 'array', 'array', 'multiselect'),
            new FieldType('tags', 'json', 'array', 'array', 'tags'),
            new FieldType('email', 'string', null, 'email', 'input-text'),
            new FieldType('phone', 'string', null, 'string', 'input-text'),
            new FieldType('url', 'string', null, 'url', 'input-text'),
            new FieldType('password', 'string', null, 'string', 'input-password'),
            new FieldType('color', 'string', null, 'string', 'input-color'),
            new FieldType('json', 'json', 'array', 'array', 'textarea'),
            new FieldType('uuid', 'uuid', null, 'uuid', 'input-text'),
            new FieldType('image', null, null, 'string', 'input-file', isRelation: false),
            new FieldType('file', null, null, 'string', 'input-file'),
            new FieldType('relation', 'foreignId', null, 'integer', 'select', isRelation: true),
        ];
    }

    /**
     * Cast expression for a field, or null when the column needs no cast.
     */
    public function castFor(FieldDefinition $field, ?string $enumClass = null): ?string
    {
        if ($enumClass !== null) {
            return '\\'.$enumClass.'::class';
        }

        return match ($this->get($field->type)?->cast) {
            'date' => "'date'",
            'datetime' => "'datetime'",
            'boolean' => "'boolean'",
            'integer' => "'integer'",
            'array' => "'array'",
            'decimal' => "'decimal:".($field->scale ?? 2)."'",
            default => null,
        };
    }
}
