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
function activity_validate(array $project, array $modules = []): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $config = ProjectConfig::fromArray(['project' => $project + ['locales' => ['en', 'ar']]]);

    $errors = (new Validator(new FieldRegistry))->validateActivityLog($config, $definitions, 'craft.yaml');

    return array_map('strval', $errors);
}

function activity_task_module(array $overrides = []): array
{
    return array_merge([
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string'],
        ],
    ], $overrides);
}

it('accepts an enabled activity log', function () {
    expect(activity_validate(['activity_log' => true], ['Task' => activity_task_module()]))->toBe([]);
});

it('ignores the activity log configuration when it is disabled', function () {
    expect(activity_validate([], [
        'Task' => activity_task_module(),
        'Activity' => ['module' => 'Activity', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]))->toBe([]);
});

it('rejects an Activity module when the activity log is enabled', function () {
    expect(activity_validate(['activity_log' => true], [
        'Task' => activity_task_module(),
        'Activity' => ['module' => 'Activity', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]))->{0}->toContain('cannot also define a module named [Activity]');
});

it('rejects the reserved craft_activity_log table', function () {
    expect(activity_validate(['activity_log' => true], [
        'Task' => activity_task_module(),
        'Audit' => [
            'module' => 'Audit',
            'table' => 'craft_activity_log',
            'fields' => [['name' => 'title', 'type' => 'string']],
        ],
    ]))->{0}->toContain('reserved for the activity log');
});
