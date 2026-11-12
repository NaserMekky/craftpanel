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
function setting_validate(array $project, array $modules = []): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $config = ProjectConfig::fromArray(['project' => $project + ['locales' => ['en', 'ar']]]);

    $errors = (new Validator(new FieldRegistry))->validateSettings($config, $definitions, 'craft.yaml');

    return array_map('strval', $errors);
}

function setting_task_module(array $overrides = []): array
{
    return array_merge([
        'module' => 'Task',
        'fields' => [
            ['name' => 'title', 'type' => 'string'],
        ],
    ], $overrides);
}

it('accepts a valid settings set', function () {
    expect(setting_validate([
        'settings' => [
            ['key' => 'site_name', 'type' => 'string', 'default' => 'CraftFlow', 'required' => true],
            ['key' => 'support_email', 'type' => 'email', 'default' => 'support@example.com'],
            ['key' => 'currency', 'type' => 'select', 'options' => ['USD', 'EUR'], 'default' => 'USD'],
            ['key' => 'maintenance', 'type' => 'boolean', 'default' => false],
            ['key' => 'brand_color', 'type' => 'color', 'default' => '#4f46e5'],
        ],
    ], ['Task' => setting_task_module()]))->toBe([]);
});

it('rejects unknown setting types', function () {
    expect(setting_validate([
        'settings' => [['key' => 'theme', 'type' => 'vibe']],
    ], ['Task' => setting_task_module()]))->{0}->toContain('unknown type [vibe]');
});

it('requires options for selects and forbids them elsewhere', function () {
    $errors = setting_validate([
        'settings' => [
            ['key' => 'currency', 'type' => 'select'],
            ['key' => 'site_name', 'type' => 'string', 'options' => ['a', 'b']],
        ],
    ], ['Task' => setting_task_module()]);

    expect(implode("\n", $errors))
        ->toContain("requires a non-empty 'options' list")
        ->toContain('options are only valid for select');
});

it('rejects duplicate and non-snake_case keys', function () {
    $errors = setting_validate([
        'settings' => [
            ['key' => 'SiteName', 'type' => 'string'],
            ['key' => 'site_name', 'type' => 'string'],
            ['key' => 'site_name', 'type' => 'string'],
        ],
    ], ['Task' => setting_task_module()]);

    expect(implode("\n", $errors))
        ->toContain('must be snake_case')
        ->toContain('duplicate setting key [site_name]');
});

it('rejects labels for locales that are not configured', function () {
    expect(setting_validate([
        'settings' => [['key' => 'site_name', 'type' => 'string', 'label' => ['fr' => 'Nom']]],
    ], ['Task' => setting_task_module()]))->{0}->toContain('locale [fr]');
});

it('validates default values against the setting type', function () {
    $errors = setting_validate([
        'settings' => [
            ['key' => 'retries', 'type' => 'integer', 'default' => 'many'],
            ['key' => 'maintenance', 'type' => 'boolean', 'default' => 'sometimes'],
            ['key' => 'currency', 'type' => 'select', 'options' => ['USD', 'EUR'], 'default' => 'SAR'],
        ],
    ], ['Task' => setting_task_module()]);

    expect(implode("\n", $errors))
        ->toContain('non-numeric default')
        ->toContain('default that is not boolean')
        ->toContain('not one of its options');
});

it('rejects a Setting module and a reserved craft_settings table', function () {
    $collision = setting_validate([
        'settings' => [['key' => 'site_name', 'type' => 'string']],
    ], [
        'Task' => setting_task_module(),
        'Setting' => ['module' => 'Setting', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]);

    expect(implode("\n", $collision))->toContain('cannot also define a module named [Setting]');

    $table = setting_validate([
        'settings' => [['key' => 'site_name', 'type' => 'string']],
    ], [
        'Task' => setting_task_module(),
        'Config' => ['module' => 'Config', 'table' => 'craft_settings', 'fields' => [['name' => 'title', 'type' => 'string']]],
    ]);

    expect(implode("\n", $table))->toContain('reserved for project settings');
});

it('rejects more than one hundred settings', function () {
    $settings = [];

    for ($i = 0; $i < 101; $i++) {
        $settings[] = ['key' => 'setting_'.$i, 'type' => 'string'];
    }

    expect(setting_validate(['settings' => $settings], ['Task' => setting_task_module()]))
        ->{0}->toContain('at most 100 settings');
});
