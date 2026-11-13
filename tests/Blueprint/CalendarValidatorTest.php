<?php

use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Fields\FieldRegistry;

/**
 * @param  array<string, mixed>  $project
 * @param  array<string, array<string, mixed>>  $modules
 * @return list<string>
 */
function calendar_validate(array $project, array $modules = []): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $config = ProjectConfig::fromArray(['project' => $project + ['locales' => ['en', 'ar']]]);

    $errors = (new Validator(new FieldRegistry))->validateCalendar($config, $definitions, 'craft.yaml');

    return array_map('strval', $errors);
}

function calendar_task_module(array $overrides = []): array
{
    return array_merge([
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string'],
            ['name' => 'due_date', 'type' => 'date'],
        ],
    ], $overrides);
}

function calendar_project_module(array $overrides = []): array
{
    return array_merge([
        'module' => 'Project',
        'fields' => [
            ['name' => 'name', 'type' => 'string'],
            ['name' => 'start_date', 'type' => 'date'],
            ['name' => 'due_date', 'type' => 'date'],
        ],
    ], $overrides);
}

it('accepts a valid calendar configuration', function () {
    expect(calendar_validate([
        'calendar' => [
            'sources' => [
                ['module' => 'Task', 'date_field' => 'due_date', 'title_field' => 'title'],
                ['module' => 'Project', 'date_field' => 'start_date', 'end_field' => 'due_date', 'color' => '#0ea5e9'],
            ],
        ],
    ], ['Task' => calendar_task_module(), 'Project' => calendar_project_module()]))->toBe([]);
});

it('accepts a bare list of calendar sources', function () {
    $config = ProjectConfig::fromArray(['project' => [
        'calendar' => [
            ['module' => 'Task', 'date_field' => 'due_date'],
        ],
    ]]);

    expect($config->calendar)->toHaveCount(1)
        ->and($config->calendar[0]->module)->toBe('Task');
});

it('ignores the calendar when it is empty', function () {
    expect(calendar_validate([], [
        'Calendar' => ['module' => 'Calendar', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]))->toBe([]);
});

it('rejects an unknown module', function () {
    expect(calendar_validate([
        'calendar' => [['module' => 'Missing', 'date_field' => 'due_date']],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('references an unknown module');
});

it('rejects an unknown or non-date field', function () {
    expect(calendar_validate([
        'calendar' => [['module' => 'Task', 'date_field' => 'missing']],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('unknown date field');

    expect(calendar_validate([
        'calendar' => [['module' => 'Task', 'date_field' => 'title']],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('unknown date field');
});

it('rejects duplicate sources', function () {
    expect(calendar_validate([
        'calendar' => [
            ['module' => 'Task', 'date_field' => 'due_date'],
            ['module' => 'Task', 'date_field' => 'due_date'],
        ],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('duplicate calendar source');
});

it('rejects unknown end and title fields', function () {
    expect(calendar_validate([
        'calendar' => [['module' => 'Task', 'date_field' => 'due_date', 'end_field' => 'missing']],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('unknown end field');

    expect(calendar_validate([
        'calendar' => [['module' => 'Task', 'date_field' => 'due_date', 'title_field' => 'missing']],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('unknown title field');
});

it('rejects the same field as date and end', function () {
    expect(calendar_validate([
        'calendar' => [['module' => 'Task', 'date_field' => 'due_date', 'end_field' => 'due_date']],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('same field');
});

it('rejects an invalid colour', function () {
    expect(calendar_validate([
        'calendar' => [['module' => 'Task', 'date_field' => 'due_date', 'color' => 'indigo']],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('six-digit hex colour');
});

it('rejects a label for an unconfigured locale', function () {
    expect(calendar_validate([
        'calendar' => [[
            'module' => 'Task',
            'date_field' => 'due_date',
            'label' => ['fr' => 'Tâches'],
        ]],
    ], ['Task' => calendar_task_module()]))->{0}->toContain('locale [fr]');
});

it('rejects a module named Calendar', function () {
    expect(calendar_validate([
        'calendar' => [['module' => 'Task', 'date_field' => 'due_date']],
    ], [
        'Task' => calendar_task_module(),
        'Calendar' => ['module' => 'Calendar', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]))->{0}->toContain('cannot also define a module named [Calendar]');
});
