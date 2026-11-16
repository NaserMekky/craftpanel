<?php

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Resolve\Resolver;

/**
 * @param  array<string, array<string, mixed>>  $others
 */
function craft_resolve(array $module, array $others = []): ResolvedModule
{
    $modules = [];

    foreach ($others as $key => $other) {
        $modules[$key] = ModuleDefinition::fromArray($other, 'craft/modules/'.strtolower($key).'.yaml');
    }

    $definition = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower($module['module'] ?? 'module').'.yaml');

    $modules[$definition->module] = $definition;

    return (new Resolver(new FieldRegistry))->resolve($definition, $modules);
}

it('derives every naming variant from the module name', function () {
    $resolved = craft_resolve([
        'module' => 'Project',
        'fields' => [['name' => 'title', 'type' => 'string']],
    ]);

    expect($resolved->module)->toBe('Project')
        ->and($resolved->table)->toBe('projects')
        ->and($resolved->modelClass)->toBe('Project')
        ->and($resolved->modelFqn)->toBe('App\\Models\\Project')
        ->and($resolved->variable)->toBe('project')
        ->and($resolved->pluralVariable)->toBe('projects');
});

it('honours explicit table names', function () {
    $resolved = craft_resolve([
        'module' => 'Client',
        'table' => 'accounts',
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]);

    expect($resolved->table)->toBe('accounts');
});

it('treats fields without rules as nullable and required fields as not nullable', function () {
    $resolved = craft_resolve([
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'notes', 'type' => 'text'],
        ],
    ]);

    expect($resolved->fields[0]->nullable)->toBeFalse()
        ->and($resolved->fields[1]->nullable)->toBeTrue();
});

it('builds base validation rules for every field', function () {
    $resolved = craft_resolve([
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'email', 'type' => 'email', 'rules' => ['required']],
            ['name' => 'count', 'type' => 'integer', 'rules' => ['required', 'max:99']],
            ['name' => 'price', 'type' => 'currency', 'rules' => ['required']],
            ['name' => 'due', 'type' => 'date'],
        ],
    ]);

    expect($resolved->fields[0]->rules)->toBe(['required', 'string'])
        ->and($resolved->fields[1]->rules)->toBe(['required', 'email'])
        ->and($resolved->fields[2]->rules)->toBe(['required', 'integer', 'max:99'])
        ->and($resolved->fields[3]->rules)->toBe(['required', 'numeric'])
        ->and($resolved->fields[4]->rules)->toBe(['nullable', 'date']);
});

it('derives enum classes, cases, casts and in-rules', function () {
    $resolved = craft_resolve([
        'module' => 'Project',
        'fields' => [
            ['name' => 'status', 'type' => 'enum', 'options' => ['planning', 'on_hold', 'done'], 'rules' => ['required']],
        ],
    ]);

    $field = $resolved->fields[0];

    expect($field->enumClass)->toBe('App\\Enums\\ProjectStatus')
        ->and($field->enumCases)->toBe([
            ['name' => 'Planning', 'value' => 'planning'],
            ['name' => 'OnHold', 'value' => 'on_hold'],
            ['name' => 'Done', 'value' => 'done'],
        ])
        ->and($field->cast)->toBe('\\App\\Enums\\ProjectStatus::class')
        ->and($field->rules)->toContain('in:planning,on_hold,done')
        ->and($field->isEnum())->toBeTrue();
});

it('casts booleans, dates and decimals', function () {
    $resolved = craft_resolve([
        'module' => 'Invoice',
        'fields' => [
            ['name' => 'paid', 'type' => 'boolean', 'default' => false],
            ['name' => 'issued', 'type' => 'date'],
            ['name' => 'total', 'type' => 'currency'],
        ],
    ]);

    expect($resolved->fields[0]->cast)->toBe("'boolean'")
        ->and($resolved->fields[1]->cast)->toBe("'date'")
        ->and($resolved->fields[2]->cast)->toBe("'decimal:2'");
});

it('writes migration lines including modifiers', function () {
    $resolved = craft_resolve([
        'module' => 'Invoice',
        'fields' => [
            ['name' => 'code', 'type' => 'string', 'rules' => ['required', 'max:30']],
            ['name' => 'memo', 'type' => 'text'],
            ['name' => 'paid', 'type' => 'boolean', 'default' => false],
            ['name' => 'total', 'type' => 'currency', 'nullable' => true],
        ],
    ]);

    expect($resolved->fields[0]->migrationLine)->toBe('$table->string(\'code\', 30);')
        ->and($resolved->fields[1]->migrationLine)->toBe('$table->text(\'memo\')->nullable();')
        ->and($resolved->fields[2]->migrationLine)->toBe('$table->boolean(\'paid\')->default(false);')
        ->and($resolved->fields[3]->migrationLine)->toBe('$table->decimal(\'total\', 10, 2)->nullable();');
});

it('resolves belongsTo columns, tables, displays and rules', function () {
    $resolved = craft_resolve(
        $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client', 'display' => 'name'],
        ]]),
        ['Client' => $this->baseModule('Client')],
    );

    expect($resolved->belongsTo)->toHaveCount(1)
        ->and($resolved->belongsTo[0]['column'])->toBe('client_id')
        ->and($resolved->belongsTo[0]['table'])->toBe('clients')
        ->and($resolved->belongsTo[0]['display'])->toBe('name')
        ->and($resolved->belongsTo[0]['rule'])->toBe('exists:clients,id');
});

it('honours explicit foreign keys', function () {
    $resolved = craft_resolve(
        $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client', 'foreignKey' => 'owner_id', 'display' => 'name'],
        ]]),
        ['Client' => $this->baseModule('Client')],
    );

    expect($resolved->belongsTo[0]['column'])->toBe('owner_id');
});

it('parses nullable belongsTo relations', function () {
    $resolved = craft_resolve(
        $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client', 'nullable' => true],
        ]]),
        ['Client' => $this->baseModule('Client')],
    );

    expect($resolved->belongsTo[0]['relation']->nullable)->toBeTrue();
});

it('defaults belongsTo relations to not nullable', function () {
    $resolved = craft_resolve(
        $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client'],
        ]]),
        ['Client' => $this->baseModule('Client')],
    );

    expect($resolved->belongsTo[0]['relation']->nullable)->toBeNull();
});

it('builds alphabetical pivot tables with pivot columns', function () {
    $resolved = craft_resolve(
        $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsToMany', 'related' => 'Tag', 'display' => 'name', 'pivot' => [
                'fields' => [['name' => 'note', 'type' => 'string', 'default' => '']],
            ]],
        ]]),
        ['Tag' => $this->baseModule('Tag')],
    );

    $pivot = $resolved->pivotMigrations[0];

    expect($pivot['table'])->toBe('project_tag')
        ->and($pivot['lines'])->toContain('$table->foreignId(\'project_id\')->constrained(\'projects\')->cascadeOnDelete();')
        ->and($pivot['lines'])->toContain('$table->foreignId(\'tag_id\')->constrained(\'tags\')->cascadeOnDelete();')
        ->and($pivot['lines'])->toContain('$table->string(\'note\')->default(\'\');')
        ->and($resolved->belongsToMany[0]['withPivot'])->toBe(['note'])
        ->and($resolved->belongsToMany[0]['relatedTable'])->toBe('tags');
});

it('collects morphedBy from modules that morphMany into this one', function () {
    $project = craft_resolve(
        $this->baseModule('Project', ['relations' => [
            ['type' => 'morphMany', 'related' => 'Comment', 'name' => 'commentable'],
        ]]),
        [
            'Comment' => $this->baseModule('Comment', ['relations' => [['type' => 'morphTo', 'name' => 'commentable']]]),
            'Client' => $this->baseModule('Client'),
        ],
    );

    $comment = craft_resolve(
        $this->baseModule('Comment', ['relations' => [['type' => 'morphTo', 'name' => 'commentable']]]),
        ['Project' => $this->baseModule('Project', ['relations' => [['type' => 'morphMany', 'related' => 'Comment', 'name' => 'commentable']]])],
    );

    expect($project->morphedBy)->toBe([])
        ->and($comment->morphedBy)->toBe([['name' => 'commentable', 'module' => 'Project']]);
});

it('applies default list and form configuration', function () {
    $resolved = craft_resolve([
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'body', 'type' => 'text'],
            ['name' => 'flag', 'type' => 'boolean'],
        ],
    ]);

    expect($resolved->fields[0]->list)->toBe([
        'show' => true, 'searchable' => false, 'sortable' => true, 'filter' => false, 'badge' => false,
    ])
        ->and($resolved->fields[1]->list['show'])->toBeFalse()
        ->and($resolved->fields[2]->list['filter'])->toBeTrue()
        ->and($resolved->fields[0]->form['colSpan'])->toBe(6)
        ->and($resolved->fields[1]->form['colSpan'])->toBe(12);
});
