<?php

namespace CraftPanel\Codegen;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Resolve\ResolvedField;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Support\Icons;
use Illuminate\Support\Str;

/**
 * Shared code builders for every stack: naming, migrations, models,
 * policies, requests, enums, factories, translations and test values.
 *
 * A stack using this trait must expose `ResolvedModule $module`,
 * `ProjectConfig $config` and a stack instance with `name()`.
 */
trait BuildsModuleCode
{
    // ── Naming helpers ────────────────────────────────────────────────────

    protected function pluralStudly(): string
    {
        return Str::pluralStudly($this->module->module);
    }

    protected function pluralSnake(): string
    {
        return Str::snake($this->pluralStudly());
    }

    protected function permissionPrefix(): string
    {
        return Str::snake($this->module->module);
    }

    protected function hasTranslatableFields(): bool
    {
        foreach ($this->module->fields as $field) {
            if ($field->translatable) {
                return true;
            }
        }

        return false;
    }

    protected function hasMediaFields(): bool
    {
        foreach ($this->module->fields as $field) {
            if ($field->type->isMedia()) {
                return true;
            }
        }

        return false;
    }

    // ── Migration ─────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function migrationData(): array
    {
        $lines = [];

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine !== null) {
                $lines[] = '            '.$field->migrationLine;
            }
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $relation = $belongsTo['relation'];

            $line = "\$table->foreignId('".$belongsTo['column']."')";

            if ($relation->onDelete === 'cascade') {
                $line .= '->cascadeOnDelete()';
            } elseif ($relation->onDelete === 'set null') {
                $line .= '->nullOnDelete()';
            }

            $ownerKey = $belongsTo['ownerKey'] ?? null;
            $line .= $ownerKey !== null && $ownerKey !== 'id'
                ? "->constrained('".$belongsTo['table']."', ".var_export($ownerKey, true).')'
                : "->constrained('".$belongsTo['table']."')";

            if ($relation->nullable ?? false) {
                $line = str_replace('->constrained', '->nullable()->constrained', $line);
            }

            $lines[] = '            '.$line.';';
        }

        foreach ($this->module->morphTo as $relation) {
            $morphType = $this->relationKey($relation, 'morphType');
            $morphName = strval($relation->name);

            if ($morphType === null) {
                $lines[] = '            $table->nullableMorphs('.var_export($morphName, true).');';

                continue;
            }

            $idColumn = $morphName.'_id';

            $lines[] = '            $table->string('.var_export($morphType, true).')->nullable();';
            $lines[] = '            $table->unsignedBigInteger('.var_export($idColumn, true).')->nullable();';
            $lines[] = '            $table->index(['.var_export($morphType, true).', '.var_export($idColumn, true).']);';
        }

        if ($this->module->timestamps) {
            $lines[] = '            $table->timestamps();';
        }

        if ($this->module->softDeletes) {
            $lines[] = '            $table->softDeletes();';
        }

        return [
            'table' => $this->module->table,
            'columns' => implode("\n", $lines),
        ];
    }

    // ── Model ─────────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function modelData(): array
    {
        $imports = [
            'Illuminate\Database\Eloquent\Factories\HasFactory',
            'Illuminate\Database\Eloquent\Model',
        ];

        $traits = ['HasFactory'];

        if ($this->module->softDeletes) {
            $imports[] = 'Illuminate\Database\Eloquent\SoftDeletes';
            $traits[] = 'SoftDeletes';
        }

        if ($this->config->activityLog && in_array($this->stack->name(), ['livewire', 'blade'], true)) {
            $imports[] = 'App\\Models\\Concerns\\LogsActivity';
            $traits[] = 'LogsActivity';
        }

        if ($this->hasTranslatableFields()) {
            $imports[] = 'App\\Models\\Concerns\\HasTranslations';
            $traits[] = 'HasTranslations';
        }

        if ($this->hasMediaFields()) {
            $imports[] = 'App\\Models\\Concerns\\HasMediaFields';
            $traits[] = 'HasMediaFields';
        }

        $fillable = [];

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine !== null) {
                $fillable[] = '        '.var_export($field->definition->name, true).',';
            }
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $fillable[] = '        '.var_export($belongsTo['column'], true).',';
        }

        $casts = [];

        foreach ($this->module->fields as $field) {
            if ($field->cast !== null) {
                $casts[] = '        '.var_export($field->definition->name, true).' => '.$field->cast.',';
            }
        }

        sort($imports);

        [$relationImports, $relationBlock] = $this->relationMethods();

        foreach ($relationImports as $import) {
            $imports[] = $import;
        }

        sort($imports);

        return [
            'module' => $this->module->module,
            'imports' => implode("\n", array_map(
                static fn (string $import): string => 'use '.$import.';',
                $imports,
            )),
            'traits' => implode("\n", array_map(
                static fn (string $trait): string => '    use '.$trait.';',
                $traits,
            )),
            'table' => $this->module->table,
            'fillableLines' => implode("\n", $fillable),
            'castsBlock' => $casts === [] ? '' : "\n    protected \$casts = [\n".implode("\n", $casts)."\n    ];\n",
            'relationMethods' => $relationBlock,
            'mediaMethods' => $this->mediaMethods(),
        ];
    }

    protected function mediaMethods(): string
    {
        if (! $this->hasMediaFields()) {
            return '';
        }

        $names = implode(', ', array_map(
            static fn (ResolvedField $field): string => var_export($field->definition->name, true),
            array_values(array_filter(
                $this->module->fields,
                static fn (ResolvedField $field): bool => $field->type->isMedia(),
            )),
        ));

        return "\n    /**\n     * Media columns cleaned up when the model is force-deleted.\n     *\n     * @return list<string>\n     */\n    public function mediaFields(): array\n    {\n        return [".$names."];\n    }\n".$this->mediaConversionsMethod();
    }

    protected function mediaConversionsMethod(): string
    {
        $entries = [];

        foreach ($this->module->fields as $field) {
            if ($field->definition->conversions === []) {
                continue;
            }

            $conversions = [];

            foreach ($field->definition->conversions as $name => $options) {
                $conversions[] = '                '.var_export($name, true).' => '.$this->intOptionsLiteral($options).',';
            }

            $entries[] = '            '.var_export($field->definition->name, true)." => [\n"
                .implode("\n", $conversions)."\n            ],";
        }

        if ($entries === []) {
            return '';
        }

        return "\n    /**\n     * Image conversions applied after each upload.\n     *\n     * @return array<string, array<string, array<string, int>>>\n     */\n    public function mediaConversions(): array\n    {\n        return [\n"
            .implode("\n", $entries)."\n        ];\n    }\n";
    }

    /**
     * @param  array<string, int>  $options
     */
    protected function intOptionsLiteral(array $options): string
    {
        $pairs = [];

        foreach ($options as $key => $value) {
            $pairs[] = var_export($key, true).' => '.$value;
        }

        return '['.implode(', ', $pairs).']';
    }

    protected function conversionsLiteral(ResolvedField $field): string
    {
        $conversions = [];

        foreach ($field->definition->conversions as $name => $options) {
            $conversions[] = var_export($name, true).' => '.$this->intOptionsLiteral($options);
        }

        return '['.implode(', ', $conversions).']';
    }

    /**
     * A suffix for a Blade include/array literal, e.g. ", 'conversions' => [...]".
     */
    protected function conversionsViewArgument(ResolvedField $field): string
    {
        return $field->definition->conversions === []
            ? ''
            : ", 'conversions' => ".$this->conversionsLiteral($field);
    }

    /**
     * A suffix for a MediaStore::store() call, e.g. ", ['thumb' => [...]]".
     */
    protected function conversionsStoreArgument(ResolvedField $field): string
    {
        return $field->definition->conversions === []
            ? ''
            : ', '.$this->conversionsLiteral($field);
    }

    /**
     * Effective key override for a relation, resolved once by the Resolver.
     *
     * @param  'foreignKey'|'ownerKey'|'localKey'|'firstKey'|'secondKey'|'pivotTable'|'morphType'  $key
     */
    protected function relationKey(RelationDefinition $relation, string $key): ?string
    {
        return $this->module->relationMeta($relation)[$key] ?? null;
    }

    /**
     * Build the model's relation methods.
     *
     * @return array{0: list<string>, 1: string} [relation imports, methods block]
     */
    protected function relationMethods(): array
    {
        $used = [];
        $blocks = [];

        $addUse = function (string $class) use (&$used): void {
            $used[$class] = true;
        };

        foreach ($this->module->belongsTo as $belongsTo) {
            $relation = $belongsTo['relation'];

            $addUse('Illuminate\Database\Eloquent\Relations\BelongsTo');

            $related = Str::studly($relation->related ?? '');
            $name = Str::camel(Str::singular($relation->related ?? ''));

            $signature = $related.'::class';
            $ownerKey = $belongsTo['ownerKey'] ?? null;

            if ($belongsTo['foreignKey'] !== null || $ownerKey !== null) {
                $signature .= ', '.var_export($belongsTo['column'], true);

                if ($ownerKey !== null) {
                    $signature .= ', '.var_export($ownerKey, true);
                }
            }

            $blocks[] = '    public function '.$name.'(): BelongsTo'
                ."\n    {\n        return \$this->belongsTo(".$signature.");\n    }";
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $addUse('Illuminate\Database\Eloquent\Relations\BelongsToMany');

            $name = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));
            $related = Str::studly($relation->related ?? '');

            $signature = $related.'::class';
            $pivotTable = $this->relationKey($relation, 'pivotTable');

            if ($pivotTable !== null) {
                $signature .= ', '.var_export($pivotTable, true);
            }

            $extra = '';

            if ($belongsToMany['withPivot'] !== []) {
                $extra .= "->withPivot(['".implode("', '", $belongsToMany['withPivot'])."'])";
            }

            $blocks[] = '    public function '.$name.'(): BelongsToMany'
                ."\n    {\n        return \$this->belongsToMany(".$signature.')'.$extra."->withTimestamps();\n    }";
        }

        foreach ($this->module->hasMany as $relation) {
            $isOne = $relation->type === 'hasOne';

            $addUse($isOne
                ? 'Illuminate\Database\Eloquent\Relations\HasOne'
                : 'Illuminate\Database\Eloquent\Relations\HasMany');

            $related = Str::studly($relation->related ?? '');
            $name = Str::camel($isOne ? $related : Str::pluralStudly($related));

            $signature = $related.'::class';
            $foreignKey = $this->relationKey($relation, 'foreignKey');
            $localKey = $this->relationKey($relation, 'localKey');

            if ($foreignKey === null && $localKey !== null) {
                $foreignKey = Str::snake($this->module->module).'_id';
            }

            if ($foreignKey !== null) {
                $signature .= ', '.var_export($foreignKey, true);
            }

            if ($localKey !== null) {
                $signature .= ', '.var_export($localKey, true);
            }

            $blocks[] = '    public function '.$name.'(): '.($isOne ? 'HasOne' : 'HasMany')
                ."\n    {\n        return \$this->".($isOne ? 'hasOne' : 'hasMany').'('.$signature.");\n    }";
        }

        foreach ($this->module->through as $relation) {
            $isOne = $relation->type === 'hasOneThrough';

            $addUse($isOne
                ? 'Illuminate\Database\Eloquent\Relations\HasOneThrough'
                : 'Illuminate\Database\Eloquent\Relations\HasManyThrough');

            $related = Str::studly($relation->related ?? '');
            $through = Str::studly($relation->through ?? '');
            $name = Str::camel($isOne ? $related : Str::pluralStudly($related));

            $signature = $related.'::class, '.$through.'::class';
            $firstKey = $this->relationKey($relation, 'firstKey');
            $secondKey = $this->relationKey($relation, 'secondKey');

            if ($firstKey === null && $secondKey !== null) {
                $firstKey = Str::snake($through).'_id';
            }

            if ($firstKey !== null) {
                $signature .= ', '.var_export($firstKey, true);
            }

            if ($secondKey !== null) {
                $signature .= ', '.var_export($secondKey, true);
            }

            $blocks[] = '    public function '.$name.'(): '.($isOne ? 'HasOneThrough' : 'HasManyThrough')
                ."\n    {\n        return \$this->".($isOne ? 'hasOneThrough' : 'hasManyThrough')
                .'('.$signature.');'."\n    }";
        }

        foreach ($this->module->morphToMany as $morph) {
            $addUse('Illuminate\Database\Eloquent\Relations\MorphToMany');

            $relation = $morph['relation'];
            $related = Str::studly($relation->related ?? '');
            $name = $relation->field ?? Str::camel(Str::pluralStudly($related));

            $extra = '';

            if ($morph['withPivot'] !== []) {
                $extra .= "->withPivot(['".implode("', '", $morph['withPivot'])."'])";
            }

            $signature = $related.'::class, '.var_export($morph['morphName'], true);
            $pivotTable = $this->relationKey($relation, 'pivotTable');

            if ($pivotTable !== null) {
                $signature .= ', '.var_export($pivotTable, true);
            }

            $blocks[] = '    public function '.$name.'(): MorphToMany'
                ."\n    {\n        return \$this->morphToMany(".$signature.')'.$extra."->withTimestamps();\n    }";
        }

        foreach ($this->module->morphedByMany as $morph) {
            $addUse('Illuminate\Database\Eloquent\Relations\MorphToMany');

            $relation = $morph['relation'];
            $related = Str::studly($relation->related ?? '');
            $name = $relation->field ?? Str::camel(Str::pluralStudly($related));

            $signature = $related.'::class, '.var_export($morph['morphName'], true);
            $pivotTable = $this->relationKey($relation, 'pivotTable');

            if ($pivotTable !== null) {
                $signature .= ', '.var_export($pivotTable, true);
            }

            $blocks[] = '    public function '.$name.'(): MorphToMany'
                ."\n    {\n        return \$this->morphedByMany(".$signature.");\n    }";
        }

        foreach ($this->module->morphMany as $relation) {
            $isOne = $relation->type === 'morphOne';

            $addUse($isOne
                ? 'Illuminate\Database\Eloquent\Relations\MorphOne'
                : 'Illuminate\Database\Eloquent\Relations\MorphMany');

            $related = Str::studly($relation->related ?? '');
            $name = Str::camel($isOne ? $related : Str::pluralStudly($related));
            $morphName = strval($relation->name ?? Str::snake($related));

            $signature = $related.'::class, '.var_export($morphName, true);
            $morphType = $this->relationKey($relation, 'morphType');

            if ($morphType !== null) {
                $signature .= ', '.var_export($morphType, true);
            }

            $blocks[] = '    public function '.$name.'(): '.($isOne ? 'MorphOne' : 'MorphMany')
                ."\n    {\n        return \$this->".($isOne ? 'morphOne' : 'morphMany').'('.$signature.');'."\n    }";
        }

        foreach ($this->module->morphTo as $relation) {
            $addUse('Illuminate\Database\Eloquent\Relations\MorphTo');

            $morphName = Str::camel($relation->name ?? 'morphable');
            $morphType = $this->relationKey($relation, 'morphType');
            $call = $morphType === null
                ? '$this->morphTo()'
                : '$this->morphTo('.var_export(strval($relation->name), true).', '.var_export($morphType, true).')';

            $blocks[] = '    public function '.$morphName.'(): MorphTo'
                ."\n    {\n        return ".$call.";\n    }";
        }

        if ($blocks === []) {
            return [[], ''];
        }

        $body = implode("\n\n", $blocks);

        return [
            array_keys($used),
            "\n    // @craft:relations start\n".$body."\n    // @craft:relations end\n",
        ];
    }

    // ── Policy ────────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function policyData(): array
    {
        $module = $this->module;
        $permission = $this->permissionPrefix();

        $withModel = static fn (string $ability): string => sprintf(
            "    public function %s(User \$user, %s \$%s): bool\n    {\n        return \$user->can('%s.%s');\n    }",
            $ability,
            $module->module,
            $module->variable,
            $permission,
            $ability,
        );

        $withoutModel = static fn (string $ability, string $check): string => sprintf(
            "    public function %s(User \$user): bool\n    {\n        return \$user->can('%s.%s');\n    }",
            $ability,
            $permission,
            $check,
        );

        $methods = [];

        $methods[] = $withoutModel('viewAny', 'view');
        $methods[] = $withoutModel('create', 'create');

        foreach (['view', 'update', 'delete', 'restore', 'forceDelete'] as $ability) {
            if (in_array($ability, $module->permissions, true)
                || ($ability === 'restore' && $module->softDeletes)
                || ($ability === 'forceDelete' && $module->softDeletes)) {
                $methods[] = $withModel($ability);
            }
        }

        return [
            'module' => $module->module,
            'variable' => $module->variable,
            'methods' => implode("\n\n", $methods),
        ];
    }

    // ── Requests ──────────────────────────────────────────────────────────

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function requestData(): array
    {
        $imports = $this->hasUniqueField() ? "use Illuminate\\Validation\\Rule;\n\n" : '';

        return [
            'Store'.$this->module->module.'Request' => [
                'class' => 'Store'.$this->module->module.'Request',
                'module' => $this->permissionPrefix(),
                'ability' => 'create',
                'imports' => $imports,
                'rulesLines' => $this->requestRules(),
            ],
            'Update'.$this->module->module.'Request' => [
                'class' => 'Update'.$this->module->module.'Request',
                'module' => $this->permissionPrefix(),
                'ability' => 'update',
                'imports' => $imports,
                'rulesLines' => $this->requestRules(update: true),
            ],
        ];
    }

    /**
     * Whether any field needs a `Rule::unique()` object rather than a string.
     */
    protected function hasUniqueField(): bool
    {
        foreach ($this->module->fields as $field) {
            if ($field->definition->unique && $field->migrationLine !== null) {
                return true;
            }
        }

        return false;
    }

    protected function requestRules(bool $update = false, bool $livewire = false): string
    {
        $lines = [];

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine === null && ! $field->type->isRelation) {
                continue;
            }

            if ($field->type->isMedia()) {
                $name = $field->definition->name;
                $required = in_array('required', $field->definition->rules, true) && ! $update;

                $requiredRule = match (true) {
                    $required && $livewire => '$this->'.$this->module->variable." ? 'nullable' : 'required'",
                    $required => "'required'",
                    default => "'nullable'",
                };

                $custom = array_values(array_filter(
                    $field->definition->rules,
                    static fn (string $rule): bool => ! in_array($rule, ['required', 'nullable'], true),
                ));

                if ($this->uploadsSupported()) {
                    $typeRule = $field->definition->type === 'image' ? 'image' : 'file';
                    $defaultMax = $field->definition->type === 'image' ? 'max:2048' : 'max:10240';
                } else {
                    // JSON clients send a stored path; uploads are handled by
                    // the client. The visual stacks validate the actual file.
                    $typeRule = 'string';
                    $defaultMax = 'max:2048';
                }

                $valueRules = array_values(array_unique(array_merge(
                    [$typeRule],
                    $custom !== [] ? $custom : [$defaultMax],
                )));

                $valueLiterals = array_map(
                    static fn (string $rule): string => var_export($rule, true),
                    $valueRules,
                );

                if ($field->definition->multiple) {
                    $lines[] = '            '.var_export($name, true)
                        .' => ['.$requiredRule.", 'array'],";
                    $lines[] = '            '.var_export($name.'.*', true)
                        .' => ['.implode(', ', $valueLiterals).'],';
                } else {
                    $lines[] = '            '.var_export($name, true)
                        .' => ['.$requiredRule.', '.implode(', ', $valueLiterals).'],';
                }

                continue;
            }

            if ($field->translatable) {
                $lines[] = '            '.var_export($field->definition->name, true)
                    .' => ['.($field->nullable ? "'nullable', " : '')."'array'],";

                $valueRules = array_values(array_filter(
                    $field->rules,
                    static fn (string $rule): bool => ! in_array($rule, ['required', 'nullable'], true),
                ));

                foreach ($this->config->locales as $locale) {
                    $localeRules = $locale === $this->config->defaultLocale
                        ? array_merge([$field->nullable ? 'nullable' : 'required'], $valueRules)
                        : array_merge(['nullable'], $valueRules);

                    $lines[] = '            '.var_export($field->definition->name.'.'.$locale, true)
                        ." => ['".implode("', '", $localeRules)."'],";
                }

                continue;
            }

            $rules = $field->rules;

            $literals = array_map(
                static fn (string $rule): string => var_export($rule, true),
                $rules,
            );

            if ($field->definition->unique) {
                // Replace the string rule with a Rule object that ignores the
                // current row on update (and stays a plain check on create).
                $literals = array_values(array_filter(
                    $literals,
                    static fn (string $rule): bool => $rule !== "'unique'",
                ));

                $ignore = $livewire
                    ? '$this->'.$this->module->variable
                    : "\$this->route('".$this->module->variable."')";

                $literals[] = "Rule::unique('".$this->module->table."', "
                    .var_export($field->definition->name, true).')->ignore('.$ignore.')';
            }

            $lines[] = '            '.var_export($field->definition->name, true)
                .' => ['.implode(', ', $literals).'],';
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $nullable = $belongsTo['relation']->nullable ?? false;

            $lines[] = '            '.var_export($belongsTo['column'], true)." => ['".($nullable ? 'nullable' : 'required')."', 'integer', '".$belongsTo['rule']."'],";
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $field = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));

            $lines[] = '            '.var_export($field, true)." => ['".($livewire ? 'present' : 'nullable')."', 'array'],";
            $lines[] = '            '.var_export($field.'.*', true)." => ['integer', 'exists:".$belongsToMany['relatedTable'].",id'],";

            if (! $this->uploadsSupported()) {
                continue;
            }

            foreach ($belongsToMany['pivotSchema'] as $column) {
                $rules = $column['type'] === 'integer'
                    ? "['nullable', 'integer']"
                    : "['nullable', 'string', 'max:255']";

                $lines[] = '            '.var_export('pivotData.'.$field.'.*.'.$column['name'], true)
                    .' => '.$rules.',';
            }
        }

        return implode("\n", $lines);
    }

    // ── Enum ──────────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function enumData(ResolvedField $field): array
    {
        $cases = [];

        foreach ($field->enumCases as $case) {
            $cases[] = '    case '.$case['name'].' = '.var_export($case['value'], true).';';
        }

        return [
            'name' => Str::afterLast($field->enumClass ?? '', '\\'),
            'cases' => implode("\n", $cases),
        ];
    }

    // ── Factory ──────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function factoryData(): array
    {
        $lines = [];

        foreach ($this->module->fields as $field) {
            $name = $field->definition->name;

            if ($field->migrationLine === null) {
                continue;
            }

            $lines[] = '            '.var_export($name, true).' => '.$this->factoryValue($field).',';
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');

            $lines[] = '            '.var_export($belongsTo['column'], true).' => \App\Models\\'.$related.'::factory(),';
        }

        foreach ($this->module->morphTo as $relation) {
            $morph = strval($relation->name ?? 'morphable');

            $parent = $this->module->morphedBy[0]['module'] ?? null;

            if ($parent === null) {
                continue; // No module morphs into this one — leave the nullable morphs empty.
            }

            $lines[] = '            '.var_export($morph.'_type', true)." => 'App\\Models\\{$parent}',";
            $lines[] = '            '.var_export($morph.'_id', true).' => \App\Models\\'.$parent.'::factory(),';
        }

        return [
            'module' => $this->module->module,
            'factoryLines' => implode("\n", $lines),
        ];
    }

    protected function factoryValue(ResolvedField $field): string
    {
        if ($field->type->isMedia()) {
            return $field->definition->multiple ? '[]' : 'null';
        }

        if ($field->translatable) {
            $values = [];

            foreach ($this->config->locales as $locale) {
                $values[] = var_export($locale, true).' => '.$this->plainFactoryValue($field);
            }

            return '['.implode(', ', $values).']';
        }

        return $this->plainFactoryValue($field);
    }

    protected function plainFactoryValue(ResolvedField $field): string
    {
        if ($field->definition->unique) {
            $max = $field->definition->numericMax();
            $length = $max !== null ? max(4, min($max, 12)) : 10;

            return match ($field->definition->type) {
                'email' => 'fake()->unique()->safeEmail()',
                'url' => 'fake()->unique()->url()',
                'uuid' => 'fake()->unique()->uuid()',
                'integer' => 'fake()->unique()->numberBetween(1, 1000000)',
                default => 'fake()->unique()->regexify('
                    .var_export('[A-Za-z0-9]{'.$length.'}', true).')',
            };
        }

        $value = match ($field->definition->type) {
            'integer' => 'fake()->numberBetween(1, 100)',
            'decimal', 'currency' => 'fake()->randomFloat('.($field->definition->scale ?? 2).', 0, 10000)',
            'boolean' => 'fake()->boolean()',
            'date' => 'fake()->date()',
            'datetime' => 'fake()->dateTime()',
            'time' => 'fake()->time()',
            'email' => 'fake()->safeEmail()',
            'phone' => 'fake()->phoneNumber()',
            'url' => 'fake()->url()',
            'color' => 'fake()->hexColor()',
            'uuid' => 'fake()->uuid()',
            'text' => 'fake()->paragraphs(3, true)',
            'rich-editor', 'markdown' => '<p>'.implode('</p><p>', ['First', 'Second', 'Third']).'</p>',
            'enum', 'select' => 'fake()->randomElement('.var_export($field->definition->options, true).')',
            default => 'fake()->sentence(4)',
        };

        // Respect `max:N` validation rules so factory data always passes the
        // generated rules (e.g. a nullable `code` with max:30 must stay short).
        $max = $field->definition->numericMax();

        $truncatable = [
            'string', 'text', 'email', 'phone', 'url', 'color', 'uuid',
            'rich-editor', 'markdown',
        ];

        if ($max !== null && in_array($field->definition->type, $truncatable, true)) {
            $value = 'substr('.$value.', 0, '.$max.')';
        }

        return $value;
    }

    protected function langKey(string $field): string
    {
        return "{{ __('craft/".$this->pluralSnake().'.fields.'.str_replace("'", "\\'", $field)."') }}";
    }

    protected function localeLabel(string $locale): string
    {
        return match ($locale) {
            'en' => 'English',
            'ar' => 'العربية',
            'fr' => 'Français',
            'es' => 'Español',
            'de' => 'Deutsch',
            default => strtoupper($locale),
        };
    }

    /**
     * A human-readable singular name used in create/edit headings. Blueprints
     * may override it per locale with a top-level `label` map; otherwise the
     * StudlyCase module name is humanised.
     */
    protected function moduleSingularLabel(string $locale): string
    {
        $labels = $this->module->definition->label ?? [];

        foreach ([$locale, 'en'] as $candidate) {
            $label = trim(strval($labels[$candidate] ?? ''));

            if ($label !== '') {
                return $label;
            }
        }

        return Str::lower(Str::headline($this->module->module));
    }

    /**
     * @return array<string, string>
     */
    protected function langData(string $locale): array
    {
        $title = $locale === 'ar'
            ? Str::headline($this->module->module)
            : Str::headline(Str::pluralStudly($this->module->module));

        $fields = [];

        foreach ($this->module->fields as $field) {
            $fields[] = '        '.var_export($field->definition->name, true).' => '.var_export($field->label[$locale] ?? $field->label['en'], true).',';
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');
            $fields[] = '        '.var_export($belongsTo['column'], true).' => '.var_export($locale === 'ar' ? $related : Str::pluralStudly($related), true).',';
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];
            $field = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));
            $fields[] = '        '.var_export($field, true).' => '.var_export(Str::pluralStudly($relation->related ?? ''), true).',';
        }

        $saved = $locale === 'ar' ? 'تم الحفظ بنجاح.' : 'Saved successfully.';
        $deleted = $locale === 'ar' ? 'تم الحذف بنجاح.' : 'Deleted successfully.';
        $restored = $locale === 'ar' ? 'تمت الاستعادة بنجاح.' : 'Restored successfully.';
        $singular = $this->moduleSingularLabel($locale);
        $create = $locale === 'ar' ? 'إضافة '.$singular : 'Add '.$singular;
        $edit = $locale === 'ar' ? 'تعديل '.$singular : 'Edit '.$singular;

        return [
            'title' => $title,
            'titleSingular' => Str::headline($this->module->module),
            'create' => $create,
            'edit' => $edit,
            'fieldLabels' => implode("\n", $fields),
            'flashSaved' => $saved,
            'flashDeleted' => $deleted,
            'flashRestored' => $restored,
        ];
    }

    protected function testValue(ResolvedField $field): string
    {
        if ($field->type->isMedia()) {
            return $field->definition->multiple
                ? '['.$this->mediaTestValue($field, 1).', '.$this->mediaTestValue($field, 2).']'
                : $this->mediaTestValue($field);
        }

        if ($field->translatable) {
            $values = [];

            foreach ($this->config->locales as $locale) {
                $values[] = var_export($locale, true).' => '.$this->plainTestValue($field);
            }

            return '['.implode(', ', $values).']';
        }

        return $this->plainTestValue($field);
    }

    protected function plainTestValue(ResolvedField $field): string
    {
        return match ($field->definition->type) {
            'integer' => '2026',
            'boolean' => 'true',
            'date' => "'2026-01-15'",
            'datetime' => "'2026-01-15 10:30'",
            'email' => "'test@example.com'",
            'url' => "'https://example.com'",
            'enum', 'select' => var_export($field->definition->options[0] ?? '', true),
            default => "'A test value'",
        };
    }

    protected function uploadsSupported(): bool
    {
        return in_array($this->stack->name(), ['blade', 'livewire'], true);
    }

    protected function mediaTestValue(ResolvedField $field, int $index = 1): string
    {
        $name = $field->definition->name.'-'.$index;

        if (! $this->uploadsSupported()) {
            return var_export('uploads/'.$name.'.'.($field->definition->type === 'image' ? 'png' : 'pdf'), true);
        }

        if ($field->definition->type === 'image') {
            // A real 1×1 PNG so the `image` rule passes without needing GD.
            return "UploadedFile::fake()->createWithContent('".$name.".png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='))";
        }

        return "UploadedFile::fake()->create('".$name.".pdf', 100, 'application/pdf')";
    }

    // ── Shared test / relation helpers ─────────────────────────────────────

    /**
     * Relation names the generated controllers eager-load.
     *
     * @return list<string>
     */
    protected function eagerLoadNames(): array
    {
        $names = [];

        foreach ($this->module->belongsTo as $belongsTo) {
            $names[] = Str::camel(Str::singular($belongsTo['relation']->related ?? ''));
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $names[] = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));
        }

        // `with` declares eager-load paths directly on this model. They may be
        // nested (project.owner) and apply to list, show and API queries.
        foreach ($this->module->definition->relations as $relation) {
            foreach ($relation->with as $path) {
                $names[] = $path;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The default display column for a related module.
     */
    protected function relatedDisplay(string $related): string
    {
        return $this->module->relatedDisplays[Str::studly($related)] ?? 'name';
    }

    /**
     * Reverse relations rendered as read-only panels on detail screens.
     *
     * @return list<array{relation: RelationDefinition, name: string, related: string, display: string, pluralSnake: string, one: bool}>
     */
    protected function reverseRelations(): array
    {
        $panels = [];

        $add = function (RelationDefinition $relation, bool $one, ?string $name = null) use (&$panels): void {
            $related = Str::studly($relation->related ?? '');

            $panels[] = [
                'relation' => $relation,
                'name' => $name ?? Str::camel($one ? $related : Str::pluralStudly($related)),
                'related' => $related,
                'display' => $relation->display ?? $this->relatedDisplay($related),
                'pluralSnake' => Str::snake(Str::pluralStudly($related)),
                'one' => $one,
            ];
        };

        foreach ($this->module->hasMany as $relation) {
            $add($relation, $relation->type === 'hasOne');
        }

        foreach ($this->module->through as $relation) {
            $add($relation, $relation->type === 'hasOneThrough');
        }

        foreach ($this->module->morphMany as $relation) {
            $add($relation, $relation->type === 'morphOne');
        }

        foreach ($this->module->morphToMany as $morph) {
            $relation = $morph['relation'];
            $add($relation, false, $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? '')));
        }

        foreach ($this->module->morphedByMany as $morph) {
            $relation = $morph['relation'];
            $add($relation, false, $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? '')));
        }

        return $panels;
    }

    /**
     * Relations eager-loaded by detail screens (reverse panels included).
     *
     * @return list<string>
     */
    protected function showEagerLoadNames(): array
    {
        return array_values(array_unique(array_merge(
            $this->eagerLoadNames(),
            array_map(static fn (array $panel): string => $panel['name'], $this->reverseRelations()),
        )));
    }

    /**
     * The belongsToMany field names submitted with the form.
     *
     * @return list<string>
     */
    protected function pivotFields(): array
    {
        $fields = [];

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $fields[] = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));
        }

        return array_values(array_unique($fields));
    }

    /**
     * Whether any visual pivot table exposes editable pivot columns.
     */
    protected function hasPivotData(): bool
    {
        foreach ($this->module->belongsToMany as $belongsToMany) {
            if ($belongsToMany['withPivot'] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Render a pivot schema as a PHP literal usable inside a Blade view.
     *
     * @param  list<array{name: string, type: string}>  $columns
     */
    protected function pivotColumnsLiteral(array $columns): string
    {
        $parts = [];

        foreach ($columns as $column) {
            $parts[] = "['name' => ".var_export($column['name'], true)
                .", 'type' => ".var_export($column['type'], true).']';
        }

        return '['.implode(', ', $parts).']';
    }

    /**
     * @param  list<array{name: string, type: string}>  $columns
     */
    protected function pivotNamesLiteral(array $columns): string
    {
        return '['.implode(', ', array_map(
            static fn (array $column): string => var_export($column['name'], true),
            $columns,
        )).']';
    }

    /**
     * The request payload lines shared by HTTP and API feature tests.
     */
    protected function testPayloadLines(bool $updated): string
    {
        $lines = [];

        $changed = $updated ? $this->firstUpdatableField()?->definition->name : null;

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine === null || ($field->nullable && ! $field->type->isMedia())) {
                continue;
            }

            $name = $field->definition->name;

            if ($field->type->isMedia()) {
                $value = $field->definition->multiple
                    ? '['.$this->mediaTestValue($field, 1).', '.$this->mediaTestValue($field, 2).']'
                    : $this->mediaTestValue($field);
            } else {
                $value = $changed === $name
                    ? "'Updated value'"
                    : $this->testValue($field);
            }

            $lines[] = '            '.var_export($name, true).' => '.$value.',';
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');

            $lines[] = '            '.var_export($belongsTo['column'], true).' => $'.Str::camel($related).'->id,';
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $related = Str::studly($belongsToMany['relation']->related ?? '');

            $field = $belongsToMany['relation']->field ?? Str::camel(Str::pluralStudly($related));

            $lines[] = '            '.var_export($field, true).' => [$'.Str::camel(Str::singular($related)).'->id],';
        }

        return implode("\n", $lines);
    }

    protected function firstUpdatableField(): ?ResolvedField
    {
        foreach ($this->module->fields as $field) {
            if ($field->migrationLine === null || $field->nullable || $field->translatable) {
                continue;
            }

            if (! in_array($field->definition->type, ['string', 'text', 'email', 'url', 'phone'], true)) {
                continue;
            }

            $max = $field->definition->numericMax();

            if ($max !== null && $max < 13) {
                continue;
            }

            return $field;
        }

        return null;
    }

    // ── Built-in table tools ──────────────────────────────────────────────

    /**
     * Data for the framework-free table toolbar: column visibility checkboxes
     * in the same order as the generated header/body cells.
     *
     * @return array<string, string>
     */
    protected function tableToolsData(): array
    {
        $lines = [];
        $index = 0;

        foreach ($this->module->fields as $field) {
            if (! ($field->list['show'] ?? false) || $field->migrationLine === null) {
                continue;
            }

            $lines[] = '            <label class="craft-column-option flex items-center gap-2 px-3 py-2 text-sm text-gray-700">'
                .'<input type="checkbox" data-craft-column-toggle="'.$index.'" checked class="craft-checkbox h-4 w-4 rounded border-gray-300">'
                .'<span>'.$this->langKey($field->definition->name).'</span>'
                .'</label>';

            $index++;
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $lines[] = '            <label class="craft-column-option flex items-center gap-2 px-3 py-2 text-sm text-gray-700">'
                .'<input type="checkbox" data-craft-column-toggle="'.$index.'" checked class="craft-checkbox h-4 w-4 rounded border-gray-300">'
                .'<span>'.$this->langKey($belongsTo['column']).'</span>'
                .'</label>';

            $index++;
        }

        return [
            'columnToggles' => implode("\n", $lines),
            'columnsIcon' => Icons::svg('columns', 'craft-icon h-4 w-4 shrink-0'),
            'copyIcon' => Icons::svg('copy', 'craft-icon h-4 w-4 shrink-0'),
            'downloadIcon' => Icons::svg('download', 'craft-icon h-4 w-4 shrink-0'),
            'printIcon' => Icons::svg('print', 'craft-icon h-4 w-4 shrink-0'),
            'viewIcon' => Icons::svg('eye', 'craft-icon h-4 w-4 shrink-0'),
            'editIcon' => Icons::svg('edit', 'craft-icon h-4 w-4 shrink-0'),
            'trashIcon' => Icons::svg('trash', 'craft-icon h-4 w-4 shrink-0'),
            'restoreIcon' => Icons::svg('check', 'craft-icon h-4 w-4 shrink-0'),
        ];
    }

    // ── Quick-create relation modals ──────────────────────────────────────

    /**
     * belongsTo relations that opted into an inline "+" creator.
     *
     * @return list<array<string, mixed>>
     */
    protected function quickCreateRelations(): array
    {
        return array_values(array_filter(
            $this->module->belongsTo,
            static fn (array $belongsTo): bool => $belongsTo['relation']->quickCreate
                && $belongsTo['relatedModule'] instanceof ModuleDefinition,
        ));
    }

    /**
     * The simple scalar fields a quick-create modal can edit. Media,
     * translatable and rich-text fields stay on the related module's own
     * full create page.
     *
     * @return list<array{name: string, label: string, type: string, required: bool, options: list<string>}>
     */
    protected function quickCreateFields(ModuleDefinition $related): array
    {
        $skip = ['image', 'file', 'rich-editor', 'markdown', 'json', 'tags', 'multiselect', 'relation'];

        $fields = [];

        foreach ($related->fields as $field) {
            if ($field->translatable || $field->multiple || in_array($field->type, $skip, true)) {
                continue;
            }

            $rules = array_values(array_filter(
                $field->rules,
                static fn (string $rule): bool => ! in_array($rule, ['unique'], true),
            ));

            $required = in_array('required', $rules, true);

            if (! $required) {
                array_unshift($rules, 'nullable');
            }

            if ($field->type === 'email' && ! in_array('email', $rules, true)) {
                $rules[] = 'email';
            }

            $inputType = match ($field->type) {
                'integer' => 'number',
                'decimal', 'currency' => 'number',
                'boolean' => 'checkbox',
                'date' => 'date',
                'datetime' => 'datetime-local',
                'time' => 'time',
                'email' => 'email',
                'phone' => 'tel',
                'url' => 'url',
                'text', 'textarea' => 'textarea',
                'enum', 'select' => 'select',
                default => 'text',
            };

            $fields[] = [
                'name' => $field->name,
                'label' => $field->label['en'] ?? Str::headline($field->name),
                'type' => $inputType,
                'required' => $required,
                'options' => array_map('strval', $field->options),
            ];
        }

        return $fields;
    }

    /**
     * PHP array literal describing the quick-create relations for a view.
     */
    protected function quickRelationsLiteral(): string
    {
        $relations = $this->quickCreateRelations();

        if ($relations === []) {
            return '[]';
        }

        $blocks = [];

        foreach ($relations as $belongsTo) {
            $related = Str::studly(strval($belongsTo['related'] ?? $belongsTo['relation']->related));
            $plural = Str::snake(Str::pluralStudly($related));
            $fields = $this->quickCreateFields($belongsTo['relatedModule']);
            $fieldLines = [];

            foreach ($fields as $field) {
                $options = $field['options'] === []
                    ? '[]'
                    : '['.implode(', ', array_map(static fn (string $option): string => var_export($option, true), $field['options'])).']';

                $fieldLines[] = '                ['
                    ."'name' => ".var_export($field['name'], true).', '
                    ."'label' => ".var_export($field['label'], true).', '
                    ."'type' => ".var_export($field['type'], true).', '
                    ."'required' => ".($field['required'] ? 'true' : 'false').', '
                    ."'options' => ".$options.','
                    .'],';
            }

            $blocks[] = '            '.var_export($belongsTo['column'], true).' => ['."\n"
                .'                \'model\' => \App\Models\\'.$related.'::class,'."\n"
                .'                \'related\' => '.var_export($related, true).','."\n"
                .'                \'plural\' => '.var_export($plural, true).','."\n"
                .'                \'label\' => '.var_export(Str::headline($related), true).','."\n"
                .'                \'fields\' => ['."\n"
                .implode("\n", $fieldLines)."\n"
                .'                ],'."\n"
                .'            ],';
        }

        return "[\n".implode("\n", $blocks)."\n        ]";
    }

    /**
     * Validation rules for generated quick-create endpoints, namespaced under
     * `quick.<column>` so multiple relations never collide.
     *
     * @return list<string>
     */
    protected function quickCreateRuleLines(?string $column = null): array
    {
        $lines = [];

        foreach ($this->quickCreateRelations() as $belongsTo) {
            if ($column !== null && $belongsTo['column'] !== $column) {
                continue;
            }

            $relationColumn = $belongsTo['column'];
            $fields = $this->quickCreateFields($belongsTo['relatedModule']);

            foreach ($fields as $field) {
                $rules = $field['required'] ? ['required'] : ['nullable'];

                if ($field['type'] === 'email') {
                    $rules[] = 'email';
                }

                // Keep each Laravel rule as a separate array entry — a single
                // "string|max:255" string is treated as one (unknown) rule.
                $rules = array_merge($rules, match ($field['type']) {
                    'number' => ['numeric'],
                    'checkbox' => ['boolean'],
                    'date', 'datetime-local', 'time' => ['date'],
                    'select' => ['in:'.implode(',', $field['options'])],
                    'textarea' => ['string'],
                    default => ['string', 'max:255'],
                });

                $lines[] = '            '.var_export('quick.'.$relationColumn.'.'.$field['name'], true)
                    .' => ['.implode(', ', array_map(
                        static fn (string $rule): string => var_export($rule, true),
                        $rules,
                    )).'],';
            }
        }

        return $lines;
    }

    /**
     * @param  array{name: string, label: string, type: string, required: bool, options: list<string>}  $field
     */
    protected function quickTestValue(array $field): string
    {
        return match ($field['type']) {
            'email' => "'quick-".str_replace('_', '-', $field['name'])."@example.com'",
            'checkbox' => 'true',
            'number' => '1',
            'date' => "'2026-01-01'",
            'datetime-local' => "'2026-01-01T09:00'",
            'time' => "'09:00'",
            'select' => var_export($field['options'][0] ?? '', true),
            default => "'Quick ".Str::headline($field['name'])."'",
        };
    }

    /**
     * Replace the %module%, %variable%, %plural% and %permission% tokens.
     */
    protected function fill(string $template): string
    {
        return strtr($template, [
            '%module%' => $this->module->module,
            '%variable%' => $this->module->variable,
            '%plural%' => $this->pluralSnake(),
            '%permission%' => $this->permissionPrefix(),
        ]);
    }
}
