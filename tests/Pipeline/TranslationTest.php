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
 * Content translations: `translatable: true` fields store a locale map in a
 * JSON column and render one input per configured locale.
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

    $this->outputDir = $this->tempDir('/translation-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = translation_generate($this->stacks->get('livewire'), $this->config, $this->modules);
});

function translation_generate($stack, ProjectConfig $config, array $modules, ?string $outputDir = null)
{
    $test = test();

    $dir = $outputDir ?? $test->outputDir;
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $test->generator->plan($config, $modules, null, $manifest);

    return $test->generator->execute($dir, $stack, $plan, $manifest);
}

function translation_file(string $path, ?string $dir = null): string
{
    $full = ($dir ?? test()->outputDir).'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

/**
 * A config for the same modules on another stack.
 */
function translation_config(ProjectConfig $source, string $stack): ProjectConfig
{
    return new ProjectConfig(
        name: $source->name,
        stack: $stack,
        theme: $source->theme,
        locales: $source->locales,
        defaultLocale: $source->defaultLocale,
        schema: $source->schema,
        reports: $source->reports,
        settings: $source->settings,
        activityLog: $source->activityLog,
        calendar: $source->calendar,
        impersonation: $source->impersonation,
    );
}

it('resolves translatable fields as nullable JSON maps without list helpers', function () {
    $resolved = (new Resolver(new FieldRegistry))->resolve($this->modules['Project'], $this->modules);

    $headline = null;

    foreach ($resolved->fields as $field) {
        if ($field->definition->name === 'headline') {
            $headline = $field;
        }
    }

    expect($headline)->not->toBeNull()
        ->and($headline->translatable)->toBeTrue()
        ->and($headline->cast)->toBe("'array'")
        ->and($headline->list['searchable'])->toBeFalse()
        ->and($headline->list['sortable'])->toBeFalse()
        ->and($headline->list['filter'])->toBeFalse()
        ->and($headline->migrationLine)->toBe("\$table->json('headline')->nullable();");
});

it('writes JSON columns for translatable fields', function () {
    $migrations = glob($this->outputDir.'/database/migrations/*_create_projects_table.php') ?: [];

    expect($migrations)->toHaveCount(1);

    $migration = (string) file_get_contents($migrations[0]);

    expect($migration)
        ->toContain("\$table->json('headline')->nullable();")
        ->toContain("\$table->json('summary')->nullable();");
});

it('adds the HasTranslations trait and array casts to the model', function () {
    $model = translation_file('app/Models/Project.php');

    expect($model)
        ->toContain('use App\\Models\\Concerns\\HasTranslations;')
        ->toContain('use HasTranslations;')
        ->toContain("'headline' => 'array',")
        ->toContain("'summary' => 'array',")
        ->toContain("'headline',");
});

it('generates a dependency-free HasTranslations concern', function () {
    $trait = translation_file('app/Models/Concerns/HasTranslations.php');

    expect($trait)
        ->toContain('namespace App\\Models\\Concerns;')
        ->toContain('trait HasTranslations')
        ->toContain('public function getTranslation(string $field, ?string $locale = null): ?string')
        ->toContain('public function setTranslation(string $field, string $locale, ?string $value): static')
        ->toContain("config('app.fallback_locale', 'en')")
        ->toContain('@craft:custom start');
});

it('expands request rules per locale', function () {
    $store = translation_file('app/Http/Requests/StoreProjectRequest.php');
    $update = translation_file('app/Http/Requests/UpdateProjectRequest.php');

    foreach ([$store, $update] as $request) {
        expect($request)
            ->toContain("'headline' => ['array'],")
            ->toContain("'headline.en' => ['required', 'string', 'max:160'],")
            ->toContain("'headline.ar' => ['nullable', 'string', 'max:160'],")
            ->toContain("'summary' => ['nullable', 'array'],")
            ->toContain("'summary.en' => ['nullable', 'string'],")
            ->toContain("'summary.ar' => ['nullable', 'string'],");
    }
});

it('hydrates and validates translatable Livewire properties', function () {
    $form = translation_file('app/Livewire/Projects/Form.php');

    expect($form)
        ->toContain('public array $headline = [];')
        ->toContain('public array $summary = [];')
        ->toContain("\$this->headline = \$project->getAttribute('headline') ?? [];")
        ->toContain("\$this->summary = \$project->getAttribute('summary') ?? [];");
});

it('renders one input per locale in the Livewire form', function () {
    $view = translation_file('resources/views/livewire/projects/form.blade.php');

    expect($view)
        ->toContain('wire:model="headline.en"')
        ->toContain('wire:model="headline.ar"')
        ->toContain('wire:model="summary.en"')
        ->toContain("@error('headline.en')")
        ->toContain('data-locale="en"')
        ->toContain('data-locale="ar"');
});

it('shows the current translation in the Livewire table', function () {
    $table = translation_file('resources/views/livewire/projects/table.blade.php');

    expect($table)->toContain("{{ \$project->getTranslation('headline') }}");
});

it('renders locale inputs and translated values in the blade stack', function () {
    $bladeDir = $this->tempDir('/translation-blade');

    $result = translation_generate(
        $this->stacks->get('blade'),
        translation_config($this->config, 'blade'),
        $this->modules,
        $bladeDir,
    );

    expect($result->conflicts)->toBe([]);

    $form = translation_file('resources/views/craft/projects/form.blade.php', $bladeDir);

    expect($form)
        ->toContain('name="headline[en]"')
        ->toContain('name="headline[ar]"')
        ->toContain("old('headline.en', \$project?->getTranslation('headline', 'en'))")
        ->toContain('name="summary[ar]"')
        ->toContain('data-locale="ar"');

    expect(translation_file('resources/views/craft/projects/index.blade.php', $bladeDir))
        ->toContain("{{ \$project->getTranslation('headline') }}");

    expect(translation_file('resources/views/craft/projects/show.blade.php', $bladeDir))
        ->toContain("\$project->getTranslation('headline')")
        ->toContain("\$project->getTranslation('summary')");

    expect(translation_file('app/Models/Concerns/HasTranslations.php', $bladeDir))
        ->toContain('trait HasTranslations');
});

it('exposes the raw locale map in the API resource and payloads', function () {
    $apiDir = $this->tempDir('/translation-api');

    $result = translation_generate(
        $this->stacks->get('api'),
        translation_config($this->config, 'api'),
        $this->modules,
        $apiDir,
    );

    expect($result->conflicts)->toBe([]);

    expect(translation_file('app/Http/Resources/ProjectResource.php', $apiDir))
        ->toContain("'headline' => \$this->headline,")
        ->toContain("'summary' => \$this->summary,");

    expect(translation_file('tests/Feature/Craft/Api/ProjectApiTest.php', $apiDir))
        ->toContain("'headline' => ['en' => 'A test value', 'ar' => 'A test value'],");

    expect(translation_file('app/Models/Concerns/HasTranslations.php', $apiDir))
        ->toContain('trait HasTranslations');
});

it('builds translatable factory values for every locale', function () {
    $factory = translation_file('database/factories/ProjectFactory.php');

    expect($factory)
        ->toContain("'headline' => ['en' =>")
        ->toContain("'ar' =>")
        ->toContain("'summary' => ['en' =>")
        ->toContain('fake()');
});

it('does not generate the trait when no field is translatable', function () {
    $dir = $this->tempDir('/translation-none');

    $modules = ['Client' => $this->modules['Client']];

    translation_generate(
        $this->stacks->get('livewire'),
        translation_config($this->config, 'livewire'),
        $modules,
        $dir,
    );

    expect(is_file($dir.'/app/Models/Concerns/HasTranslations.php'))->toBeFalse()
        ->and(translation_file('app/Models/Client.php', $dir))->not->toContain('HasTranslations');
});

it('regenerates the translatable panel idempotently', function () {
    $again = translation_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->created)->toBe([])
        ->and($again->conflicts)->toBe([]);
});
