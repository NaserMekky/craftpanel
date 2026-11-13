<?php

namespace CraftPanel\Stacks\Api;

use CraftPanel\Codegen\BuildsModuleCode;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\ResolvedField;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Str;

/**
 * The headless API stack: one JSON controller, one API Resource, routes and
 * JSON feature tests per module. Models, policies, requests, enums, factories
 * and migrations are shared with the other stacks.
 */
final class ModuleFileSet
{
    use BuildsModuleCode;

    protected StubRenderer $renderer;

    protected string $stubPath;

    public function __construct(
        protected readonly ResolvedModule $module,
        protected readonly ProjectConfig $config,
        protected readonly ApiStack $stack,
    ) {
        $this->renderer = new StubRenderer;
        $this->stubPath = $stack->stubPath();
    }

    /**
     * @return list<FileOperation>
     */
    public static function build(ResolvedModule $module, ProjectConfig $config, ApiStack $stack): array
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
                path: 'app/Http/Controllers/Api/'.$this->module->module.'Controller.php',
                stub: 'controller.stub',
                data: $this->controllerData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'app/Http/Resources/'.$this->module->module.'Resource.php',
                stub: 'resource.stub',
                data: $this->resourceData(),
                classification: FileOperation::HYBRID,
                module: $module,
            ),
            new FileOperation(
                path: 'routes/api-craft/'.$plural.'.php',
                stub: 'route.stub',
                data: $this->routeData(),
                classification: FileOperation::GENERATED,
                module: $module,
            ),
            new FileOperation(
                path: 'tests/Feature/Craft/Api/'.$this->module->module.'ApiTest.php',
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

        $searchLines = [];

        $searchIndex = 0;

        foreach ($module->fields as $field) {
            if (! ($field->list['searchable'] ?? false)) {
                continue;
            }

            $method = $searchIndex === 0 ? 'where' : 'orWhere';

            $searchLines[] = '                    $query->'.$method.'('.var_export($field->definition->name, true).', \'like\', "%{$search}%");';

            $searchIndex++;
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

        $pivotFields = $this->pivotFields();

        $syncLines = [];

        foreach ($pivotFields as $field) {
            $syncLines[] = '        $'.$module->variable.'->'.$field.'()->sync(array_map(\'intval\', $validated['.var_export($field, true).'] ?? []));';
        }

        $loadLines = [];

        if ($eagerNames !== []) {
            $loadLines[] = '        $'.$module->variable.'->load(['.$eagerList.']);';
        }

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
            'pivotExcept' => $pivotFields === [] ? '[]' : "['".implode("', '", $pivotFields)."']",
            'storeTail' => $this->tail($syncLines, $loadLines),
            'updateTail' => $this->tail($syncLines),
            'loadLine' => $loadLines === [] ? '' : implode("\n", $loadLines)."\n\n",
            'refreshLoad' => $eagerNames === [] ? '' : '->load(['.$eagerList.'])',
            'restoreMethod' => $this->restoreMethod($eagerList),
        ];
    }

    /**
     * Join indented method-body lines and keep exactly one trailing newline.
     *
     * @param  list<string>  ...$groups
     */
    protected function tail(array ...$groups): string
    {
        $lines = array_merge(...$groups);

        return $lines === [] ? '' : implode("\n", $lines)."\n";
    }

    protected function restoreMethod(string $eagerList): string
    {
        if (! $this->module->softDeletes) {
            return '';
        }

        $refreshLoad = $eagerList === '' ? '' : '->load(['.$eagerList.'])';

        return str_replace('%refreshLoad%', $refreshLoad, $this->fill(<<<'PHP'

    public function restore(%module% $%variable%): %module%Resource
    {
        Gate::authorize('restore', $%variable%);

        $%variable%->restore();

        return new %module%Resource($%variable%->refresh()%refreshLoad%);
    }
PHP))."\n";
    }

    // ── API Resource ─────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function resourceData(): array
    {
        $fields = [];

        foreach ($this->module->fields as $field) {
            if ($field->migrationLine === null || $field->definition->type === 'password') {
                continue;
            }

            $fields[] = '            '.var_export($field->definition->name, true).' => $this->'.$field->definition->name.',';
        }

        $relations = [];
        $seen = [];

        foreach ($this->module->belongsTo as $belongsTo) {
            $related = Str::studly($belongsTo['relation']->related ?? '');
            $name = Str::camel(Str::singular($related));

            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;

            $relations[] = '            '.var_export($name, true).' => '.$related.'Resource::make($this->whenLoaded('.var_export($name, true).')),';
        }

        foreach ($this->module->belongsToMany as $belongsToMany) {
            $relation = $belongsToMany['relation'];
            $related = Str::studly($relation->related ?? '');
            $name = $relation->field ?? Str::camel(Str::pluralStudly($related));

            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;

            $relations[] = '            '.var_export($name, true).' => '.$related.'Resource::collection($this->whenLoaded('.var_export($name, true).')),';
        }

        foreach ([...$this->module->hasMany, ...$this->module->morphMany, ...$this->module->through] as $relation) {
            $related = Str::studly($relation->related ?? '');
            $isOne = in_array($relation->type, ['hasOne', 'morphOne', 'hasOneThrough'], true);
            $name = $isOne
                ? Str::camel($related)
                : Str::camel(Str::pluralStudly($related));

            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;

            $relations[] = '            '.var_export($name, true).' => '
                .($isOne
                    ? $related.'Resource::make($this->whenLoaded('.var_export($name, true).')),'
                    : $related.'Resource::collection($this->whenLoaded('.var_export($name, true).')),');
        }

        foreach ([...$this->module->morphToMany, ...$this->module->morphedByMany] as $morph) {
            $relation = $morph['relation'];
            $related = Str::studly($relation->related ?? '');
            $name = $relation->field ?? Str::camel(Str::pluralStudly($related));

            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;

            $relations[] = '            '.var_export($name, true).' => '.$related.'Resource::collection($this->whenLoaded('.var_export($name, true).')),';
        }

        foreach ($this->module->morphTo as $relation) {
            $name = Str::camel($relation->name ?? 'morphable');

            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;

            $relations[] = '            '.var_export($name, true).' => $this->whenLoaded('.var_export($name, true).'),';
        }

        $timestamps = [];

        if ($this->module->timestamps) {
            $timestamps[] = "            'created_at' => \$this->created_at,";
            $timestamps[] = "            'updated_at' => \$this->updated_at,";
        }

        if ($this->module->softDeletes) {
            $timestamps[] = "            'deleted_at' => \$this->deleted_at,";
        }

        return [
            'module' => $this->module->module,
            'fieldsBlock' => $fields === [] ? '' : implode("\n", $fields)."\n",
            'relationsBlock' => $relations === [] ? '' : implode("\n", $relations)."\n",
            'timestampsBlock' => $timestamps === [] ? '' : implode("\n", $timestamps)."\n",
        ];
    }

    // ── Route ────────────────────────────────────────────────────────────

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
        ];
    }

    // ── Tests ────────────────────────────────────────────────────────────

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

    Sanctum::actingAs(CraftTestSupport::user('%permission%.restore'));

    $this->postJson(route('api.craft.%plural%.restore', $%variable%))
        ->assertOk()
        ->assertJsonPath('data.id', $%variable%->id);

    expect($%variable%->fresh()->trashed())->toBeFalse();
});
PHP)."\n";
        }

        $mediaFields = array_values(array_filter(
            $module->fields,
            static fn (ResolvedField $field): bool => $field->type->isMedia(),
        ));

        $createMediaAssertions = '';

        if ($mediaFields !== []) {
            $lines = ["\n    \$".$module->variable.' = '.$module->module.'::firstOrFail();'];

            foreach ($mediaFields as $field) {
                $name = $field->definition->name;

                if ($field->definition->multiple) {
                    $lines[] = '    expect($'.$module->variable.'->'.$name.')->toBe(['
                        .var_export('uploads/'.$name.'-1.'.($field->definition->type === 'image' ? 'png' : 'pdf'), true)
                        .', '
                        .var_export('uploads/'.$name.'-2.'.($field->definition->type === 'image' ? 'png' : 'pdf'), true)
                        .']);';
                } else {
                    $lines[] = '    expect($'.$module->variable.'->'.$name.')->toBe('
                        .var_export('uploads/'.$name.'-1.'.($field->definition->type === 'image' ? 'png' : 'pdf'), true)
                        .');';
                }
            }

            $createMediaAssertions = implode("\n", $lines);
        }

        return [
            'module' => $module->module,
            'variable' => $module->variable,
            'pluralSnake' => $this->pluralSnake(),
            'permission' => $this->permissionPrefix(),
            'clientSetup' => $setup === [] ? '' : implode("\n", array_values($setup))."\n\n",
            'createPayload' => $this->testPayloadLines(false),
            'updatePayload' => $this->testPayloadLines(true),
            'createMediaAssertions' => $createMediaAssertions,
            'updateAssertion' => $updateAssertion,
            'restoreTest' => $restoreTest,
        ];
    }
}
