<?php

use CraftPanel\Builder\Livewire\ModuleEditor;
use CraftPanel\Builder\Livewire\Modules;
use CraftPanel\Builder\Livewire\ProjectSettings;
use CraftPanel\Builder\Livewire\Status;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Symfony\Component\Yaml\Yaml;

function builder_remove_path(string $path): void
{
    if (is_dir($path)) {
        File::deleteDirectory($path);

        return;
    }

    if (is_file($path)) {
        @unlink($path);
    }
}

function write_builder_blueprints(): void
{
    @mkdir(base_path('craft/modules'), 0777, true);

    file_put_contents(base_path('craft.yaml'), Yaml::dump([
        'schema' => 1,
        'project' => [
            'name' => 'Builder App',
            'stack' => 'livewire',
            'theme' => 'asil',
            'locales' => ['en', 'ar'],
            'default_locale' => 'en',
        ],
    ]));

    file_put_contents(base_path('craft/modules/project.yaml'), Yaml::dump([
        'schema' => 1,
        'module' => 'Project',
        'permissions' => ['view', 'create', 'update', 'delete'],
        'fields' => [
            [
                'name' => 'name',
                'type' => 'string',
                'rules' => ['required', 'max:120'],
                'list' => ['show' => true, 'searchable' => true],
                'label' => ['en' => 'Name', 'ar' => 'الاسم'],
            ],
        ],
    ]));

    file_put_contents(base_path('craft/modules/tag.yaml'), Yaml::dump([
        'schema' => 1,
        'module' => 'Tag',
        'fields' => [['name' => 'name', 'type' => 'string']],
    ]));

    file_put_contents(base_path('craft/modules/task.yaml'), Yaml::dump([
        'schema' => 1,
        'module' => 'Task',
        'fields' => [['name' => 'title', 'type' => 'string']],
    ]));
}

beforeEach(function () {
    config(['craft.builder.enabled' => true]);

    write_builder_blueprints();
});

afterEach(function () {
    $manifestPath = base_path('.craft/manifest.json');

    if (is_file($manifestPath)) {
        $manifest = json_decode((string) file_get_contents($manifestPath), true) ?: [];

        foreach (array_keys($manifest['files'] ?? []) as $path) {
            foreach ([base_path($path), base_path($path).'.bak'] as $target) {
                if (is_file($target)) {
                    @unlink($target);
                }
            }
        }
    }

    foreach ([
        'craft.yaml',
        'craft',
        '.craft',
        'app/Enums',
        'app/Livewire',
        'app/Policies',
        'app/Http/Requests',
        'database/factories',
        'database/seeders/CraftPermissionsSeeder.php',
        'resources/views/craft',
        'resources/views/livewire',
        'public/vendor/craft',
        'routes/craft',
        'tests/Feature/Craft',
        'tests/Craft',
        'lang/en/craft',
        'lang/ar',
    ] as $relative) {
        builder_remove_path(base_path($relative));
    }

    foreach ([
        'database/migrations', 'database/seeders', 'routes', 'tests/Feature',
        'tests', 'lang/en', 'lang', 'app/Http', 'app',
    ] as $relative) {
        @rmdir(base_path($relative));
    }
});

it('renders the builder dashboard', function () {
    $this->get('/craft-builder')
        ->assertOk()
        ->assertSee('Blueprints')
        ->assertSee('Project')
        ->assertSee('Tag');
});

it('renders the diagnostics screen with the active theme and fix locations', function () {
    @mkdir(base_path('resources/css'), 0777, true);
    copy(
        dirname(__DIR__, 2).'/packages/themes/resources/asil/css/craft.css',
        base_path('resources/css/craft.css'),
    );

    $this->get(route('craft-builder.status'))
        ->assertOk()
        ->assertSee('Status &amp; diagnostics', false)
        ->assertSee('Checks &amp; conflicts', false)
        ->assertSee('active: asil')
        ->assertSee('TERMINAL')
        ->assertSee('php artisan storage:link', false);
});

it('refreshes diagnostics from the blueprint and published files', function () {
    @mkdir(base_path('resources/css'), 0777, true);
    copy(
        dirname(__DIR__, 2).'/packages/themes/resources/asil/css/craft.css',
        base_path('resources/css/craft.css'),
    );

    Livewire::test(Status::class)
        ->assertSet('report.settings.stack', 'livewire')
        ->assertSet('report.published.theme.detected', 'asil')
        ->assertSet('report.status_available', true)
        ->call('refresh')
        ->assertSet('report.published.theme.detected', 'asil')
        ->assertHasNoErrors();
});

it('serves the bundled Font Awesome assets locally', function () {
    $css = $this->get(route('craft-builder.assets', 'css/all.min.css'))
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=utf-8');

    expect($css->baseResponse->getFile()->getFilename())->toBe('all.min.css');

    $font = $this->get(route('craft-builder.assets', 'webfonts/fa-solid-900.woff2'))
        ->assertOk()
        ->assertHeader('content-type', 'font/woff2');

    expect($font->baseResponse->getFile()->getFilename())->toBe('fa-solid-900.woff2');

    $this->get(route('craft-builder.assets', '../craft.yaml'))->assertNotFound();
});

it('uses Font Awesome for the builder chrome only', function () {
    $this->get('/craft-builder')
        ->assertOk()
        ->assertSee(route('craft-builder.assets', 'css/all.min.css'), false)
        ->assertSee('fa-solid fa-cubes', false)
        ->assertSee('fa-solid fa-plus', false);
});

it('returns 404 when the builder is disabled', function () {
    config(['craft.builder.enabled' => false]);

    $this->get('/craft-builder')->assertNotFound();
});

it('creates a module blueprint from the dashboard', function () {
    Livewire::test(Modules::class)
        ->set('newModule', 'Invoice')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect(route('craft-builder.modules.edit', 'invoice'));

    expect(is_file(base_path('craft/modules/invoice.yaml')))->toBeTrue();

    $raw = Yaml::parseFile(base_path('craft/modules/invoice.yaml'));

    expect($raw['module'])->toBe('Invoice')
        ->and($raw['fields'][0]['name'])->toBe('name')
        ->and($raw['fields'][0]['label'])->toHaveKeys(['en', 'ar']);
});

it('rejects invalid module names', function () {
    $before = glob(base_path('craft/modules/*.yaml')) ?: [];

    Livewire::test(Modules::class)
        ->set('newModule', '!!!')
        ->call('create')
        ->assertHasErrors('newModule');

    expect(glob(base_path('craft/modules/*.yaml')) ?: [])->toBe($before);
});

it('edits a module and writes canonical YAML', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->assertSet('original', 'Project')
        ->assertSee('YAML preview')
        ->set('module.fields.0.name', 'title')
        ->set('module.fields.0.rules', 'required, max:80')
        ->set('module.fields.0.searchable', true)
        ->call('save')
        ->assertSet('blueprintErrors', [])
        ->assertSee('Saved craft/modules/project.yaml');

    $contents = (string) file_get_contents(base_path('craft/modules/project.yaml'));

    expect($contents)
        ->toContain('name: title')
        ->toContain("rules: [required, 'max:80']")
        ->toContain('searchable: true');
});

it('refuses to save an invalid blueprint', function () {
    $before = (string) file_get_contents(base_path('craft/modules/project.yaml'));

    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->set('module.fields.0.type', 'not-a-type')
        ->call('save')
        ->assertSet('blueprintErrors', fn (array $errors): bool => $errors !== []);

    expect(file_get_contents(base_path('craft/modules/project.yaml')))->toBe($before);
});

it('adds fields to a module', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->call('addField')
        ->set('module.fields.1.name', 'budget')
        ->set('module.fields.1.type', 'currency')
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['fields'][1]['name'])->toBe('budget')
        ->and($raw['fields'][1]['type'])->toBe('currency');
});

it('adds relations and pivot columns', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->call('addRelation')
        ->set('module.relations.0.type', 'belongsToMany')
        ->set('module.relations.0.related', 'Tag')
        ->call('addPivotField', 0)
        ->set('module.relations.0.pivot.0.name', 'note')
        ->set('module.relations.0.pivot.0.type', 'string')
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['relations'][0])
        ->toMatchArray(['type' => 'belongsToMany', 'related' => 'Tag'])
        ->and($raw['relations'][0]['pivot']['fields'][0]['name'])->toBe('note');
});

it('round-trips through and morph relation settings', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->call('addRelation')
        ->set('module.relations.0.type', 'hasManyThrough')
        ->set('module.relations.0.related', 'Task')
        ->set('module.relations.0.through', 'Tag')
        ->call('addRelation')
        ->set('module.relations.1.type', 'morphToMany')
        ->set('module.relations.1.related', 'Tag')
        ->set('module.relations.1.name', 'taggable')
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['relations'][0])
        ->toMatchArray(['type' => 'hasManyThrough', 'related' => 'Task', 'through' => 'Tag'])
        ->and($raw['relations'][1])
        ->toMatchArray(['type' => 'morphToMany', 'related' => 'Tag', 'name' => 'taggable']);
});

it('round-trips unique fields and form hints', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->set('module.fields.0.unique', true)
        ->set('module.fields.0.help', 'Shown on invoices')
        ->set('module.fields.0.placeholder', 'ACME')
        ->set('module.fields.0.rows', '7')
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['fields'][0]['unique'])->toBeTrue()
        ->and($raw['fields'][0]['form'])->toBe([
            'help' => 'Shown on invoices',
            'placeholder' => 'ACME',
            'rows' => 7,
        ]);
});

it('preserves image conversions the editor does not expose', function () {
    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));
    $raw['fields'][] = [
        'name' => 'cover',
        'type' => 'image',
        'conversions' => ['thumb' => ['width' => 320, 'height' => 240]],
    ];

    file_put_contents(base_path('craft/modules/project.yaml'), Yaml::dump($raw));

    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $saved = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($saved['fields'][1]['conversions'])->toBe([
        'thumb' => ['width' => 320, 'height' => 240],
    ]);
});

it('renames a module and moves its blueprint file', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->set('module.module', 'Invoice')
        ->call('save')
        ->assertSet('blueprintErrors', [])
        ->assertSet('original', 'Invoice');

    expect(is_file(base_path('craft/modules/invoice.yaml')))->toBeTrue()
        ->and(is_file(base_path('craft/modules/project.yaml')))->toBeFalse()
        ->and(Yaml::parseFile(base_path('craft/modules/invoice.yaml'))['module'])->toBe('Invoice');
});

it('adds the restore permission when soft deletes are enabled', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->set('module.softDeletes', true)
        ->assertSet('module.permissions', fn (array $permissions): bool => in_array('restore', $permissions, true))
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['softDeletes'])->toBeTrue()
        ->and($raw['permissions'])->toContain('restore');
});

it('saves navigation icons and parent groups', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->assertSet('module.navigation.parent', '')
        ->set('module.navigation.parent', 'Work')
        ->set('module.navigation.icon', 'folder')
        ->set('module.navigation.parent_icon', 'briefcase')
        ->set('module.navigation.order', '3')
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['navigation'])->toBe([
        'parent' => 'Work',
        'icon' => 'folder',
        'parent_icon' => 'briefcase',
        'order' => 3,
    ]);
});

it('creates a new parent group from the editor', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->set('module.navigation.parent', '__new')
        ->set('newParent', 'Workspace')
        ->call('useNewParent')
        ->assertSet('module.navigation.parent', 'Workspace')
        ->call('save')
        ->assertSet('blueprintErrors', []);

    expect(Yaml::parseFile(base_path('craft/modules/project.yaml'))['navigation']['parent'])->toBe('Workspace');
});

it('round-trips quickCreate on a belongsTo relation', function () {
    Livewire::test(ModuleEditor::class, ['name' => 'project'])
        ->call('addRelation')
        ->set('module.relations.0.type', 'belongsTo')
        ->set('module.relations.0.related', 'Tag')
        ->set('module.relations.0.display', 'name')
        ->set('module.relations.0.quickCreate', true)
        ->call('save')
        ->assertSet('blueprintErrors', []);

    $raw = Yaml::parseFile(base_path('craft/modules/project.yaml'));

    expect($raw['relations'][0])->toMatchArray([
        'type' => 'belongsTo',
        'related' => 'Tag',
        'quickCreate' => true,
    ]);
});

it('deletes a module blueprint from the dashboard', function () {
    Livewire::test(Modules::class)
        ->call('delete', 'Tag')
        ->assertSee('Deleted Tag and its generated files, sidebar links, permissions and database table');

    expect(is_file(base_path('craft/modules/tag.yaml')))->toBeFalse();
});

it('saves project settings to craft.yaml', function () {
    Livewire::test(ProjectSettings::class)
        ->assertSet('project.name', 'Builder App')
        ->set('project.name', 'CraftFlow')
        ->set('project.locales', 'en, ar, fr')
        ->set('project.default_locale', 'ar')
        ->call('save')
        ->assertHasNoErrors();

    $parsed = Yaml::parseFile(base_path('craft.yaml'));

    expect($parsed['project']['name'])->toBe('CraftFlow')
        ->and($parsed['project']['locales'])->toBe(['en', 'ar', 'fr'])
        ->and($parsed['project']['default_locale'])->toBe('ar');
});

it('preserves project keys the settings form does not edit', function () {
    $raw = Yaml::parseFile(base_path('craft.yaml'));

    $raw['project']['reports'] = [[
        'name' => 'projects_by_name',
        'module' => 'Project',
        'group_by' => 'name',
        'aggregate' => 'count',
    ]];

    file_put_contents(base_path('craft.yaml'), Yaml::dump($raw));

    Livewire::test(ProjectSettings::class)
        ->set('project.name', 'CraftFlow')
        ->call('save')
        ->assertHasNoErrors();

    $parsed = Yaml::parseFile(base_path('craft.yaml'));

    expect($parsed['project']['name'])->toBe('CraftFlow')
        ->and($parsed['project']['reports'])->toHaveCount(1)
        ->and($parsed['project']['reports'][0]['name'])->toBe('projects_by_name');
});

it('toggles the opt-in table engine from the project settings form', function () {
    $raw = Yaml::parseFile(base_path('craft.yaml'));
    $raw['project']['tables'] = ['engine' => 'builtin', 'page_length' => 10];
    file_put_contents(base_path('craft.yaml'), Yaml::dump($raw));

    Livewire::test(ProjectSettings::class)
        ->assertSet('project.tables_engine', 'builtin')
        ->set('project.tables_engine', 'datatables')
        ->call('save')
        ->assertHasNoErrors();

    $parsed = Yaml::parseFile(base_path('craft.yaml'));

    expect($parsed['project']['tables'])->toBe(['engine' => 'datatables', 'page_length' => 10]);
});

it('rejects a default locale that is not listed', function () {
    Livewire::test(ProjectSettings::class)
        ->set('project.locales', 'en')
        ->set('project.default_locale', 'ar')
        ->call('save')
        ->assertHasErrors('project.default_locale');

    expect(Yaml::parseFile(base_path('craft.yaml'))['project']['name'])->toBe('Builder App');
});

it('validates the blueprints from the dashboard', function () {
    Livewire::test(Modules::class)
        ->call('validateBlueprints')
        ->assertSet('blueprintErrors', [])
        ->assertSee('All blueprints are valid.');
});

it('generates the panel from the dashboard', function () {
    Livewire::test(Modules::class)
        ->call('generate')
        ->assertSet('generated', true)
        ->assertSet('blueprintErrors', []);

    expect(is_file(base_path('app/Models/Project.php')))->toBeTrue()
        ->and(is_file(base_path('routes/craft/projects.php')))->toBeTrue();
});

it('syncs the database from the dashboard', function () {
    Livewire::test(Modules::class)
        ->call('syncDatabase')
        ->assertSet('generated', true)
        ->assertSee('Database schema synced with the blueprints.');

    expect(Schema::hasTable('projects'))->toBeTrue()
        ->and(Schema::hasTable('tags'))->toBeTrue();
});

it('prints the builder URL from craft:ui', function () {
    $this->artisan('craft:ui')
        ->expectsOutputToContain('http://127.0.0.1:8000/craft-builder')
        ->assertExitCode(0);
});

it('explains how to enable the builder when it is disabled', function () {
    config(['craft.builder.enabled' => false]);

    $this->artisan('craft:ui')
        ->expectsOutputToContain('CRAFT_BUILDER_ENABLED=true')
        ->assertExitCode(0);
});
