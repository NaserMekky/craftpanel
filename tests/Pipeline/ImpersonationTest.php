<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;
use Illuminate\Support\Str;

/**
 * Impersonation: a session-backed support tool generated for the visual
 * stacks and ignored by the API stack.
 */
beforeEach(function () {
    $this->demo = dirname(__DIR__, 2).'/demo-app';

    $this->stacks = $this->app->make(StackRegistry::class);

    $this->generator = new Generator(
        new BlueprintLoader($this->demo),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $this->stacks,
        new StubRenderer,
    );

    [$this->config, $this->modules] = $this->generator->load();

    $this->outputDir = $this->tempDir('/impersonation-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = impersonation_generate($this->stacks->get('livewire'), $this->config, $this->modules);
});

function impersonation_generate($stack, ProjectConfig $config, array $modules, ?string $outputDir = null)
{
    $test = test();

    $dir = $outputDir ?? $test->outputDir;
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $test->generator->plan($config, $modules, null, $manifest);

    return $test->generator->execute($dir, $stack, $plan, $manifest);
}

function impersonation_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

it('parses impersonation from craft.yaml', function () {
    expect($this->config->impersonation)->toBeTrue();
});

it('generates a controller that starts and stops impersonation', function () {
    $controller = impersonation_file('app/Http/Controllers/ImpersonationController.php');

    $first = $this->modules[array_key_first($this->modules)];
    $home = 'craft.'.Str::snake(Str::pluralStudly($first->module)).'.index';

    expect($controller)
        ->toContain('class ImpersonationController extends Controller')
        ->toContain("return '{$home}';")
        ->toContain('public function index(Request $request): View')
        ->toContain('public function start(Request $request, User $user): RedirectResponse')
        ->toContain('public function stop(Request $request): RedirectResponse')
        ->toContain('abort_if($current->is($user), 403')
        ->toContain("has('craft.impersonator_id')")
        ->toContain("put('craft.impersonator_id', \$current->getAuthIdentifier())")
        ->toContain('Auth::login($user);')
        ->toContain('Auth::loginUsingId($id);')
        ->toContain('@craft:custom start');
});

it('generates a user picker and a stop banner', function () {
    $view = impersonation_file('resources/views/craft/impersonation/index.blade.php');

    expect($view)
        ->toContain("@component('craft.layouts.app')")
        ->toContain("@section('title', __('craft/impersonation.title'))")
        ->toContain("route('craft.impersonation.start', \$user)")
        ->toContain("__('craft/impersonation.impersonate')")
        ->toContain('craft-table')
        ->toContain('@craft:custom start');

    $banner = impersonation_file('resources/views/craft/partials/impersonation.blade.php');

    expect($banner)
        ->toContain("session()->has('craft.impersonator_id')")
        ->toContain("route('craft.impersonation.stop')")
        ->toContain("@method('DELETE')")
        ->toContain('craft-impersonation-banner')
        ->toContain('craft-impersonation-stop');
});

it('registers the impersonation route with a permission-guarded start', function () {
    $routes = impersonation_file('routes/craft/impersonation.php');

    expect($routes)
        ->toContain('use App\\Http\\Controllers\\ImpersonationController;')
        ->toContain("->prefix('craft/impersonation')")
        ->toContain("->name('craft.impersonation.')")
        ->toContain("Route::delete('/', [ImpersonationController::class, 'stop'])")
        ->toContain("middleware('permission:impersonation.manage')")
        ->toContain("Route::get('/', [ImpersonationController::class, 'index'])")
        ->toContain("Route::post('/{user}', [ImpersonationController::class, 'start'])");
});

it('includes the banner in navigation and registers the link and permission', function () {
    $navigation = impersonation_file('resources/views/craft/navigation.blade.php');

    expect($navigation)
        ->toContain("@includeIf('craft.partials.impersonation')")
        ->toContain("route('craft.impersonation.index')")
        ->toContain("__('craft/impersonation.title')");

    expect(impersonation_file('database/seeders/CraftPermissionsSeeder.php'))
        ->toContain("'impersonation.manage',");
});

it('writes a generated impersonation feature test', function () {
    $test = impersonation_file('tests/Feature/Craft/ImpersonationTest.php');

    $first = $this->modules[array_key_first($this->modules)];
    $home = 'craft.'.Str::snake(Str::pluralStudly($first->module)).'.index';

    expect($test)
        ->toContain('use App\\Models\\User;')
        ->toContain("CraftTestSupport::user('impersonation.manage')")
        ->toContain("post(route('craft.impersonation.start', \$target))")
        ->toContain("assertRedirect(route('{$home}'))")
        ->toContain('assertAuthenticatedAs($target)')
        ->toContain("delete(route('craft.impersonation.stop'))")
        ->toContain('assertAuthenticatedAs($admin)')
        ->toContain('assertForbidden()')
        ->toContain("assertRedirect('/login')");
});

it('writes impersonation translations for every locale', function () {
    $en = impersonation_file('lang/en/craft/impersonation.php');
    $ar = impersonation_file('lang/ar/craft/impersonation.php');

    expect($en)
        ->toContain("'title' => 'Impersonation'")
        ->toContain("'stop' => 'Stop impersonating'");

    expect($ar)
        ->toContain("'title' => 'انتحال الهوية'")
        ->toContain("'stop' => 'إنهاء الانتحال'");
});

it('regenerates impersonation idempotently', function () {
    $again = impersonation_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->created)->toBe([])
        ->and($again->conflicts)->toBe([]);
});

it('preserves custom impersonation regions across regeneration', function () {
    $path = $this->outputDir.'/resources/views/craft/impersonation/index.blade.php';

    $view = (string) file_get_contents($path);
    $view = str_replace(
        '{{-- Add your own impersonation widgets here — this block survives regeneration. --}}',
        '{{-- my custom impersonation widget --}}',
        $view,
    );

    file_put_contents($path, $view);

    $again = impersonation_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->conflicts)->toBe([])
        ->and((string) file_get_contents($path))->toContain('{{-- my custom impersonation widget --}}');
});

it('generates the same impersonation through the blade stack', function () {
    $bladeDir = $this->tempDir('/impersonation-blade');

    $bladeConfig = new ProjectConfig(
        name: $this->config->name,
        stack: 'blade',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        reports: $this->config->reports,
        settings: $this->config->settings,
        activityLog: $this->config->activityLog,
        calendar: $this->config->calendar,
        impersonation: $this->config->impersonation,
    );

    $result = impersonation_generate($this->stacks->get('blade'), $bladeConfig, $this->modules, $bladeDir);

    expect($result->conflicts)->toBe([]);

    foreach ([
        'app/Http/Controllers/ImpersonationController.php',
        'resources/views/craft/impersonation/index.blade.php',
        'resources/views/craft/partials/impersonation.blade.php',
        'routes/craft/impersonation.php',
        'lang/en/craft/impersonation.php',
        'lang/ar/craft/impersonation.php',
        'tests/Feature/Craft/ImpersonationTest.php',
    ] as $path) {
        expect(is_file($bladeDir.'/'.$path))->toBeTrue("missing blade [{$path}]");
    }
});

it('skips impersonation when it is disabled', function () {
    $emptyDir = $this->tempDir('/impersonation-none');

    $config = new ProjectConfig(
        name: $this->config->name,
        stack: 'livewire',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
    );

    impersonation_generate($this->stacks->get('livewire'), $config, $this->modules, $emptyDir);

    expect(is_file($emptyDir.'/app/Http/Controllers/ImpersonationController.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/resources/views/craft/partials/impersonation.blade.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/routes/craft/impersonation.php'))->toBeFalse();
});

it('ignores impersonation on the api stack', function () {
    $apiDir = $this->tempDir('/impersonation-api');

    $apiConfig = new ProjectConfig(
        name: $this->config->name,
        stack: 'api',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        impersonation: true,
    );

    impersonation_generate($this->stacks->get('api'), $apiConfig, $this->modules, $apiDir);

    expect(is_file($apiDir.'/app/Http/Controllers/ImpersonationController.php'))->toBeFalse()
        ->and(is_file($apiDir.'/resources/views/craft/impersonation/index.blade.php'))->toBeFalse()
        ->and(is_file($apiDir.'/routes/craft/impersonation.php'))->toBeFalse();
});
