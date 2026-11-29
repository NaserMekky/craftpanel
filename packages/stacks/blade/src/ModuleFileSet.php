<?php

namespace CraftPanel\Stacks\Blade;

use CraftPanel\Codegen\BuildsModuleCode;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\ResolvedField;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Str;

/**
 * The classic Blade stack: one controller, a set of Blade views and HTTP
 * feature tests per module. Shares naming, model, policy, request, enum,
 * factory and translation code with the other stacks.
 */
final class ModuleFileSet
{
    use BuildsModuleCode;

    protected StubRenderer $renderer;

    protected string $stubPath;

    public function __construct(
        protected readonly ResolvedModule $module,
        protected readonly ProjectConfig $config,
        protected readonly BladeStack $stack,
    ) {
        $this->renderer = new StubRenderer;
        $this->stubPath = $stack->stubPath();
    }

    /**
     * @return list<FileOperation>
     */
    public static function build(ResolvedModule $module, ProjectConfig $config, BladeStack $stack): array
    {
        return (new self($module, $config, $stack))->operations();
    }

    /**
     * @return list<FileOperation>
     */
    public function operations(): array
    {
        $module = Str::lower($this->module->module);
        $plural = $this->pluralSnake();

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
                path: 'app/Http/Controllers/'.$this->module->module.'Controller.php',
                stub: 'controller.stub',
                data: $this->controllerData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/craft/'.$plural.'/index.blade.php',
                stub: 'index-view.stub',
                data: $this->indexViewData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/craft/'.$plural.'/create.blade.php',
                stub: 'create-view.stub',
                data: $this->formPageData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/craft/'.$plural.'/edit.blade.php',
                stub: 'edit-view.stub',
                data: $this->formPageData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/craft/'.$plural.'/show.blade.php',
                stub: 'show-view.stub',
                data: $this->showViewData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'resources/views/craft/'.$plural.'/form.blade.php',
                stub: 'form-view.stub',
                data: $this->formViewData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            ...($this->quickCreateRelations() === [] ? [] : [new FileOperation(
                path: 'resources/views/craft/'.$plural.'/quick-create.blade.php',
                stub: 'quick-create-view.stub',
                data: ['pluralSnake' => $plural],
                classification: FileOperation::HYBRID,
                module: $module,
            )]),
            new FileOperation(
                path: 'routes/craft/'.$plural.'.php',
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
                path: 'lang/'.$locale.'/craft/'.$plural.'.php',
                stub: 'lang.stub',
                data: $this->langData($locale),
                classification: FileOperation::GENERATED,
                module: $module,
            );
        }

        return $operations;
    }

    // ── Controller ───────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function controllerData(): array
    {
        $module = $this->module;

        $sortable = ['id'];

        foreach ($module->fields as $field) {
            if (($field->list['sortable'] ?? false) && $field->migrationLine !== null) {
                $sortable[] = $field->definition->name;
            }
        }

        foreach ($module->belongsTo as $belongsTo) {
            $sortable[] = $belongsTo['column'];
        }

        $sortable = array_values(array_unique($sortable));

        $searchNames = [];

        foreach ($module->fields as $field) {
            if ($field->list['searchable'] ?? false) {
                $searchNames[] = $field->definition->name;
            }
        }

        $searchLines = [];

        foreach ($searchNames as $index => $name) {
            $method = $index === 0 ? 'where' : 'orWhere';

            $searchLines[] = '                    $query->'.$method.'('.var_export($name, true).', \'like\', "%{$search}%");';
        }

        $filterLines = [];

        foreach ($module->fields as $field) {
            if (! ($field->list['filter'] ?? false)) {
                continue;
            }

            $name = $field->definition->name;

            $filterLines[] = $field->definition->type === 'boolean'
                ? '            ->when($request->filled('.var_export($name, true).'), fn ($query) => $query->where('.var_export($name, true).', $request->boolean('.var_export($name, true).')))'
                : '            ->when($request->filled('.var_export($name, true).'), fn ($query) => $query->where('.var_export($name, true).', $request->query('.var_export($name, true).')))';
        }

        foreach ($module->belongsTo as $belongsTo) {
            $column = $belongsTo['column'];

            $filterLines[] = '            ->when($request->filled('.var_export($column, true).'), fn ($query) => $query->where('.var_export($column, true).', $request->query('.var_export($column, true).')))';
        }

        $queryStart = $module->softDeletes
            ? '$trashed ? '.$module->module.'::onlyTrashed() : '.$module->module.'::query()'
            : $module->module.'::query()';

        $eagerNames = $this->eagerLoadNames();
        $eagerList = implode(', ', array_map(static fn (string $name): string => var_export($name, true), $eagerNames));

        $showEagerNames = $this->showEagerLoadNames();
        $showEagerList = implode(', ', array_map(static fn (string $name): string => var_export($name, true), $showEagerNames));

        $pivotFields = $this->pivotFields();

        $syncLines = [];

        foreach ($module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];

            $field = $relation->field ?? Str::camel(Str::pluralStudly($relation->related ?? ''));

            if ($belongsToMany['withPivot'] === []) {
                $syncLines[] = '        $'.$module->variable.'->'.$field.'()->sync(array_map(\'intval\', $validated['.var_export($field, true).'] ?? []));';

                continue;
            }

            $payload = '$pivot'.Str::studly($field);

            $syncLines[] = '        '.$payload.' = [];';
            $syncLines[] = '        foreach ($validated['.var_export($field, true).'] ?? [] as $id) {';
            $syncLines[] = '            '.$payload.'[(int) $id] = $validated[\'pivotData\']['.var_export($field, true).'][$id] ?? [];';
            $syncLines[] = '        }';
            $syncLines[] = '        $'.$module->variable.'->'.$field.'()->sync('.$payload.');';
        }

        $mediaFields = $this->mediaFields();
        $mediaNames = array_map(
            static fn (ResolvedField $field): string => $field->definition->name,
            $mediaFields,
        );

        $except = array_values(array_unique(array_merge(
            $pivotFields,
            $mediaNames,
            $this->hasPivotData() ? ['pivotData'] : [],
        )));

        return [
            'module' => $module->module,
            'variable' => $module->variable,
            'pluralVariable' => $module->pluralVariable,
            'pluralSnake' => $this->pluralSnake(),
            'permission' => $this->permissionPrefix(),
            'sortableList' => implode("\n", array_map(
                static fn (string $field): string => '        '.var_export($field, true).',',
                $sortable,
            )),
            'queryStart' => $queryStart,
            'eagerLoads' => $eagerNames === [] ? '' : '->with(['.$eagerList.'])',
            'searchLines' => implode("\n", $searchLines),
            'filterLines' => $filterLines === [] ? '' : implode("\n", $filterLines)."\n",
            'renderData' => implode("\n", $this->relationListLines()),
            'pivotExcept' => $except === [] ? '[]' : "['".implode("', '", $except)."']",
            'syncLines' => implode("\n", $syncLines),
            'mediaImport' => $mediaFields === [] ? '' : "use App\\Support\\MediaStore;\n",
            'mediaStoreLines' => $this->mediaStoreLines($mediaFields, false),
            'mediaUpdateLines' => $this->mediaStoreLines($mediaFields, true),
            'loadLine' => $showEagerNames === [] ? '' : '        $'.$module->variable.'->load(['.$showEagerList."]);\n\n",
            'restoreMethod' => $this->restoreMethod(),
            'quickData' => $this->quickCreateRelations() === []
                ? ''
                : "            'quickRelations' => ".$this->quickRelationsLiteral().",\n",
            'quickMethods' => $this->bladeQuickMethods(),
        ];
    }

    /**
     * @param  list<ResolvedField>  $mediaFields
     */
    protected function mediaStoreLines(array $mediaFields, bool $update): string
    {
        $lines = [];

        $directory = 'uploads/'.$this->pluralSnake();
        $variable = '$'.$this->module->variable;

        foreach ($mediaFields as $field) {
            $name = $field->definition->name;
            $key = var_export($name, true);
            $conversions = $this->conversionsStoreArgument($field);

            if ($field->definition->multiple) {
                $lines[] = '        if ($request->hasFile('.$key.')) {';

                if ($update) {
                    $lines[] = '            MediaStore::deleteMany('.$variable.'->'.$name.$conversions.');';
                }

                $lines[] = '            $data['.$key.'] = MediaStore::storeMany($request->file('.$key.'), '.var_export($directory, true).$conversions.');';
                $lines[] = '        }';
            } else {
                $lines[] = '        if ($request->hasFile('.$key.')) {';

                if ($update) {
                    $lines[] = '            MediaStore::delete('.$variable.'->'.$name.$conversions.');';
                }

                $lines[] = '            $data['.$key.'] = MediaStore::store($request->file('.$key.'), '.var_export($directory, true).$conversions.');';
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

    protected function restoreMethod(): string
    {
        if (! $this->module->softDeletes) {
            return '';
        }

        return $this->fill(<<<'PHP'

    public function restore(%module% $%variable%): RedirectResponse
    {
        Gate::authorize('restore', $%variable%);

        $%variable%->restore();

        return redirect()
            ->route('craft.%plural%.index')
            ->with('craft.message', __('craft/%plural%.flash_restored'));
    }
PHP);
    }

    /**
     * HTTP endpoint for opt-in belongsTo quick-create modals. Authorization
     * is delegated to the related model's generated policy.
     */
    protected function bladeQuickMethods(): string
    {
        if ($this->quickCreateRelations() === []) {
            return '';
        }

        return "\n    /**\n"
            ."     * @return array<string, array<string, mixed>>|null\n"
            ."     */\n"
            ."    protected function quickCreateDefinition(string \$column): ?array\n"
            ."    {\n"
            .'        return '.$this->quickRelationsLiteral()."[\$column] ?? null;\n"
            ."    }\n\n"
            ."    public function quickStore(Request \$request, string \$column): RedirectResponse\n"
            ."    {\n"
            ."        \$definition = \$this->quickCreateDefinition(\$column);\n\n"
            ."        if (\$definition === null) {\n"
            ."            abort(404);\n"
            ."        }\n\n"
            ."        Gate::authorize('create', \$definition['model']);\n\n"
            ."        \$rules = match (\$column) {\n"
            .$this->bladeQuickValidationRules()."\n"
            ."            default => [],\n"
            ."        };\n\n"
            ."        \$validated = \$request->validate(\$rules);\n\n"
            ."        \$record = \$definition['model']::create(\$validated['quick'][\$column]);\n\n"
            ."        return redirect()->back()\n"
            ."            ->withInput()\n"
            ."            ->with('craft.quick_preselect', [\$column => \$record->id])\n"
            ."            ->with('craft.message', __('craft/'.\$definition['plural'].'.flash_saved'));\n"
            ."    }\n";
    }

    /**
     * One validation ruleset per quick-create relation, so a request only
     * validates fields belonging to the relation it targets.
     */
    protected function bladeQuickValidationRules(): string
    {
        $blocks = [];

        foreach ($this->quickCreateRelations() as $belongsTo) {
            $column = strval($belongsTo['column']);

            $blocks[] = '            '.var_export($column, true).' => ['."\n"
                .implode("\n", $this->quickCreateRuleLines($column))."\n"
                .'            ],';
        }

        return implode("\n", $blocks);
    }

    /**
     * @return list<string>
     */
    protected function relationListLines(): array
    {
        $lines = [];

        foreach ($this->module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');

            $lines[] = '            \''.Str::camel(Str::pluralStudly($related)).'\' => \App\Models\\'.$related.'::orderBy(\''.$belongsTo['display'].'\')->get(),';
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];
            $related = Str::studly($relation->related ?? '');

            $lines[] = '            \'all'.Str::studly(Str::camel(Str::pluralStudly($related))).'\' => \App\Models\\'.$related.'::orderBy(\''.($relation->display ?? 'id').'\')->get(),';
        }

        return $lines;
    }

    // ── Views ────────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function formPageData(): array
    {
        return [
            'module' => $this->module->module,
            'variable' => $this->module->variable,
            'pluralSnake' => $this->pluralSnake(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function indexViewData(): array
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

            $name = $field->definition->name;

            if ($field->definition->type === 'boolean') {
                $filters[] = $this->renderer->renderSub($this->stubPath.'/filter/filter-boolean.stub', [
                    'name' => $name,
                    'label' => $this->langKey($name),
                ]);

                continue;
            }

            $options = array_map(
                static fn (string $option): string => '                <option value="'.e($option).'" @selected((string) request('.var_export($name, true).') === '.var_export($option, true).')>'.e(Str::headline($option)).'</option>',
                $field->definition->options,
            );

            $filters[] = $this->renderer->renderSub($this->stubPath.'/filter/filter-select.stub', [
                'name' => $name,
                'label' => $this->langKey($name),
                'options' => implode("\n", $options),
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
            'module' => $this->module->module,
            'variable' => $this->module->variable,
            'pluralVariable' => $this->module->pluralVariable,
            'pluralSnake' => $this->pluralSnake(),
            'headerCells' => implode("\n", $headerCells),
            'bodyCells' => implode("\n", $bodyCells),
            'actionsCell' => $actionsCell,
            'tableTools' => $tableTools,
            'trashedToggle' => $trashedToggle,
            'colspan' => (string) (count($cells) + 1),
            'filters' => $filters === [] ? '' : implode("\n", $filters),
        ];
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

        return [
            'module' => $this->module->variable,
            'variable' => $this->module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'enctype' => $this->mediaFields() === [] ? '' : 'enctype="multipart/form-data"',
            'formFields' => implode("\n\n", $fields),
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
            'help' => $field->form['help'] !== null
                ? '<p class="mt-1 text-sm text-gray-500">'.e(strval($field->form['help'])).'</p>'
                : '',
            'placeholder' => $field->form['placeholder'] !== null && $field->form['placeholder'] !== ''
                ? 'placeholder="'.e(strval($field->form['placeholder'])).'"'
                : '',
            'rows' => strval($field->form['rows'] ?? 5),
            'inputType' => match ($field->definition->type) {
                'email' => 'email',
                'url' => 'url',
                default => 'text',
            },
            'model' => $this->module->variable,
        ];

        if ($component === 'select') {
            $data['options'] = implode("\n", array_map(
                fn (string $option): string => '                <option value="'.e($option).'" @selected((string) ('.$this->oldValueExpression($field).') === '.var_export($option, true).')>'.e(Str::headline($option)).'</option>',
                $field->definition->options,
            ));
        }

        return $this->renderer->renderSub($this->stubPath.'/form/'.$component.'.stub', $data);
    }

    protected function oldValueExpression(ResolvedField $field): string
    {
        $name = var_export($field->definition->name, true);
        $model = '$'.$this->module->variable;

        return $field->isEnum()
            ? 'old('.$name.', '.$model.'?->'.$field->definition->name.'?->value)'
            : 'old('.$name.', '.$model.'?->'.$field->definition->name.')';
    }

    protected function renderMediaFormField(ResolvedField $field): string
    {
        $name = $field->definition->name;

        return $this->renderer->renderSub($this->stubPath.'/form/media.stub', [
            'name' => $name,
            'label' => $this->langKey($name),
            'span' => strval($field->form['colSpan'] ?? 6),
            'inputName' => $field->definition->multiple ? $name.'[]' : $name,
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
        $model = '$'.$this->module->variable;
        $image = $field->definition->type === 'image' ? 'true' : 'false';
        $conversions = $this->conversionsViewArgument($field);

        if ($field->definition->multiple) {
            return '    @foreach (('.$model.'?->'.$name.' ?? []) as $path)
        <div class="craft-media-current mb-2">@include(\'craft.partials.media\', [\'path\' => $path, \'image\' => '.$image.$conversions.'])</div>
    @endforeach
';
        }

        return '    @if ('.$model.'?->'.$name.')
        <div class="craft-media-current mb-2">@include(\'craft.partials.media\', [\'path\' => '.$model.'->'.$name.', \'image\' => '.$image.$conversions.'])</div>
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
        $model = '$'.$this->module->variable;

        $rows = [];
        $rowsCount = strval($field->form['rows'] ?? 5);
        $placeholder = $field->form['placeholder'] !== null && $field->form['placeholder'] !== ''
            ? 'placeholder="'.e(strval($field->form['placeholder'])).'"'
            : '';

        foreach ($this->config->locales as $locale) {
            $id = $name.'-'.$locale;
            $inputName = $name.'['.$locale.']';
            $oldKey = $name.'.'.$locale;

            $control = $multiline
                ? '<textarea
                    id="'.$id.'"
                    name="'.e($inputName).'"
                    rows="'.$rowsCount.'"
                    '.$placeholder.'
                    class="craft-input w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                >{{ old('.var_export($oldKey, true).', '.$model.'?->getTranslation('.var_export($name, true).', '.var_export($locale, true).')) }}</textarea>'
                : '<input
                    id="'.$id.'"
                    type="text"
                    name="'.e($inputName).'"
                    '.$placeholder.'
                    value="{{ old('.var_export($oldKey, true).', '.$model.'?->getTranslation('.var_export($name, true).', '.var_export($locale, true).')) }}"
                    class="craft-input w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                >';

            $rows[] = '        <div class="craft-translation" data-locale="'.e($locale).'">
            <label for="'.$id.'" class="craft-label mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">'.e($this->localeLabel($locale)).'</label>
            '.$control.'
            @error('.var_export($oldKey, true).') <p class="craft-error mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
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
            'model' => $this->module->variable,
            'quickButton' => $relation->quickCreate
                ? "\n        @can('create', \\App\\Models\\".Str::studly($belongsTo['related'])."::class)\n"
                    .'            <button type="button" class="craft-btn craft-btn-secondary craft-quick-create mt-2" data-craft-quick-open="'.$belongsTo['column'].'" aria-controls="craft-quick-'.$belongsTo['column'].'">'
                    ."\n                + {{ __('craft/global.create') }}\n"
                    ."            </button>\n"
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
            'model' => $this->module->variable,
            'selectedVariable' => 'selected'.Str::studly(Str::camel(Str::pluralStudly($related))),
        ];

        if ($belongsToMany['withPivot'] !== []) {
            $data['pivotColumns'] = $this->pivotColumnsLiteral($belongsToMany['pivotSchema']);
            $data['pivotNames'] = $this->pivotNamesLiteral($belongsToMany['pivotSchema']);
            $data['existingVariable'] = 'existing'.Str::studly(Str::camel(Str::pluralStudly($related)));

            return $this->renderer->renderSub($this->stubPath.'/form/multiselect-pivot.stub', $data);
        }

        return $this->renderer->renderSub($this->stubPath.'/form/multiselect.stub', $data);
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

        // Multiline text keeps its line breaks; the content is escaped first
        // so the only raw HTML is the <br> that nl2br adds.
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

    // ── Route / test ─────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function routeData(): array
    {
        $restoreRoute = '';

        if ($this->module->softDeletes) {
            $restoreRoute = $this->fill(<<<'PHP'

        Route::post('/{%variable%}/restore', [%module%Controller::class, 'restore'])
            ->name('restore')
            ->middleware('permission:%permission%.restore')
            ->withTrashed();
PHP);
        }

        return [
            'module' => $this->module->module,
            'pluralSnake' => $this->pluralSnake(),
            'routeParam' => '{'.$this->module->variable.'}',
            'permission' => $this->permissionPrefix(),
            'restoreRoute' => $restoreRoute,
            'quickRoutes' => $this->quickCreateRelations() === []
                ? ''
                : "\n        Route::post('/quick/{column}', [".$this->module->module."Controller::class, 'quickStore'])\n"
                    ."            ->name('quick.store');\n",
        ];
    }

    protected function bladeQuickCreateTest(): string
    {
        $blocks = [];

        foreach ($this->quickCreateRelations() as $belongsTo) {
            $column = $belongsTo['column'];
            $related = Str::studly(strval($belongsTo['related']));
            $lines = [];

            foreach ($this->quickCreateFields($belongsTo['relatedModule']) as $field) {
                $lines[] = '                    '.var_export($field['name'], true).' => '.$this->quickTestValue($field).',';
            }

            $blocks[] = "\nit('quick-creates a ".Str::snake(Str::singular($related)).' from the '.$this->module->variable." form', function () {\n"
                ."    \$this->actingAs(CraftTestSupport::user('".$this->permissionPrefix().".create', '".Str::snake($related).".create'))\n"
                ."        ->post(route('craft.".$this->pluralSnake().".quick.store', ".var_export($column, true)."), [\n"
                ."            'quick' => [\n"
                .'                '.var_export($column, true)." => [\n"
                .implode("\n", $lines)."\n"
                ."                ],\n"
                ."            ],\n"
                ."        ])\n"
                ."        ->assertRedirect()\n"
                ."        ->assertSessionHas('craft.quick_preselect');\n\n"
                .'    expect(\\App\\Models\\'.$related."::count())->toBe(1)\n"
                ."        ->and(session('craft.quick_preselect.".$column."'))->toBeGreaterThan(0);\n"
                ."});\n";
        }

        return implode('', $blocks);
    }

    /**
     * @return array<string, string>
     */
    protected function testData(): array
    {
        $module = $this->module;

        $setup = [];

        foreach ($module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');
            $variable = Str::camel($related);

            $setup[$variable] = '    $'.$variable.' = \App\Models\\'.$related.'::factory()->create();';
        }

        foreach ($module->belongsToMany as $belongsToMany) {
            $related = Str::studly($belongsToMany['relation']->related ?? '');
            $variable = Str::camel(Str::singular($related));

            $setup[$variable] = '    $'.$variable.' = \App\Models\\'.$related.'::factory()->create();';
        }

        $changed = $this->firstUpdatableField();

        $updateAssertion = $changed === null
            ? ''
            : "\n    expect(\$".$module->variable.'->fresh()->'.$changed->definition->name.")->toBe('Updated value');";

        $restoreTest = '';

        if ($module->softDeletes) {
            $restoreTest = $this->fill(<<<'PHP'

it('restores a %variable%', function () {
    $%variable% = %module%::factory()->create();
    $%variable%->delete();

    $this->actingAs(CraftTestSupport::user('%permission%.restore'))
        ->post(route('craft.%plural%.restore', $%variable%))
        ->assertRedirect(route('craft.%plural%.index'));

    expect($%variable%->fresh()->trashed())->toBeFalse();
});
PHP);
        }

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
                    $createLines[] = '    expect($'.$module->variable.'->'.$name.')->toHaveCount(2);';
                    $createLines[] = '    foreach ($'.$module->variable.'->'.$name.' as $path) {';
                    $createLines[] = "        Storage::disk('public')->assertExists(\$path);";
                    $createLines[] = '    }';
                } else {
                    $createLines[] = '    expect($'.$module->variable.'->'.$name.')->not->toBeNull();';
                    $createLines[] = "    Storage::disk('public')->assertExists(\$".$module->variable.'->'.$name.');';
                }
            }

            $createMediaAssertions = implode("\n", $createLines);

            $updateLines = [];

            foreach ($mediaFields as $field) {
                $name = $field->definition->name;

                if ($field->definition->multiple) {
                    $updateLines[] = '    expect($'.$module->variable.'->fresh()->'.$name.')->toHaveCount(2);';
                    $updateLines[] = '    foreach ($'.$module->variable.'->fresh()->'.$name.' as $path) {';
                    $updateLines[] = "        Storage::disk('public')->assertExists(\$path);";
                    $updateLines[] = '    }';
                } else {
                    $updateLines[] = '    expect($'.$module->variable.'->fresh()->'.$name.')->not->toBeNull();';
                    $updateLines[] = "    Storage::disk('public')->assertExists(\$".$module->variable.'->fresh()->'.$name.');';
                }
            }

            $updateMediaAssertions = "\n".implode("\n", $updateLines);
        }

        return [
            'module' => $module->module,
            'variable' => $module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'permission' => $this->permissionPrefix(),
            'imports' => $imports,
            'mediaSetup' => $mediaSetup,
            'clientSetup' => implode("\n", array_values($setup)),
            'createPayload' => $this->testPayloadLines(false),
            'updatePayload' => $this->testPayloadLines(true),
            'createMediaAssertions' => $createMediaAssertions,
            'updateMediaAssertions' => $updateMediaAssertions,
            'updateAssertion' => $updateAssertion,
            'restoreTest' => $restoreTest,
            'quickCreateTest' => $this->bladeQuickCreateTest(),
        ];
    }
}
