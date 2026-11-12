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
function report_validate(array $project, array $modules = []): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $config = ProjectConfig::fromArray(['project' => $project + ['locales' => ['en', 'ar']]]);

    $errors = (new Validator(new FieldRegistry))->validateReports($config, $definitions, 'craft.yaml');

    return array_map('strval', $errors);
}

function report_task_module(array $overrides = []): array
{
    return array_merge([
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string'],
            ['name' => 'priority', 'type' => 'enum', 'options' => ['low', 'high']],
            ['name' => 'estimate_hours', 'type' => 'integer'],
            ['name' => 'due_date', 'type' => 'date'],
        ],
    ], $overrides);
}

it('accepts a valid report set', function () {
    expect(report_validate([
        'reports' => [
            ['name' => 'tasks_by_priority', 'module' => 'Task', 'type' => 'bar', 'group_by' => 'priority', 'aggregate' => 'count'],
            ['name' => 'hours_by_priority', 'module' => 'Task', 'type' => 'table', 'group_by' => 'priority', 'aggregate' => 'sum', 'field' => 'estimate_hours'],
            ['name' => 'tasks_by_due_date', 'module' => 'Task', 'type' => 'line', 'group_by' => 'due_date', 'aggregate' => 'count'],
            ['name' => 'tasks_by_month', 'module' => 'Task', 'type' => 'bar', 'group_by' => 'created_at', 'aggregate' => 'count', 'date_granularity' => 'month'],
        ],
    ], ['Task' => report_task_module()]))->toBe([]);
});

it('rejects a report for an unknown module', function () {
    expect(report_validate([
        'reports' => [['name' => 'by_status', 'module' => 'Project', 'group_by' => 'status']],
    ], ['Task' => report_task_module()]))->{0}->toContain('no blueprint defines it');
});

it('rejects unknown report types and aggregates', function () {
    $errors = report_validate([
        'reports' => [
            ['name' => 'bad_type', 'module' => 'Task', 'type' => 'radar', 'group_by' => 'priority'],
            ['name' => 'bad_aggregate', 'module' => 'Task', 'group_by' => 'priority', 'aggregate' => 'median'],
        ],
    ], ['Task' => report_task_module()]);

    expect(implode("\n", $errors))
        ->toContain('unknown type [radar]')
        ->toContain('unknown aggregate [median]');
});

it('requires a numeric field for non-count aggregates', function () {
    expect(report_validate([
        'reports' => [['name' => 'total', 'module' => 'Task', 'group_by' => 'priority', 'aggregate' => 'sum']],
    ], ['Task' => report_task_module()]))->{0}->toContain("requires a numeric 'field'");

    expect(report_validate([
        'reports' => [['name' => 'total', 'module' => 'Task', 'group_by' => 'priority', 'aggregate' => 'sum', 'field' => 'title']],
    ], ['Task' => report_task_module()]))->{0}->toContain('use an integer, decimal or currency field');
});

it('rejects a group_by field that does not exist', function () {
    expect(report_validate([
        'reports' => [['name' => 'by_status', 'module' => 'Task', 'group_by' => 'status']],
    ], ['Task' => report_task_module()]))->{0}->toContain('has no such field');
});

it('rejects date_granularity on a non-date field and unknown granularities', function () {
    $errors = report_validate([
        'reports' => [
            ['name' => 'by_priority', 'module' => 'Task', 'group_by' => 'priority', 'date_granularity' => 'month'],
            ['name' => 'by_due', 'module' => 'Task', 'group_by' => 'due_date', 'date_granularity' => 'quarter'],
        ],
    ], ['Task' => report_task_module()]);

    expect(implode("\n", $errors))
        ->toContain('is not a date field')
        ->toContain('unknown date_granularity [quarter]');
});

it('rejects duplicate report names and Report module collisions', function () {
    $errors = report_validate([
        'reports' => [
            ['name' => 'by_priority', 'module' => 'Task', 'group_by' => 'priority'],
            ['name' => 'by_priority', 'module' => 'Task', 'group_by' => 'priority'],
        ],
    ], ['Task' => report_task_module()]);

    expect(implode("\n", $errors))->toContain('duplicate report name [by_priority]');

    $collision = report_validate([
        'reports' => [['name' => 'by_priority', 'module' => 'Task', 'group_by' => 'priority']],
    ], [
        'Task' => report_task_module(),
        'Report' => ['module' => 'Report', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]);

    expect(implode("\n", $collision))->toContain('cannot also define a module named [Report]');
});

it('rejects labels for locales that are not configured', function () {
    expect(report_validate([
        'reports' => [['name' => 'by_priority', 'module' => 'Task', 'group_by' => 'priority', 'label' => ['fr' => 'Par priorité']]],
    ], ['Task' => report_task_module()]))->{0}->toContain('locale [fr]');
});

it('rejects deleted_at grouping without soft deletes', function () {
    expect(report_validate([
        'reports' => [['name' => 'deleted', 'module' => 'Task', 'group_by' => 'deleted_at', 'aggregate' => 'count']],
    ], ['Task' => report_task_module()]))->{0}->toContain('does not use softDeletes');
});

it('rejects report names that are not snake_case', function () {
    expect(report_validate([
        'reports' => [['name' => 'TasksByPriority', 'module' => 'Task', 'group_by' => 'priority']],
    ], ['Task' => report_task_module()]))->{0}->toContain('must be snake_case');
});
