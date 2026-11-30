<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Command-level tests run real artisan commands against the testbench
 * skeleton, so every test must leave the skeleton exactly as it found it.
 */
beforeEach(function () {
    // Snapshot the two skeleton files craft:install is allowed to patch.
    $this->providersBackup = is_file(base_path('bootstrap/providers.php'))
        ? file_get_contents(base_path('bootstrap/providers.php'))
        : null;
    $this->userBackup = is_file(base_path('app/Models/User.php'))
        ? file_get_contents(base_path('app/Models/User.php'))
        : null;
    $this->viteBackup = is_file(base_path('vite.config.js'))
        ? file_get_contents(base_path('vite.config.js'))
        : null;
    $this->packageBackup = is_file(base_path('package.json'))
        ? file_get_contents(base_path('package.json'))
        : null;
    $this->appCssBackup = is_file(base_path('resources/css/app.css'))
        ? file_get_contents(base_path('resources/css/app.css'))
        : null;
    $this->postcssBackup = is_file(base_path('postcss.config.js'))
        ? file_get_contents(base_path('postcss.config.js'))
        : null;

    // A fresh blueprint to generate from.
    $this->writeProjectConfig(base_path(), ['name' => 'Command App']);
    $this->writeModule(base_path(), 'project.yaml', $this->baseModule('Project', [
        'fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required', 'max:120']],
            ['name' => 'code', 'type' => 'string', 'nullable' => true, 'rules' => ['max:30']],
            ['name' => 'status', 'type' => 'enum', 'options' => ['draft', 'done'], 'rules' => ['required']],
        ],
    ]));
    $this->writeModule(base_path(), 'tag.yaml', $this->baseModule('Tag'));
});

afterEach(function () {
    // 1. Remove every generated file listed in the manifest (+ .bak).
    $manifestPath = base_path('.craft/manifest.json');

    if (is_file($manifestPath)) {
        $manifest = json_decode((string) file_get_contents($manifestPath), true) ?: [];

        foreach (array_keys($manifest['files'] ?? []) as $path) {
            foreach ([base_path($path), base_path($path.'.bak')] as $target) {
                if (is_file($target)) {
                    @unlink($target);
                }
            }
        }
    }

    // 2. Remove non-generated / installed paths the commands may own.
    foreach ([
        'craft.yaml',
        'craft',
        '.craft',
        'app/Providers/CraftPanelServiceProvider.php',
        'app/Enums',
        'app/Livewire',
        'app/Policies',
        'database/seeders/CraftPermissionsSeeder.php',
        'database/factories',
        'resources/views/craft',
        'resources/views/livewire',
        'resources/css/craft.css',
        'resources/js/craft.js',
        'public/vendor/craft',
        'routes/craft',
        'routes/api-craft',
        'tests/Feature/Craft',
        'tests/Craft',
        'lang/en/craft',
        'lang/ar',
    ] as $relative) {
        craft_remove_path(base_path($relative));
    }

    foreach (['lang/en', 'lang', 'database/seeders', 'database/migrations', 'tests/Feature', 'app/Http/Requests'] as $maybeEmpty) {
        @rmdir(base_path($maybeEmpty));
    }

    // 3. Restore the patched skeleton files.
    if ($this->providersBackup !== null) {
        file_put_contents(base_path('bootstrap/providers.php'), $this->providersBackup);
    }

    if ($this->userBackup !== null) {
        file_put_contents(base_path('app/Models/User.php'), $this->userBackup);
    } elseif (is_file(base_path('app/Models/User.php'))) {
        @unlink(base_path('app/Models/User.php'));
    }

    if ($this->viteBackup !== null) {
        file_put_contents(base_path('vite.config.js'), $this->viteBackup);
    } elseif (is_file(base_path('vite.config.js'))) {
        @unlink(base_path('vite.config.js'));
    }

    if ($this->packageBackup !== null) {
        file_put_contents(base_path('package.json'), $this->packageBackup);
    } elseif (is_file(base_path('package.json'))) {
        @unlink(base_path('package.json'));
    }

    if ($this->appCssBackup !== null) {
        file_put_contents(base_path('resources/css/app.css'), $this->appCssBackup);
    } elseif (is_file(base_path('resources/css/app.css'))) {
        @unlink(base_path('resources/css/app.css'));
    }

    if ($this->postcssBackup !== null) {
        file_put_contents(base_path('postcss.config.js'), $this->postcssBackup);
    } elseif (is_file(base_path('postcss.config.js'))) {
        @unlink(base_path('postcss.config.js'));
    }

    @rmdir(base_path('app/Models'));
});

it('validates healthy blueprints', function () {
    $this->artisan('craft:validate')
        ->expectsOutputToContain('Blueprints are valid')
        ->assertExitCode(0);
});

it('reports friendly validation failures', function () {
    $this->writeModule(base_path(), 'broken.yaml', $this->baseModule('Broken', [
        'fields' => [['name' => 'mood', 'type' => 'vibe']],
    ]));

    $this->artisan('craft:validate')
        ->expectsOutputToContain('unknown type [vibe]')
        ->assertExitCode(1);
});

it('creates a blueprint via craft:make and generates it immediately', function () {
    $this->artisan('craft:make', [
        'module' => 'Task',
        '--fields' => 'title:string, priority:enum?options=low|high',
    ])->assertExitCode(0);

    $blueprint = (string) file_get_contents(base_path('craft/modules/task.yaml'));

    expect($blueprint)
        ->toContain('module: Task')
        ->toContain('{name: title, type: string')
        ->toContain('type: enum')
        ->toContain('options: [low, high]')
        ->and(is_file(base_path('app/Models/Task.php')))->toBeTrue()
        ->and(is_file(base_path('app/Enums/TaskPriority.php')))->toBeTrue()
        ->and(is_file(base_path('app/Livewire/Tasks/Table.php')))->toBeTrue()
        ->and(is_file(base_path('routes/craft/tasks.php')))->toBeTrue();
});

it('refuses to overwrite an existing blueprint via craft:make', function () {
    $this->artisan('craft:make', ['module' => 'Project'])
        ->expectsOutputToContain('already exists')
        ->assertExitCode(1);
});

it('rejects invalid module names via craft:make', function () {
    $this->artisan('craft:make', ['module' => '123'])
        ->expectsOutputToContain('not a valid StudlyCase')
        ->assertExitCode(1);
});

it('generates every module file plus the manifest', function () {
    $this->artisan('craft:generate')
        ->expectsOutputToContain('0 conflicts')
        ->assertExitCode(0);

    expect(is_file(base_path('app/Models/Project.php')))->toBeTrue()
        ->and(is_file(base_path('app/Enums/ProjectStatus.php')))->toBeTrue()
        ->and(is_file(base_path('app/Policies/TagPolicy.php')))->toBeTrue()
        ->and(is_file(base_path('routes/craft/projects.php')))->toBeTrue()
        ->and(is_file(base_path('lang/en/craft/global.php')))->toBeTrue()
        ->and(is_file(base_path('tests/Craft/CraftTestSupport.php')))->toBeTrue()
        ->and(is_file(base_path('.craft/manifest.json')))->toBeTrue();

    $manifest = json_decode((string) file_get_contents(base_path('.craft/manifest.json')), true);

    expect($manifest['stack'])->toBe('livewire')
        ->and(array_keys($manifest['files']))->toContain('app/Models/Project.php');
});

it('generates a single module when given its name', function () {
    $this->artisan('craft:generate', ['module' => 'tag'])->assertExitCode(0);

    expect(is_file(base_path('app/Models/Tag.php')))->toBeTrue()
        ->and(is_file(base_path('app/Models/Project.php')))->toBeFalse();
});

it('writes nothing on dry runs', function () {
    $this->artisan('craft:generate', ['--dry-run' => true])
        ->expectsOutputToContain('Dry run')
        ->assertExitCode(0);

    expect(is_file(base_path('app/Models/Project.php')))->toBeFalse()
        ->and(is_file(base_path('.craft/manifest.json')))->toBeFalse();
});

it('regenerates idempotently instead of creating duplicates', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    $before = json_decode((string) file_get_contents(base_path('.craft/manifest.json')), true)['files'];
    $modelBefore = file_get_contents(base_path('app/Models/Project.php'));

    // A zero exit code means the command found no conflicts; it returns
    // FAILURE as soon as any generated file was modified by hand.
    $this->artisan('craft:generate')
        ->expectsOutputToContain('0 created')
        ->assertExitCode(0);

    $after = json_decode((string) file_get_contents(base_path('.craft/manifest.json')), true)['files'];

    expect(array_keys($after))->toBe(array_keys($before))
        ->and(file_get_contents(base_path('app/Models/Project.php')))->toBe($modelBefore);
});

it('fails loudly when a generated file was hand-edited, and --force recovers', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    file_put_contents(base_path('app/Models/Project.php'), '<?php // hand-edited');

    $this->artisan('craft:generate')
        ->expectsOutputToContain('1 conflicts')
        ->assertExitCode(1);

    // The hand edit survived untouched.
    expect(file_get_contents(base_path('app/Models/Project.php')))->toBe('<?php // hand-edited');

    $this->artisan('craft:generate', ['--force' => true])
        ->expectsOutputToContain('0 conflicts')
        ->assertExitCode(0);

    expect(file_get_contents(base_path('app/Models/Project.php')))->not->toBe('<?php // hand-edited')
        ->and(is_file(base_path('app/Models/Project.php.bak')))->toBeTrue()
        ->and(file_get_contents(base_path('app/Models/Project.php.bak')))->toBe('<?php // hand-edited');
});

it('fails when the configured stack is not installed', function () {
    $this->writeProjectConfig(base_path(), ['stack' => 'bogus']);

    $this->artisan('craft:generate')
        ->expectsOutputToContain('Stack [bogus] is not installed')
        ->assertExitCode(1);
});

it('reports a clean panel status', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    $this->artisan('craft:status')
        ->expectsOutputToContain('Everything is up to date.')
        ->expectsOutputToContain('Checks (what is actually active)')
        ->assertExitCode(0);
});

it('detects manual edits and pending blueprint changes', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    $model = base_path('app/Models/Project.php');
    file_put_contents($model, file_get_contents($model)."\n// hand edit\n");

    $this->writeModule(base_path(), 'project.yaml', $this->baseModule('Project', [
        'fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required', 'max:120']],
            ['name' => 'code', 'type' => 'string', 'nullable' => true, 'rules' => ['max:30']],
            ['name' => 'status', 'type' => 'enum', 'options' => ['draft', 'done'], 'rules' => ['required']],
            ['name' => 'notes', 'type' => 'text', 'nullable' => true],
        ],
    ]));

    $this->artisan('craft:status')
        ->expectsOutputToContain('Manual edits (conflicts)')
        ->expectsOutputToContain('app/Models/Project.php')
        ->expectsOutputToContain('Pending blueprint changes')
        ->assertExitCode(0);
});

it('flags files from removed modules as orphans', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    unlink(base_path('craft/modules/tag.yaml'));

    $this->artisan('craft:status')
        ->expectsOutputToContain('Orphaned files')
        ->expectsOutputToContain('app/Models/Tag.php')
        ->assertExitCode(0);
});

it('reports status as json', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    Artisan::call('craft:status', ['--json' => true]);

    $json = json_decode(Artisan::output(), true);

    expect($json)->toBeArray()
        ->and($json['stack'])->toBe('livewire')
        ->and($json['generated_stack'])->toBe('livewire')
        ->and($json['tracked_files'])->toBeGreaterThan(0)
        ->and($json['conflicts'])->toBe([])
        ->and($json['pending'])->toBe([])
        ->and($json['missing'])->toBe([])
        ->and($json['orphans'])->toBe([])
        ->and($json['modules'])->toHaveCount(2)
        ->and(array_column($json['modules'], 'status'))->each->toBe('clean');
});

it('exposes diagnostics and checks in status json', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    Artisan::call('craft:status', ['--json' => true]);
    $json = json_decode(Artisan::output(), true);

    expect($json)->toHaveKey('diagnostics')
        ->and($json['diagnostics']['settings']['stack'])->toBe('livewire')
        ->and($json['diagnostics']['settings']['tables_engine'])->toBe('builtin')
        ->and($json['diagnostics']['installed_stacks'])->toContain('livewire')
        ->and($json['diagnostics']['checks'])->not->toBeEmpty();

    $ids = array_column($json['diagnostics']['checks'], 'id');

    expect($ids)->toContain(
        'stack-installed',
        'theme-active',
        'panel-provider',
        'blueprint-conflicts',
        'blueprint-missing',
        'blueprint-pending',
        'blueprint-orphans',
    );

    foreach ($json['diagnostics']['checks'] as $check) {
        expect($check)->toHaveKeys(['id', 'label', 'expected', 'actual', 'ok', 'severity', 'fix', 'where']);
    }
});

it('detects a published theme that differs from craft.yaml', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    @mkdir(base_path('resources/css'), 0777, true);
    copy(
        dirname(__DIR__, 2).'/packages/themes/resources/asil/css/craft.css',
        base_path('resources/css/craft.css'),
    );

    $this->writeProjectConfig(base_path(), ['name' => 'Command App', 'theme' => 'adminlte4']);

    Artisan::call('craft:status', ['--json' => true]);
    $json = json_decode(Artisan::output(), true);
    $theme = $json['diagnostics']['published']['theme'];

    expect($theme['detected'])->toBe('asil')
        ->and($theme['matches'])->toBeFalse()
        ->and($theme['evidence'])->toContain('css matches bundled asil');

    $check = collect($json['diagnostics']['checks'])->firstWhere('id', 'theme-active');

    expect($check['ok'])->toBeFalse()
        ->and($check['actual'])->toBe('asil')
        ->and($check['fix'])->toContain('--theme=adminlte4 --force')
        ->and($check['where'])->toBe('terminal');
});

it('previews the plan via craft:diff', function () {
    $this->artisan('craft:diff')
        ->expectsOutputToContain('app/Models/Project.php')
        ->assertExitCode(0);
});

it('rolls back one module while leaving others intact', function () {
    $this->artisan('craft:generate')->assertExitCode(0);

    $this->artisan('craft:rollback', ['module' => 'project'])
        ->assertExitCode(0);

    expect(is_file(base_path('app/Models/Project.php')))->toBeFalse()
        ->and(is_file(base_path('app/Models/Project.php.bak')))->toBeTrue()
        ->and(is_file(base_path('app/Models/Tag.php')))->toBeTrue()
        ->and(is_file(base_path('lang/en/craft/global.php')))->toBeTrue(); // project-level file survives

    $manifest = json_decode((string) file_get_contents(base_path('.craft/manifest.json')), true);

    expect(array_keys($manifest['files']))->not->toContain('app/Models/Project.php')
        ->and(array_keys($manifest['files']))->toContain('app/Models/Tag.php');
});

it('rolls back multi-word modules using the manifest tag', function () {
    $this->writeModule(base_path(), 'blog_post.yaml', $this->baseModule('BlogPost'));

    $this->artisan('craft:generate')->assertExitCode(0);

    $this->artisan('craft:rollback', ['module' => 'blog-post'])
        ->assertExitCode(0)
        ->expectsOutputToContain('app/Models/BlogPost.php');

    expect(is_file(base_path('app/Models/BlogPost.php')))->toBeFalse()
        ->and(is_file(base_path('app/Models/BlogPost.php.bak')))->toBeTrue()
        ->and(is_file(base_path('app/Models/Project.php')))->toBeTrue();
});

it('deletes a module blueprint, generated files, links, permissions and table', function () {
    $this->writeProjectConfig(base_path(), [
        'name' => 'Command App',
        'reports' => [[
            'name' => 'tags_by_title',
            'module' => 'Tag',
            'type' => 'bar',
            'group_by' => 'title',
            'aggregate' => 'count',
            'label' => ['en' => 'Tags by title'],
        ]],
        'calendar' => ['sources' => [[
            'module' => 'Tag',
            'date_field' => 'created_at',
            'title_field' => 'title',
            'label' => ['en' => 'Tag dates'],
        ]]],
    ]);

    $this->artisan('craft:generate')->assertExitCode(0);

    Schema::create('projects', function (Blueprint $table): void {
        $table->id();
    });
    Schema::create('tags', function (Blueprint $table): void {
        $table->id();
    });
    Schema::create('permissions', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('model_has_permissions', function (Blueprint $table): void {
        $table->unsignedBigInteger('permission_id');
        $table->string('model_type');
        $table->unsignedBigInteger('model_id');
    });
    Schema::create('role_has_permissions', function (Blueprint $table): void {
        $table->unsignedBigInteger('permission_id');
        $table->unsignedBigInteger('role_id');
    });

    $tagPermission = DB::table('permissions')->insertGetId(['name' => 'tag.view']);
    $projectPermission = DB::table('permissions')->insertGetId(['name' => 'project.view']);

    DB::table('model_has_permissions')->insert([
        'permission_id' => $tagPermission,
        'model_type' => 'App\Models\User',
        'model_id' => 1,
    ]);
    DB::table('role_has_permissions')->insert([
        'permission_id' => $tagPermission,
        'role_id' => 1,
    ]);

    file_put_contents(base_path('app/Models/Tag.php.bak'), 'hand backup');

    $this->artisan('craft:delete-module', ['module' => 'tag', '--force' => true])
        ->assertExitCode(0);

    $manifest = json_decode((string) file_get_contents(base_path('.craft/manifest.json')), true);
    $seeder = (string) file_get_contents(base_path('database/seeders/CraftPermissionsSeeder.php'));
    $navigation = (string) file_get_contents(base_path('resources/views/craft/navigation.blade.php'));
    $craftYaml = (string) file_get_contents(base_path('craft.yaml'));

    expect(is_file(base_path('craft/modules/tag.yaml')))->toBeFalse()
        ->and(is_file(base_path('app/Models/Tag.php')))->toBeFalse()
        ->and(is_file(base_path('app/Models/Tag.php.bak')))->toBeFalse()
        ->and(is_file(base_path('routes/craft/tags.php')))->toBeFalse()
        ->and(is_file(base_path('app/Models/Project.php')))->toBeTrue()
        ->and(is_file(base_path('lang/en/craft/global.php')))->toBeTrue()
        ->and(is_file(base_path('database/seeders/CraftPermissionsSeeder.php')))->toBeTrue()
        ->and(array_keys($manifest['files']))->not->toContain('app/Models/Tag.php')
        ->and(array_keys($manifest['files']))->toContain('app/Models/Project.php')
        ->and($seeder)->not->toContain('tag.view')
        ->and($seeder)->toContain('project.view')
        ->and($navigation)->not->toContain('craft.tags.index')
        ->and($navigation)->toContain('craft.projects.index')
        ->and($craftYaml)->not->toContain('module: Tag')
        ->and(Schema::hasTable('tags'))->toBeFalse()
        ->and(Schema::hasTable('projects'))->toBeTrue()
        ->and(DB::table('permissions')->pluck('name')->all())->toBe(['project.view'])
        ->and(DB::table('model_has_permissions')->count())->toBe(0)
        ->and(DB::table('role_has_permissions')->count())->toBe(0);
});

it('cleans migration records and dependent tables when deleting a module', function () {
    $this->writeModule(base_path(), 'project.yaml', $this->baseModule('Project', [
        'fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'code', 'type' => 'string', 'nullable' => true],
        ],
        'relations' => [
            ['type' => 'belongsTo', 'related' => 'Tag', 'display' => 'title'],
        ],
    ]));

    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    $tagId = DB::table('tags')->insertGetId(['title' => 'Important']);
    DB::table('projects')->insert([
        'name' => 'Keep me',
        'code' => 'keep',
        'tag_id' => $tagId,
    ]);

    expect(DB::table('migrations')->where('migration', 'like', '%create_tags_table')->count())->toBe(1);

    $this->artisan('craft:delete-module', ['module' => 'tag', '--force' => true])
        ->assertExitCode(0);

    $projectYaml = (string) file_get_contents(base_path('craft/modules/project.yaml'));
    $model = (string) file_get_contents(base_path('app/Models/Project.php'));

    expect(Schema::hasTable('tags'))->toBeFalse()
        ->and(Schema::hasColumn('projects', 'tag_id'))->toBeFalse()
        ->and(DB::table('projects')->pluck('name')->all())->toBe(['Keep me'])
        ->and(DB::table('migrations')->where('migration', 'like', '%create_tags_table')->count())->toBe(0)
        ->and(DB::table('migrations')->where('migration', 'like', '%create_projects_table')->count())->toBe(1)
        ->and($projectYaml)->not->toContain('related: Tag')
        ->and($model)->not->toContain('function tag(');
});

it('rebuilds tables from edited blueprints while preserving common rows', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    $id = DB::table('projects')->insertGetId([
        'name' => 'Existing project',
        'code' => 'old',
        'status' => 'draft',
    ]);

    $this->writeModule(base_path(), 'project.yaml', $this->baseModule('Project', [
        'fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required', 'max:120']],
            ['name' => 'code', 'type' => 'string', 'nullable' => true, 'rules' => ['max:30']],
            ['name' => 'status', 'type' => 'enum', 'options' => ['draft', 'done'], 'rules' => ['required']],
            ['name' => 'priority', 'type' => 'integer', 'nullable' => true],
        ],
    ]));

    $this->artisan('craft:schema', ['--force' => true])
        ->assertExitCode(0)
        ->expectsOutputToContain('cleared caches')
        ->expectsOutputToContain('Craft schema is in sync with the blueprints.');

    expect(Schema::hasColumn('projects', 'priority'))->toBeTrue()
        ->and(DB::table('projects')->where('id', $id)->value('name'))->toBe('Existing project')
        ->and(DB::table('migrations')->where('migration', 'like', '%create_projects_table')->count())->toBe(1);
});

it('drops orphan migrations when a table is renamed in the blueprint', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    $oldMigration = null;

    foreach (glob(base_path('database/migrations/*_create_projects_table.php')) ?: [] as $file) {
        $oldMigration = basename($file);
    }

    expect($oldMigration)->not->toBeNull();

    $this->writeModule(base_path(), 'project.yaml', $this->baseModule('Project', [
        'table' => 'projects_v2',
        'fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'code', 'type' => 'string', 'nullable' => true],
            ['name' => 'status', 'type' => 'enum', 'options' => ['draft', 'done'], 'rules' => ['required']],
        ],
    ]));

    $this->artisan('craft:schema', ['--force' => true])->assertExitCode(0);

    $manifest = json_decode((string) file_get_contents(base_path('.craft/manifest.json')), true);

    expect(Schema::hasTable('projects'))->toBeFalse()
        ->and(Schema::hasTable('projects_v2'))->toBeTrue()
        ->and(is_file(base_path('database/migrations/'.$oldMigration)))->toBeFalse()
        ->and(array_keys($manifest['files']))->not->toContain('database/migrations/'.$oldMigration)
        ->and(DB::table('migrations')->where('migration', $oldMigration)->count())->toBe(0);
});

it('drops craft tables and their migration records on demand', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    expect(Schema::hasTable('tags'))->toBeTrue()
        ->and(DB::table('migrations')->where('migration', 'like', '%create_tags_table')->count())->toBe(1);

    $this->artisan('craft:schema', ['module' => 'tag', '--drop-only' => true, '--force' => true])
        ->assertExitCode(0)
        ->expectsOutputToContain('Craft tables dropped.');

    expect(Schema::hasTable('tags'))->toBeFalse()
        ->and(Schema::hasTable('projects'))->toBeTrue()
        ->and(DB::table('migrations')->where('migration', 'like', '%create_tags_table')->count())->toBe(0)
        ->and(is_file(base_path('app/Models/Tag.php')))->toBeTrue();
});

it('installs the theme, provider and registration into the skeleton', function () {
    unlink(base_path('craft.yaml'));
    File::deleteDirectory(base_path('craft'));

    // The testbench skeleton ships without an application User model.
    if (! is_file(base_path('app/Models/User.php'))) {
        @mkdir(base_path('app/Models'), 0777, true);

        file_put_contents(base_path('app/Models/User.php'), <<<'PHP'
<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;
}
PHP);
    }

    $this->artisan('craft:install')
        ->assertExitCode(0);

    expect(is_file(base_path('craft.yaml')))->toBeTrue()
        ->and(is_file(base_path('resources/views/craft/layouts/app.blade.php')))->toBeTrue()
        ->and(is_file(base_path('resources/css/craft.css')))->toBeTrue()
        ->and(is_file(base_path('resources/js/craft.js')))->toBeTrue()
        ->and(is_file(base_path('app/Providers/CraftPanelServiceProvider.php')))->toBeTrue();

    expect(file_get_contents(base_path('bootstrap/providers.php')))
        ->toContain('CraftPanelServiceProvider')
        ->and(file_get_contents(base_path('app/Models/User.php')))->toContain('HasRoles');
});

it('publishes theme javascript and registers all theme assets with vite', function () {
    unlink(base_path('craft.yaml'));

    file_put_contents(base_path('vite.config.js'), <<<'JS'
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [laravel({ input: ['resources/css/app.css'], refresh: true })],
});
JS);

    $this->artisan('craft:install')->assertExitCode(0);

    $js = (string) file_get_contents(base_path('resources/js/craft.js'));

    expect(is_file(base_path('resources/js/craft.js')))->toBeTrue()
        ->and($js)->toContain('craft:ready')
        ->and($js)->toContain("event.target.closest?.('[data-craft-quick-open]')")
        ->and($js)->toContain("initial === 'true' || initial === '1'");

    $vite = (string) file_get_contents(base_path('vite.config.js'));

    expect($vite)
        ->toContain("'resources/css/app.css'")
        ->toContain("'resources/css/craft.css'")
        ->toContain("'resources/js/craft.js'");
});

it('patches the Tailwind v4 Vite plugin and package versions during install', function () {
    unlink(base_path('craft.yaml'));

    file_put_contents(base_path('package.json'), json_encode([
        'private' => true,
        'type' => 'module',
        'devDependencies' => [
            'laravel-vite-plugin' => '^3.1',
            'tailwindcss' => '^3.1.0',
            '@tailwindcss/vite' => '^4.0.0',
            'vite' => '^8.0.0',
        ],
    ]));

    file_put_contents(base_path('vite.config.js'), <<<'JS'
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [laravel({ input: ['resources/css/app.css'], refresh: true })],
});
JS);

    file_put_contents(base_path('postcss.config.js'), <<<'JS'
export default {
    plugins: {
        tailwindcss: {},
        autoprefixer: {},
    },
};
JS);

    file_put_contents(base_path('resources/css/app.css'), <<<'CSS'
@tailwind base;
@tailwind components;
@tailwind utilities;

.brand { color: red; }
CSS);

    $this->artisan('craft:install')
        ->expectsOutputToContain('tailwindcss@^4')
        ->expectsOutputToContain('Tailwind CSS v4 Vite plugin')
        ->expectsOutputToContain('Removed the duplicate Tailwind PostCSS plugin')
        ->expectsOutputToContain('Migrated resources/css/app.css')
        ->assertExitCode(0);

    $package = json_decode((string) file_get_contents(base_path('package.json')), true);

    expect($package['devDependencies']['tailwindcss'])->toBe('^4.0.0')
        ->and($package['devDependencies']['@tailwindcss/vite'])->toBe('^4.0.0')
        ->and($package['private'])->toBeTrue();

    $vite = (string) file_get_contents(base_path('vite.config.js'));

    expect($vite)
        ->toContain("import tailwindcss from '@tailwindcss/vite';")
        ->toContain('tailwindcss(),')
        ->toContain("'resources/css/craft.css'");

    $postcss = (string) file_get_contents(base_path('postcss.config.js'));
    $appCss = (string) file_get_contents(base_path('resources/css/app.css'));

    expect($postcss)
        ->not->toContain('tailwindcss:')
        ->toContain('autoprefixer')
        ->and($appCss)
        ->toContain('@import "tailwindcss";')
        ->not->toContain('@tailwind base;')
        ->toContain('.brand { color: red; }');

    // Idempotency: a second install must not duplicate the plugin.
    $this->artisan('craft:install')->assertExitCode(0);

    expect(substr_count((string) file_get_contents(base_path('vite.config.js')), 'tailwindcss(),'))->toBe(1);
});

it('publishes the adminlte4 theme with its bootstrap assets', function () {
    unlink(base_path('craft.yaml'));

    file_put_contents(base_path('vite.config.js'), <<<'JS'
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [laravel({ input: ['resources/css/app.css'], refresh: true })],
});
JS);

    $this->artisan('craft:install', ['--theme' => 'adminlte4', '--force' => true])
        ->assertExitCode(0);

    $layout = (string) file_get_contents(base_path('resources/views/craft/layouts/app.blade.php'));

    expect($layout)
        ->toContain('AdminLTE 4')
        ->toContain("asset('vendor/craft/adminlte4/css/'")
        ->toContain("dir=\"{{ \$isRtl ? 'rtl' : 'ltr' }}\"")
        ->toContain('craft-sidebar')
        ->toContain('{{ $slot }}');

    expect(is_file(base_path('public/vendor/craft/adminlte4/css/adminlte.min.css')))->toBeTrue()
        ->and(is_file(base_path('public/vendor/craft/adminlte4/css/adminlte.rtl.min.css')))->toBeTrue()
        ->and(is_file(base_path('public/vendor/craft/adminlte4/js/adminlte.min.js')))->toBeTrue()
        ->and(file_get_contents(base_path('resources/css/craft.css')))->toContain('.craft-table')
        ->and(file_get_contents(base_path('resources/js/craft.js')))->toContain('sidebar-open');

    $vite = (string) file_get_contents(base_path('vite.config.js'));

    expect($vite)
        ->toContain("'resources/css/craft.css'")
        ->toContain("'resources/js/craft.js'");
});

it('records the chosen theme in an existing craft.yaml', function () {
    $this->artisan('craft:install', ['--theme' => 'adminlte4', '--force' => true])
        ->assertExitCode(0);

    expect(file_get_contents(base_path('craft.yaml')))
        ->toContain('theme: adminlte4');
});

it('renders the adminlte4 layout with the adminlte shell and hooks', function () {
    unlink(base_path('craft.yaml'));

    $this->artisan('craft:install', ['--theme' => 'adminlte4', '--force' => true])
        ->assertExitCode(0);

    file_put_contents(
        base_path('resources/views/craft/navigation.blade.php'),
        '<a href="#" class="craft-nav-link craft-nav-link-active" aria-current="page">Home</a>',
    );

    $this->withoutVite();

    $html = view('craft.layouts.app', ['slot' => 'page body'])->render();

    expect($html)
        ->toContain('class="app-wrapper craft-shell"')
        ->toContain('vendor/craft/adminlte4/css/adminlte.min.css')
        ->toContain('data-craft-sidebar')
        ->toContain('data-craft-sidebar-toggle')
        ->toContain('craft-nav-link-active')
        ->toContain('page body');
});

it('is safe to run craft:install twice', function () {
    unlink(base_path('craft.yaml'));

    $this->artisan('craft:install')->assertExitCode(0);
    $this->artisan('craft:install')->assertExitCode(0);

    expect(substr_count(
        (string) file_get_contents(base_path('bootstrap/providers.php')),
        'CraftPanelServiceProvider::class',
    ))->toBe(1);
});

it('keeps edited theme files unless --force is given', function () {
    unlink(base_path('craft.yaml'));

    $this->artisan('craft:install')->assertExitCode(0);

    $layout = base_path('resources/views/craft/layouts/app.blade.php');
    file_put_contents($layout, '{{-- my custom layout --}}');

    $this->artisan('craft:install')->assertExitCode(0);

    expect(file_get_contents($layout))->toBe('{{-- my custom layout --}}');

    $this->artisan('craft:install', ['--force' => true])->assertExitCode(0);

    expect(file_get_contents($layout))->toContain('Asil');
});

it('writes Livewire layout partials for the livewire stack', function () {
    unlink(base_path('craft.yaml'));

    $this->artisan('craft:install', ['--stack' => 'livewire'])->assertExitCode(0);

    $styles = base_path('resources/views/craft/partials/livewire-styles.blade.php');
    $scripts = base_path('resources/views/craft/partials/livewire-scripts.blade.php');

    expect(is_file($styles))->toBeTrue()
        ->and(is_file($scripts))->toBeTrue()
        ->and(file_get_contents($styles))->toContain('@livewireStyles')
        ->and(file_get_contents($scripts))->toContain('@livewireScripts');
});

it('writes inert layout partials for the blade stack', function () {
    unlink(base_path('craft.yaml'));

    $this->artisan('craft:install', ['--stack' => 'blade'])->assertExitCode(0);

    $styles = base_path('resources/views/craft/partials/livewire-styles.blade.php');
    $scripts = base_path('resources/views/craft/partials/livewire-scripts.blade.php');

    expect(file_get_contents(base_path('craft.yaml')))->toContain('stack: blade')
        ->and(is_file($styles))->toBeTrue()
        ->and(is_file($scripts))->toBeTrue()
        ->and(file_get_contents($styles))->not->toContain('@livewireStyles')
        ->and(file_get_contents($scripts))->not->toContain('@livewireScripts');
});

it('installs the api stack with sanctum routes and user tokens', function () {
    unlink(base_path('craft.yaml'));

    if (! is_file(base_path('app/Models/User.php'))) {
        @mkdir(base_path('app/Models'), 0777, true);

        file_put_contents(base_path('app/Models/User.php'), <<<'PHP'
<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;
}
PHP);
    }

    $this->artisan('craft:install', ['--stack' => 'api'])->assertExitCode(0);

    $provider = (string) file_get_contents(base_path('app/Providers/CraftPanelServiceProvider.php'));
    $user = (string) file_get_contents(base_path('app/Models/User.php'));

    expect(file_get_contents(base_path('craft.yaml')))->toContain('stack: api')
        ->and($provider)->toContain('routes/api-craft')
        ->and($provider)->toContain("Route::middleware('api')->prefix('api')")
        ->and($user)->toContain('HasApiTokens')
        ->and($user)->toContain('HasRoles');

    expect(is_file(base_path('resources/views/craft/layouts/app.blade.php')))->toBeFalse()
        ->and(is_file(base_path('resources/css/craft.css')))->toBeFalse();
});

it('adds the api route group to an existing provider', function () {
    unlink(base_path('craft.yaml'));

    @mkdir(base_path('app/Providers'), 0777, true);

    file_put_contents(base_path('app/Providers/CraftPanelServiceProvider.php'), <<<'PHP'
<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CraftPanelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(function (): void {
            foreach (glob(base_path('routes/craft/*.php')) ?: [] as $craftRoute) {
                require $craftRoute;
            }
        });
    }
}
PHP);

    $this->artisan('craft:install', ['--stack' => 'api'])->assertExitCode(0);

    expect(file_get_contents(base_path('app/Providers/CraftPanelServiceProvider.php')))
        ->toContain('routes/api-craft')
        ->toContain("Route::middleware('api')->prefix('api')");
});

// ── helpers ─────────────────────────────────────────────────────────────────

function craft_remove_path(string $path): void
{
    if (is_dir($path)) {
        File::deleteDirectory($path);

        return;
    }

    if (is_file($path)) {
        @unlink($path);
    }
}
