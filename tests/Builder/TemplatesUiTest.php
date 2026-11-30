<?php

use CraftPanel\Builder\Blueprint\BlueprintRepository;
use CraftPanel\Builder\Livewire\Templates;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    config(['craft.builder.enabled' => true]);

    @mkdir(base_path('craft/modules'), 0777, true);
});

afterEach(function () {
    foreach (['craft/modules/crud.yaml', 'craft/modules/blog.yaml', 'craft/modules/inventory.yaml', 'craft.yaml'] as $relative) {
        $path = base_path($relative);

        if (is_file($path)) {
            @unlink($path);
        }
    }

    if (is_dir(base_path('craft/modules'))) {
        File::deleteDirectory(base_path('craft/modules'));
    }

    @rmdir(base_path('craft'));
});

it('ships three bundled blueprints that pass the validator', function () {
    $repository = app(BlueprintRepository::class);

    foreach (['crud', 'blog', 'inventory'] as $slug) {
        $path = template_fixture_path($slug);

        expect(is_file($path))->toBeTrue();

        $raw = Yaml::parseFile($path);

        expect($raw)->toBeArray()
            ->and($raw['module'])->toBeString()
            ->and($raw['fields'])->toBeArray()
            ->not->toBeEmpty();

        expect(array_map(static fn ($error): string => strval($error), $repository->validate($raw)))->toBe([]);
    }
});

it('lists local templates with descriptions and field previews', function () {
    Livewire::test(Templates::class)
        ->assertSee('Local templates', false)
        ->assertSee('General CRUD', false)
        ->assertSee('Blog post', false)
        ->assertSee('Inventory item', false)
        ->assertSee('Bundled blueprints from the builder package', false)
        ->assertSee('Fields preview', false)
        ->assertSee('slug', false)
        ->assertSee('unit_cost', false);
});

it('imports a template blueprint into craft/modules', function () {
    Livewire::test(Templates::class)
        ->call('use', 'crud')
        ->assertHasNoErrors()
        ->assertSee('wrote craft/modules/crud.yaml', false);

    $path = base_path('craft/modules/crud.yaml');

    expect(is_file($path))->toBeTrue();

    $raw = Yaml::parseFile($path);

    expect($raw['module'])->toBe('Crud')
        ->and(array_column($raw['fields'], 'name'))->toContain('name', 'status', 'quantity', 'notes');
});

it('refuses to overwrite an existing blueprint', function () {
    $path = base_path('craft/modules/crud.yaml');
    $existing = Yaml::dump(['schema' => 1, 'module' => 'Crud', 'fields' => [['name' => 'kept', 'type' => 'string']]]);

    file_put_contents($path, $existing);

    Livewire::test(Templates::class)
        ->call('use', 'crud')
        ->assertHasNoErrors()
        ->assertSee('already exists', false);

    expect(file_get_contents($path))->toBe($existing);
});

it('refuses a template slug that is not bundled', function () {
    Livewire::test(Templates::class)
        ->call('use', '../craft.yaml')
        ->assertHasNoErrors()
        ->assertSee('Unknown template', false);

    expect(is_file(base_path('craft/modules/craft.yaml')))->toBeFalse();
});

it('renders a persistent theme toggle and print styles in the builder layout', function () {
    $this->get(route('craft-builder.modules'))
        ->assertOk()
        ->assertSee('craft-builder-theme-toggle', false)
        ->assertSee('localStorage.getItem(KEY)', false)
        ->assertSee('craft-builder-theme', false)
        ->assertSee('@media print', false)
        ->assertSee(route('craft-builder.assets', ['file' => 'js/builder-editor.js']), false);
});

it('shows the blueprint key reference in project settings', function () {
    $this->get(route('craft-builder.settings'))
        ->assertOk()
        ->assertSee('Blueprint key reference', false)
        ->assertSee('craft-blueprint-keys', false)
        ->assertSee('data-copy=', false)
        ->assertSee('Validation runs on save', false);
});

it('shows the blueprint key reference in the module editor', function () {
    file_put_contents(base_path('craft/modules/project.yaml'), Yaml::dump([
        'schema' => 1,
        'module' => 'Project',
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]));

    $this->get(route('craft-builder.modules.edit', 'project'))
        ->assertOk()
        ->assertSee('Blueprint key reference', false)
        ->assertSee('craft-blueprint-keys', false)
        ->assertSee('Validation runs on save', false);
});

function template_fixture_path(string $slug): string
{
    return dirname(__DIR__, 2).'/packages/ui-builder/resources/templates/'.$slug.'.yaml';
}
