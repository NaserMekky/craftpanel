<?php

use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Fields\FieldRegistry;

/**
 * @param  array<string, array<string, mixed>>  $modules
 * @return array<int, string>
 */
function craft_validate(array $modules): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $errors = (new Validator(new FieldRegistry))->validate($definitions);

    return array_map('strval', $errors);
}

it('accepts a valid module', function () {
    expect(craft_validate([
        'Project' => $this->baseModule('Project', ['softDeletes' => true, 'permissions' => ['view', 'create', 'update', 'delete', 'restore']]),
    ]))->toBe([]);
});

it('rejects module names that are not singular StudlyCase', function () {
    expect(craft_validate(['Project' => $this->baseModule('projects')]))
        ->{0}->toContain('must be a valid singular StudlyCase name');
});

it('rejects unknown module keys', function () {
    expect(craft_validate(['Project' => $this->baseModule('Project', ['oops' => true])]))
        ->{0}->toContain('unknown key [oops]');
});

it('rejects unsupported permissions', function () {
    expect(craft_validate(['Project' => $this->baseModule('Project', ['permissions' => ['fly']])]))
        ->{0}->toContain('permission [fly] is not supported');
});

it('requires the restore permission when softDeletes is enabled', function () {
    expect(craft_validate(['Project' => $this->baseModule('Project', ['softDeletes' => true])]))
        ->{0}->toContain("add 'restore' to its permissions");
});

it('requires at least one field', function () {
    expect(craft_validate(['Project' => $this->baseModule('Project', ['fields' => []])]))
        ->{0}->toContain('must define at least one field');
});

it('rejects field names that are not snake_case', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'TitleCase', 'type' => 'string'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain('must be snake_case');
});

it('rejects duplicate field names', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'title', 'type' => 'string'],
        ['name' => 'title', 'type' => 'text'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain('duplicate field name [title]');
});

it('rejects unknown field types', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'mood', 'type' => 'vibe'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain('unknown type [vibe]');
});

it('requires options for enum fields', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'status', 'type' => 'enum'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain("requires an 'options' list");
});

it('rejects options on plain fields', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'title', 'type' => 'string', 'options' => ['a', 'b']],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain("does not accept 'options'");
});

it('rejects unknown list and form sub-keys', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'title', 'type' => 'string', 'list' => ['colour' => 'red']],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain('unknown sub-key [colour]');
});

it('rejects the generic relation field type', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'client_id', 'type' => 'relation'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain("declare relations under the 'relations' key");
});

it('rejects unknown relation types', function () {
    $module = $this->baseModule('Project', ['relations' => [
        ['type' => 'belongsToManyThrough', 'related' => 'Client'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain('relation type [belongsToManyThrough] is not supported');
});

it('requires a related module on non-morph relations', function () {
    $module = $this->baseModule('Project', ['relations' => [
        ['type' => 'belongsTo'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain("requires a 'related' module");
});

it('fails when the related module has no blueprint', function () {
    $module = $this->baseModule('Project', ['relations' => [
        ['type' => 'belongsTo', 'related' => 'Client'],
    ]]);

    expect(craft_validate(['Project' => $module]))->{0}->toContain('no blueprint defines that module');
});

it('validates display fields against the related module', function () {
    $module = $this->baseModule('Project', ['relations' => [
        ['type' => 'belongsTo', 'related' => 'Client', 'display' => 'nickname'],
    ]]);

    $errors = craft_validate([
        'Project' => $module,
        'Client' => $this->baseModule('Client'),
    ]);

    expect($errors)->{0}->toContain('display field [nickname] does not exist on module [Client]');
});

it('requires a name on morphTo relations', function () {
    $module = $this->baseModule('Comment', ['relations' => [
        ['type' => 'morphTo'],
    ]]);

    expect(craft_validate(['Comment' => $module]))->{0}->toContain("requires a 'name'");
});

it('keeps morphTo names in sync with morphMany names', function () {
    $errors = craft_validate([
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'morphMany', 'related' => 'Comment', 'name' => 'comments'],
        ]]),
        'Comment' => $this->baseModule('Comment', ['relations' => [
            ['type' => 'morphTo', 'name' => 'commentable'],
        ]]),
    ]);

    expect($errors)->{0}->toContain('does not match the morphMany name');
});

it('allows pivot only on belongsToMany relations', function () {
    $errors = craft_validate([
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'hasMany', 'related' => 'Task', 'pivot' => ['fields' => [['name' => 'order', 'type' => 'integer']]]],
        ]]),
        'Task' => $this->baseModule('Task'),
    ]);

    expect($errors)->{0}->toContain('pivot is only allowed on belongsToMany');
});

it('requires a fields list under pivot', function () {
    $errors = craft_validate([
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsToMany', 'related' => 'Tag', 'pivot' => ['oops' => true]],
        ]]),
        'Tag' => $this->baseModule('Tag'),
    ]);

    expect($errors)->{0}->toContain("defines 'pivot' without a 'fields' list");
});

it('accepts image conversions', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'cover', 'type' => 'image', 'conversions' => [
            'thumb' => ['width' => 320, 'height' => 240],
            'card' => ['width' => 640, 'quality' => 80],
        ]],
    ]]);

    expect(craft_validate(['Project' => $module]))->toBe([]);
});

it('rejects conversions on fields that are not images', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'attachment', 'type' => 'file', 'conversions' => [
            'thumb' => ['width' => 320],
        ]],
    ]]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('only image fields support them');
});

it('rejects unknown conversion keys', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'cover', 'type' => 'image', 'conversions' => [
            'thumb' => ['width' => 320, 'crop' => true],
        ]],
    ]]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('uses unknown keys: crop');
});

it('requires a positive width or height for conversions', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'cover', 'type' => 'image', 'conversions' => [
            'thumb' => ['quality' => 80],
        ]],
    ]]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('requires a positive width or height');
});

it('rejects non-positive conversion dimensions', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'cover', 'type' => 'image', 'conversions' => [
            'thumb' => ['width' => 0],
        ]],
    ]]);

    $errors = craft_validate(['Project' => $module]);

    expect(implode("\n", $errors))
        ->toContain('has a non-positive width')
        ->toContain('requires a positive width or height');
});

it('rejects conversion quality outside 1-100', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'cover', 'type' => 'image', 'conversions' => [
            'thumb' => ['width' => 320, 'quality' => 101],
        ]],
    ]]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('must use a quality between 1 and 100');
});

it('rejects conversion names that are not snake_case', function () {
    $module = $this->baseModule('Project', ['fields' => [
        ['name' => 'cover', 'type' => 'image', 'conversions' => [
            'thumb-lg' => ['width' => 320],
        ]],
    ]]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('conversion name [thumb-lg]');
});

it('accepts navigation icons and parent groups', function () {
    $module = $this->baseModule('Project', ['navigation' => [
        'parent' => 'Work',
        'parent_icon' => 'briefcase',
        'icon' => 'folder',
        'order' => 3,
    ]]);

    expect(craft_validate(['Project' => $module]))->toBe([]);
});

it('rejects unknown navigation icons', function () {
    $module = $this->baseModule('Project', ['navigation' => ['icon' => 'not-an-icon']]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('navigation icon [not-an-icon] in module [Project] is unknown');
});

it('rejects unknown navigation keys', function () {
    $module = $this->baseModule('Project', ['navigation' => ['colour' => 'red']]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('navigation key [colour] in module [Project] is not supported');
});

it('rejects a non-numeric navigation order', function () {
    $module = $this->baseModule('Project', ['navigation' => ['order' => 'first']]);

    expect(craft_validate(['Project' => $module]))
        ->{0}->toContain('navigation order in module [Project] must be a number');
});

it('accepts quickCreate on a belongsTo relation', function () {
    $errors = craft_validate([
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client', 'display' => 'title', 'quickCreate' => true],
        ]]),
        'Client' => $this->baseModule('Client'),
    ]);

    expect($errors)->toBe([]);
});

it('rejects quickCreate on relations other than belongsTo', function () {
    $errors = craft_validate([
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'hasMany', 'related' => 'Task', 'quickCreate' => true],
        ]]),
        'Task' => $this->baseModule('Task'),
    ]);

    expect(implode("\n", $errors))->toContain('quickCreate is only supported on belongsTo relations');
});

it('requires the create permission on a quickCreate target', function () {
    $errors = craft_validate([
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client', 'display' => 'name', 'quickCreate' => true],
        ]]),
        'Client' => $this->baseModule('Client', ['permissions' => ['view']]),
    ]);

    expect(implode("\n", $errors))->toContain("needs the 'create' permission on module [Client]");
});
