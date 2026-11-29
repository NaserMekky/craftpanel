<?php

namespace CraftPanel\Definitions;

final class ModuleDefinition
{
    /**
     * @param  list<string>  $permissions
     * @param  array<string, mixed>|null  $navigation
     * @param  array<string, string>|null  $label
     * @param  list<FieldDefinition>  $fields
     * @param  list<RelationDefinition>  $relations
     */
    public function __construct(
        public readonly string $module,
        public readonly ?string $table,
        public readonly ?string $model,
        public readonly bool $softDeletes = false,
        public readonly bool $timestamps = true,
        public readonly array $permissions = ['view', 'create', 'update', 'delete'],
        public readonly ?array $navigation = null,
        public readonly ?array $label = null,
        public readonly array $fields = [],
        public readonly array $relations = [],
        public readonly string $file = '',
        /** @var list<string> */
        public readonly array $keys = [],
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw, string $file): self
    {
        $permissions = array_map('strval', (array) ($raw['permissions'] ?? ['view', 'create', 'update', 'delete']));

        return new self(
            module: strval($raw['module'] ?? ''),
            table: $raw['table'] ?? null,
            model: $raw['model'] ?? null,
            softDeletes: boolval($raw['softDeletes'] ?? false),
            timestamps: boolval($raw['timestamps'] ?? true),
            permissions: $permissions === [] ? ['view', 'create', 'update', 'delete'] : $permissions,
            navigation: isset($raw['navigation']) ? (array) $raw['navigation'] : null,
            label: isset($raw['label']) ? array_map('strval', (array) $raw['label']) : null,
            fields: array_map(
                static fn (array $field): FieldDefinition => FieldDefinition::fromArray($field),
                array_values(array_filter((array) ($raw['fields'] ?? []), 'is_array')),
            ),
            relations: array_map(
                static fn (array $relation): RelationDefinition => RelationDefinition::fromArray($relation),
                array_values(array_filter((array) ($raw['relations'] ?? []), 'is_array')),
            ),
            file: $file,
            keys: array_keys($raw),
        );
    }
}
