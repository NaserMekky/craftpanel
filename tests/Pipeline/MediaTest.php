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
 * Dependency-free media fields: `image`/`file` columns store a public-disk
 * path, or a JSON array of paths when `multiple: true`.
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

    $this->outputDir = $this->tempDir('/media-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $this->result = media_generate($this->stacks->get('livewire'), $this->config, $this->modules);
});

function media_generate($stack, ProjectConfig $config, array $modules, ?string $outputDir = null)
{
    $test = test();

    $dir = $outputDir ?? $test->outputDir;
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $test->generator->plan($config, $modules, null, $manifest);

    return $test->generator->execute($dir, $stack, $plan, $manifest);
}

function media_file(string $path, ?string $dir = null): string
{
    $full = ($dir ?? test()->outputDir).'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

function media_config(ProjectConfig $source, string $stack): ProjectConfig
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

it('resolves media fields as nullable path columns without list helpers', function () {
    $resolved = (new Resolver(new FieldRegistry))->resolve($this->modules['Project'], $this->modules);

    $cover = null;
    $attachments = null;

    foreach ($resolved->fields as $field) {
        if ($field->definition->name === 'cover') {
            $cover = $field;
        }

        if ($field->definition->name === 'attachments') {
            $attachments = $field;
        }
    }

    expect($cover)->not->toBeNull()
        ->and($cover->migrationLine)->toBe("\$table->string('cover')->nullable();")
        ->and($cover->cast)->toBeNull()
        ->and($cover->list['searchable'])->toBeFalse()
        ->and($cover->list['sortable'])->toBeFalse()
        ->and($cover->list['filter'])->toBeFalse()
        ->and($attachments->migrationLine)->toBe("\$table->json('attachments')->nullable();")
        ->and($attachments->cast)->toBe("'array'");
});

it('writes media columns to the migration', function () {
    $migrations = glob($this->outputDir.'/database/migrations/*_create_projects_table.php') ?: [];

    expect($migrations)->toHaveCount(1);

    $migration = (string) file_get_contents($migrations[0]);

    expect($migration)
        ->toContain("\$table->string('cover')->nullable();")
        ->toContain("\$table->json('attachments')->nullable();");
});

it('adds the HasMediaFields trait and mediaFields method to the model', function () {
    $model = media_file('app/Models/Project.php');

    expect($model)
        ->toContain('use App\\Models\\Concerns\\HasMediaFields;')
        ->toContain('use HasMediaFields;')
        ->toContain("'attachments' => 'array',")
        ->toContain('public function mediaFields(): array')
        ->toContain("'cover',")
        ->toContain("'attachments',");
});

it('generates a dependency-free media concern and store', function () {
    expect(media_file('app/Models/Concerns/HasMediaFields.php'))
        ->toContain('namespace App\\Models\\Concerns;')
        ->toContain('trait HasMediaFields')
        ->toContain("Storage::disk('public')->delete(\$path)")
        ->toContain('@craft:custom start');

    expect(media_file('app/Support/MediaStore.php'))
        ->toContain('namespace App\\Support;')
        ->toContain('final class MediaStore')
        ->toContain('public static function store(?UploadedFile $file, string $directory): ?string')
        ->toContain('public static function storeMany(array $files, string $directory): array')
        ->toContain('public static function delete(?string $path): void');

    expect(media_file('resources/views/craft/partials/media.blade.php'))
        ->toContain('\\App\\Support\\MediaStore::url($path)')
        ->toContain('craft-media-thumb');
});

it('hydrates media properties and stores uploads in Livewire', function () {
    $form = media_file('app/Livewire/Projects/Form.php');

    expect($form)
        ->toContain('use App\\Support\\MediaStore;')
        ->toContain('use Livewire\\WithFileUploads;')
        ->toContain('use WithFileUploads;')
        ->toContain('public $cover = null;')
        ->toContain('public array $attachments = [];')
        ->toContain('public ?string $existingCover = null;')
        ->toContain('public array $existingAttachments = [];')
        ->toContain('$this->existingCover = $project->cover;')
        ->toContain('$this->existingAttachments = $project->attachments ?? [];')
        ->toContain("MediaStore::store(\$this->cover, 'uploads/projects')")
        ->toContain("MediaStore::storeMany(\$this->attachments, 'uploads/projects')");
});

it('renders media inputs and previews in the Livewire form', function () {
    $view = media_file('resources/views/livewire/projects/form.blade.php');

    expect($view)
        ->toContain('wire:model="cover"')
        ->toContain('wire:model="attachments"')
        ->toContain('multiple')
        ->toContain('accept="image/*"')
        ->toContain('$existingCover')
        ->toContain('$existingAttachments');
});

it('renders media cells in the Livewire table', function () {
    $table = media_file('resources/views/livewire/projects/table.blade.php');

    expect($table)
        ->toContain("@include('craft.partials.media', ['path' => \$project->cover, 'image' => true])")
        ->toContain('@foreach (($project->attachments ?? []) as $path)');
});

it('renders the Blade form with enctype and media inputs', function () {
    $bladeDir = $this->tempDir('/media-blade');

    $result = media_generate(
        $this->stacks->get('blade'),
        media_config($this->config, 'blade'),
        $this->modules,
        $bladeDir,
    );

    expect($result->conflicts)->toBe([]);

    $form = media_file('resources/views/craft/projects/form.blade.php', $bladeDir);

    expect($form)
        ->toContain('enctype="multipart/form-data"')
        ->toContain('name="cover"')
        ->toContain('name="attachments[]"')
        ->toContain('accept="image/*"')
        ->toContain('$project?->cover')
        ->toContain('@foreach (($project?->attachments ?? []) as $path)');

    expect(media_file('resources/views/craft/projects/show.blade.php', $bladeDir))
        ->toContain("@include('craft.partials.media', ['path' => \$project->cover, 'image' => true])");

    expect(media_file('resources/views/craft/projects/index.blade.php', $bladeDir))
        ->toContain("@include('craft.partials.media', ['path' => \$project->cover, 'image' => true])");
});

it('stores and replaces uploads in the Blade controller', function () {
    $bladeDir = $this->tempDir('/media-blade-controller');

    media_generate(
        $this->stacks->get('blade'),
        media_config($this->config, 'blade'),
        $this->modules,
        $bladeDir,
    );

    $controller = media_file('app/Http/Controllers/ProjectController.php', $bladeDir);

    expect($controller)
        ->toContain('use App\\Support\\MediaStore;')
        ->toContain("MediaStore::store(\$request->file('cover'), 'uploads/projects')")
        ->toContain("MediaStore::storeMany(\$request->file('attachments'), 'uploads/projects')")
        ->toContain('MediaStore::delete($project->cover);')
        ->toContain('MediaStore::deleteMany($project->attachments);')
        ->toContain("collect(\$validated)->except(['tags', 'cover', 'attachments', 'pivotData'])->all()");
});

it('validates real uploads in visual stacks and paths in the API', function () {
    $store = media_file('app/Http/Requests/StoreProjectRequest.php');
    $update = media_file('app/Http/Requests/UpdateProjectRequest.php');

    expect($store)
        ->toContain("'cover' => ['required', 'image', 'max:2048'],")
        ->toContain("'attachments' => ['nullable', 'array'],")
        ->toContain("'attachments.*' => ['file', 'max:10240'],");

    expect($update)
        ->toContain("'cover' => ['nullable', 'image', 'max:2048'],");

    $apiDir = $this->tempDir('/media-api');

    media_generate(
        $this->stacks->get('api'),
        media_config($this->config, 'api'),
        $this->modules,
        $apiDir,
    );

    expect(media_file('app/Http/Requests/StoreProjectRequest.php', $apiDir))
        ->toContain("'cover' => ['required', 'string', 'max:2048'],")
        ->toContain("'attachments.*' => ['string', 'max:2048'],");

    expect(media_file('tests/Feature/Craft/Api/ProjectApiTest.php', $apiDir))
        ->toContain("'cover' => 'uploads/cover-1.png',")
        ->toContain("'attachments' => ['uploads/attachments-1.pdf', 'uploads/attachments-2.pdf'],");
});

it('does not generate media helpers when no field is media', function () {
    $dir = $this->tempDir('/media-none');

    $modules = ['Client' => $this->modules['Client']];

    media_generate(
        $this->stacks->get('livewire'),
        media_config($this->config, 'livewire'),
        $modules,
        $dir,
    );

    expect(is_file($dir.'/app/Models/Concerns/HasMediaFields.php'))->toBeFalse()
        ->and(is_file($dir.'/app/Support/MediaStore.php'))->toBeFalse()
        ->and(media_file('app/Models/Client.php', $dir))->not->toContain('HasMediaFields');
});

it('regenerates the media panel idempotently', function () {
    $again = media_generate($this->stacks->get('livewire'), $this->config, $this->modules);

    expect($again->created)->toBe([])
        ->and($again->conflicts)->toBe([]);
});
