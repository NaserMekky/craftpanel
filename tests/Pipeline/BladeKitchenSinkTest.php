<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;

/**
 * The same kitchen-sink blueprints through the Blade stack: controllers,
 * FormRequests, Blade views and HTTP feature tests.
 */
beforeEach(function () {
    $this->demo = dirname(__DIR__, 2).'/demo-app';

    $this->stacks = $this->app->make(StackRegistry::class);
    $this->stack = $this->stacks->get('blade');

    $this->generator = new Generator(
        new BlueprintLoader($this->demo),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $this->stacks,
        new StubRenderer,
    );

    [$config, $this->modules] = $this->generator->load();

    // The demo blueprints declare `stack: livewire`; this scenario forces
    // the very same modules through the Blade stack instead.
    $this->config = new ProjectConfig(
        name: $config->name,
        stack: 'blade',
        theme: $config->theme,
        locales: $config->locales,
        defaultLocale: $config->defaultLocale,
        schema: $config->schema,
        reports: $config->reports,
        settings: $config->settings,
        activityLog: $config->activityLog,
    );

    $this->outputDir = $this->tempDir('/blade-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = blade_generate_panel();
});

function blade_generate_panel()
{
    $test = test();

    $plan = $test->generator->plan($test->config, $test->modules, null, $test->manifest);

    return $test->generator->execute($test->outputDir, $test->stack, $plan, $test->manifest);
}

function blade_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

it('registers the blade stack alongside livewire', function () {
    expect($this->stacks->names())->toContain('livewire', 'blade');
});

it('generates the blade panel without conflicts', function () {
    expect($this->result->conflicts)->toBe([])
        ->and($this->result->created)->not->toBeEmpty()
        ->and($this->result->skipped)->toBe([]);
});

it('writes controllers, views, routes and HTTP tests for every module', function () {
    foreach (['Client', 'Project', 'Task', 'Tag', 'Comment'] as $module) {
        $plural = strtolower($module).'s';

        blade_file('app/Http/Controllers/'.$module.'Controller.php');
        blade_file('app/Http/Requests/Store'.$module.'Request.php');
        blade_file('app/Http/Requests/Update'.$module.'Request.php');
        blade_file('resources/views/craft/'.$plural.'/index.blade.php');
        blade_file('resources/views/craft/'.$plural.'/create.blade.php');
        blade_file('resources/views/craft/'.$plural.'/edit.blade.php');
        blade_file('resources/views/craft/'.$plural.'/show.blade.php');
        blade_file('resources/views/craft/'.$plural.'/form.blade.php');
        blade_file('routes/craft/'.$plural.'.php');
        blade_file('tests/Feature/Craft/'.$module.'Test.php');
    }

    expect($this->manifest->read()['stack'])->toBe('blade');
});

it('builds a controller with search, filters, sorting and soft deletes', function () {
    $controller = blade_file('app/Http/Controllers/ClientController.php');

    expect($controller)
        ->toContain('class ClientController extends Controller')
        ->toContain('protected array $sortable = [')
        ->toContain("\$search = (string) \$request->query('search', '')")
        ->toContain("\$sortField = (string) \$request->query('sort', 'id')")
        ->toContain('$trashed ? Client::onlyTrashed() : Client::query()')
        ->toContain('->when($request->filled(\'is_active\')')
        ->toContain('$query->orWhere(\'email\', \'like\', "%{$search}%")')
        ->toContain('->paginate(10)')
        ->toContain('->withQueryString()')
        ->toContain("Gate::authorize('restore'")
        ->toContain('flash_restored')
        ->toContain('@craft:custom start');

    $project = blade_file('app/Http/Controllers/ProjectController.php');

    expect($project)
        ->toContain("'clients' => \App\Models\Client::orderBy('name')->get(),")
        ->toContain("'allTags' => \App\Models\Tag::orderBy('name')->get(),")
        ->toContain("->with(['client', 'tags'])")
        ->toContain('$pivotTags = [];')
        ->toContain("\$pivotTags[(int) \$id] = \$validated['pivotData']['tags'][\$id] ?? [];")
        ->toContain('$project->tags()->sync($pivotTags);')
        ->toContain("collect(\$validated)->except(['tags', 'cover', 'attachments', 'pivotData'])");

    $form = blade_file('resources/views/craft/projects/form.blade.php');

    expect($form)
        ->toContain('name="pivotData[tags][{{ $tag->id }}][{{ $column[\'name\'] }}]"')
        ->toContain("old('pivotData.tags.'.\$tag->id");
});

it('applies form placeholder, help and rows hints', function () {
    $project = blade_file('resources/views/craft/projects/form.blade.php');

    expect($project)
        ->toContain('placeholder="e.g. Website redesign"')
        ->toContain('Shown in the panel header.');

    $comment = blade_file('resources/views/craft/comments/form.blade.php');

    expect($comment)
        ->toContain('rows="4"')
        ->toContain('placeholder="Write a comment…"');
});

it('generates resourceful routes and a withTrashed restore route', function () {
    $routes = blade_file('routes/craft/clients.php');

    expect($routes)
        ->toContain('use App\Http\Controllers\ClientController;')
        ->toContain("->prefix('craft/clients')")
        ->toContain("->name('craft.clients.')")
        ->toContain("Route::get('/', [ClientController::class, 'index'])")
        ->toContain("Route::post('/', [ClientController::class, 'store'])")
        ->toContain("Route::get('/{client}', [ClientController::class, 'show'])")
        ->toContain("Route::put('/{client}', [ClientController::class, 'update'])")
        ->toContain("Route::delete('/{client}', [ClientController::class, 'destroy'])")
        ->toContain("Route::post('/{client}/restore', [ClientController::class, 'restore'])")
        ->toContain("->middleware('permission:client.view')")
        ->toContain("->middleware('permission:client.create')")
        ->toContain("->middleware('permission:client.update')")
        ->toContain("->middleware('permission:client.delete')")
        ->toContain("->middleware('permission:client.restore')")
        ->toContain('->withTrashed();');

    $tags = blade_file('routes/craft/tags.php');

    expect($tags)->not->toContain("->name('restore')");
});

it('renders classic Blade views on the theme layout contract', function () {
    $index = blade_file('resources/views/craft/clients/index.blade.php');
    $form = blade_file('resources/views/craft/clients/form.blade.php');
    $create = blade_file('resources/views/craft/clients/create.blade.php');
    $edit = blade_file('resources/views/craft/clients/edit.blade.php');

    expect($index)
        ->toContain("@component('craft.layouts.app')")
        ->toContain('@endcomponent')
        ->toContain('<form method="GET"')
        ->toContain('name="search"')
        ->toContain('request()->fullUrlWithQuery')
        ->toContain("__('craft/global.actions')")
        ->toContain('class="craft-table-wrap')
        ->toContain('class="craft-table ')
        ->toContain('class="craft-th')
        ->toContain('craft-btn craft-btn-primary')
        ->toContain('class="craft-input craft-search')
        ->toContain('craft-table-row')
        ->toContain('rounded-lg') // Tailwind utilities stay: additive contract
        ->not->toContain('wire:');

    expect($form)
        ->toContain('method="POST"')
        ->toContain('@csrf')
        ->toContain("@method('PUT')")
        ->toContain('name="name"')
        ->toContain("old('name', \$client?->name)")
        ->toContain('craft-card craft-form')
        ->toContain('data-craft-span="6"')
        ->toContain('craft-label')
        ->toContain('class="craft-input')
        ->toContain('craft-btn craft-btn-primary')
        ->toContain('craft-error')
        ->toContain('craft-form-actions')
        ->not->toContain('wire:');

    expect($create)
        ->toContain("@include('craft.clients.form', ['client' => null])")
        ->and($edit)->toContain("@include('craft.clients.form', ['client' => \$client])");
});

it('renders grouped icon navigation on the Blade stack', function () {
    $navigation = blade_file('resources/views/craft/navigation.blade.php');

    expect($navigation)
        ->toContain('craft-nav-group')
        ->toContain('data-craft-nav-toggle')
        ->toContain("{{ 'Work' }}")
        ->toContain('craft-nav-link-child')
        ->toContain("aria-expanded=\"{{ request()->routeIs('craft.clients.*') ? 'true' : 'false' }}\"")
        ->not->toContain('craft-nav-group-links mt-1 flex flex-col')
        ->toContain('<i class="fa-solid')
        ->toContain('craft-icon');
});

it('generates dependency-free table tools and icon-only row actions', function () {
    $view = blade_file('resources/views/craft/projects/index.blade.php');
    $actions = blade_file('resources/views/craft/clients/index.blade.php');
    $globalEn = blade_file('lang/en/craft/global.php');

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
        ->toContain('aria-label="{{ __(\'craft/global.view\') }}"')
        ->and($globalEn)
        ->toContain("'print' => 'Print'")
        ->toContain("'export_csv' => 'Export CSV'")
        ->toContain("'copy' => 'Copy'")
        ->toContain("'columns' => 'Columns'");
});

it('generates an opt-in quick-create endpoint and modal on the Blade stack', function () {
    $controller = blade_file('app/Http/Controllers/ProjectController.php');
    $routes = blade_file('routes/craft/projects.php');
    $form = blade_file('resources/views/craft/projects/form.blade.php');
    $modal = blade_file('resources/views/craft/projects/quick-create.blade.php');
    $test = blade_file('tests/Feature/Craft/ProjectTest.php');

    expect($controller)
        ->toContain("Gate::authorize('create', \$definition['model'])")
        ->toContain("'quick.client_id.name'")
        ->toContain("'craft.quick_preselect', [\$column => \$record->id]")
        ->and($routes)->toContain("->name('quick.store')")
        ->and($form)->toContain('data-craft-quick-open="client_id"')
        ->and($form)->toContain("session()->pull('craft.quick_preselect.client_id'")
        ->and($modal)->toContain('name="quick[{{ $column }}]')
        ->and($test)->toContain("it('quick-creates a client from the project form'");
});

it('renders read-only panels for reverse relations on the show page', function () {
    $controller = blade_file('app/Http/Controllers/ProjectController.php');
    $show = blade_file('resources/views/craft/projects/show.blade.php');

    expect($controller)
        ->toContain('$project->load([\'client\', \'tags\', \'tasks\', \'comments\']);');

    expect($show)
        ->toContain('$relatedItems = $project->tasks')
        ->toContain("route('craft.tasks.show', \$item)")
        ->toContain("route('craft.comments.show', \$item)")
        ->toContain("__('craft/global.no_results')");
});

it('writes HTTP feature tests instead of Livewire tests', function () {
    $test = blade_file('tests/Feature/Craft/ClientTest.php');

    expect($test)
        ->toContain('uses(RefreshDatabase::class);')
        ->toContain('$this->actingAs(CraftTestSupport::user(\'client.view\'))')
        ->toContain("->get(route('craft.clients.index'))")
        ->toContain("->get(route('craft.clients.show', \$client))")
        ->toContain("->post(route('craft.clients.store'), [")
        ->toContain("->put(route('craft.clients.update', \$client), [")
        ->toContain("->delete(route('craft.clients.destroy', \$client))")
        ->toContain("->post(route('craft.clients.restore', \$client))")
        ->toContain("it('restores a client'")
        ->not->toContain('Livewire::');

    $tag = blade_file('tests/Feature/Craft/TagTest.php');

    expect($tag)->not->toContain("it('restores a tag'");
});

it('regenerates the blade panel idempotently', function () {
    $before = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($this->outputDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $relative = str_replace($this->outputDir.'/', '', $file->getPathname());

        if (str_starts_with($relative, '.craft/')) {
            continue;
        }

        $before[$relative] = sha1_file($file->getPathname());
    }

    ksort($before);

    $result = blade_generate_panel();

    $after = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($this->outputDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $relative = str_replace($this->outputDir.'/', '', $file->getPathname());

        if (str_starts_with($relative, '.craft/')) {
            continue;
        }

        $after[$relative] = sha1_file($file->getPathname());
    }

    ksort($after);

    expect($result->created)->toBe([])
        ->and($result->conflicts)->toBe([])
        ->and($after)->toBe($before);
});
