<?php

namespace CraftPanel\Resolve;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\RelationDefinition;

final class ResolvedModule
{
    /**
     * @param  list<ResolvedField>  $fields
     * @param  list<array{relation: RelationDefinition, related: string, relatedModule: ModuleDefinition|null, column: string, foreignKey: string|null, ownerKey: string|null, display: string, table: string, rule: string}>  $belongsTo
     * @param  list<array{relation: RelationDefinition, table: string, relatedTable: string, pivotColumns: list<string>, withPivot: list<string>, pivotSchema: list<array{name: string, type: string}>}>  $belongsToMany
     * @param  list<RelationDefinition>  $hasMany
     * @param  list<RelationDefinition>  $morphMany
     * @param  list<RelationDefinition>  $morphTo
     * @param  list<array{table: string, lines: list<string>}>  $pivotMigrations
     * @param  list<array{name: string, module: string}>  $morphedBy  modules that morphMany into this one
     * @param  list<RelationDefinition>  $through  hasOneThrough / hasManyThrough relations
     * @param  list<array{relation: RelationDefinition, table: string, relatedTable: string, withPivot: list<string>, morphName: string, pivotSchema: list<array{name: string, type: string}>}>  $morphToMany
     * @param  list<array{relation: RelationDefinition, table: string, relatedTable: string, withPivot: list<string>, morphName: string}>  $morphedByMany
     * @param  array<string, string>  $relatedDisplays  default display column per related module
     * @param  array<int, array{foreignKey: string|null, ownerKey: string|null, localKey: string|null, firstKey: string|null, secondKey: string|null, pivotTable: string|null, morphType: string|null}>  $relationMeta  effective key overrides by relation object id
     * @param  list<string>  $permissions
     * @param  array<string, mixed>|null  $navigation
     */
    public function __construct(
        public readonly ModuleDefinition $definition,
        public readonly string $module,
        public readonly string $table,
        public readonly string $modelClass,
        public readonly string $modelFqn,
        public readonly string $variable,
        public readonly string $pluralVariable,
        public readonly bool $timestamps,
        public readonly bool $softDeletes,
        public readonly array $permissions,
        public readonly ?array $navigation,
        public readonly array $fields,
        public readonly array $belongsTo,
        public readonly array $belongsToMany,
        public readonly array $hasMany,
        public readonly array $morphMany,
        public readonly array $morphTo,
        public readonly array $pivotMigrations,
        public readonly array $morphedBy = [],
        public readonly array $through = [],
        public readonly array $morphToMany = [],
        public readonly array $morphedByMany = [],
        public readonly array $relatedDisplays = [],
        public readonly array $relationMeta = [],
    ) {}

    /**
     * Effective key override for one relation declaration.
     *
     * @return array{foreignKey: string|null, ownerKey: string|null, localKey: string|null, firstKey: string|null, secondKey: string|null, pivotTable: string|null, morphType: string|null}
     */
    public function relationMeta(RelationDefinition $relation): array
    {
        return $this->relationMeta[spl_object_id($relation)] ?? [
            'foreignKey' => null,
            'ownerKey' => null,
            'localKey' => null,
            'firstKey' => null,
            'secondKey' => null,
            'pivotTable' => null,
            'morphType' => null,
        ];
    }

    public function field(string $name): ?ResolvedField
    {
        foreach ($this->fields as $field) {
            if ($field->definition->name === $name) {
                return $field;
            }
        }

        return null;
    }

    /**
     * @return list<ResolvedField>
     */
    public function fillableFields(): array
    {
        return array_values(array_filter(
            $this->fields,
            static fn (ResolvedField $field): bool => $field->migrationLine !== null
                || $field->type->dbType === 'foreignId',
        ));
    }
}
