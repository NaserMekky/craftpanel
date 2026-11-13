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
function impersonation_validate(array $project, array $modules = []): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $config = ProjectConfig::fromArray(['project' => $project + ['locales' => ['en', 'ar']]]);

    $errors = (new Validator(new FieldRegistry))->validateImpersonation($config, $definitions, 'craft.yaml');

    return array_map('strval', $errors);
}

function impersonation_task_module(): array
{
    return [
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string'],
        ],
    ];
}

it('accepts an enabled impersonation flag', function () {
    expect(impersonation_validate(['impersonation' => true], ['Task' => impersonation_task_module()]))->toBe([]);
});

it('parses impersonation from craft.yaml', function () {
    expect(ProjectConfig::fromArray(['project' => ['impersonation' => true]])->impersonation)->toBeTrue()
        ->and(ProjectConfig::fromArray(['project' => ['impersonation' => 'yes']])->impersonation)->toBeTrue()
        ->and(ProjectConfig::fromArray([])->impersonation)->toBeFalse();
});

it('ignores impersonation when it is disabled', function () {
    expect(impersonation_validate([], [
        'Task' => impersonation_task_module(),
        'Impersonation' => ['module' => 'Impersonation', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]))->toBe([]);
});

it('rejects a module named Impersonation when enabled', function () {
    expect(impersonation_validate(['impersonation' => true], [
        'Task' => impersonation_task_module(),
        'Impersonation' => ['module' => 'Impersonation', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]))->{0}->toContain('cannot also define a module named [Impersonation]');
});
