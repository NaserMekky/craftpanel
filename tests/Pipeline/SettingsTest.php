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
 * Settings: project-level key/value admin pages generated from
 * `project.settings`.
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

    $this->outputDir = $this->tempDir('/settings-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = settings_generate($this->stacks->get('livewire'), $this->config, $this->modules);
});

function settings_generate($stack, ProjectConfig $config, array $modules, ?string $outputDir = null)
{
    $test = test();

    $dir = $outputDir ?? $test->outputDir;
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $test->generator->plan($config, $modules, null, $manifest);

    return $test->generator->execute($dir, $stack, $plan, $manifest);
}

function settings_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

function settings_migration(string $dir): ?string
{
    $matches = glob($dir.'/database/migrations/*_create_craft_settings_table.php') ?: [];

    return $matches[0] ?? null;
}

it('parses settings from craft.yaml with types, defaults and labels', function () {
    expect($this->config->settings)->toHaveCount(5);

    $first = $this->config->settings[0];

    expect($first->key)->toBe('site_name')
        ->and($first->type)->toBe('string')
        ->and($first->default)->toBe('CraftFlow')
        ->and($first->required)->toBeTrue()
        ->and($first->labelFor('ar'))->toBe('اسم الموقع')
        ->and($first->labelFor('fr'))->toBe('Site name');

    $currency = $this->config->settings[2];

    expect($currency->type)->toBe('select')
        ->and($currency->options)->toBe(['USD', 'EUR', 'SAR'])
        ->and($currency->defaultValue())->toBe('USD');

    $maintenance = $this->config->settings[3];

    expect($maintenance->type)->toBe('boolean')
        ->and($maintenance->defaultValue())->toBe('0');
});

it('generates the settings migration, model and controller', function () {
    $migrationPath = settings_migration($this->outputDir);

    expect($migrationPath)->not->toBeNull();

    $migration = (string) file_get_contents((string) $migrationPath);

    expect($migration)
        ->toContain("Schema::create('craft_settings'")
        ->toContain("\$table->string('key')->unique();")
        ->toContain("\$table->text('value')->nullable();");

    $model = settings_file('app/Models/Setting.php');

    expect($model)
        ->toContain('class Setting extends Model')
        ->toContain("protected \$table = 'craft_settings';")
        ->toContain('public static function fetch')
        ->toContain('public static function store')
        ->toContain('@craft:custom start');

    $controller = settings_file('app/Http/Controllers/SettingController.php');

    expect($controller)
        ->toContain('class SettingController extends Controller')
        ->toContain("'key' => 'site_name'")
        ->toContain("'type' => 'select'")
        ->toContain("'options' =>")
        ->toContain("'required' => true")
        ->toContain('public function update(Request $request)')
        ->toContain('Rule::in($definition[\'options\'])')
        ->toContain('@craft:custom start');
});

it('generates a settings page with inputs for every type', function () {
    $view = settings_file('resources/views/craft/settings/index.blade.php');

    expect($view)
        ->toContain("@component('craft.layouts.app')")
        ->toContain("@section('title', __('craft/settings.title'))")
        ->toContain('craft-form-grid')
        ->toContain('craft-input')
        ->toContain('<textarea')
        ->toContain('<select')
        ->toContain('type="checkbox"')
        ->toContain("'color' => 'color'")
        ->toContain("'email' => 'email'")
        ->toContain('@craft:custom start');
});

it('registers the settings route, navigation link and permission', function () {
    $routes = settings_file('routes/craft/settings.php');

    expect($routes)
        ->toContain('use App\Http\Controllers\SettingController;')
        ->toContain("->prefix('craft/settings')")
        ->toContain("->name('craft.settings.')")
        ->toContain('permission:settings.manage')
        ->toContain("Route::get('/', [SettingController::class, 'index'])")
        ->toContain("Route::put('/', [SettingController::class, 'update'])");

    $navigation = settings_file('resources/views/craft/navigation.blade.php');

    expect($navigation)
        ->toContain("route('craft.settings.index')")
        ->toContain("__('craft/settings.title')");

    $seeder = settings_file('database/seeders/CraftPermissionsSeeder.php');

    expect($seeder)->toContain("'settings.manage',");
});

it('writes a generated settings feature test', function () {
    $test = settings_file('tests/Feature/Craft/SettingsTest.php');

    expect($test)
        ->toContain('use App\\Models\\Setting;')
        ->toContain("CraftTestSupport::user('settings.manage')")
        ->toContain("put(route('craft.settings.update')")
        ->toContain("'site_name' => 'CraftFlow'")
        ->toContain("Setting::fetch('site_name')")
        ->toContain("assertRedirect('/login')");
});

it('writes settings translations for every configured locale', function () {
    $en = settings_file('lang/en/craft/settings.php');
    $ar = settings_file('lang/ar/craft/settings.php');

    expect($en)
        ->toContain("'title' => 'Settings'")
        ->toContain("'saved' => 'Settings saved.'");

    expect($ar)
        ->toContain("'title' => 'الإعدادات'")
        ->toContain("'save' => 'حفظ الإعدادات'");
});

it('regenerates settings idempotently', function () {
    $again = settings_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->created)->toBe([])
        ->and($again->conflicts)->toBe([]);
});

it('preserves custom settings regions across regeneration', function () {
    $path = $this->outputDir.'/resources/views/craft/settings/index.blade.php';

    $view = (string) file_get_contents($path);
    $view = str_replace(
        '{{-- Add your own settings widgets here — this block survives regeneration. --}}',
        '{{-- my custom settings widget --}}',
        $view,
    );

    file_put_contents($path, $view);

    $again = settings_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->conflicts)->toBe([])
        ->and((string) file_get_contents($path))->toContain('{{-- my custom settings widget --}}');
});

it('generates the same settings through the blade stack', function () {
    $bladeDir = $this->tempDir('/settings-blade');

    $bladeConfig = new ProjectConfig(
        name: $this->config->name,
        stack: 'blade',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        reports: $this->config->reports,
        settings: $this->config->settings,
    );

    $result = settings_generate($this->stacks->get('blade'), $bladeConfig, $this->modules, $bladeDir);

    expect($result->conflicts)->toBe([])
        ->and(settings_migration($bladeDir))->not->toBeNull();

    foreach ([
        'app/Models/Setting.php',
        'app/Http/Controllers/SettingController.php',
        'resources/views/craft/settings/index.blade.php',
        'routes/craft/settings.php',
        'lang/en/craft/settings.php',
        'lang/ar/craft/settings.php',
        'tests/Feature/Craft/SettingsTest.php',
    ] as $path) {
        expect(is_file($bladeDir.'/'.$path))->toBeTrue("missing blade [{$path}]");
    }
});

it('skips settings files when no settings are configured', function () {
    $emptyDir = $this->tempDir('/settings-none');

    $config = new ProjectConfig(
        name: $this->config->name,
        stack: 'livewire',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
    );

    settings_generate($this->stacks->get('livewire'), $config, $this->modules, $emptyDir);

    expect(is_file($emptyDir.'/app/Models/Setting.php'))->toBeFalse()
        ->and(is_file($emptyDir.'/routes/craft/settings.php'))->toBeFalse()
        ->and(settings_migration($emptyDir))->toBeNull();
});
