<?php

use CraftPanel\Builder\Blueprint\YamlWriter;
use Symfony\Component\Yaml\Yaml;

it('writes compact hand-written YAML', function () {
    $yaml = (new YamlWriter)->dump([
        'schema' => 1,
        'module' => 'Project',
        'permissions' => ['view', 'create', 'update', 'delete'],
        'fields' => [[
            'name' => 'name',
            'type' => 'string',
            'rules' => ['required', 'max:120'],
            'list' => ['show' => true, 'searchable' => true],
            'label' => ['en' => 'Name', 'ar' => 'الاسم'],
        ]],
        'relations' => [[
            'type' => 'belongsTo',
            'related' => 'Client',
            'display' => 'name',
        ]],
    ]);

    expect($yaml)
        ->toContain('permissions: [view, create, update, delete]')
        ->toContain("rules: [required, 'max:120']")
        ->toContain("  - name: name\n    type: string")
        ->toContain("  - type: belongsTo\n    related: Client")
        ->not->toContain("-\n    name:");
});

it('round-trips every blueprint value through the parser', function () {
    $data = [
        'schema' => 1,
        'module' => 'Project',
        'softDeletes' => true,
        'permissions' => ['view', 'create', 'update', 'delete', 'restore'],
        'fields' => [
            [
                'name' => 'name',
                'type' => 'string',
                'rules' => ['required', 'max:120'],
                'list' => ['show' => true, 'searchable' => true, 'sortable' => true],
                'form' => ['colSpan' => 6],
                'label' => ['en' => 'Project name', 'ar' => 'اسم المشروع'],
            ],
            [
                'name' => 'notes',
                'type' => 'text',
                'nullable' => true,
                'default' => "line one\nline two",
            ],
            [
                'name' => 'budget',
                'type' => 'currency',
                'precision' => 12,
                'scale' => 2,
                'default' => 0,
            ],
        ],
        'relations' => [
            ['type' => 'belongsTo', 'related' => 'Client', 'display' => 'name'],
            [
                'type' => 'belongsToMany',
                'related' => 'Tag',
                'pivot' => ['fields' => [['name' => 'note', 'type' => 'string']]],
            ],
        ],
    ];

    expect(Yaml::parse((new YamlWriter)->dump($data)))->toBe($data);
});

it('quotes scalars that YAML would otherwise reinterpret', function () {
    $yaml = (new YamlWriter)->dump([
        'rules' => ['max:120', 'in:yes,no', '123', 'null', 'true'],
    ]);

    expect($yaml)->toContain("'max:120'")
        ->toContain("'in:yes,no'")
        ->toContain("'123'")
        ->toContain("'null'")
        ->toContain("'true'");

    expect(Yaml::parse($yaml)['rules'])->toBe(['max:120', 'in:yes,no', '123', 'null', 'true']);
});

it('writes literal blocks for multiline strings without adding a newline', function () {
    $yaml = (new YamlWriter)->dump(['default' => "first\nsecond"]);

    expect($yaml)->toContain('default: |-')
        ->toContain("  first\n  second");

    expect(Yaml::parse($yaml)['default'])->toBe("first\nsecond");
});

it('uses a block sequence for long option lists', function () {
    $yaml = (new YamlWriter)->dump([
        'options' => [
            'a-very-long-option-name', 'another-long-option-name',
            'a-third-long-option-name', 'a-fourth-long-option-name',
        ],
    ]);

    expect($yaml)->toContain("options:\n  - a-very-long-option-name");
});
