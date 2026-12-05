<?php

namespace CraftPanel\Stacks\Livewire;

use CraftPanel\Codegen\BuildsModuleCode;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\ResolvedField;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Str;

final class ModuleFileSet
{
    use BuildsModuleCode;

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
                path: 'app/Livewire/'.$this->pluralStudly().'/Show.php',
                stub: 'show-component.stub',
                data: $this->showComponentData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/livewire/'.$this->pluralSnake().'/show.blade.php',
                stub: 'show-view.stub',
                data: $this->showViewData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            ...($this->quickCreateRelations() === [] ? [] : [new FileOperation(
                path: 'resources/views/livewire/'.$this->pluralSnake().'/quick-create.blade.php',
                stub: 'quick-create-view.stub',
                data: [
                    'quickRelations' => $this->quickRelationsLiteral(),
                ],
                classification: FileOperation::HYBRID,
                module: $module,
            )]),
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

    // ── Table component / view ───────────────────────────────────────────

    /**
     * @return array<string, string>
     */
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

        // Shared with the API and Blade controllers so nested `with` paths are
        // eager-loaded consistently on every stack.
        $eagerLoads = array_map(
            static fn (string $name): string => var_export($name, true),
            $this->eagerLoadNames(),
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

    /**
     * @return array<string, string>
     */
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
            } elseif ($field->type->isMedia()) {
                $bodyCells[] = $this->renderer->renderSub($this->stubPath.'/table/cell-media.stub', [
                    'content' => $this->mediaCellContent($field),
                ]);
            } elseif ($field->translatable) {
                $bodyCells[] = $this->renderer->renderSub($this->stubPath.'/table/cell-translatable.stub', [
                    'variable' => $this->module->variable,
                    'name' => $name,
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
            array_merge([
                'variable' => $this->module->variable,
                'pluralSnake' => $this->pluralSnake(),
            ], $this->tableToolsData()),
        );

        $tableTools = $this->renderer->renderSub($this->stubPath.'/table/tools.stub', $this->tableToolsData());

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
            'tableTools' => $tableTools,
            'trashedToggle' => $trashedToggle,
            'colspan' => (string) (count($cells) + 1),
            'filters' => $filters === [] ? '' : implode("\n", $filters),
        ];
    }

    // ── Form component / view ────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function formComponentData(): array
    {
        $props = [];
        $hydrates = [];

        $mediaFields = $this->mediaFields();
        $mediaNames = array_map(
            static fn (ResolvedField $field): string => $field->definition->name,
            $mediaFields,
        );

        foreach ($this->module->fields as $field) {
            $name = $field->definition->name;

            if ($field->migrationLine === null) {
                continue;
            }

            if ($field->type->isMedia()) {
                if ($field->definition->multiple) {
                    $props[] = '    public array $'.$name.' = [];';
                    $props[] = '    public array $existing'.Str::studly($name).' = [];';
                    $hydrates[] = '            $this->existing'.Str::studly($name).' = $'.$this->module->variable.'->'.$name.' ?? [];';
                } else {
                    $props[] = '    public $'.$name.' = null;';
                    $props[] = '    public ?string $existing'.Str::studly($name).' = null;';
                    $hydrates[] = '            $this->existing'.Str::studly($name).' = $'.$this->module->variable.'->'.$name.';';
                }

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

            if ($belongsToMany['withPivot'] !== []) {
                $columns = [];

                foreach ($belongsToMany['pivotSchema'] as $column) {
                    $columns[] = var_export($column['name'], true).' => $item->pivot->'.$column['name'];
                }

                $hydrates[] = '            $this->pivotData['.var_export($field, true).'] = $'
                    .$this->module->variable.'->'.$field.'->mapWithKeys(fn ($item) => ['
                    .'(string) $item->id => ['.implode(', ', $columns).']])->all();';
            }
        }

        if ($this->hasPivotData()) {
            array_unshift($props, '    public array $pivotData = [];');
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

            if ($belongsToMany['withPivot'] === []) {
                $syncLines[] = '        $this->'.$this->module->variable.'->'.$field.'()->sync(array_map(\'intval\', $validated['.var_export($field, true).'] ?? []));';

                continue;
            }

            $payload = '$pivot'.Str::studly($field);

            $syncLines[] = '        '.$payload.' = [];';
            $syncLines[] = '        foreach ($validated['.var_export($field, true).'] ?? [] as $id) {';
            $syncLines[] = '            '.$payload.'[(int) $id] = $validated[\'pivotData\']['.var_export($field, true).'][$id] ?? [];';
            $syncLines[] = '        }';
            $syncLines[] = '        $this->'.$this->module->variable.'->'.$field.'()->sync('.$payload.');';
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

        $reverseNames = array_map(static fn (array $panel): string => $panel['name'], $this->reverseRelations());

        $reverseLoadLine = $reverseNames === []
            ? ''
            : '            $this->'.$this->module->variable.'->load(['.implode(', ', array_map(static fn (string $name): string => var_export($name, true), $reverseNames))."]);\n";

        return [
            'module' => $this->module->module,
            'pluralStudly' => $this->pluralStudly(),
            'pluralSnake' => $this->pluralSnake(),
            'variable' => $this->module->variable,
            'permission' => $this->permissionPrefix(),
            'gateImport' => $this->quickCreateRelations() === [] ? '' : "use Illuminate\Support\Facades\Gate;\n",
            'quickProps' => $this->quickCreateRelations() === []
                ? ''
                : "\n    public ?string \$quickCreateFor = null;\n\n    public array \$quick = [];",
            'quickMethods' => $this->livewireQuickMethods(),
            'quickRelations' => $this->quickRelationsLiteral(),
            'props' => implode("\n\n", $props),
            'hydrateLines' => implode("\n", $hydrates),
            'reverseLoadLine' => $reverseLoadLine,
            'rulesLines' => $this->requestRules(livewire: true),
            'pivotExcept' => array_merge($pivotFields, $mediaNames, $this->hasPivotData() ? ['pivotData'] : []) === []
                ? '[]'
                : "['".implode("', '", array_values(array_unique(array_merge($pivotFields, $mediaNames, $this->hasPivotData() ? ['pivotData'] : []))))."']",
            'syncLines' => implode("\n", $syncLines),
            'renderData' => implode("\n", $renderData),
            'mediaImport' => $mediaFields === [] ? '' : "use App\\Support\\MediaStore;\nuse Livewire\\WithFileUploads;\n",
            'ruleImport' => $this->hasUniqueField() ? "use Illuminate\\Validation\\Rule;\n" : '',
            'mediaTrait' => $mediaFields === [] ? '' : "    use WithFileUploads;\n\n",
            'mediaSaveLines' => $this->mediaSaveLines($mediaFields),
        ];
    }

    /**
     * Livewire handlers for the opt-in belongsTo quick-create modals.
     */
    protected function livewireQuickMethods(): string
    {
        $relations = $this->quickCreateRelations();

        if ($relations === []) {
            return '';
        }

        $definitions = [];

        foreach ($relations as $belongsTo) {
            $related = Str::studly(strval($belongsTo['related'] ?? $belongsTo['relation']->related));
            $plural = Str::snake(Str::pluralStudly($related));
            $definitions[] = '            '.var_export($belongsTo['column'], true).' => ['
                ."'model' => \\App\\Models\\".$related.'::class, '
                ."'related' => ".var_export($related, true).', '
                ."'plural' => ".var_export($plural, true).','
                .'],';
        }

        $methods = [];

        foreach ($relations as $belongsTo) {
            $column = $belongsTo['column'];
            $rules = implode("\n", $this->quickCreateRuleLines($column));
            $fields = $this->quickCreateFields($belongsTo['relatedModule']);
            $resets = implode("\n", array_map(
                static fn (array $field): string => '        $this->quick['.var_export($column, true).']['.var_export($field['name'], true).'] = \'\';',
                $fields,
            ));

            $methods[] = '    public function createQuick'.Str::studly($column)."(): void\n"
                ."    {\n"
                ."        Gate::authorize('create', \\App\\Models\\".Str::studly(strval($belongsTo['related']))."::class);\n\n"
                ."        \$validated = \$this->validate([\n"
                .$rules."\n"
                ."        ]);\n\n"
                .'        $record = \\App\\Models\\'.Str::studly(strval($belongsTo['related']))."::create(\$validated['quick'][".var_export($column, true)."]);\n"
                .'        $this->'.$column." = \$record->id;\n"
                .$resets."\n"
                ."        \$this->quickCreateFor = null;\n"
                ."        session()->flash('craft.message', __('craft/".Str::snake(Str::pluralStudly(strval($belongsTo['related']))).".flash_saved'));\n"
                ."    }\n";
        }

        return "\n    public function quickCreateDefinition(string \$column): ?array\n"
            ."    {\n"
            ."        return [\n"
            .implode("\n", $definitions)."\n"
            ."        ][\$column] ?? null;\n"
            ."    }\n\n"
            ."    public function openQuickCreate(string \$column): void\n"
            ."    {\n"
            ."        \$definition = \$this->quickCreateDefinition(\$column);\n\n"
            ."        if (\$definition === null) {\n"
            ."            return;\n"
            ."        }\n\n"
            ."        Gate::authorize('create', \$definition['model']);\n"
            ."        \$this->quickCreateFor = \$column;\n"
            ."    }\n\n"
            ."    public function closeQuickCreate(): void\n"
            ."    {\n"
            ."        \$this->quickCreateFor = null;\n"
            ."        \$this->resetErrorBag();\n"
            ."    }\n\n"
            ."    public function createQuickRecord(string \$column): void\n"
            ."    {\n"
            ."        match (\$column) {\n"
            .implode("\n", array_map(
                static fn (array $belongsTo): string => '            '.var_export($belongsTo['column'], true)
                    .' => $this->createQuick'.Str::studly($belongsTo['column']).'(),',
                $relations,
            ))."\n"
            ."            default => null,\n"
            ."        };\n"
            ."    }\n\n"
            .implode("\n", $methods);
    }

    /**
     * @param  list<ResolvedField>  $mediaFields
     */
    protected function mediaSaveLines(array $mediaFields): string
    {
        if ($mediaFields === []) {
            return '';
        }

        $lines = [];
        $directory = 'uploads/'.$this->pluralSnake();
        $model = '$this->'.$this->module->variable;

        foreach ($mediaFields as $field) {
            $name = $field->definition->name;
            $conversions = $this->conversionsStoreArgument($field);

            if ($field->definition->multiple) {
                $lines[] = '        if ($this->'.$name.' !== []) {';
                $lines[] = '            MediaStore::deleteMany('.$model.'?->'.$name.$conversions.');';
                $lines[] = '            $data['.var_export($name, true).'] = MediaStore::storeMany($this->'.$name.', '.var_export($directory, true).$conversions.');';
                $lines[] = '        }';
            } else {
                $lines[] = '        if ($this->'.$name.' !== null) {';
                $lines[] = '            MediaStore::delete('.$model.'?->'.$name.$conversions.');';
                $lines[] = '            $data['.var_export($name, true).'] = MediaStore::store($this->'.$name.', '.var_export($directory, true).$conversions.');';
                $lines[] = '        }';
            }

            $lines[] = '';
        }

        return rtrim(implode("\n", $lines));
    }

    /**
     * @return list<ResolvedField>
     */
    protected function mediaFields(): array
    {
        return array_values(array_filter(
            $this->module->fields,
            static fn (ResolvedField $field): bool => $field->type->isMedia(),
        ));
    }

    protected function propType(ResolvedField $field): string
    {
        if ($field->translatable) {
            return 'array';
        }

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
        if ($field->translatable) {
            return '[]';
        }

        if ($field->definition->type === 'boolean') {
            return $field->definition->default === null ? 'false' : var_export(boolval($field->definition->default), true);
        }

        if (in_array($field->definition->type, ['multiselect', 'tags'], true)) {
            return '[]';
        }

        if ($field->definition->default !== null) {
            return match ($field->definition->type) {
                'integer', 'biginteger', 'smallinteger', 'tinyinteger', 'unsignedinteger', 'unsignedbiginteger', 'unsignedsmallinteger', 'unsignedtinyinteger' => var_export((int) $field->definition->default, true),
                'decimal', 'float', 'double' => var_export((float) $field->definition->default, true),
                default => var_export(strval($field->definition->default), true),
            };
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

        if ($field->translatable) {
            return $variable.'->getAttribute('.var_export($name, true).') ?? []';
        }

        return match ($field->definition->type) {
            'boolean' => '(bool) '.$variable.'->'.$name,
            'date' => $variable.'->'.$name.'?->format(\'Y-m-d\')',
            'datetime' => $variable.'->'.$name.'?->format(\'Y-m-d\TH:i\')',
            'enum' => $variable.'->'.$name.'?->value',
            'currency', 'decimal' => $variable.'->'.$name.' !== null ? (string) '.$variable.'->'.$name.' : null',
            default => $variable.'->'.$name,
        };
    }

    /**
     * @return array<string, string>
     */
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

        $panels = [];

        foreach ($this->reverseRelations() as $panel) {
            $panels[] = $this->renderer->renderSub($this->stubPath.'/show/relation-panel.stub', [
                'variable' => $this->module->variable,
                'name' => $panel['name'],
                'display' => $panel['display'],
                'relatedPlural' => $panel['pluralSnake'],
            ]);
        }

        return [
            'module' => $this->module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'formFields' => implode("\n\n", $fields),
            'relationPanels' => implode("\n", $panels),
        ];
    }

    protected function renderFormField(ResolvedField $field): string
    {
        if ($field->type->isMedia()) {
            return $this->renderMediaFormField($field);
        }

        if ($field->translatable) {
            return $this->renderTranslatableFormField($field);
        }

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
            'placeholder' => $field->form['placeholder'] !== null && $field->form['placeholder'] !== ''
                ? 'placeholder="'.e(strval($field->form['placeholder'])).'"'
                : '',
            'rows' => strval($field->form['rows'] ?? 5),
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

    protected function renderMediaFormField(ResolvedField $field): string
    {
        $name = $field->definition->name;

        return $this->renderer->renderSub($this->stubPath.'/form/media.stub', [
            'name' => $name,
            'label' => $this->langKey($name),
            'span' => strval($field->form['colSpan'] ?? 6),
            'inputName' => $name,
            'multiple' => $field->definition->multiple ? 'multiple' : '',
            'accept' => $field->definition->type === 'image' ? 'image/*' : '',
            'current' => $this->mediaCurrentBlock($field),
            'help' => $field->form['help'] !== null
                ? '<p class="mt-1 text-sm text-gray-500">'.e(strval($field->form['help'])).'</p>'
                : '',
        ]);
    }

    protected function mediaCurrentBlock(ResolvedField $field): string
    {
        $name = $field->definition->name;
        $existing = '$existing'.Str::studly($name);
        $image = $field->definition->type === 'image' ? 'true' : 'false';
        $conversions = $this->conversionsViewArgument($field);

        if ($field->definition->multiple) {
            return '    @foreach ('.$existing.' as $path)
        <div class="craft-media-current mb-2">@include(\'craft.partials.media\', [\'path\' => $path, \'image\' => '.$image.$conversions.'])</div>
    @endforeach
';
        }

        return '    @if ('.$existing.')
        <div class="craft-media-current mb-2">@include(\'craft.partials.media\', [\'path\' => '.$existing.', \'image\' => '.$image.$conversions.'])</div>
    @endif
';
    }

    protected function mediaCellContent(ResolvedField $field): string
    {
        $name = $field->definition->name;
        $model = '$'.$this->module->variable;
        $image = $field->definition->type === 'image' ? 'true' : 'false';
        $conversions = $this->conversionsViewArgument($field);

        if ($field->definition->multiple) {
            return '@foreach (('.$model.'->'.$name.' ?? []) as $path)
            @include(\'craft.partials.media\', [\'path\' => $path, \'image\' => '.$image.$conversions.'])
        @endforeach';
        }

        return '@include(\'craft.partials.media\', [\'path\' => '.$model.'->'.$name.', \'image\' => '.$image.$conversions.'])';
    }

    protected function renderTranslatableFormField(ResolvedField $field): string
    {
        $name = $field->definition->name;
        $multiline = in_array($field->definition->type, ['text', 'rich-editor', 'markdown'], true);

        $rows = [];
        $rowsCount = strval($field->form['rows'] ?? 5);
        $placeholder = $field->form['placeholder'] !== null && $field->form['placeholder'] !== ''
            ? 'placeholder="'.e(strval($field->form['placeholder'])).'"'
            : '';

        foreach ($this->config->locales as $locale) {
            $id = $name.'-'.$locale;
            $property = $name.'.'.$locale;

            $control = $multiline
                ? '<textarea
                    id="'.$id.'"
                    wire:model="'.e($property).'"
                    rows="'.$rowsCount.'"
                    '.$placeholder.'
                    class="craft-input w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                ></textarea>'
                : '<input
                    id="'.$id.'"
                    type="text"
                    wire:model="'.e($property).'"
                    '.$placeholder.'
                    class="craft-input w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                >';

            $rows[] = '        <div class="craft-translation" data-locale="'.e($locale).'">
            <label for="'.$id.'" class="craft-label mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">'.e($this->localeLabel($locale)).'</label>
            '.$control.'
            @error('.var_export($property, true).') <p class="craft-error mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>';
        }

        return $this->renderer->renderSub(
            $this->stubPath.'/form/'.($multiline ? 'translatable-textarea' : 'translatable-text').'.stub',
            [
                'name' => $name,
                'label' => $this->langKey($name),
                'span' => strval($field->form['colSpan'] ?? 6),
                'help' => $field->form['help'] !== null
                    ? '<p class="mt-1 text-sm text-gray-500">'.e(strval($field->form['help'])).'</p>'
                    : '',
                'rows' => implode("\n", $rows),
            ],
        );
    }

    /**
     * @param  array{relation: RelationDefinition, related: string, relatedModule: ModuleDefinition|null, column: string, display: string, table: string, rule: string}  $belongsTo
     */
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
            'quickButton' => $relation->quickCreate
                ? "\n        @can('create', \\App\\Models\\".Str::studly($belongsTo['related'])."::class)\n"
                    .'            <button type="button" class="craft-btn craft-btn-secondary craft-quick-create" wire:click="openQuickCreate(\''.$belongsTo['column'].'\')">'
                    ."+ {{ __('craft/global.create') }}</button>\n"
                    .'        @endcan'
                : '',
        ]);
    }

    /**
     * @param  array{relation: RelationDefinition, table: string, relatedTable: string, pivotColumns: list<string>, withPivot: list<string>, pivotSchema: list<array{name: string, type: string}>}  $belongsToMany
     */
    protected function renderBelongsToManySelect(array $belongsToMany): string
    {
        $relation = $belongsToMany['relation'];
        $related = Str::studly($relation->related ?? '');

        $field = $relation->field ?? Str::camel(Str::pluralStudly($related));

        $data = [
            'name' => $field,
            'label' => $this->langKey($field),
            'span' => '6',
            'help' => '',
            'optionsVariable' => '$all'.Str::studly(Str::camel(Str::pluralStudly($related))),
            'optionVariable' => '$'.Str::camel(Str::singular($related)),
            'display' => $relation->display ?? 'name',
        ];

        if ($belongsToMany['withPivot'] !== []) {
            $data['pivotColumns'] = $this->pivotColumnsLiteral($belongsToMany['pivotSchema']);

            return $this->renderer->renderSub($this->stubPath.'/form/multiselect-pivot.stub', $data);
        }

        return $this->renderer->renderSub($this->stubPath.'/form/multiselect.stub', $data);
    }

    // ── Route / lang / test ───────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function routeData(): array
    {
        return [
            'pluralStudly' => $this->pluralStudly(),
            'pluralSnake' => $this->pluralSnake(),
            'routeParam' => '{'.$this->module->variable.'}',
            'permission' => $this->permissionPrefix(),
        ];
    }

    protected function livewireQuickCreateTest(): string
    {
        $blocks = [];

        foreach ($this->quickCreateRelations() as $belongsTo) {
            $column = $belongsTo['column'];
            $related = Str::studly(strval($belongsTo['related']));
            $plural = Str::snake(Str::pluralStudly($related));
            $sets = [];

            foreach ($this->quickCreateFields($belongsTo['relatedModule']) as $field) {
                $sets[] = "        ->set('quick.".$column.'.'.$field['name']."', ".$this->quickTestValue($field).')';
            }

            $blocks[] = "\nit('quick-creates a ".Str::snake(Str::singular($related)).' from the '.$this->module->variable." form', function () {\n"
                ."    Livewire::actingAs(CraftTestSupport::user('".$this->permissionPrefix().".create', '".Str::snake($related).".create'))\n"
                ."        ->test(Form::class)\n"
                ."        ->call('openQuickCreate', ".var_export($column, true).")\n"
                ."        ->assertSet('quickCreateFor', ".var_export($column, true).")\n"
                .implode("\n", $sets)."\n"
                ."        ->call('createQuickRecord', ".var_export($column, true).")\n"
                ."        ->assertHasNoErrors()\n"
                ."        ->assertSet('quickCreateFor', null);\n\n"
                .'    $record = \\App\\Models\\'.$related."::firstOrFail();\n\n"
                .'    expect(\\App\\Models\\'.$related."::count())->toBe(1)\n"
                ."        ->and(\$record->id)->toBeGreaterThan(0);\n"
                ."});\n";
        }

        return implode('', $blocks);
    }

    /**
     * @return array<string, string|bool>
     */
    /**
     * @return array<string, string>
     */
    protected function showComponentData(): array
    {
        $showEagerNames = $this->showEagerLoadNames();
        $showEagerList = implode(', ', array_map(static fn (string $name): string => var_export($name, true), $showEagerNames));

        return [
            'module' => $this->module->module,
            'variable' => $this->module->variable,
            'pluralStudly' => $this->pluralStudly(),
            'pluralSnake' => $this->pluralSnake(),
            'loadLine' => $showEagerNames === []
                ? ''
                : "\n        \$this->".$this->module->variable."->load([".$showEagerList."]);\n",
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function showViewData(): array
    {
        $rows = [];

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine === null) {
                continue;
            }

            $rows[] = $this->renderer->renderSub($this->stubPath.'/show/field.stub', [
                'label' => $this->langKey($field->definition->name),
                'value' => $this->showValue($field),
            ]);
        }

        foreach ($this->module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');

            $rows[] = $this->renderer->renderSub($this->stubPath.'/show/field.stub', [
                'label' => $this->langKey($belongsTo['column']),
                'value' => '{{ $'.$this->module->variable.'->'.Str::camel(Str::singular($related)).'?->'.$belongsTo['display'].' }}',
            ]);
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];
            $related = Str::studly($relation->related ?? '');

            $field = $relation->field ?? Str::camel(Str::pluralStudly($related));

            $rows[] = $this->renderer->renderSub($this->stubPath.'/show/field.stub', [
                'label' => $this->langKey($field),
                'value' => '{{ $'.$this->module->variable.'->'.$field.'->pluck('.var_export($relation->display ?? 'name', true).')->implode(\', \') }}',
            ]);
        }

        $panels = [];

        foreach ($this->reverseRelations() as $panel) {
            $panels[] = $this->renderer->renderSub($this->stubPath.'/show/relation-panel.stub', [
                'variable' => $this->module->variable,
                'name' => $panel['name'],
                'display' => $panel['display'],
                'relatedPlural' => $panel['pluralSnake'],
            ]);
        }

        return [
            'module' => $this->module->module,
            'variable' => $this->module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'showFields' => implode("\n", $rows),
            'relatedPanels' => implode("\n", $panels),
        ];
    }

    protected function showValue(ResolvedField $field): string
    {
        $model = '$'.$this->module->variable;
        $name = $field->definition->name;

        if ($field->type->isMedia()) {
            $image = $field->definition->type === 'image' ? 'true' : 'false';
            $conversions = $this->conversionsViewArgument($field);

            if ($field->definition->multiple) {
                return '@foreach (('.$model.'->'.$name." ?? []) as \$path)\n                @include('craft.partials.media', ['path' => \$path, 'image' => ".$image.$conversions."])\n            @endforeach";
            }

            return "@include('craft.partials.media', ['path' => ".$model.'->'.$name.", 'image' => ".$image.$conversions.'])';
        }

        if ($field->translatable) {
            $translation = $model.'->getTranslation('.var_export($name, true).')';

            if (in_array($field->definition->type, ['text', 'rich-editor', 'markdown'], true)) {
                return '{!! nl2br(e('.$translation.' ?? \'\')) !!}';
            }

            return '{{ '.$translation.' }}';
        }

        if (in_array($field->definition->type, ['text', 'rich-editor', 'markdown'], true)) {
            return '{!! nl2br(e('.$model.'->'.$name.' ?? \'\')) !!}';
        }

        $expression = match ($field->definition->type) {
            'boolean' => $model.'->'.$name.' ? \'✓\' : \'✗\'',
            'date' => $model.'->'.$name.'?->format(\'Y-m-d\')',
            'datetime' => $model.'->'.$name.'?->format(\'Y-m-d H:i\')',
            'currency', 'decimal' => 'number_format((float) ('.$model.'->'.$name.' ?? 0), 2)',
            'enum' => $model.'->'.$name.'?->value',
            default => $model.'->'.$name,
        };

        return '{{ '.$expression.' }}';
    }

    protected function testData(): array
    {
        $module = $this->module;

        $requiredSets = [];
        $clientSetup = [];

        foreach ($module->fields as $field) {
            if ($field->migrationLine === null) {
                continue;
            }

            if ($field->type->isMedia()) {
                // Always exercise uploads, even for nullable columns.
                $requiredSets[] = "            ->set('".$field->definition->name."', ".$this->testValue($field).')';

                continue;
            }

            if ($field->nullable) {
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

        $mediaFields = $this->mediaFields();

        $imports = '';
        $mediaSetup = '';
        $createMediaAssertions = '';
        $updateMediaAssertions = '';

        if ($mediaFields !== []) {
            $imports = "use Illuminate\\Http\\UploadedFile;\nuse Illuminate\\Support\\Facades\\Storage;\n";
            $mediaSetup = "    Storage::fake('public');\n";

            $createLines = ["\n    \$".$module->variable.' = '.$module->module.'::firstOrFail();'];

            foreach ($mediaFields as $field) {
                $name = $field->definition->name;

                if ($field->definition->multiple) {
                    $createLines[] = '    expect($'.$module->variable.'->'.$name.' ?? [])->not->toBeEmpty();';
                    $createLines[] = '    foreach ($'.$module->variable.'->'.$name.' as $path) {';
                    $createLines[] = "        Storage::disk('public')->assertExists(\$path);";
                    $createLines[] = '    }';
                } else {
                    $createLines[] = '    expect($'.$module->variable.'->'.$name.')'.'->not->toBeNull();';
                    $createLines[] = "    Storage::disk('public')->assertExists(\$".$module->variable.'->'.$name.');';
                }
            }

            $createMediaAssertions = implode("\n", $createLines);

            $updateMediaAssertions = '';
        }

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
            'imports' => $imports,
            'mediaSetup' => $mediaSetup,
            'clientSetup' => implode("\n", $clientSetup),
            'requiredSets' => implode("\n", $requiredSets),
            'createMediaAssertions' => $createMediaAssertions,
            'updateMediaAssertions' => $updateMediaAssertions,
            'restoreTest' => $restoreTest,
            'quickCreateTest' => $this->livewireQuickCreateTest(),
        ];
    }
}
