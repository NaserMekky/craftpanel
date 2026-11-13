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
 * The same kitchen-sink blueprints through the API stack: JSON controllers,
 * API Resources, Sanctum routes and JSON feature tests.
 */
beforeEach(function () {
    $this->demo = dirname(__DIR__, 2).'/demo-app';

    $this->stacks = $this->app->make(StackRegistry::class);
    $this->stack = $this->stacks->get('api');

    $this->generator = new Generator(
        new BlueprintLoader($this->demo),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $this->stacks,
        new StubRenderer,
    );

    [$config, $this->modules] = $this->generator->load();

    // The demo blueprints declare `stack: livewire`; this scenario forces
    // the very same modules through the API stack instead.
    $this->config = new ProjectConfig(
        name: $config->name,
        stack: 'api',
        theme: $config->theme,
        locales: $config->locales,
        defaultLocale: $config->defaultLocale,
        schema: $config->schema,
        reports: $config->reports,
        settings: $config->settings,
        activityLog: $config->activityLog,
    );

    $this->outputDir = $this->tempDir('/api-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = api_generate_panel();
});

function api_generate_panel()
{
    $test = test();

    $plan = $test->generator->plan($test->config, $test->modules, null, $test->manifest);

    return $test->generator->execute($test->outputDir, $test->stack, $plan, $test->manifest);
}

function api_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

it('registers the api stack alongside livewire and blade', function () {
    expect($this->stacks->names())->toContain('livewire', 'blade', 'api');
});

it('generates the api panel without conflicts', function () {
    expect($this->result->conflicts)->toBe([])
        ->and($this->result->created)->not->toBeEmpty()
        ->and($this->result->skipped)->toBe([]);
});

it('writes controllers, resources, routes and JSON tests for every module', function () {
    foreach (['Client', 'Project', 'Task', 'Tag', 'Comment'] as $module) {
        $plural = strtolower($module).'s';

        api_file('app/Http/Controllers/Api/'.$module.'Controller.php');
        api_file('app/Http/Resources/'.$module.'Resource.php');
        api_file('app/Http/Requests/Store'.$module.'Request.php');
        api_file('app/Http/Requests/Update'.$module.'Request.php');
        api_file('routes/api-craft/'.$plural.'.php');
        api_file('tests/Feature/Craft/Api/'.$module.'ApiTest.php');
    }

    expect($this->manifest->read()['stack'])->toBe('api');
});

it('does not generate views, navigation or translations', function () {
    foreach ([
        'resources/views/craft/navigation.blade.php',
        'resources/views/craft/clients/index.blade.php',
        'lang/en/craft/clients.php',
        'lang/ar/craft/clients.php',
        'lang/en/craft/global.php',
    ] as $path) {
        expect(is_file($this->outputDir.'/'.$path))->toBeFalse("unexpected [{$path}]");
    }
});

it('builds a JSON controller with search, filters, sorting and soft deletes', function () {
    $controller = api_file('app/Http/Controllers/Api/ClientController.php');

    expect($controller)
        ->toContain('namespace App\Http\Controllers\Api;')
        ->toContain('class ClientController extends Controller')
        ->toContain('protected array $sortable = [')
        ->toContain("\$search = (string) \$request->query('search', '')")
        ->toContain("\$sortField = (string) \$request->query('sort', 'id')")
        ->toContain('$trashed ? Client::onlyTrashed() : Client::query()')
        ->toContain('->when($request->filled(\'is_active\')')
        ->toContain('$query->orWhere(\'email\', \'like\', "%{$search}%")')
        ->toContain('->paginate(15)')
        ->toContain('->withQueryString()')
        ->toContain('return ClientResource::collection($clients);')
        ->toContain('Response::HTTP_CREATED')
        ->toContain('return response()->noContent();')
        ->toContain("Gate::authorize('restore'")
        ->toContain('@craft:custom start');

    $project = api_file('app/Http/Controllers/Api/ProjectController.php');

    expect($project)
        ->toContain("->with(['client', 'tags'])")
        ->toContain('$project->tags()->sync(array_map(\'intval\', $validated[\'tags\'] ?? []));')
        ->toContain('collect($validated)->except([\'tags\'])')
        ->toContain('return new ProjectResource($project->refresh()->load([\'client\', \'tags\']));');
});

it('builds an API Resource with fields and whenLoaded relations', function () {
    $resource = api_file('app/Http/Resources/ProjectResource.php');

    expect($resource)
        ->toContain('namespace App\Http\Resources;')
        ->toContain('class ProjectResource extends JsonResource')
        ->toContain("'id' => \$this->id,")
        ->toContain("'name' => \$this->name,")
        ->toContain("'status' => \$this->status,")
        ->toContain("'client' => ClientResource::make(\$this->whenLoaded('client')),")
        ->toContain("'tags' => TagResource::collection(\$this->whenLoaded('tags')),")
        ->toContain("'comments' => CommentResource::collection(\$this->whenLoaded('comments')),")
        ->toContain("'created_at' => \$this->created_at,")
        ->toContain("'deleted_at' => \$this->deleted_at,");

    $client = api_file('app/Http/Resources/ClientResource.php');

    expect($client)
        ->toContain("'projects' => ProjectResource::collection(\$this->whenLoaded('projects')),")
        ->not->toContain("'password'");
});

it('generates Sanctum routes with per-action permissions', function () {
    $routes = api_file('routes/api-craft/clients.php');

    expect($routes)
        ->toContain('use App\Http\Controllers\Api\ClientController;')
        ->toContain("Route::middleware(['auth:sanctum'])")
        ->toContain("->prefix('craft/clients')")
        ->toContain("->name('api.craft.clients.')")
        ->toContain("Route::get('/', [ClientController::class, 'index'])")
        ->toContain("Route::post('/', [ClientController::class, 'store'])")
        ->toContain("Route::get('/{client}', [ClientController::class, 'show'])")
        ->toContain("Route::match(['put', 'patch'], '/{client}', [ClientController::class, 'update'])")
        ->toContain("Route::delete('/{client}', [ClientController::class, 'destroy'])")
        ->toContain("Route::post('/{client}/restore', [ClientController::class, 'restore'])")
        ->toContain("->middleware('permission:client.view')")
        ->toContain("->middleware('permission:client.create')")
        ->toContain("->middleware('permission:client.update')")
        ->toContain("->middleware('permission:client.delete')")
        ->toContain("->middleware('permission:client.restore')")
        ->toContain('->withTrashed();');

    $tags = api_file('routes/api-craft/tags.php');

    expect($tags)->not->toContain("->name('restore')");
});

it('writes JSON feature tests with Sanctum authentication', function () {
    $test = api_file('tests/Feature/Craft/Api/ClientApiTest.php');

    expect($test)
        ->toContain('uses(RefreshDatabase::class);')
        ->toContain('use Laravel\Sanctum\Sanctum;')
        ->toContain("Sanctum::actingAs(CraftTestSupport::user('client.view'));")
        ->toContain("->getJson(route('api.craft.clients.index'))")
        ->toContain("->getJson(route('api.craft.clients.show', \$client))")
        ->toContain("->postJson(route('api.craft.clients.store'), [")
        ->toContain("->putJson(route('api.craft.clients.update', \$client), [")
        ->toContain("->deleteJson(route('api.craft.clients.destroy', \$client))")
        ->toContain('->assertNoContent();')
        ->toContain("->postJson(route('api.craft.clients.restore', \$client))")
        ->toContain("it('restores a client'")
        ->toContain('->assertUnauthorized();')
        ->toContain('->assertForbidden();')
        ->not->toContain('Livewire::')
        ->not->toContain('assertRedirect');

    $tag = api_file('tests/Feature/Craft/Api/TagApiTest.php');

    expect($tag)->not->toContain("it('restores a tag'");
});

it('writes only the permissions seeder and test helper at project level', function () {
    api_file('database/seeders/CraftPermissionsSeeder.php');
    api_file('tests/Craft/CraftTestSupport.php');

    expect(is_file($this->outputDir.'/resources/views/craft/navigation.blade.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/lang/en/craft/global.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/app/Http/Controllers/ReportController.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/routes/craft/reports.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/app/Http/Controllers/SettingController.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/routes/craft/settings.php'))->toBeFalse()
        ->and(glob($this->outputDir.'/database/migrations/*_create_craft_settings_table.php') ?: [])->toBe([])
        ->and(is_file($this->outputDir.'/app/Models/Activity.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/app/Models/Concerns/LogsActivity.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/app/Http/Controllers/ActivityController.php'))->toBeFalse()
        ->and(is_file($this->outputDir.'/routes/craft/activity.php'))->toBeFalse()
        ->and(glob($this->outputDir.'/database/migrations/*_create_craft_activity_log_table.php') ?: [])->toBe([])
        ->and(api_file('app/Models/Client.php'))->not->toContain('LogsActivity');
});

it('regenerates the api panel idempotently', function () {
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

    $result = api_generate_panel();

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
