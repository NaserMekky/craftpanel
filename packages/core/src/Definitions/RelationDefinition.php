<?php

namespace CraftPanel\Definitions;

final class RelationDefinition
{
    public const TYPES = [
        'belongsTo', 'hasMany', 'hasOne', 'hasOneThrough', 'hasManyThrough',
        'belongsToMany', 'morphOne', 'morphMany', 'morphTo', 'morphToMany',
        'morphedByMany',
    ];

    /**
     * @param  array<string, mixed>  $pivot
     */
    public function __construct(
        public readonly string $type,
        public readonly ?string $related = null,
        public readonly ?string $field = null,
        public readonly ?string $foreignKey = null,
        public readonly ?string $display = null,
        public readonly ?string $name = null,
        public readonly array $pivot = [],
        public readonly ?string $onDelete = null,
        public readonly ?string $through = null,
        public readonly ?bool $nullable = null,
        public readonly bool $quickCreate = false,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            type: strval($raw['type'] ?? ''),
            related: isset($raw['related']) ? strval($raw['related']) : null,
            field: $raw['field'] ?? null,
            foreignKey: $raw['foreignKey'] ?? null,
            display: $raw['display'] ?? null,
            name: $raw['name'] ?? null,
            pivot: (array) ($raw['pivot'] ?? []),
            onDelete: $raw['onDelete'] ?? null,
            through: isset($raw['through']) ? strval($raw['through']) : null,
            nullable: isset($raw['nullable']) ? boolval($raw['nullable']) : null,
            quickCreate: boolval($raw['quickCreate'] ?? false),
        );
    }
}
