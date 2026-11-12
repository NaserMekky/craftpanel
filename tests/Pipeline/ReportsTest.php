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
 * Reports Lite: project-level dashboards generated from `project.reports`.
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

    $this->outputDir = $this->tempDir('/reports-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = reports_generate($this->stacks->get('livewire'), $this->config, $this->modules);
});

function reports_generate($stack, ProjectConfig $config, array $modules, ?string $outputDir = null)
{
    $test = test();

    $dir = $outputDir ?? $test->outputDir;
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $test->generator->plan($config, $modules, null, $manifest);

    return $test->generator->execute($dir, $stack, $plan, $manifest);
}

function reports_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

it('parses reports from craft.yaml with labels and defaults', function () {
    expect($this->config->reports)->toHaveCount(5);

    $first = $this->config->reports[0];

    expect($first->name)->toBe('tasks_by_priority')
        ->and($first->module)->toBe('Task')
        ->and($first->type)->toBe('bar')
        ->and($first->groupBy)->toBe('priority')
        ->and($first->aggregate)->toBe('count')
        ->and($first->field)->toBeNull()
        ->and($first->limit)->toBe(12)
        ->and($first->labelFor('ar'))->toBe('المهام حسب الأولوية')
        ->and($first->labelFor('fr'))->toBe('Tasks by priority');

    $monthly = $this->config->reports[3];

    expect($monthly->groupBy)->toBe('created_at')
        ->and($monthly->dateGranularity)->toBe('month')
        ->and($monthly->type)->toBe('line');
});

it('generates a report controller with baked definitions and date bucketing', function () {
    $controller = reports_file('app/Http/Controllers/ReportController.php');

    expect($controller)
        ->toContain('class ReportController extends Controller')
        ->toContain("'name' => 'tasks_by_priority'")
        ->toContain("'model' => 'App\\\\Models\\\\Task'")
        ->toContain("'group_by' => 'priority'")
        ->toContain("'aggregate' => 'sum'")
        ->toContain("'field' => 'budget'")
        ->toContain("'date_granularity' => 'month'")
        ->toContain('protected function dateGroupExpression')
        ->toContain("'mysql', 'mariadb'")
        ->toContain('strftime')
        ->toContain('groupByRaw')
        ->toContain('@craft:custom start');
});

it('generates one dashboard view with SVG bar, line, donut and table branches', function () {
    $view = reports_file('resources/views/craft/reports/index.blade.php');

    expect($view)
        ->toContain("@component('craft.layouts.app')")
        ->toContain("@section('title', __('craft/reports.title'))")
        ->toContain('craft-report-grid')
        ->toContain('craft-chart craft-chart-bar')
        ->toContain('craft-chart craft-chart-line')
        ->toContain('craft-chart craft-chart-donut')
        ->toContain('<rect')
        ->toContain('<polyline')
        ->toContain('<circle')
        ->toContain('craft-report-table')
        ->toContain('@craft:custom start');
});

it('registers the reports route, navigation link and permission', function () {
    $routes = reports_file('routes/craft/reports.php');

    expect($routes)
        ->toContain('use App\Http\Controllers\ReportController;')
        ->toContain("->prefix('craft/reports')")
        ->toContain("->name('craft.reports.')")
        ->toContain('permission:report.view')
        ->toContain("Route::get('/', [ReportController::class, 'index'])");

    $navigation = reports_file('resources/views/craft/navigation.blade.php');

    expect($navigation)
        ->toContain("route('craft.reports.index')")
        ->toContain("__('craft/reports.title')");

    $seeder = reports_file('database/seeders/CraftPermissionsSeeder.php');

    expect($seeder)->toContain("'report.view',");
});

it('writes a generated report feature test', function () {
    $test = reports_file('tests/Feature/Craft/ReportsTest.php');

    expect($test)
        ->toContain('use App\\Models\\Project;')
        ->toContain('use App\\Models\\Task;')
        ->toContain('Project::factory()->count(3)->create();')
        ->toContain("CraftTestSupport::user('report.view')")
        ->toContain("get(route('craft.reports.index'))")
        ->toContain('assertRedirect(\'/login\')');
});

it('writes report translations for every configured locale', function () {
    $en = reports_file('lang/en/craft/reports.php');
    $ar = reports_file('lang/ar/craft/reports.php');

    expect($en)
        ->toContain("'title' => 'Reports'")
        ->toContain("'no_data' => 'No data to display.'")
        ->toContain("'avg' => 'Average'");

    expect($ar)
        ->toContain("'title' => 'التقارير'")
        ->toContain("'empty' => 'لا توجد تقارير معرّفة بعد");
});

it('regenerates reports idempotently', function () {
    $again = reports_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->created)->toBe([])
        ->and($again->conflicts)->toBe([]);
});

it('preserves custom report regions across regeneration', function () {
    $path = $this->outputDir.'/resources/views/craft/reports/index.blade.php';

    $view = (string) file_get_contents($path);
    $view = str_replace(
        '{{-- Add your own report widgets here — this block survives regeneration. --}}',
        '{{-- my custom widget --}}',
        $view,
    );

    file_put_contents($path, $view);

    $again = reports_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->conflicts)->toBe([])
        ->and((string) file_get_contents($path))->toContain('{{-- my custom widget --}}');
});

it('generates the same reports through the blade stack', function () {
    $bladeDir = $this->tempDir('/reports-blade');

    $bladeConfig = new ProjectConfig(
        name: $this->config->name,
        stack: 'blade',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        reports: $this->config->reports,
    );

    $result = reports_generate($this->stacks->get('blade'), $bladeConfig, $this->modules, $bladeDir);

    expect($result->conflicts)->toBe([]);

    foreach ([
        'app/Http/Controllers/ReportController.php',
        'resources/views/craft/reports/index.blade.php',
        'routes/craft/reports.php',
        'lang/en/craft/reports.php',
        'lang/ar/craft/reports.php',
        'tests/Feature/Craft/ReportsTest.php',
    ] as $path) {
        expect(is_file($bladeDir.'/'.$path))->toBeTrue("missing blade [{$path}]");
    }
});

it('skips report files when no reports are configured', function () {
    $emptyDir = $this->tempDir('/reports-none');

    $config = new ProjectConfig(
        name: $this->config->name,
        stack: 'livewire',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
    );

    reports_generate($this->stacks->get('livewire'), $config, $this->modules, $emptyDir);

    expect(is_file($emptyDir.'/app/Http/Controllers/ReportController.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/routes/craft/reports.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/lang/en/craft/reports.php'))->toBeFalse();
});
