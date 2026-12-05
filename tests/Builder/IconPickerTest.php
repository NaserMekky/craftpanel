<?php

use CraftPanel\Builder\Blueprint\ModuleDraft;
use CraftPanel\Builder\Livewire\ModuleEditor;
use CraftPanel\Builder\Support\BuilderIcons;
use CraftPanel\Builder\Support\FontAwesomeCatalog;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    config(['craft.builder.enabled' => true]);

    @mkdir(base_path('craft/modules'), 0777, true);

    file_put_contents(base_path('craft.yaml'), Yaml::dump([
        'schema' => 1,
        'project' => [
            'name' => 'Icon Picker App',
            'stack' => 'livewire',
            'theme' => 'asil',
            'locales' => ['en'],
            'default_locale' => 'en',
        ],
    ]));

    file_put_contents(base_path('craft/modules/project.yaml'), Yaml::dump([
        'schema' => 1,
        'module' => 'Project',
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]));
});

afterEach(function () {
    foreach (['craft/modules/project.yaml', 'craft.yaml'] as $relative) {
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

it('builds a local icon catalogue from the bundled Font Awesome CSS', function () {
    $catalog = new FontAwesomeCatalog;
    $groups = $catalog->grouped();

    expect($groups['solid'])->not->toBeEmpty()
        ->and($groups['brands'])->not->toBeEmpty()
        ->and($catalog->all())->toHaveCount(count($groups['solid']) + count($groups['regular']) + count($groups['brands']));

    $names = array_column($catalog->all(), 'class');

    expect($names)->toContain('fa-solid fa-house')
        ->toContain('fa-brands fa-github')
        ->toContain('fa-regular fa-heart')
        ->and($catalog->has('fa-solid fa-house'))->toBeTrue()
        ->and($catalog->has('fa-solid fa-not-a-real-icon'))->toBeFalse();
});

it('maps bundled Font Awesome classes back to dependency-free SVG icons', function () {
    expect(BuilderIcons::coreFor('fa-solid fa-house'))->toBe('home')
        ->and(BuilderIcons::coreFor('fa-solid fa-trash-can'))->toBe('trash')
        ->and(BuilderIcons::coreFor('fa-solid fa-horse'))->toBeNull()
        ->and(BuilderIcons::isClass('fa-solid fa-horse'))->toBeTrue()
        ->and(BuilderIcons::isClass('javascript:alert(1)'))->toBeFalse()
        ->and(BuilderIcons::normalize('  fa-solid   fa-horse  '))->toBe('fa-solid fa-horse');
});

it('renders the local picker without any CDN asset', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->assertSee('Choose an icon')
        ->assertSee('data-icon-search', false)
        ->assertSee('data-icon-tile', false)
        ->assertSee('fa-solid fa-house', false)
        ->assertSee('fa-brands fa-github', false)
        ->assertSee('data-icon-modal', false);
});

it('stores the chosen Font Awesome class for both builder and generated panel', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->call('chooseIcon', 'icon', 'fa-solid fa-house')
        ->assertSet('module.navigation.fa_icon', 'fa-solid fa-house')
        ->assertSet('module.navigation.icon', 'fa-solid fa-house')
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['navigation']['fa_icon'])->toBe('fa-solid fa-house')
        ->and($raw['navigation']['icon'])->toBe('fa-solid fa-house');
});

it('stores any selected Font Awesome glyph in the navigation icon key', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->set('module.navigation.parent_icon', 'briefcase')
        ->call('chooseIcon', 'parent_icon', 'fa-solid fa-horse')
        ->assertSet('module.navigation.parent_fa_icon', 'fa-solid fa-horse')
        ->assertSet('module.navigation.parent_icon', 'fa-solid fa-horse')
        ->call('clearIcon', 'parent_icon')
        ->assertSet('module.navigation.parent_fa_icon', null)
        ->assertSet('module.navigation.parent_icon', null);
});

it('rejects a malformed Font Awesome class on save', function () {
    $component = Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->set('module.navigation.fa_icon', 'javascript:alert(1)')
        ->call('save');

    expect($component->get('blueprintErrors'))->not->toBeEmpty()
        ->and(is_file(base_path('craft/modules/project.yaml')))->toBeTrue();
});

it('round-trips builder-only icon classes through the module draft', function () {
    $state = ModuleDraft::toEditorState([
        'module' => 'Project',
        'navigation' => ['icon' => 'folder', 'fa_icon' => 'fa-solid fa-horse'],
    ]);

    expect($state['navigation']['fa_icon'])->toBe('fa-solid fa-horse');

    $raw = ModuleDraft::fromEditorState($state);

    expect($raw['navigation']['fa_icon'])->toBe('fa-solid fa-horse')
        ->and($raw['navigation']['icon'])->toBe('folder');
});
