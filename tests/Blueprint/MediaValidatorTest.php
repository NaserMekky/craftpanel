<?php

use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\FieldDefinition;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Fields\FieldRegistry;

/**
 * @param  array<string, array<string, mixed>>  $modules
 * @return array<int, string>
 */
function craft_media_validate(array $modules): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $errors = (new Validator(new FieldRegistry))->validate($definitions);

    return array_map('strval', $errors);
}

function craft_media_module(array $fields): array
{
    return [
        'module' => 'Project',
        'fields' => $fields,
    ];
}

it('parses the multiple flag from a media field', function () {
    $field = FieldDefinition::fromArray([
        'name' => 'attachments',
        'type' => 'file',
        'multiple' => true,
    ]);

    expect($field->multiple)->toBeTrue()
        ->and(FieldDefinition::fromArray(['name' => 'cover', 'type' => 'image'])->multiple)->toBeFalse();
});

it('only allows multiple on image and file fields', function () {
    expect(craft_media_validate([
        'Project' => craft_media_module([
            ['name' => 'attachments', 'type' => 'file', 'multiple' => true],
            ['name' => 'cover', 'type' => 'image', 'multiple' => true],
        ]),
    ]))->toBe([]);

    expect(craft_media_validate([
        'Project' => craft_media_module([
            ['name' => 'title', 'type' => 'string', 'multiple' => true],
        ]),
    ]))->{0}->toContain('only supports multiple on image and file fields');
});
