<?php

namespace CraftPanel\Resolve;

use CraftPanel\Definitions\FieldDefinition;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Fields\FieldType;
use Illuminate\Support\Str;

final class Resolver
{
    public function __construct(protected readonly FieldRegistry $registry) {}

    /**
     * Resolve every module definition.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return array<string, ResolvedModule>
     */
    public function resolveAll(array $modules): array
    {
        $resolved = [];

        foreach ($modules as $key => $module) {
            $resolved[$key] = $this->resolve($module, $modules);
        }

        return $resolved;
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     */
    public function resolve(ModuleDefinition $module, array $modules): ResolvedModule
    {
        $name = Str::studly($module->module);
        $table = $module->table ?? Str::snake(Str::pluralStudly($name));
        $variable = Str::camel($name);
        $pluralVariable = Str::camel(Str::pluralStudly($name));

        $fields = [];

        foreach ($module->fields as $field) {
            $fields[] = $this->resolveField($field, $module, $table);
        }

        [$belongsTo, $belongsToMany, $hasMany, $morphMany, $morphTo, $pivotMigrations, $morphedBy, $through, $morphToMany, $morphedByMany]
            = $this->resolveRelations($module, $modules);

        $relatedDisplays = [];

        foreach ($modules as $key => $candidate) {
            $relatedDisplays[$key] = $this->defaultDisplay($candidate);
        }

        return new ResolvedModule(
            definition: $module,
            module: $name,
            table: $table,
            modelClass: $name,
            modelFqn: 'App\\Models\\'.$name,
            variable: $variable,
            pluralVariable: $pluralVariable,
            timestamps: $module->timestamps,
            softDeletes: $module->softDeletes,
            permissions: $module->permissions,
            navigation: $module->navigation,
            fields: $fields,
            belongsTo: $belongsTo,
            belongsToMany: $belongsToMany,
            hasMany: $hasMany,
            morphMany: $morphMany,
            morphTo: $morphTo,
            pivotMigrations: $pivotMigrations,
            morphedBy: $morphedBy,
            through: $through,
            morphToMany: $morphToMany,
            morphedByMany: $morphedByMany,
            relatedDisplays: $relatedDisplays,
        );
    }

    protected function resolveField(FieldDefinition $field, ModuleDefinition $module, string $table): ResolvedField
    {
        $type = $this->registry->get($field->type) ?? $this->registry->get('string');

        $nullable = $this->resolveNullable($field);

        $enumClass = null;
        $enumCases = [];

        if ($field->type === 'enum') {
            $enumClass = sprintf('App\\Enums\\%s%s', Str::studly($module->module), Str::studly($field->name));

            foreach ($field->options as $option) {
                $enumCases[] = ['name' => Str::studly($option), 'value' => $option];
            }
        }

        $rules = $this->buildRules($field, $type, $enumClass, $nullable);

        return new ResolvedField(
            definition: $field,
            type: $type,
            nullable: $nullable,
            translatable: $field->translatable,
            cast: $field->translatable || ($type->isMedia() && $field->multiple)
                ? "'array'"
                : $this->registry->castFor($field, $enumClass),
            list: $this->resolveListConfig($field, $type, $field->translatable),
            form: $this->resolveFormConfig($field, $type),
            label: $this->resolveLabels($field),
            rules: $rules,
            enumClass: $enumClass,
            enumCases: $enumCases,
            migrationLine: $this->migrationLine($field, $type, $nullable),
        );
    }

    protected function resolveNullable(FieldDefinition $field): bool
    {
        if ($field->nullable !== null) {
            return $field->nullable;
        }

        if ($field->hasRule('required') || $field->default !== null) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function resolveLabels(FieldDefinition $field): array
    {
        $fallback = ucfirst(str_replace('_', ' ', $field->name));

        return [
            'en' => $field->label['en'] ?? $fallback,
            'ar' => $field->label['ar'] ?? $field->label['en'] ?? $fallback,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveListConfig(FieldDefinition $field, FieldType $type, bool $translatable = false): array
    {
        $longTypes = ['text', 'rich-editor', 'markdown', 'json', 'image', 'file', 'tags', 'multiselect'];
        $sortableTypes = ['string', 'integer', 'decimal', 'currency', 'boolean', 'date',
            'datetime', 'time', 'email', 'phone', 'url', 'enum', 'select'];

        $list = $field->list;

        // Translation maps and media paths are not plain SQL scalars, so they
        // cannot take part in the table's search, sort or filter helpers.
        $opaque = $translatable || $type->isMedia();

        $show = $list['show'] ?? ! in_array($field->type, $longTypes, true);
        $sortable = $list['sortable'] ?? in_array($field->type, $sortableTypes, true);
        $filterTypes = ['enum', 'select', 'boolean'];
        $filter = $list['filter'] ?? in_array($field->type, $filterTypes, true);
        $badge = $list['badge'] ?? ($field->type === 'enum');

        return [
            'show' => boolval($show),
            // A JSON translation map cannot be searched, sorted or filtered
            // with a plain SQL comparison.
            'searchable' => $opaque ? false : boolval($list['searchable'] ?? false),
            'sortable' => $opaque ? false : boolval($sortable),
            'filter' => $opaque ? false : boolval($filter),
            'badge' => boolval($badge),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveFormConfig(FieldDefinition $field, FieldType $type): array
    {
        $form = $field->form;

        $fullWidth = ['text', 'rich-editor', 'markdown', 'textarea', 'json'];
        $colSpan = $form['colSpan'] ?? (in_array($field->type, $fullWidth, true) ? 12 : 6);

        return [
            'colSpan' => min(12, max(1, intval($colSpan))),
            'help' => $form['help'] ?? null,
            'placeholder' => $form['placeholder'] ?? null,
            'rows' => isset($form['rows']) ? max(1, intval($form['rows'])) : null,
        ];
    }

    /**
     * @return array<string> $rules
     */
    protected function buildRules(FieldDefinition $field, FieldType $type, ?string $enumClass, bool $nullable): array
    {
        $rules = [$nullable ? 'nullable' : 'required'];

        if (! $field->hasRule($type->baseRule)) {
            $rules[] = $type->baseRule;
        }

        if ($type->supportsOptions) {
            $rules[] = 'in:'.implode(',', $field->options);
        }

        foreach ($field->rules as $rule) {
            if (in_array($rule, ['required', 'nullable'], true)) {
                continue;
            }

            $rules[] = $rule;
        }

        return array_values(array_unique($rules));
    }

    protected function migrationLine(FieldDefinition $field, FieldType $type, bool $nullable): ?string
    {
        if ($field->translatable) {
            // The translation map lives in one JSON column; requiredness is
            // enforced per-locale by the request rules, not by the schema.
            return '$table->json('.var_export($field->name, true).')->nullable();';
        }

        if ($type->isMedia()) {
            // Media columns always stay nullable: a required upload is a
            // request rule, not a database constraint, so factories and
            // partial updates can still omit the file.
            return $field->multiple
                ? '$table->json('.var_export($field->name, true).')->nullable();'
                : '$table->string('.var_export($field->name, true).')->nullable();';
        }

        if ($type->dbType === null || $type->isRelation) {
            return null;
        }

        $length = $field->length ?? $field->numericMax();

        $arguments = match ($type->dbType) {
            'char' => [$field->name, $length ?? 7],
            'decimal' => [$field->name, $field->precision ?? 10, $field->scale ?? 2],
            'string' => $length !== null ? [$field->name, $length] : [$field->name],
            default => [$field->name],
        };

        $method = match ($type->dbType) {
            'dateTime' => 'dateTime',
            'longText' => 'longText',
            default => $type->dbType,
        };

        $line = '$table->'.$method.'('.implode(', ', array_map(
            static fn ($argument): string => var_export($argument, true),
            $arguments,
        )).')';

        if ($nullable) {
            $line .= '->nullable()';
        }

        if ($field->default !== null) {
            $line .= is_string($field->default)
                ? "->default('".str_replace("'", "\\'", $field->default)."')"
                : '->default('.var_export($field->default, true).')';
        }

        if ($field->unique) {
            $line .= '->unique()';
        }

        return $line.';';
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<RelationDefinition>, 3: list<RelationDefinition>, 4: list<RelationDefinition>, 5: list<array<string, mixed>>, 6: list<array{name: string, module: string}>, 7: list<RelationDefinition>, 8: list<array<string, mixed>>, 9: list<array<string, mixed>>}
     */
    protected function resolveRelations(ModuleDefinition $module, array $modules): array
    {
        $belongsTo = [];
        $belongsToMany = [];
        $hasMany = [];
        $morphMany = [];
        $morphTo = [];
        $pivotMigrations = [];
        $morphedBy = [];
        $through = [];
        $morphToMany = [];
        $morphedByMany = [];

        foreach ($module->relations as $relation) {
            $relatedKey = $relation->related !== null ? Str::studly($relation->related) : null;

            switch ($relation->type) {
                case 'belongsTo':
                    $relatedTable = $modules[$relatedKey]->table
                        ?? Str::snake(Str::pluralStudly($relatedKey));

                    $belongsTo[] = [
                        'relation' => $relation,
                        'related' => $relatedKey,
                        'relatedModule' => $modules[$relatedKey] ?? null,
                        'column' => $relation->foreignKey ?? $relation->field ?? Str::snake($relatedKey).'_id',
                        'display' => $relation->display ?? $this->defaultDisplay($modules[$relatedKey] ?? null),
                        'table' => $relatedTable,
                        'rule' => 'exists:'.$relatedTable.',id',
                    ];
                    break;

                case 'belongsToMany':
                    $relatedTable = $modules[$relatedKey]->table
                        ?? Str::snake(Str::pluralStudly($relatedKey));

                    $thisTableName = $module->table ?? Str::snake(Str::pluralStudly($module->module));
                    $thisTable = Str::snake(Str::singular($thisTableName));
                    $thatTable = Str::snake(Str::singular($relatedTable));

                    $singular = [$thisTable, $thatTable];
                    sort($singular);
                    $pivotTable = implode('_', $singular);

                    $pivot = $this->pivotFields((array) ($relation->pivot['fields'] ?? []));

                    $lines = array_merge([
                        '$table->id();',
                        '$table->foreignId(\''.$thisTable.'_id\')->constrained(\''.$thisTableName.'\')->cascadeOnDelete();',
                        '$table->foreignId(\''.$thatTable.'_id\')->constrained(\''.$relatedTable.'\')->cascadeOnDelete();',
                    ], $pivot['lines'], ['$table->timestamps();']);

                    $pivotMigrations[] = ['table' => $pivotTable, 'lines' => $lines];

                    $belongsToMany[] = [
                        'relation' => $relation,
                        'table' => $pivotTable,
                        'relatedTable' => $relatedTable,
                        'pivotColumns' => $lines,
                        'withPivot' => $pivot['withPivot'],
                        'pivotSchema' => $pivot['columns'],
                    ];
                    break;

                case 'morphToMany':
                    $relatedTable = $modules[$relatedKey]->table
                        ?? Str::snake(Str::pluralStudly($relatedKey));

                    $morphName = strval($relation->name);
                    $pivotTable = Str::plural($morphName);
                    $thatTable = Str::snake(Str::singular($relatedTable));

                    $pivot = $this->pivotFields((array) ($relation->pivot['fields'] ?? []));

                    $lines = array_merge([
                        '$table->id();',
                        '$table->morphs('.var_export($morphName, true).');',
                        '$table->foreignId(\''.$thatTable.'_id\')->constrained(\''.$relatedTable.'\')->cascadeOnDelete();',
                    ], $pivot['lines'], ['$table->timestamps();']);

                    $pivotMigrations[] = ['table' => $pivotTable, 'lines' => $lines];

                    $morphToMany[] = [
                        'relation' => $relation,
                        'table' => $pivotTable,
                        'relatedTable' => $relatedTable,
                        'withPivot' => $pivot['withPivot'],
                        'morphName' => $morphName,
                        'pivotSchema' => $pivot['columns'],
                    ];
                    break;

                case 'morphedByMany':
                    $relatedTable = $modules[$relatedKey]->table
                        ?? Str::snake(Str::pluralStudly($relatedKey));

                    $morphName = strval($relation->name);

                    // The owning morphToMany side writes the pivot migration.
                    // Only emit one here when no module declares the inverse.
                    $ownsPivot = true;

                    foreach ($modules as $other) {
                        foreach ($other->relations as $candidate) {
                            if ($candidate->type === 'morphToMany'
                                && $candidate->name === $morphName
                                && Str::studly($candidate->related ?? '') === $module->module) {
                                $ownsPivot = false;
                            }
                        }
                    }

                    if ($ownsPivot) {
                        $pivotTable = Str::plural($morphName);
                        $thatTable = Str::snake(Str::singular($relatedTable));
                        $pivot = $this->pivotFields((array) ($relation->pivot['fields'] ?? []));

                        $lines = array_merge([
                            '$table->id();',
                            '$table->morphs('.var_export($morphName, true).');',
                            '$table->foreignId(\''.$thatTable.'_id\')->constrained(\''.$relatedTable.'\')->cascadeOnDelete();',
                        ], $pivot['lines'], ['$table->timestamps();']);

                        $pivotMigrations[] = ['table' => $pivotTable, 'lines' => $lines];
                    }

                    $morphedByMany[] = [
                        'relation' => $relation,
                        'table' => Str::plural($morphName),
                        'relatedTable' => $relatedTable,
                        'withPivot' => [],
                        'morphName' => $morphName,
                    ];
                    break;

                case 'hasMany':
                case 'hasOne':
                    $hasMany[] = $relation;
                    break;

                case 'hasOneThrough':
                case 'hasManyThrough':
                    $through[] = $relation;
                    break;

                case 'morphOne':
                case 'morphMany':
                    $morphMany[] = $relation;
                    break;

                case 'morphTo':
                    $morphTo[] = $relation;
                    break;
            }
        }

        // Which modules morph into this module (used by factories/tests).
        foreach ($modules as $other) {
            foreach ($other->relations as $candidate) {
                if (in_array($candidate->type, ['morphOne', 'morphMany'], true)
                    && Str::studly($candidate->related ?? '') === $module->module) {
                    $morphedBy[] = [
                        'name' => strval($candidate->name ?? ''),
                        'module' => Str::studly($other->module),
                    ];
                }
            }
        }

        return [$belongsTo, $belongsToMany, $hasMany, $morphMany, $morphTo, $pivotMigrations, $morphedBy, $through, $morphToMany, $morphedByMany];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array{lines: list<string>, withPivot: list<string>, columns: list<array{name: string, type: string}>}
     */
    protected function pivotFields(array $fields): array
    {
        $lines = [];
        $withPivot = [];
        $columns = [];

        foreach ($fields as $pivotField) {
            $pivotName = strval($pivotField['name'] ?? '');
            $pivotType = strval($pivotField['type'] ?? 'string');

            if ($pivotName === '') {
                continue;
            }

            $line = '$table->'.($pivotType === 'integer' ? 'integer' : 'string')
                .'(\''.$pivotName.'\')';

            if (isset($pivotField['default'])) {
                $line .= is_string($pivotField['default'])
                    ? "->default('".$pivotField['default']."')"
                    : '->default('.var_export($pivotField['default'], true).')';
            } elseif ($pivotType === 'integer') {
                $line .= '->default(0)';
            }

            $lines[] = $line.';';
            $withPivot[] = $pivotName;
            $columns[] = [
                'name' => $pivotName,
                'type' => $pivotType === 'integer' ? 'integer' : 'string',
            ];
        }

        return ['lines' => $lines, 'withPivot' => $withPivot, 'columns' => $columns];
    }

    protected function defaultDisplay(?ModuleDefinition $related): string
    {
        if ($related === null) {
            return 'id';
        }

        foreach ($related->fields as $field) {
            if (in_array($field->type, ['string', 'text'], true) && $field->name !== 'password') {
                return $field->name;
            }
        }

        return 'id';
    }
}
