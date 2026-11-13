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
 * Calendar: a project-level month grid that aggregates dates from several
 * modules for the visual stacks and is ignored by the API stack.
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

    $this->outputDir = $this->tempDir('/calendar-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = calendar_generate($this->stacks->get('livewire'), $this->config, $this->modules);
});

function calendar_generate($stack, ProjectConfig $config, array $modules, ?string $outputDir = null)
{
    $test = test();

    $dir = $outputDir ?? $test->outputDir;
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $test->generator->plan($config, $modules, null, $manifest);

    return $test->generator->execute($dir, $stack, $plan, $manifest);
}

function calendar_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

it('parses calendar sources from craft.yaml', function () {
    expect($this->config->calendar)->toHaveCount(2)
        ->and($this->config->calendar[0]->module)->toBe('Task')
        ->and($this->config->calendar[0]->dateField)->toBe('due_date')
        ->and($this->config->calendar[0]->titleField)->toBe('title')
        ->and($this->config->calendar[1]->module)->toBe('Project')
        ->and($this->config->calendar[1]->endField)->toBe('due_date')
        ->and($this->config->calendar[1]->color)->toBe('#0ea5e9');

    expect(ProjectConfig::fromArray([])->calendar)->toBe([]);
});

it('generates a controller with baked sources and month navigation', function () {
    $controller = calendar_file('app/Http/Controllers/CalendarController.php');

    expect($controller)
        ->toContain('class CalendarController extends Controller')
        ->toContain('protected function sources(): array')
        ->toContain("'model' => 'App\\\\Models\\\\Task'")
        ->toContain("'route' => 'craft.tasks.edit'")
        ->toContain("'date_field' => 'due_date'")
        ->toContain("'end_field' => 'due_date'")
        ->toContain("'title_field' => 'title'")
        ->toContain("'color' => '#0ea5e9'")
        ->toContain('public function index(Request $request): View')
        ->toContain("whereDate(\$dateField, '<=', \$gridEnd->toDateString())")
        ->toContain('->limit(500)')
        ->toContain('@craft:custom start');
});

it('generates a month grid view with events and a legend', function () {
    $view = calendar_file('resources/views/craft/calendar/index.blade.php');

    expect($view)
        ->toContain("@component('craft.layouts.app')")
        ->toContain("@section('title', __('craft/calendar.title'))")
        ->toContain("route('craft.calendar.index'")
        ->toContain('craft-calendar-grid')
        ->toContain('data-date="{{ $day[\'date\']->toDateString() }}"')
        ->toContain("{{ \$event['url'] }}")
        ->toContain("{{ \$event['title'] }}")
        ->toContain('craft-calendar-legend')
        ->toContain('@craft:custom start');
});

it('generates a read-only calendar route and permission', function () {
    $routes = calendar_file('routes/craft/calendar.php');

    expect($routes)
        ->toContain('use App\\Http\\Controllers\\CalendarController;')
        ->toContain("->prefix('craft/calendar')")
        ->toContain("->name('craft.calendar.')")
        ->toContain('permission:calendar.view')
        ->toContain("Route::get('/', [CalendarController::class, 'index'])")
        ->not->toContain('Route::post')
        ->not->toContain('Route::delete');

    expect(calendar_file('database/seeders/CraftPermissionsSeeder.php'))->toContain("'calendar.view',");
});

it('registers the calendar navigation link', function () {
    $navigation = calendar_file('resources/views/craft/navigation.blade.php');

    expect($navigation)
        ->toContain("route('craft.calendar.index')")
        ->toContain("__('craft/calendar.title')");
});

it('writes a generated calendar feature test', function () {
    $test = calendar_file('tests/Feature/Craft/CalendarTest.php');

    expect($test)
        ->toContain('use App\\Models\\Task;')
        ->toContain("CraftTestSupport::user('calendar.view')")
        ->toContain("get(route('craft.calendar.index', ['month' => '2026-05']))")
        ->toContain('Task::factory()->create(')
        ->toContain("'due_date' => '2026-05-15'")
        ->toContain("'title' => 'Calendar smoke event'")
        ->toContain("assertSee('Calendar smoke event')")
        ->toContain("assertRedirect('/login')");
});

it('writes calendar translations with weekdays for every locale', function () {
    $en = calendar_file('lang/en/craft/calendar.php');
    $ar = calendar_file('lang/ar/craft/calendar.php');

    expect($en)
        ->toContain("'title' => 'Calendar'")
        ->toContain("'today' => 'Today'")
        ->toContain("'mon' => 'Mon'");

    expect($ar)
        ->toContain("'title' => 'التقويم'")
        ->toContain("'today' => 'اليوم'")
        ->toContain("'mon' => 'الإثنين'");
});

it('regenerates the calendar idempotently', function () {
    $again = calendar_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->created)->toBe([])
        ->and($again->conflicts)->toBe([]);
});

it('preserves custom calendar regions across regeneration', function () {
    $path = $this->outputDir.'/resources/views/craft/calendar/index.blade.php';

    $view = (string) file_get_contents($path);
    $view = str_replace(
        '{{-- Add your own calendar widgets here — this block survives regeneration. --}}',
        '{{-- my custom calendar widget --}}',
        $view,
    );

    file_put_contents($path, $view);

    $again = calendar_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->conflicts)->toBe([])
        ->and((string) file_get_contents($path))->toContain('{{-- my custom calendar widget --}}');
});

it('generates the same calendar through the blade stack', function () {
    $bladeDir = $this->tempDir('/calendar-blade');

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
    );

    $result = calendar_generate($this->stacks->get('blade'), $bladeConfig, $this->modules, $bladeDir);

    expect($result->conflicts)->toBe([]);

    foreach ([
        'app/Http/Controllers/CalendarController.php',
        'resources/views/craft/calendar/index.blade.php',
        'routes/craft/calendar.php',
        'lang/en/craft/calendar.php',
        'lang/ar/craft/calendar.php',
        'tests/Feature/Craft/CalendarTest.php',
    ] as $path) {
        expect(is_file($bladeDir.'/'.$path))->toBeTrue("missing blade [{$path}]");
    }
});

it('skips the calendar when it is disabled', function () {
    $emptyDir = $this->tempDir('/calendar-none');

    $config = new ProjectConfig(
        name: $this->config->name,
        stack: 'livewire',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
    );

    calendar_generate($this->stacks->get('livewire'), $config, $this->modules, $emptyDir);

    expect(is_file($emptyDir.'/app/Http/Controllers/CalendarController.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/routes/craft/calendar.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/lang/en/craft/calendar.php'))->toBeFalse();
});

it('ignores the calendar on the api stack', function () {
    $apiDir = $this->tempDir('/calendar-api');

    $apiConfig = new ProjectConfig(
        name: $this->config->name,
        stack: 'api',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        calendar: $this->config->calendar,
    );

    calendar_generate($this->stacks->get('api'), $apiConfig, $this->modules, $apiDir);

    expect(is_file($apiDir.'/app/Http/Controllers/CalendarController.php'))->toBeFalse()
        ->and(is_file($apiDir.'/resources/views/craft/calendar/index.blade.php'))->toBeFalse()
        ->and(is_file($apiDir.'/routes/craft/calendar.php'))->toBeFalse()
        ->and(is_file($apiDir.'/lang/en/craft/calendar.php'))->toBeFalse();
});
