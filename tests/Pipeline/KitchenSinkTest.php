<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;

/**
 * The kitchen-sink scenario: the demo-app blueprints through the real
 * Livewire stack, asserting the generated panel end to end.
 */
beforeEach(function () {
    $this->demo = dirname(__DIR__, 2).'/demo-app';

    $this->stacks = $this->app->make(StackRegistry::class);
    $this->stack = $this->stacks->get('livewire');

    $this->generator = new Generator(
        new BlueprintLoader($this->demo),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $this->stacks,
        new StubRenderer,
    );

    [$this->config, $this->modules] = $this->generator->load();

    $this->outputDir = $this->tempDir('/app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = generate_panel();
});

/**
 * Run one full generation pass against the demo blueprints.
 */
function generate_panel()
{
    $test = test();

    $plan = $test->generator->plan($test->config, $test->modules, null, $test->manifest);

    return $test->generator->execute($test->outputDir, $test->stack, $plan, $test->manifest);
}

/**
 * The contents of the generated migration whose name contains $needle.
 */
function migration_named(string $needle): string
{
    $matches = glob(test()->outputDir.'/database/migrations/*'.$needle.'*.php') ?: [];

    expect($matches)->toHaveCount(1);

    return (string) file_get_contents($matches[0]);
}

/**
 * @return array<string, string> relative path => sha1 of contents
 */
function snapshot_panel(): array
{
    $files = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(test()->outputDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $relative = str_replace(test()->outputDir.'/', '', $file->getPathname());

        // The manifest records a generation timestamp, so it is expected to
        // change on every run; only the generated panel must be stable.
        if (str_starts_with($relative, '.craft/')) {
            continue;
        }

        $files[$relative] = sha1_file($file->getPathname());
    }

    ksort($files);

    return $files;
}

it('generates the whole kitchen-sink panel without conflicts', function () {
    expect($this->result->conflicts)->toBe([])
        ->and($this->result->created)->not->toBeEmpty()
        ->and($this->result->skipped)->toBe([]);
});

it('writes the expected file set for every module and the project', function () {
    $expected = [
        // Client
        'app/Models/Client.php',
        'app/Policies/ClientPolicy.php',
        'database/factories/ClientFactory.php',
        'app/Livewire/Clients/Table.php',
        'app/Livewire/Clients/Form.php',
        'resources/views/livewire/clients/table.blade.php',
        'resources/views/livewire/clients/form.blade.php',
        'routes/craft/clients.php',
        'tests/Feature/Craft/ClientTest.php',
        'app/Http/Requests/StoreClientRequest.php',
        'app/Http/Requests/UpdateClientRequest.php',
        'lang/en/craft/clients.php',
        'lang/ar/craft/clients.php',
        // Project (relations + enums + pivot)
        'app/Models/Project.php',
        'app/Policies/ProjectPolicy.php',
        'database/factories/ProjectFactory.php',
        'app/Livewire/Projects/Table.php',
        'app/Livewire/Projects/Form.php',
        'resources/views/livewire/projects/table.blade.php',
        'resources/views/livewire/projects/form.blade.php',
        'routes/craft/projects.php',
        'tests/Feature/Craft/ProjectTest.php',
        'app/Http/Requests/StoreProjectRequest.php',
        'app/Http/Requests/UpdateProjectRequest.php',
        'app/Enums/ProjectStatus.php',
        'lang/en/craft/projects.php',
        'lang/ar/craft/projects.php',
        // Task
        'app/Models/Task.php',
        'app/Policies/TaskPolicy.php',
        'database/factories/TaskFactory.php',
        'app/Livewire/Tasks/Table.php',
        'app/Livewire/Tasks/Form.php',
        'resources/views/livewire/tasks/table.blade.php',
        'resources/views/livewire/tasks/form.blade.php',
        'routes/craft/tasks.php',
        'tests/Feature/Craft/TaskTest.php',
        'app/Http/Requests/StoreTaskRequest.php',
        'app/Http/Requests/UpdateTaskRequest.php',
        'app/Enums/TaskPriority.php',
        'lang/en/craft/tasks.php',
        'lang/ar/craft/tasks.php',
        // Tag (no pivot migration — declared on Project)
        'app/Models/Tag.php',
        'app/Policies/TagPolicy.php',
        'database/factories/TagFactory.php',
        'app/Livewire/Tags/Table.php',
        'app/Livewire/Tags/Form.php',
        'resources/views/livewire/tags/table.blade.php',
        'resources/views/livewire/tags/form.blade.php',
        'routes/craft/tags.php',
        'tests/Feature/Craft/TagTest.php',
        'app/Http/Requests/StoreTagRequest.php',
        'app/Http/Requests/UpdateTagRequest.php',
        'lang/en/craft/tags.php',
        'lang/ar/craft/tags.php',
        // Comment (morphTo)
        'app/Models/Comment.php',
        'app/Policies/CommentPolicy.php',
        'database/factories/CommentFactory.php',
        'app/Livewire/Comments/Table.php',
        'app/Livewire/Comments/Form.php',
        'resources/views/livewire/comments/table.blade.php',
        'resources/views/livewire/comments/form.blade.php',
        'routes/craft/comments.php',
        'tests/Feature/Craft/CommentTest.php',
        'app/Http/Requests/StoreCommentRequest.php',
        'app/Http/Requests/UpdateCommentRequest.php',
        'lang/en/craft/comments.php',
        'lang/ar/craft/comments.php',
        // Project-level files
        'database/seeders/CraftPermissionsSeeder.php',
        'resources/views/craft/navigation.blade.php',
        'tests/Craft/CraftTestSupport.php',
        'lang/en/craft/global.php',
        'lang/ar/craft/global.php',
        // Content translations
        'app/Models/Concerns/HasTranslations.php',
        // Media Library
        'app/Models/Concerns/HasMediaFields.php',
        'app/Support/MediaStore.php',
        'resources/views/craft/partials/media.blade.php',
        // Reports Lite
        'app/Http/Controllers/ReportController.php',
        'resources/views/craft/reports/index.blade.php',
        'routes/craft/reports.php',
        'lang/en/craft/reports.php',
        'lang/ar/craft/reports.php',
        'tests/Feature/Craft/ReportsTest.php',
        // Settings
        'app/Models/Setting.php',
        'app/Http/Controllers/SettingController.php',
        'resources/views/craft/settings/index.blade.php',
        'routes/craft/settings.php',
        'lang/en/craft/settings.php',
        'lang/ar/craft/settings.php',
        'tests/Feature/Craft/SettingsTest.php',
        // Activity Log
        'app/Models/Activity.php',
        'app/Models/Concerns/LogsActivity.php',
        'app/Http/Controllers/ActivityController.php',
        'resources/views/craft/activity/index.blade.php',
        'routes/craft/activity.php',
        'lang/en/craft/activity.php',
        'lang/ar/craft/activity.php',
        'tests/Feature/Craft/ActivityLogTest.php',
        // Calendar
        'app/Http/Controllers/CalendarController.php',
        'resources/views/craft/calendar/index.blade.php',
        'routes/craft/calendar.php',
        'lang/en/craft/calendar.php',
        'lang/ar/craft/calendar.php',
        'tests/Feature/Craft/CalendarTest.php',
        // Impersonation
        'app/Http/Controllers/ImpersonationController.php',
        'resources/views/craft/impersonation/index.blade.php',
        'resources/views/craft/partials/impersonation.blade.php',
        'routes/craft/impersonation.php',
        'lang/en/craft/impersonation.php',
        'lang/ar/craft/impersonation.php',
        'tests/Feature/Craft/ImpersonationTest.php',
    ];

    foreach ($expected as $path) {
        expect(is_file($this->outputDir.'/'.$path))->toBeTrue("missing [{$path}]");
    }

    // One migration per table — and exactly one pivot.
    $migrations = array_map(
        static fn (string $name): string => preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $name) ?? $name,
        array_map('basename', glob($this->outputDir.'/database/migrations/*.php') ?: []),
    );

    expect($migrations)->toHaveCount(8)
        ->toContain('create_clients_table.php')
        ->toContain('create_comments_table.php')
        ->toContain('create_projects_table.php')
        ->toContain('create_tasks_table.php')
        ->toContain('create_tags_table.php')
        ->toContain('create_project_tag_table.php')
        ->toContain('create_craft_settings_table.php')
        ->toContain('create_craft_activity_log_table.php');

    // No stub placeholder (`{{ word }}`) ever leaks into generated code —
    // while genuine blade echoes (`{{ $var }}`, `{{ __('...') }}`) remain.
    $generated = array_merge(
        glob($this->outputDir.'/{app,database,routes,tests,lang}/**/*.php', GLOB_BRACE) ?: [],
        glob($this->outputDir.'/resources/views/livewire/**/*.blade.php') ?: [],
    );

    expect($generated)->not->toBeEmpty();

    foreach ($generated as $file) {
        expect(preg_match('/\{\{ [a-zA-Z_][a-zA-Z0-9_]* \}\}/', (string) file_get_contents($file)))
            ->toBe(0, "placeholder leaked into [{$file}]");
    }
});

it('orders migrations so foreign keys always target existing tables', function () {
    $sequenceOf = static function (string $needle): int {
        foreach (glob(test()->outputDir.'/database/migrations/*.php') ?: [] as $file) {
            $name = basename($file);

            if (str_contains($name, $needle)) {
                return (int) substr($name, 11, 6);
            }
        }

        return PHP_INT_MAX;
    };

    expect($sequenceOf('create_clients_table'))->toBeLessThan($sequenceOf('create_projects_table'))
        ->and($sequenceOf('create_tags_table'))->toBeLessThan($sequenceOf('create_project_tag_table'))
        ->and($sequenceOf('create_projects_table'))->toBeLessThan($sequenceOf('create_project_tag_table'))
        ->and($sequenceOf('create_projects_table'))->toBeLessThan($sequenceOf('create_tasks_table'));
});

it('builds models with relations, casts, fillable and soft deletes', function () {
    $project = file_get_contents($this->outputDir.'/app/Models/Project.php');

    expect($project)
        ->toContain('class Project extends Model')
        ->toContain('use HasFactory;')
        ->toContain('use SoftDeletes;')
        ->toContain('use HasMediaFields;')
        ->toContain("protected \$table = 'projects';")
        ->toContain("'name',")
        ->toContain("'budget',")
        ->toContain("'cover',")
        ->toContain("'attachments',")
        ->toContain("'client_id',")
        ->toContain("'status' => \App\Enums\ProjectStatus::class,")
        ->toContain("'attachments' => 'array',")
        ->toContain('public function mediaFields(): array')
        ->not->toContain("'is_active'"); // belongs to Client, not Project

    // Relations.
    expect($project)
        ->toContain('public function client(): BelongsTo')
        ->toContain('return $this->belongsTo(Client::class);')
        ->toContain('public function tags(): BelongsToMany')
        ->toContain("->withPivot(['note'])")
        ->toContain('public function tasks(): HasMany')
        ->toContain('public function comments(): MorphMany')
        ->toContain("morphMany(Comment::class, 'commentable')");

    $client = file_get_contents($this->outputDir.'/app/Models/Client.php');

    expect($client)
        ->toContain("'is_active',")
        ->toContain('public function projects(): HasMany');

    $comment = file_get_contents($this->outputDir.'/app/Models/Comment.php');

    expect($comment)
        ->toContain('public function commentable(): MorphTo')
        ->toContain('return $this->morphTo();')
        ->toContain("'body',")
        ->toContain("'is_internal',");
});

it('declares morphs and belongsTo columns on the right migrations', function () {
    $comments = migration_named('create_comments_table');

    expect($comments)
        ->toContain('$table->id();')
        ->toContain("\$table->text('body');")
        ->toContain("\$table->boolean('is_internal')->default(false);")
        ->toContain("\$table->nullableMorphs('commentable');")
        ->not->toContain('softDeletes'); // comments have no softDeletes

    $projects = migration_named('create_projects_table');

    expect($projects)
        ->toContain("\$table->string('name', 120);")
        ->toContain("\$table->string('status')->default('planning');")
        ->toContain("\$table->decimal('budget', 10, 2)->nullable();")
        ->toContain("\$table->date('start_date')->nullable();")
        ->toContain("\$table->foreignId('client_id')->constrained('clients');")
        ->toContain('$table->softDeletes();');

    $clients = migration_named('create_clients_table');

    expect($clients)
        ->toContain("\$table->string('email', 120);")
        ->toContain("\$table->boolean('is_active')->default(true);")
        ->not->toContain("\$table->string('status')");

    $pivot = migration_named('create_project_tag_table');

    expect($pivot)
        ->toContain("\$table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();")
        ->toContain("\$table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();")
        ->toContain("\$table->string('note')->default('');");
});

it('generates backing enums for enum fields', function () {
    $status = file_get_contents($this->outputDir.'/app/Enums/ProjectStatus.php');
    $priority = file_get_contents($this->outputDir.'/app/Enums/TaskPriority.php');

    expect($status)
        ->toContain('enum ProjectStatus: string')
        ->toContain("case Planning = 'planning';")
        ->toContain("case Active = 'active';")
        ->toContain("case OnHold = 'on_hold';")
        ->toContain("case Done = 'done';")
        ->toContain("case Cancelled = 'cancelled';")
        ->and($priority)
        ->toContain('enum TaskPriority: string')
        ->toContain("case Low = 'low';")
        ->toContain("case Medium = 'medium';")
        ->toContain("case High = 'high';")
        ->toContain("case Urgent = 'urgent';");
});

it('wires permissions into policies, routes and the seeder', function () {
    $policy = file_get_contents($this->outputDir.'/app/Policies/ClientPolicy.php');

    expect($policy)
        ->toContain("return \$user->can('client.view');")
        ->toContain("return \$user->can('client.create');")
        ->toContain("return \$user->can('client.restore');")
        ->toContain('public function viewAny(User $user): bool')
        ->toContain('public function delete(User $user, Client $client): bool');

    $routes = file_get_contents($this->outputDir.'/routes/craft/projects.php');

    expect($routes)
        ->toContain('permission:project.view')
        ->toContain("->prefix('craft/projects')")
        ->toContain("->name('craft.projects.')")
        ->toContain('permission:project.create')
        ->toContain('permission:project.update');

    $seeder = file_get_contents($this->outputDir.'/database/seeders/CraftPermissionsSeeder.php');

    foreach (['client', 'comment', 'project', 'tag', 'task'] as $module) {
        expect($seeder)->toContain("'{$module}.view',");
    }

    expect($seeder)
        ->toContain("'client.restore',")
        ->toContain("'project.delete',")
        ->toContain("'comment.create',")
        ->toContain("'admin'")
        ->not->toContain("'tag.restore',"); // tags have no softDeletes
});

it('keeps pivot fields out of mass assignment but still syncs them', function () {
    $form = file_get_contents($this->outputDir.'/app/Livewire/Projects/Form.php');
    $view = file_get_contents($this->outputDir.'/resources/views/livewire/projects/form.blade.php');

    expect($form)
        ->toContain('$validated = $this->validate();')
        ->toContain("collect(\$validated)->except(['tags', 'cover', 'attachments', 'pivotData'])->all()")
        ->toContain('public array $pivotData = [];')
        ->toContain("'pivotData.tags.*.note' => ['nullable', 'string', 'max:255'],")
        ->toContain("\$pivotTags[(int) \$id] = \$validated['pivotData']['tags'][\$id] ?? [];")
        ->toContain('$this->project->tags()->sync($pivotTags);')
        ->and($view)
        ->toContain('wire:model="pivotData.tags.{{ $tag->id }}.{{ $column[\'name\'] }}"')
        ->toContain('wire:model="tags"');
});

it('applies form placeholder, help and rows hints', function () {
    $project = file_get_contents($this->outputDir.'/resources/views/livewire/projects/form.blade.php');

    expect($project)
        ->toContain('placeholder="e.g. Website redesign"')
        ->toContain('Shown in the panel header.');

    $comment = file_get_contents($this->outputDir.'/resources/views/livewire/comments/form.blade.php');

    expect($comment)
        ->toContain('rows="4"')
        ->toContain('placeholder="Write a comment…"');
});

it('renders read-only panels for reverse relations on the form', function () {
    $component = file_get_contents($this->outputDir.'/app/Livewire/Projects/Form.php');
    $view = file_get_contents($this->outputDir.'/resources/views/livewire/projects/form.blade.php');

    expect($component)
        ->toContain('$this->project->load([\'tasks\', \'comments\']);');

    expect($view)
        ->toContain('$relatedItems = $project->tasks')
        ->toContain("route('craft.tasks.show', \$item)")
        ->toContain("route('craft.comments.show', \$item)")
        ->toContain("__('craft/global.no_results')");
});

it('generates soft-delete restore UI only for soft-deleting modules', function () {
    $component = file_get_contents($this->outputDir.'/app/Livewire/Clients/Table.php');
    $view = file_get_contents($this->outputDir.'/resources/views/livewire/clients/table.blade.php');
    $test = file_get_contents($this->outputDir.'/tests/Feature/Craft/ClientTest.php');
    $lang = file_get_contents($this->outputDir.'/lang/en/craft/clients.php');
    $global = file_get_contents($this->outputDir.'/lang/en/craft/global.php');

    expect($component)
        ->toContain('public bool $showTrashed = false;')
        ->toContain('Client::onlyTrashed()')
        ->toContain("Gate::authorize('restore'")
        ->toContain('flash_restored')
        ->and($view)
        ->toContain("wire:click=\"\$toggle('showTrashed')\"")
        ->toContain('wire:click="restore(')
        ->toContain('craft/global.trashed')
        ->and($test)->toContain("it('restores a client'")
        ->and($lang)->toContain("'flash_restored' => 'Restored successfully.'")
        ->and($global)->toContain("'show_trashed' => 'Show deleted'");

    $tagComponent = file_get_contents($this->outputDir.'/app/Livewire/Tags/Table.php');
    $tagView = file_get_contents($this->outputDir.'/resources/views/livewire/tags/table.blade.php');

    expect($tagComponent)
        ->not->toContain('showTrashed')
        ->not->toContain('onlyTrashed()')
        ->and($tagView)->not->toContain('showTrashed');
});

it('bakes navigation links for every module', function () {
    $navigation = file_get_contents($this->outputDir.'/resources/views/craft/navigation.blade.php');

    foreach (['clients', 'projects', 'tasks', 'tags', 'comments'] as $link) {
        expect($navigation)->toContain("craft/{$link}.title");
    }

    expect($navigation)
        ->toContain('craft-nav-link')
        ->toContain('craft-nav-link-active')
        ->toContain('aria-current="page"')
        ->toContain("request()->routeIs('craft.clients.*')")
        ->toContain('craft-nav-group')
        ->toContain('data-craft-nav-toggle')
        ->toContain("{{ 'Work' }}")
        ->toContain('craft-nav-link-child')
        ->toContain("request()->routeIs('craft.projects.*', 'craft.tasks.*', 'craft.tags.*')")
        ->toContain("aria-expanded=\"{{ request()->routeIs('craft.clients.*') ? 'true' : 'false' }}\"")
        ->not->toContain('craft-nav-group-links mt-1 flex flex-col')
        ->toContain('<i class="fa-solid')
        ->toContain('craft-icon');
});

it('generates dependency-free table tools and icon-only row actions', function () {
    $view = file_get_contents($this->outputDir.'/resources/views/livewire/projects/table.blade.php');
    $actions = file_get_contents($this->outputDir.'/resources/views/livewire/clients/table.blade.php');
    $globalEn = file_get_contents($this->outputDir.'/lang/en/craft/global.php');

    expect($view)
        ->toContain('data-craft-table')
        ->toContain('data-craft-table-tools')
        ->toContain('data-craft-print')
        ->toContain('data-craft-copy-table')
        ->toContain('data-craft-export-csv')
        ->toContain('data-craft-column-toggle="0"')
        ->and($actions)
        ->toContain('craft-row-actions')
        ->toContain('craft-icon-btn-sm')
        ->toContain('aria-label="{{ __(\'craft/global.edit\') }}"')
        ->and($globalEn)
        ->toContain("'print' => 'Print'")
        ->toContain("'export_csv' => 'Export CSV'")
        ->toContain("'copy' => 'Copy'")
        ->toContain("'columns' => 'Columns'");
});

it('generates an opt-in quick-create modal for belongsTo relations', function () {
    $form = file_get_contents($this->outputDir.'/app/Livewire/Projects/Form.php');
    $modal = file_get_contents($this->outputDir.'/resources/views/livewire/projects/quick-create.blade.php');
    $select = file_get_contents($this->outputDir.'/resources/views/livewire/projects/form.blade.php');
    $test = file_get_contents($this->outputDir.'/tests/Feature/Craft/ProjectTest.php');

    expect($form)
        ->toContain("Gate::authorize('create', \$definition['model'])")
        ->toContain("'quick.client_id.name'")
        ->toContain('$this->client_id = $record->id;')
        ->and($modal)
        ->toContain('wire:submit="createQuickRecord(\'{{ $column }}\')"')
        ->toContain('wire:model="quick.{{ $column }}')
        ->and($select)->toContain("openQuickCreate('client_id')")
        ->and($test)->toContain("it('quick-creates a client from the project form'");
});

it('exposes theme-contract hooks in generated views', function () {
    $table = file_get_contents($this->outputDir.'/resources/views/livewire/clients/table.blade.php');
    $form = file_get_contents($this->outputDir.'/resources/views/livewire/clients/form.blade.php');

    expect($table)
        ->toContain('class="craft-table-wrap')
        ->toContain('class="craft-table ')
        ->toContain('class="craft-th')
        ->toContain('craft-btn craft-btn-primary')
        ->toContain('class="craft-input craft-search')
        ->toContain('craft-table-row')
        ->toContain('craft-table-empty')
        ->toContain('rounded-lg'); // Tailwind utilities stay: additive contract

    expect($form)
        ->toContain('craft-card craft-form')
        ->toContain('data-craft-span="6"')
        ->toContain('craft-label')
        ->toContain('class="craft-input')
        ->toContain('craft-btn craft-btn-primary')
        ->toContain('craft-error')
        ->toContain('craft-form-actions');
});

it('generates bilingual language files with field labels', function () {
    $en = file_get_contents($this->outputDir.'/lang/en/craft/projects.php');
    $ar = file_get_contents($this->outputDir.'/lang/ar/craft/projects.php');

    expect($en)
        ->toContain("'title' => 'Projects'")
        ->toContain("'name' => 'Project name'")
        ->toContain("'create' => 'Add project'")
        ->toContain("'edit' => 'Edit project'")
        ->toContain("'status' => 'Status'")
        ->toContain("'client_id' => 'Clients'")
        ->toContain("'tags' => 'Tags'")
        ->toContain("'flash_saved' => 'Saved successfully.'")
        ->and($ar)
        ->toContain("'name' => 'اسم المشروع'")
        ->toContain("'create' => 'إضافة مشروع'")
        ->toContain("'edit' => 'تعديل مشروع'")
        ->toContain("'client_id' => 'Client'")
        ->toContain("'flash_saved' => 'تم الحفظ بنجاح.'");

    $globalEn = file_get_contents($this->outputDir.'/lang/en/craft/global.php');
    $globalAr = file_get_contents($this->outputDir.'/lang/ar/craft/global.php');

    expect($globalEn)->toContain("'logout' => 'Log out'")
        ->and($globalAr)->toContain("'logout' => 'تسجيل الخروج'");
});

it('generates factories covering every column including morph parents', function () {
    $project = file_get_contents($this->outputDir.'/database/factories/ProjectFactory.php');

    expect($project)
        ->toContain("'status' => fake()->randomElement(")
        ->toContain("'client_id' => \App\Models\Client::factory(),")
        ->toContain("'start_date' => fake()->date()");

    $comment = file_get_contents($this->outputDir.'/database/factories/CommentFactory.php');

    expect($comment)
        ->toContain("'commentable_type' => 'App\\Models\\Project',")
        ->toContain("'commentable_id' => \App\Models\Project::factory(),");
});

it('generates validation rules for every required column', function () {
    $request = file_get_contents($this->outputDir.'/app/Http/Requests/StoreProjectRequest.php');

    expect($request)
        ->toContain("'name' => ['required', 'string', 'max:120']")
        ->toContain("'status' => ['required', 'string', 'in:planning,active,on_hold,done,cancelled']")
        ->toContain("'client_id' => ['required', 'integer', 'exists:clients,id']")
        ->toContain("'budget' => ['nullable', 'numeric']")
        ->toContain("'cover' => ['required', 'image', 'max:2048']")
        ->toContain("'attachments' => ['nullable', 'array']")
        ->toContain("'attachments.*' => ['file', 'max:10240']")
        ->toContain("'tags' => ['nullable', 'array']")
        ->toContain("'tags.*' => ['integer', 'exists:tags,id']")
        ->toContain('use Illuminate\\Validation\\Rule;')
        ->toContain("'code' => ['nullable', 'string', 'max:30', Rule::unique('projects', 'code')->ignore(\$this->route('project'))]");

    $update = file_get_contents($this->outputDir.'/app/Http/Requests/UpdateProjectRequest.php');

    expect($update)
        ->toContain("'cover' => ['nullable', 'image', 'max:2048']")
        ->toContain("Rule::unique('projects', 'code')->ignore(\$this->route('project'))");

    $form = file_get_contents($this->outputDir.'/app/Livewire/Projects/Form.php');

    expect($form)
        ->toContain('use Illuminate\\Validation\\Rule;')
        ->toContain("Rule::unique('projects', 'code')->ignore(\$this->project)");
});

it('regenerates idempotently with stable migration names', function () {
    $before = snapshot_panel();

    $result = generate_panel();

    expect($result->created)->toBe([])
        ->and($result->conflicts)->toBe([])
        ->and($result->updated)->not->toBeEmpty()
        ->and(snapshot_panel())->toBe($before);
});

it('preserves custom regions across regeneration', function () {
    $model = $this->outputDir.'/app/Models/Project.php';

    file_put_contents($model, str_replace(
        '// Anything you write between these markers survives `php artisan craft:generate`.',
        'public function isLate(): bool { return true; }',
        (string) file_get_contents($model),
    ));

    generate_panel();

    expect(file_get_contents($model))->toContain('public function isLate(): bool { return true; }');
});

it('refuses to clobber hand-edited generated files and reports conflicts', function () {
    $policy = $this->outputDir.'/app/Policies/ProjectPolicy.php';

    file_put_contents($policy, '<?php // hand-edited');

    $result = generate_panel();

    expect($result->conflicts)->toBe(['app/Policies/ProjectPolicy.php'])
        ->and(file_get_contents($policy))->toBe('<?php // hand-edited');
});

it('keeps the theme layout untouched by generation', function () {
    // The Asil layout is published by craft:install, never generated —
    // generation must not write into resources/views/craft/layouts at all.
    expect(is_dir($this->outputDir.'/resources/views/craft/layouts'))->toBeFalse();

    $manifest = $this->manifest->read();

    expect($manifest['stack'])->toBe('livewire')
        ->and($manifest['theme'])->toBe('asil')
        ->and($manifest['files'])->toHaveKey('app/Models/Project.php')
        ->and($manifest['files']['app/Models/Project.php']['module'])->toBe('project');
});
