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
     * @param  list<string>  $with
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $raw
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
        public readonly ?string $foreignKeyColumn = null,
        public readonly ?string $localKey = null,
        public readonly ?string $ownerKey = null,
        public readonly ?string $firstKey = null,
        public readonly ?string $secondKey = null,
        public readonly ?string $pivotTable = null,
        public readonly ?string $morphType = null,
        public readonly array $with = [],
        public readonly array $keys = [],
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            type: strval($raw['type'] ?? ''),
            related: self::stringOrNull($raw['related'] ?? null),
            field: self::stringOrNull($raw['field'] ?? null),
            foreignKey: self::stringOrNull($raw['foreignKey'] ?? null),
            display: self::stringOrNull($raw['display'] ?? null),
            name: self::stringOrNull($raw['name'] ?? null),
            pivot: (array) ($raw['pivot'] ?? []),
            onDelete: self::stringOrNull($raw['onDelete'] ?? null),
            through: self::stringOrNull($raw['through'] ?? null),
            nullable: isset($raw['nullable']) ? boolval($raw['nullable']) : null,
            quickCreate: boolval($raw['quickCreate'] ?? false),
            foreignKeyColumn: self::stringOrNull($raw['foreign_key'] ?? null),
            localKey: self::stringOrNull($raw['local_key'] ?? null),
            ownerKey: self::stringOrNull($raw['owner_key'] ?? null),
            firstKey: self::stringOrNull($raw['first_key'] ?? null),
            secondKey: self::stringOrNull($raw['second_key'] ?? null),
            pivotTable: self::stringOrNull($raw['pivot_table'] ?? null),
            morphType: self::stringOrNull($raw['morph_type'] ?? null),
            with: self::normalizeWith($raw['with'] ?? []),
            keys: array_map('strval', array_keys($raw)),
            raw: $raw,
        );
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        return strval($value);
    }

    /**
     * Keep the declared eager-load paths as strings. The validator checks the
     * raw value so malformed declarations can still be reported precisely.
     *
     * @return list<string>
     */
    private static function normalizeWith(mixed $raw): array
    {
        if (is_string($raw)) {
            return $raw === '' ? [] : [$raw];
        }

        if (! is_array($raw)) {
            return [];
        }

        $paths = [];

        foreach ($raw as $value) {
            if (is_string($value) && $value !== '') {
                $paths[] = $value;
            }
        }

        return $paths;
    }
}
