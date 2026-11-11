<?php

use CraftPanel\Builder\Blueprint\BlueprintRepository;
use CraftPanel\Fields\FieldRegistry;
use Symfony\Component\Yaml\Yaml;

function repository(string $dir): BlueprintRepository
{
    return new BlueprintRepository($dir, 'craft.yaml', 'craft/modules', new FieldRegistry);
}

it('returns sensible project defaults when craft.yaml is missing', function () {
    $repository = repository($this->tempDir());

    expect($repository->project()['project'])
        ->toMatchArray([
            'name' => 'Craft App',
            'stack' => 'livewire',
            'theme' => 'asil',
            'locales' => ['en'],
        ])
        ->and($repository->locales())->toBe(['en']);
});

it('writes and reads project settings', function () {
    $dir = $this->tempDir();
    $repository = repository($dir);

    $repository->saveProject([
        'schema' => 1,
        'project' => [
            'name' => 'CraftFlow',
            'stack' => 'livewire',
            'theme' => 'asil',
            'locales' => ['en', 'ar'],
            'default_locale' => 'ar',
        ],
    ]);

    expect(is_file($dir.'/craft.yaml'))->toBeTrue();

    $parsed = Yaml::parseFile($dir.'/craft.yaml');

    expect($parsed['project']['name'])->toBe('CraftFlow')
        ->and($parsed['project']['locales'])->toBe(['en', 'ar'])
        ->and($repository->locales())->toBe(['en', 'ar']);
});

it('saves a module in canonical YAML and reads it back', function () {
    $dir = $this->tempDir();
    $repository = repository($dir);

    $file = $repository->saveModule([
        'schema' => 1,
        'module' => 'Project',
        'permissions' => ['view', 'create', 'update', 'delete'],
        'fields' => [
            [
                'name' => 'name',
                'type' => 'string',
                'rules' => ['required', 'max:120'],
                'list' => ['show' => true, 'searchable' => true],
            ],
        ],
    ]);

    expect($file)->toBe($dir.'/craft/modules/project.yaml')
        ->and(is_file($file))->toBeTrue();

    $contents = (string) file_get_contents($file);

    expect($contents)
        ->toContain('module: Project')
        ->toContain('permissions: [view, create, update, delete]')
        ->toContain("  - name: name\n    type: string");

    expect($repository->module('project')['fields'][0]['name'])->toBe('name');
});

it('adds the restore permission when soft deletes are enabled', function () {
    $repository = repository($this->tempDir());

    $file = $repository->saveModule([
        'module' => 'Client',
        'softDeletes' => true,
        'permissions' => ['view', 'create', 'update', 'delete'],
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]);

    expect(Yaml::parseFile($file)['permissions'])->toBe(['view', 'create', 'update', 'delete', 'restore']);
});

it('validates the whole project and reports friendly errors', function () {
    $repository = repository($this->tempDir());

    $repository->saveModule([
        'module' => 'Client',
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]);

    expect($repository->validate())->toBe([]);

    $errors = $repository->validate([
        'module' => 'Project',
        'fields' => [['name' => 'Bad Name', 'type' => 'nope']],
    ]);

    $messages = array_map(static fn ($error): string => (string) $error, $errors);

    expect(implode("\n", $messages))
        ->toContain('must be snake_case')
        ->toContain('unknown type [nope]');
});

it('validates a candidate against the modules that are already on disk', function () {
    $repository = repository($this->tempDir());

    $repository->saveModule([
        'module' => 'Client',
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]);

    $errors = $repository->validate([
        'module' => 'Project',
        'fields' => [['name' => 'name', 'type' => 'string']],
        'relations' => [['type' => 'belongsTo', 'related' => 'Missing', 'display' => 'name']],
    ]);

    expect(implode("\n", array_map('strval', $errors)))
        ->toContain('relates to [Missing] but no blueprint defines that module');
});

it('deletes a module file and leaves the others intact', function () {
    $repository = repository($this->tempDir());

    $repository->saveModule(['module' => 'Client', 'fields' => [['name' => 'name', 'type' => 'string']]]);
    $repository->saveModule(['module' => 'Project', 'fields' => [['name' => 'name', 'type' => 'string']]]);

    expect($repository->deleteModule('Client'))->toBeTrue()
        ->and($repository->module('Client'))->toBeNull()
        ->and($repository->module('Project'))->not->toBeNull();
});

it('keeps a custom blueprint filename when saving an existing module', function () {
    $dir = $this->tempDir();
    @mkdir($dir.'/craft/modules', 0777, true);

    file_put_contents($dir.'/craft/modules/custom.yml', Yaml::dump([
        'schema' => 1,
        'module' => 'Project',
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]));

    $repository = repository($dir);

    $repository->saveModule($repository->module('Project'));

    expect(is_file($dir.'/craft/modules/custom.yml'))->toBeTrue()
        ->and(is_file($dir.'/craft/modules/project.yaml'))->toBeFalse();
});
