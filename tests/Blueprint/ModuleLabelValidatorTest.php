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
function module_label_validate(array $project, array $modules): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $config = ProjectConfig::fromArray(['project' => $project + ['locales' => ['en', 'ar']]]);

    $errors = (new Validator(new FieldRegistry))->validateModuleLabels($config, $definitions);

    return array_map('strval', $errors);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function labeled_module(array $overrides = []): array
{
    return array_merge([
        'module' => 'Project',
        'fields' => [['name' => 'title', 'type' => 'string']],
    ], $overrides);
}

it('accepts module labels for enabled locales', function () {
    expect(module_label_validate([], [
        'Project' => labeled_module(['label' => ['en' => 'project', 'ar' => 'مشروع']]),
    ]))->toBe([]);
});

it('rejects module labels for disabled locales', function () {
    expect(module_label_validate([], [
        'Project' => labeled_module(['label' => ['en' => 'project', 'fr' => 'projet']]),
    ]))->{0}->toContain('declares a label for locale [fr] but that locale is not listed under project.locales');
});

it('accepts modules without a singular label', function () {
    expect(module_label_validate([], ['Project' => labeled_module()]))->toBe([]);
});
