<?php

namespace CraftPanel\Stacks\Livewire;

use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\ResolvedField;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Str;

final class ModuleFileSet
{
    protected StubRenderer $renderer;

    protected string $stubPath;

    public function __construct(
        protected readonly ResolvedModule $module,
        protected readonly ProjectConfig $config,
        protected readonly LivewireStack $stack,
    ) {
        $this->renderer = new StubRenderer;
        $this->stubPath = $stack->stubPath();
    }

    /**
     * @return list<FileOperation>
     */
    public static function build(ResolvedModule $module, ProjectConfig $config, LivewireStack $stack): array
    {
        return (new self($module, $config, $stack))->operations();
    }

    /**
     * @return list<FileOperation>
     */
    public function operations(): array
    {
        $module = Str::lower($this->module->module);

        $operations = [
            new FileOperation(
                path: 'database/migrations/0000_00_00_000000_create_'.$this->module->table.'_table.php',
                stub: 'migration.stub',
                data: $this->migrationData(),
                classification: FileOperation::GENERATED,
                module: $module,
            ),
            new FileOperation(
                path: 'app/Models/'.$this->module->module.'.php',
                stub: 'model.stub',
                data: $this->modelData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'app/Policies/'.$this->module->module.'Policy.php',
                stub: 'policy.stub',
                data: $this->policyData(),
                classification: FileOperation::GENERATED,
                module: $module,
            ),
            new FileOperation(
                path: 'database/factories/'.$this->module->module.'Factory.php',
                stub: 'factory.stub',
                data: $this->factoryData(),
                classification: FileOperation::GENERATED,
                module: $module,
            ),
            new FileOperation(
                path: 'app/Livewire/'.$this->pluralStudly().'/Table.php',
                stub: 'table-component.stub',
                data: $this->tableComponentData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'app/Livewire/'.$this->pluralStudly().'/Form.php',
                stub: 'form-component.stub',
                data: $this->formComponentData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/livewire/'.$this->pluralSnake().'/table.blade.php',
                stub: 'table-view.stub',
                data: $this->tableViewData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/livewire/'.$this->pluralSnake().'/form.blade.php',
                stub: 'form-view.stub',
                data: $this->formViewData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'routes/craft/'.$this->pluralSnake().'.php',
                stub: 'route.stub',
                data: $this->routeData(),
                classification: FileOperation::GENERATED,
                module: $module,
            ),
            new FileOperation(
                path: 'tests/Feature/Craft/'.$this->module->module.'Test.php',
                stub: 'test.stub',
                data: $this->testData(),
                classification: FileOperation::GENERATED,
                module: $module,
            ),
        ];

        foreach ($this->requestData() as $class => $data) {
            $operations[] = new FileOperation(
                path: 'app/Http/Requests/'.$class.'.php',
                stub: 'request.stub',
                data: $data,
                classification: FileOperation::GENERATED,
                module: $module,
            );
        }

        foreach ($this->module->fields as $field) {
            if ($field->isEnum() && $field->enumClass !== null) {
                $operations[] = new FileOperation(
                    path: 'app/Enums/'.Str::afterLast($field->enumClass, '\\').'.php',
                    stub: 'enum.stub',
                    data: $this->enumData($field),
                    classification: FileOperation::GENERATED,
                    module: $module,
                );
            }
        }

        foreach ($this->module->pivotMigrations as $pivot) {
            $operations[] = new FileOperation(
                path: 'database/migrations/0000_00_00_000000_create_'.$pivot['table'].'_table.php',
                stub: 'pivot-migration.stub',
                data: [
                    'table' => $pivot['table'],
                    'lines' => implode("\n", array_map(
                        static fn (string $line): string => '            '.$line,
                        $pivot['lines'],
                    )),
                ],
                classification: FileOperation::GENERATED,
                module: $module,
            );
        }

        foreach ($this->config->locales as $locale) {
            $operations[] = new FileOperation(
                path: 'lang/'.$locale.'/craft/'.$this->pluralSnake().'.php',
                stub: 'lang.stub',
                data: $this->langData($locale),
                classification: FileOperation::GENERATED,
                module: $module,
            );
        }

        return $operations;
    }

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

    // ── Migration ─────────────────────────────────────────────────────────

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

            $line .= "->constrained('".$belongsTo['table']."')";

            if ($relation->nullable ?? false) {
                $line = str_replace('->constrained', '->nullable()->constrained', $line);
            }

            $lines[] = '            '.$line.';';
        }

        foreach ($this->module->morphTo as $relation) {
            $lines[] = '            $table->nullableMorphs(\''.$relation->name.'\');';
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
        ];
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

            if ($relation->foreignKey !== null && $relation->foreignKey !== $belongsTo['column']) {
                $signature .= ", '".$belongsTo['column']."'";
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

            if ($relation->foreignKey !== null) {
                $signature .= ", '".$relation->foreignKey."'";
            }

            $blocks[] = '    public function '.$name.'(): '.($isOne ? 'HasOne' : 'HasMany')
                ."\n    {\n        return \$this->".($isOne ? 'hasOne' : 'hasMany').'('.$signature.");\n    }";
        }

        foreach ($this->module->morphMany as $relation) {
            $addUse('Illuminate\Database\Eloquent\Relations\MorphMany');

            $related = Str::studly($relation->related ?? '');
            $name = Str::camel(Str::pluralStudly($related));
            $morphName = strval($relation->name ?? Str::snake($related));

            $blocks[] = '    public function '.$name.'(): MorphMany'
                ."\n    {\n        return \$this->morphMany(".$related.'::class, '.var_export($morphName, true).');'."\n    }";
        }

        foreach ($this->module->morphTo as $relation) {
            $addUse('Illuminate\Database\Eloquent\Relations\MorphTo');

            $blocks[] = '    public function '.Str::camel($relation->name ?? 'morphable').'(): MorphTo'
                ."\n    {\n        return \$this->morphTo();\n    }";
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
        return [
            'Store'.$this->module->module.'Request' => [
                'class' => 'Store'.$this->module->module.'Request',
                'module' => $this->permissionPrefix(),
                'ability' => 'create',
                'rulesLines' => $this->requestRules(),
            ],
            'Update'.$this->module->module.'Request' => [
                'class' => 'Update'.$this->module->module.'Request',
                'module' => $this->permissionPrefix(),
                'ability' => 'update',
                'rulesLines' => $this->requestRules(),
            ],
        ];
    }

    protected function requestRules(): string
    {
        $lines = [];

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine === null && ! $field->type->isRelation) {
                continue;
            }

            $rules = implode("', '", $field->rules);

            $lines[] = '            '.var_export($field->definition->name, true)." => ['".$rules."'],";
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $nullable = $belongsTo['relation']->nullable ?? false;

            $lines[] = '            '.var_export($belongsTo['column'], true)." => ['".($nullable ? 'nullable' : 'required')."', 'integer', '".$belongsTo['rule']."'],";
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $field = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));

            $lines[] = '            '.var_export($field, true)." => ['present', 'array'],";
            $lines[] = '            '.var_export($field.'.*', true)." => ['integer', 'exists:".$belongsToMany['relatedTable'].",id'],";
        }

        return implode("\n", $lines);
    }

    // ── Enum ──────────────────────────────────────────────────────────────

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

    // ── Table component / view ───────────────────────────────────────────

    protected function tableComponentData(): array
    {
        $module = $this->module;

        $filterProps = [];
        $filterLines = [];
        $renderData = [];

        foreach ($module->fields as $field) {
            if (! ($field->list['filter'] ?? false)) {
                continue;
            }

            $name = $field->definition->name;

            if ($field->definition->type === 'boolean') {
                $filterProps[] = '    public ?int $'.$name.' = null;';
                $filterLines[] = '            ->when($this->'.$name.' !== null, fn ($query) => $query->where('.var_export($name, true).', $this->'.$name.' === 1))';
            } else {
                $filterProps[] = '    public ?string $'.$name.' = null;';
                $filterLines[] = '            ->when($this->'.$name.' !== null && $this->'.$name.' !== \'\', fn ($query) => $query->where('.var_export($name, true).', $this->'.$name.'))';
            }
        }

        foreach ($module->belongsTo as $belongsTo) {
            $column = $belongsTo['column'];

            $filterProps[] = '    public ?int $'.$column.' = null;';
            $filterLines[] = '            ->when($this->'.$column.' !== null, fn ($query) => $query->where('.var_export($column, true).', $this->'.$column.'))';

            $related = Str::studly($belongsTo['relation']->related ?? '');
            $renderData[] = '            \''.Str::camel(Str::pluralStudly($related)).'\' => \App\Models\\'.$related.'::orderBy(\''.$belongsTo['display'].'\')->get(),';
        }

        $searchLines = [];

        foreach ($module->fields as $field) {
            if ($field->list['searchable'] ?? false) {
                $searchLines[] = '                    $query->orWhere('.var_export($field->definition->name, true).', \'like\', "%{$this->search}%");';
            }
        }

        if ($searchLines !== []) {
            array_shift($searchLines);
            $first = '                    $query->where('.var_export($this->firstSearchable(), true).', \'like\', "%{$this->search}%");';
            array_unshift($searchLines, $first);
        }

        $sortable = ['id'];

        foreach ($module->fields as $field) {
            if (($field->list['sortable'] ?? false) && $field->migrationLine !== null) {
                $sortable[] = $field->definition->name;
            }
        }

        foreach ($module->belongsTo as $belongsTo) {
            $sortable[] = $belongsTo['column'];
        }

        $eagerLoads = array_merge(
            array_map(
                static fn (array $belongsTo): string => "'".Str::camel(Str::singular($belongsTo['relation']->related ?? ''))."'",
                $module->belongsTo,
            ),
            array_map(
                static fn (array $belongsToMany): string => "'".($belongsToMany['relation']->field ?? Str::camel(Str::pluralStudly($belongsToMany['relation']->related ?? '')))."'",
                $module->belongsToMany,
            ),
        );

        $pagination = '            \''.Str::camel($module->pluralVariable).'\' => $this->query()->paginate(10),';

        $softDeletes = $module->softDeletes;

        $softDeleteProps = $softDeletes
            ? "    public bool \$showTrashed = false;\n\n"
                ."    public function updatingShowTrashed(): void\n"
                ."    {\n"
                ."        \$this->resetPage();\n"
                ."    }\n"
            : '';

        $queryStart = $softDeletes
            ? '$this->showTrashed ? '.$module->module.'::onlyTrashed() : '.$module->module.'::query()'
            : $module->module.'::query()';

        $restoreMethod = $softDeletes
            ? "\n"
                ."    public function restore(int \$id): void\n"
                ."    {\n"
                .'        $'.$module->variable.' = '.$module->module."::onlyTrashed()->findOrFail(\$id);\n\n"
                ."        Gate::authorize('restore', \$".$module->variable.");\n\n"
                .'        $'.$module->variable."->restore();\n\n"
                ."        session()->flash('craft.message', __('craft/".$this->pluralSnake().".flash_restored'));\n"
                ."    }\n"
            : '';

        return [
            'module' => $module->module,
            'pluralStudly' => $this->pluralStudly(),
            'pluralVariable' => $module->pluralVariable,
            'pluralSnake' => $this->pluralSnake(),
            'variable' => $module->variable,
            'softDeleteProps' => $softDeleteProps,
            'queryStart' => $queryStart,
            'restoreMethod' => $restoreMethod,
            'filterProps' => $filterProps === [] ? '' : implode("\n\n", $filterProps)."\n",
            'filterLines' => $filterLines === [] ? '' : implode("\n", $filterLines)."\n",
            'searchLines' => $searchLines === [] ? '' : implode("\n", $searchLines),
            'renderData' => $pagination.($renderData === [] ? '' : "\n".implode("\n", $renderData)),
            'sortableList' => implode("\n", array_map(
                static fn (string $field): string => '        '.var_export($field, true).',',
                array_values(array_unique($sortable)),
            )),
            'eagerLoads' => $eagerLoads === [] ? '' : '->with(['.implode(', ', $eagerLoads).'])',
        ];
    }

    protected function firstSearchable(): string
    {
        foreach ($this->module->fields as $field) {
            if ($field->list['searchable'] ?? false) {
                return $field->definition->name;
            }
        }

        return 'id';
    }

    protected function tableViewData(): array
    {
        $headerCells = [];
        $bodyCells = [];

        $cells = [];

        foreach ($this->module->fields as $field) {
            if (! ($field->list['show'] ?? false) || $field->migrationLine === null) {
                continue;
            }

            $cells[] = [
                'field' => $field,
                'sortable' => $field->list['sortable'] ?? false,
            ];
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $cells[] = [
                'belongsTo' => $belongsTo,
                'sortable' => true,
            ];
        }

        foreach ($cells as $cell) {
            $field = $cell['field'] ?? null;
            $belongsTo = $cell['belongsTo'] ?? null;

            $labelKey = $field !== null
                ? $this->langKey($field->definition->name)
                : $this->langKey($belongsTo['column']);

            $name = $field !== null ? $field->definition->name : $belongsTo['column'];

            $headerCells[] = $this->renderer->renderSub($this->stubPath.'/table/header-cell.stub', [
                'name' => $name,
                'label' => $labelKey,
                'sortable' => $cell['sortable'] ? 'true' : 'false',
            ]);

            if ($belongsTo !== null) {
                $bodyCells[] = $this->renderer->renderSub($this->stubPath.'/table/cell-relation.stub', [
                    'variable' => $this->module->variable,
                    'name' => Str::camel(Str::singular($belongsTo['relation']->related ?? '')),
                    'display' => $belongsTo['display'],
                ]);
            } elseif ($field->isEnum() || ($field->list['badge'] ?? false)) {
                $bodyCells[] = $this->renderer->renderSub($this->stubPath.'/table/cell-badge.stub', [
                    'variable' => $this->module->variable,
                    'name' => $name,
                ]);
            } else {
                $sub = match ($field->definition->type) {
                    'date' => 'cell-date',
                    'datetime' => 'cell-datetime',
                    'currency', 'decimal' => 'cell-currency',
                    'boolean' => 'cell-boolean',
                    default => 'cell-text',
                };

                $bodyCells[] = $this->renderer->renderSub($this->stubPath.'/table/'.$sub.'.stub', [
                    'variable' => $this->module->variable,
                    'name' => $name,
                ]);
            }
        }

        $filters = [];

        foreach ($this->module->fields as $field) {
            if (! ($field->list['filter'] ?? false)) {
                continue;
            }

            $stub = $field->definition->type === 'boolean' ? 'filter-boolean.stub' : 'filter-select.stub';

            $options = array_map(
                static fn (string $option): string => '<option value="'.e($option).'">'.e(Str::headline($option)).'</option>',
                $field->definition->options,
            );

            $filters[] = $this->renderer->renderSub($this->stubPath.'/filter/'.$stub, [
                'name' => $field->definition->name,
                'label' => $this->langKey($field->definition->name),
                'options' => implode('', $options),
            ]);
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $filters[] = $this->renderer->renderSub($this->stubPath.'/filter/filter-relation.stub', [
                'name' => $belongsTo['column'],
                'label' => $this->langKey($belongsTo['column']),
                'optionsVariable' => '$'.Str::camel(Str::pluralStudly($belongsTo['relation']->related ?? '')),
                'optionVariable' => '$'.Str::camel(Str::singular($belongsTo['relation']->related ?? '')),
                'display' => $belongsTo['display'],
            ]);
        }

        $actionsCell = $this->renderer->renderSub(
            $this->stubPath.'/table/'.($this->module->softDeletes ? 'action-cell-soft-delete' : 'action-cell').'.stub',
            [
                'variable' => $this->module->variable,
                'pluralSnake' => $this->pluralSnake(),
            ],
        );

        $trashedToggle = $this->module->softDeletes
            ? $this->renderer->renderSub($this->stubPath.'/table/trashed-toggle.stub', [])
            : '';

        return [
            'pluralVariable' => $this->module->pluralVariable,
            'variable' => $this->module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'permission' => $this->permissionPrefix(),
            'moduleVariable' => $this->module->variable,
            'module' => $this->module->variable,
            'headerCells' => implode("\n", $headerCells),
            'bodyCells' => implode("\n", $bodyCells),
            'actionsCell' => $actionsCell,
            'trashedToggle' => $trashedToggle,
            'colspan' => (string) (count($cells) + 1),
            'filters' => $filters === [] ? '' : implode("\n", $filters),
        ];
    }

    protected function langKey(string $field): string
    {
        return "{{ __('craft/".$this->pluralSnake().'.fields.'.str_replace("'", "\\'", $field)."') }}";
    }

    // ── Form component / view ────────────────────────────────────────────

    protected function formComponentData(): array
    {
        $props = [];
        $hydrates = [];

        foreach ($this->module->fields as $field) {
            $name = $field->definition->name;

            if ($field->migrationLine === null) {
                continue;
            }

            $props[] = '    public '.$this->propType($field).' $'.$name.' = '.$this->propDefault($field).';';

            $hydrates[] = '            $this->'.$name.' = '.$this->hydrateExpression($field).';';
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $column = $belongsTo['column'];

            $props[] = '    public ?int $'.$column.' = null;';
            $hydrates[] = '            $this->'.$column.' = $'.$this->module->variable.'->'.$column.';';
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $field = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));

            $props[] = '    public array $'.$field.' = [];';
            $hydrates[] = '            $this->'.$field.' = $'.$this->module->variable.'->'.$field.'->pluck(\'id\')->map(fn ($id) => (string) $id)->all();';
        }

        $pivotFields = [];

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];
            $pivotFields[] = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));
        }

        $syncLines = [];

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $field = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));

            $syncLines[] = '        $this->'.$this->module->variable.'->'.$field.'()->sync(array_map(\'intval\', $validated['.var_export($field, true).'] ?? []));';
        }

        $renderData = [];

        foreach ($this->module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');
            $renderData[] = '            \''.Str::camel(Str::pluralStudly($related)).'\' => \App\Models\\'.$related.'::orderBy(\''.$belongsTo['display'].'\')->get(),';
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];
            $related = Str::studly($relation->related ?? '');
            $renderData[] = '            \'all'.Str::studly(Str::camel(Str::pluralStudly($related))).'\' => \App\Models\\'.$related.'::orderBy(\''.($relation->display ?? 'id').'\')->get(),';
        }

        return [
            'module' => $this->module->module,
            'pluralStudly' => $this->pluralStudly(),
            'pluralSnake' => $this->pluralSnake(),
            'variable' => $this->module->variable,
            'permission' => $this->permissionPrefix(),
            'props' => implode("\n\n", $props),
            'hydrateLines' => implode("\n", $hydrates),
            'rulesLines' => $this->requestRules(),
            'pivotExcept' => $pivotFields === [] ? '[]' : "['".implode("', '", $pivotFields)."']",
            'syncLines' => implode("\n", $syncLines),
            'renderData' => implode("\n", $renderData),
        ];
    }

    protected function propType(ResolvedField $field): string
    {
        return match ($field->definition->type) {
            'integer' => '?int',
            'boolean' => 'bool',
            'multiselect', 'tags' => 'array',
            'enum', 'select' => $field->nullable ? '?string' : 'string',
            'date', 'datetime', 'time' => '?string',
            'string', 'text', 'rich-editor', 'markdown', 'email', 'phone', 'url', 'password', 'color' => $field->nullable ? '?string' : 'string',
            default => '?string',
        };
    }

    protected function propDefault(ResolvedField $field): string
    {
        if ($field->definition->type === 'boolean') {
            return $field->definition->default === null ? 'false' : var_export(boolval($field->definition->default), true);
        }

        if (in_array($field->definition->type, ['multiselect', 'tags'], true)) {
            return '[]';
        }

        if ($field->definition->default !== null) {
            return var_export(strval($field->definition->default), true);
        }

        if (! $field->nullable && in_array($field->definition->type, ['enum', 'select'], true)) {
            return var_export($field->definition->options[0] ?? '', true);
        }

        return $field->nullable ? 'null' : "''";
    }

    protected function hydrateExpression(ResolvedField $field): string
    {
        $name = $field->definition->name;
        $variable = '$'.$this->module->variable;

        return match ($field->definition->type) {
            'boolean' => '(bool) '.$variable.'->'.$name,
            'date' => $variable.'->'.$name.'?->format(\'Y-m-d\')',
            'datetime' => $variable.'->'.$name.'?->format(\'Y-m-d\TH:i\')',
            'enum' => $variable.'->'.$name.'?->value',
            'currency', 'decimal' => $variable.'->'.$name.' !== null ? (string) '.$variable.'->'.$name.' : null',
            default => $variable.'->'.$name,
        };
    }

    protected function formViewData(): array
    {
        $fields = [];

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine === null) {
                continue;
            }

            $fields[] = $this->renderFormField($field);
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $fields[] = $this->renderBelongsToSelect($belongsTo);
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $fields[] = $this->renderBelongsToManySelect($belongsToMany);
        }

        return [
            'module' => $this->module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'formFields' => implode("\n\n", $fields),
        ];
    }

    protected function renderFormField(ResolvedField $field): string
    {
        $component = match ($field->definition->type) {
            'boolean' => 'toggle',
            'date' => 'input-date',
            'datetime' => 'input-datetime',
            'time' => 'input-time',
            'integer', 'decimal', 'currency' => 'input-number',
            'password' => 'input-password',
            'color' => 'input-color',
            'text', 'rich-editor', 'markdown', 'json' => 'textarea',
            'enum', 'select' => 'select',
            default => 'input-text',
        };

        $data = [
            'name' => $field->definition->name,
            'label' => $this->langKey($field->definition->name),
            'span' => strval($field->form['colSpan'] ?? 6),
            'help' => $field->form['help'] !== null ? '<p class="mt-1 text-sm text-gray-500">'.e(strval($field->form['help'])).'</p>' : '',
            'inputType' => match ($field->definition->type) {
                'email' => 'email',
                'url' => 'url',
                default => 'text',
            },
            'options' => implode('', array_map(
                static fn (string $option): string => '<option value="'.e($option).'">'.e(Str::headline($option)).'</option>',
                $field->definition->options,
            )),
        ];

        return $this->renderer->renderSub($this->stubPath.'/form/'.$component.'.stub', $data);
    }

    protected function renderBelongsToSelect(array $belongsTo): string
    {
        $relation = $belongsTo['relation'];

        return $this->renderer->renderSub($this->stubPath.'/form/select-relation.stub', [
            'name' => $belongsTo['column'],
            'label' => $this->langKey($belongsTo['column']),
            'span' => '6',
            'help' => '',
            'optionsVariable' => '$'.Str::camel(Str::pluralStudly($relation->related ?? '')),
            'optionVariable' => '$'.Str::camel(Str::singular($relation->related ?? '')),
            'display' => $belongsTo['display'],
            'nullable' => $relation->nullable ?? false,
        ]);
    }

    protected function renderBelongsToManySelect(array $belongsToMany): string
    {
        $relation = $belongsToMany['relation'];
        $related = Str::studly($relation->related ?? '');

        $field = $relation->field ?? Str::camel(Str::pluralStudly($related));

        return $this->renderer->renderSub($this->stubPath.'/form/multiselect.stub', [
            'name' => $field,
            'label' => $this->langKey($field),
            'span' => '6',
            'help' => '',
            'optionsVariable' => '$all'.Str::studly(Str::camel(Str::pluralStudly($related))),
            'optionVariable' => '$'.Str::camel(Str::singular($related)),
            'display' => $relation->display ?? 'name',
        ]);
    }

    // ── Route / lang / test ───────────────────────────────────────────────

    protected function routeData(): array
    {
        return [
            'pluralStudly' => $this->pluralStudly(),
            'pluralSnake' => $this->pluralSnake(),
            'routeParam' => '{'.$this->module->variable.'}',
            'permission' => $this->permissionPrefix(),
        ];
    }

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
        $create = $locale === 'ar' ? 'إضافة' : 'Create';
        $edit = $locale === 'ar' ? 'تعديل' : 'Edit';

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

    protected function testData(): array
    {
        $module = $this->module;

        $requiredSets = [];
        $clientSetup = [];

        foreach ($module->fields as $field) {
            if ($field->migrationLine === null || $field->nullable) {
                continue;
            }

            if (! in_array('required', $field->rules, true)) {
                continue;
            }

            $requiredSets[] = "            ->set('".$field->definition->name."', ".$this->testValue($field).')';
        }

        foreach ($module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');

            $clientSetup[] = '    $'.Str::camel($related).' = \App\Models\\'.$related.'::factory()->create();';
            $requiredSets[] = "            ->set('".$belongsTo['column']."', $".Str::camel($related).'->id)';
        }

        $restoreTest = $module->softDeletes
            ? "\nit('restores a ".$module->variable."', function () {\n"
                .'    $'.$module->variable.' = '.$module->module."::factory()->create();\n"
                .'    $'.$module->variable."->delete();\n\n"
                ."    Livewire::actingAs(CraftTestSupport::user('".$this->permissionPrefix().".restore'))\n"
                ."        ->test(Table::class)\n"
                ."        ->call('restore', \$".$module->variable."->id)\n"
                ."        ->assertOk();\n\n"
                .'    expect($'.$module->variable."->fresh()->trashed())->toBeFalse();\n"
                ."});\n"
            : '';

        return [
            'module' => $module->module,
            'pluralStudly' => $this->pluralStudly(),
            'pluralVariable' => $module->pluralVariable,
            'variable' => $module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'permission' => $this->permissionPrefix(),
            'moduleVariable' => $module->module,
            'factoryFqn' => '\Database\Factories\\'.$module->module.'Factory',
            'softDeletes' => $module->softDeletes,
            'factoryClass' => 'Database\\Factories\\'.$module->module.'Factory',
            'clientSetup' => implode("\n", $clientSetup),
            'requiredSets' => implode("\n", $requiredSets),
            'restoreTest' => $restoreTest,
        ];
    }

    protected function testValue(ResolvedField $field): string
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
}
