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
 * Activity Log: a dependency-free audit trail generated for the visual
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

    $this->outputDir = $this->tempDir('/activity-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = activity_generate($this->stacks->get('livewire'), $this->config, $this->modules);
});

function activity_generate($stack, ProjectConfig $config, array $modules, ?string $outputDir = null)
{
    $test = test();

    $dir = $outputDir ?? $test->outputDir;
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $test->generator->plan($config, $modules, null, $manifest);

    return $test->generator->execute($dir, $stack, $plan, $manifest);
}

function activity_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

function activity_migration(string $dir): ?string
{
    $matches = glob($dir.'/database/migrations/*_create_craft_activity_log_table.php') ?: [];

    return $matches[0] ?? null;
}

it('parses activity_log from craft.yaml', function () {
    expect($this->config->activityLog)->toBeTrue();

    $disabled = ProjectConfig::fromArray(['project' => ['activity_log' => false]]);

    expect($disabled->activityLog)->toBeFalse()
        ->and(ProjectConfig::fromArray([])->activityLog)->toBeFalse()
        ->and(ProjectConfig::fromArray(['project' => ['activity_log' => 'yes']])->activityLog)->toBeTrue();
});

it('generates the activity migration, model, trait and controller', function () {
    $migrationPath = activity_migration($this->outputDir);

    expect($migrationPath)->not->toBeNull();

    $migration = (string) file_get_contents((string) $migrationPath);

    expect($migration)
        ->toContain("Schema::create('craft_activity_log'")
        ->toContain("\$table->string('event')->index();")
        ->toContain("\$table->string('subject_type')->nullable();")
        ->toContain("\$table->string('subject_id')->nullable();")
        ->toContain("\$table->json('changes')->nullable();")
        ->toContain("\$table->index(['subject_type', 'subject_id']);");

    $model = activity_file('app/Models/Activity.php');

    expect($model)
        ->toContain('class Activity extends Model')
        ->toContain("protected \$table = 'craft_activity_log';")
        ->toContain("'changes' => 'array'")
        ->toContain('public function subject(): MorphTo')
        ->toContain('public function causer(): BelongsTo')
        ->toContain('public function eventLabel(): string')
        ->toContain('public function subjectLabel(): string')
        ->toContain('@craft:custom start');

    $trait = activity_file('app/Models/Concerns/LogsActivity.php');

    expect($trait)
        ->toContain('trait LogsActivity')
        ->toContain('public static function bootLogsActivity(): void')
        ->toContain('static::created(')
        ->toContain('static::updated(')
        ->toContain('static::deleted(')
        ->toContain("method_exists(static::class, 'restored')")
        ->toContain('Activity::query()->create([')
        ->toContain('$user?->getAuthIdentifier()')
        ->toContain('getChanges()')
        ->toContain("'created_at', 'updated_at', 'deleted_at'");

    $controller = activity_file('app/Http/Controllers/ActivityController.php');

    expect($controller)
        ->toContain('class ActivityController extends Controller')
        ->toContain('public function index(Request $request): View')
        ->toContain("where('event', 'like'")
        ->toContain("when(\$event !== '',")
        ->toContain('->paginate(20)')
        ->toContain('@craft:custom start');
});

it('generates a read-only activity page and route', function () {
    $view = activity_file('resources/views/craft/activity/index.blade.php');

    expect($view)
        ->toContain("@component('craft.layouts.app')")
        ->toContain("@section('title', __('craft/activity.title'))")
        ->toContain("route('craft.activity.index')")
        ->toContain('craft-table')
        ->toContain('craft-activity-changes')
        ->toContain('@craft:custom start');

    $routes = activity_file('routes/craft/activity.php');

    expect($routes)
        ->toContain('use App\\Http\\Controllers\\ActivityController;')
        ->toContain("->prefix('craft/activity')")
        ->toContain("->name('craft.activity.')")
        ->toContain('permission:activity.view')
        ->toContain("Route::get('/', [ActivityController::class, 'index'])")
        ->not->toContain('Route::post')
        ->not->toContain('Route::delete');
});

it('injects the LogsActivity trait into every generated model', function () {
    foreach ($this->modules as $module) {
        $model = activity_file('app/Models/'.$module->module.'.php');

        expect($model)
            ->toContain('use App\\Models\\Concerns\\LogsActivity;')
            ->toContain('    use LogsActivity;');
    }
});

it('registers the activity navigation link and permission', function () {
    $navigation = activity_file('resources/views/craft/navigation.blade.php');

    expect($navigation)
        ->toContain("route('craft.activity.index')")
        ->toContain("__('craft/activity.title')");

    $seeder = activity_file('database/seeders/CraftPermissionsSeeder.php');

    expect($seeder)->toContain("'activity.view',");
});

it('writes a generated activity feature test', function () {
    $test = activity_file('tests/Feature/Craft/ActivityLogTest.php');

    $first = $this->modules[array_key_first($this->modules)];

    expect($test)
        ->toContain('use App\\Models\\Activity;')
        ->toContain('use App\\Models\\'.$first->module.';')
        ->toContain("CraftTestSupport::user('activity.view')")
        ->toContain("get(route('craft.activity.index'))")
        ->toContain($first->module.'::factory()->create()')
        ->toContain("->where('event', 'created')")
        ->toContain("->where('event', 'deleted')")
        ->toContain("assertRedirect('/login')");
});

it('writes activity translations for every configured locale', function () {
    $en = activity_file('lang/en/craft/activity.php');
    $ar = activity_file('lang/ar/craft/activity.php');

    expect($en)
        ->toContain("'title' => 'Activity log'")
        ->toContain("'updated' => 'Updated'");

    expect($ar)
        ->toContain("'title' => 'سجل النشاط'")
        ->toContain("'deleted' => 'حذف'");
});

it('regenerates the activity log idempotently', function () {
    $again = activity_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->created)->toBe([])
        ->and($again->conflicts)->toBe([]);
});

it('preserves custom activity regions across regeneration', function () {
    $path = $this->outputDir.'/resources/views/craft/activity/index.blade.php';

    $view = (string) file_get_contents($path);
    $view = str_replace(
        '{{-- Add your own activity widgets here — this block survives regeneration. --}}',
        '{{-- my custom activity widget --}}',
        $view,
    );

    file_put_contents($path, $view);

    $again = activity_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->conflicts)->toBe([])
        ->and((string) file_get_contents($path))->toContain('{{-- my custom activity widget --}}');
});

it('generates the same activity log through the blade stack', function () {
    $bladeDir = $this->tempDir('/activity-blade');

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
    );

    $result = activity_generate($this->stacks->get('blade'), $bladeConfig, $this->modules, $bladeDir);

    expect($result->conflicts)->toBe([])
        ->and(activity_migration($bladeDir))->not->toBeNull();

    foreach ([
        'app/Models/Activity.php',
        'app/Models/Concerns/LogsActivity.php',
        'app/Http/Controllers/ActivityController.php',
        'resources/views/craft/activity/index.blade.php',
        'routes/craft/activity.php',
        'lang/en/craft/activity.php',
        'lang/ar/craft/activity.php',
        'tests/Feature/Craft/ActivityLogTest.php',
    ] as $path) {
        expect(is_file($bladeDir.'/'.$path))->toBeTrue("missing blade [{$path}]");
    }
});

it('skips the activity log when it is disabled', function () {
    $emptyDir = $this->tempDir('/activity-none');

    $config = new ProjectConfig(
        name: $this->config->name,
        stack: 'livewire',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
    );

    activity_generate($this->stacks->get('livewire'), $config, $this->modules, $emptyDir);

    expect(is_file($emptyDir.'/app/Models/Activity.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/routes/craft/activity.php'))->toBeFalse()
        ->and(activity_migration($emptyDir))->toBeNull()
        ->and((string) file_get_contents($emptyDir.'/app/Models/Client.php'))->not->toContain('LogsActivity');
});

it('ignores the activity log on the api stack', function () {
    $apiDir = $this->tempDir('/activity-api');

    $apiConfig = new ProjectConfig(
        name: $this->config->name,
        stack: 'api',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        activityLog: true,
    );

    activity_generate($this->stacks->get('api'), $apiConfig, $this->modules, $apiDir);

    expect(is_file($apiDir.'/app/Models/Activity.php'))->toBeFalse()
        ->and(is_file($apiDir.'/app/Models/Concerns/LogsActivity.php'))->toBeFalse()
        ->and(is_file($apiDir.'/app/Http/Controllers/ActivityController.php'))->toBeFalse()
        ->and(is_file($apiDir.'/routes/craft/activity.php'))->toBeFalse()
        ->and(activity_migration($apiDir))->toBeNull()
        ->and((string) file_get_contents($apiDir.'/app/Models/Client.php'))->not->toContain('LogsActivity');
});
