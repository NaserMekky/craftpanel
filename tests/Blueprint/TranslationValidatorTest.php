<?php

use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\FieldDefinition;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Fields\FieldRegistry;

/**
 * @param  array<string, array<string, mixed>>  $modules
 * @return array<int, string>
 */
function craft_translation_validate(array $modules): array
{
    $definitions = [];

    foreach ($modules as $key => $module) {
        $definitions[$key] = ModuleDefinition::fromArray($module, 'craft/modules/'.strtolower((string) $key).'.yaml');
    }

    $errors = (new Validator(new FieldRegistry))->validate($definitions);

    return array_map('strval', $errors);
}

function craft_translation_module(array $fields): array
{
    return [
        'module' => 'Project',
        'fields' => $fields,
    ];
}

it('parses the translatable flag from a field', function () {
    $field = FieldDefinition::fromArray([
        'name' => 'headline',
        'type' => 'string',
        'translatable' => true,
    ]);

    expect($field->translatable)->toBeTrue()
        ->and(FieldDefinition::fromArray(['name' => 'name', 'type' => 'string'])->translatable)->toBeFalse();
});

it('accepts translatable string, text, rich-editor and markdown fields', function () {
    foreach (['string', 'text', 'rich-editor', 'markdown'] as $type) {
        expect(craft_translation_validate([
            'Project' => craft_translation_module([
                ['name' => 'headline', 'type' => $type, 'translatable' => true],
            ]),
        ]))->toBe([], "type [{$type}] should be translatable");
    }
});

it('rejects translatable fields with unsupported types', function () {
    expect(craft_translation_validate([
        'Project' => craft_translation_module([
            ['name' => 'status', 'type' => 'integer', 'translatable' => true],
        ]),
    ]))->{0}->toContain('cannot be translatable');
});

it('rejects translatable fields that are unique', function () {
    expect(craft_translation_validate([
        'Project' => craft_translation_module([
            ['name' => 'headline', 'type' => 'string', 'translatable' => true, 'unique' => true],
        ]),
    ]))->{0}->toContain('cannot be both translatable and unique');
});
